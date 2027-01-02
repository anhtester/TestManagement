<?php

namespace App\Integrations;

use App\AiChat\GitHub;
use App\Enums\WorkItemType;
use App\Ingest\SecretScanner;
use App\Integrations\Trackers\GitHubTracker;
use App\Integrations\Trackers\GitLabTracker;
use App\Integrations\Trackers\JiraTracker;
use App\Integrations\Trackers\RemoteIssue;
use App\Integrations\Trackers\Tracker;
use App\Models\IssueLink;
use App\Models\IssueTracker;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Support\FailureLog;
use App\Support\GitHubRepo;
use App\WorkItems\Statuses;
use App\WorkItems\TicketTypes;
use App\WorkItems\WorkItemService;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ticket ↔ issue của Jira, GitLab, GitHub (docs/PLAN.md mục 6.7). Hệ thống chỉ gọi ra ngoài, theo nhịp việc nền.
 *
 * - Bug mới (hoặc ticket người dùng chọn) sang bên kia thành issue; issue bên kia nhập về thành ticket.
 * - Trạng thái đồng bộ hai chiều theo nhóm (chưa làm / đang làm / xong), vì tên cột mỗi nơi một khác. Hai bên cùng đổi thì theo
 *   hệ thống này. Dev đóng issue thì bug về cột chờ test, không đóng: QA retest đạt mới là xong, không đạt thì issue mở lại.
 * - Tiêu đề, mô tả, comment không đồng bộ tiếp: mỗi nơi có người viết riêng, ghi đè lên nhau thì mất chữ.
 */
class IssueSync
{
    /** Số bug tự gửi, issue tự nhập, trạng thái gửi đi tối đa mỗi lần chạy; phần còn lại để lần sau */
    private const BATCH = 30;

    private const FIRST_IMPORT = 200;

    /** Đọc lùi lại vài phút: kết quả tìm của Jira chậm hơn thay đổi thật một chút */
    private const OVERLAP = 3;

    /** Giá trị local_group của bug đang chờ test (cột dài 5 ký tự) */
    private const TESTING = 'test';

    /** Số ký tự nội dung issue, chừa chỗ cho link và ký tự chèn thêm (chặn @tên, đổi cú pháp): GitHub nhận tối đa 65.536, Jira 32.767 */
    private const BODY = ['github' => 48000, 'jira' => 30000];

    /** Mã trả về khi bên kia chê nội dung của riêng bug đó, không phải lỗi của cả kết nối */
    private const REJECTED = [400, 413, 422];

    /** Cột của liên kết được cất lại khi gỡ kết nối */
    private const KEPT = ['work_item_id', 'unlinked_work_item_id', 'external_id', 'external_key', 'url', 'origin', 'remote_status', 'remote_group', 'local_group', 'synced_at'];

    /** Lỗi của cả kết nối: dừng, lần sau thử lại */
    private const FATAL = ['token_invalid', 'rate_limited', 'connection', 'not_api', 'failed'];

    public function __construct(private WorkItemService $tickets) {}

    /**
     * Nối dự án hoặc sửa kết nối. Token để trống thì giữ token cũ. Kiểm thật với bên kia trước khi lưu.
     *
     * @param  array{base_url?: string|null, target: string, account?: string|null, token?: string|null, push_bugs: bool, import_issues: bool, import_filter?: string|null, bug_type?: string|null}  $data
     */
    public function configure(Project $project, User $user, string $provider, array $data): IssueTracker
    {
        $current = IssueTracker::query()->where('project_id', $project->id)->where('provider', $provider)->first();
        [$base, $target] = $this->address($provider, (string) ($data['base_url'] ?? ''), $data['target']);
        $account = $provider === 'jira' ? (trim((string) ($data['account'] ?? '')) ?: null) : null;

        // token cũ chỉ dùng lại cho đúng máy chủ và tài khoản đã cấp nó
        $same = $current !== null && $current->base_url === $base && $current->account === $account;
        $token = trim((string) ($data['token'] ?? '')) ?: ($same ? self::token($current) : null);

        if ($token === null) {
            throw ValidationException::withMessages(['token' => __('integrations.error.token_required')]);
        }

        if ($provider === 'jira' && $account === null && str_ends_with((string) parse_url((string) $base, PHP_URL_HOST), '.atlassian.net')) {
            throw ValidationException::withMessages(['account' => __('integrations.error.account_required')]);
        }

        $tracker = $current ?? new IssueTracker(['project_id' => $project->id, 'provider' => $provider]);
        [$oldId, $oldTarget] = [$tracker->remote_id, $tracker->target];
        $sameHost = $current !== null && $tracker->base_url === $base;
        $sameName = $sameHost && strcasecmp((string) $oldTarget, $target) === 0;
        $tracker->fill([
            'base_url' => $base, 'target' => $target, 'remote_id' => $sameName ? $oldId : null, 'account' => $account, 'token' => $token, 'token_hint' => '…'.Str::substr($token, -4),
            'bug_type' => $provider === 'jira' ? (trim((string) ($data['bug_type'] ?? '')) ?: null) : null,
            'import_filter' => trim((string) ($data['import_filter'] ?? '')) ?: null,
            'push_bugs' => $data['push_bugs'], 'import_issues' => $data['import_issues'],
            'updated_by' => $user->id, 'error' => null,
        ]);

        try {
            $client = self::client($tracker, $token);
            $tracker->fill($client->connect());

            // điều kiện nhập gõ sai thì báo ngay ở ô đó
            if ($tracker->import_issues && $tracker->import_filter !== null) {
                try {
                    $client->importable($tracker->import_filter, null, 1);
                } catch (ServiceError $e) {
                    throw $e->reason === 'rejected' ? ValidationException::withMessages(['import_filter' => self::message($e, $provider)]) : $e;
                }
            }
        } catch (ServiceError $e) {
            $field = match ($e->reason) {
                'not_found', 'issues_off' => 'target', 'issue_type' => 'bug_type', 'connection', 'not_api' => $base === null ? 'token' : 'base_url', default => 'token'
            };
            throw ValidationException::withMessages([$field => self::message($e, $provider)]);
        }

        // bên kia chỉ đổi tên project thì liên kết vẫn đúng; chưa biết id thì so theo tên đã gõ
        $sameProject = $sameHost && ($oldId !== null && $tracker->remote_id !== null ? $oldId === $tracker->remote_id : $sameName || $tracker->target === $oldTarget);

        // sang project khác: issue cũ không còn thuộc kết nối này
        // (cất lại như lúc gỡ kết nối: chuyển nhầm rồi chuyển về thì không tạo issue, ticket thứ hai)
        if ($current !== null && ! $sameProject) {
            DB::transaction(function () use ($current): void {
                $this->archive($current);
                $current->links()->delete();
            });
            $tracker->fill(['imported_at' => null, 'since' => now()]);
        }

        $tracker->since ??= now();
        $tracker->push_from = $tracker->push_bugs ? ($tracker->push_from ?? now()) : null;
        $tracker->imported_at = $tracker->import_issues && ! $tracker->isDirty('import_filter') ? $tracker->imported_at : null;
        $tracker->updated_at = now(); // bấm Lưu mà không đổi gì cũng là sửa: bug từng bị từ chối được gửi lại
        $tracker->save();
        $tracker->setRelation('project', $project)->setRelation('editor', $user);
        $sameProject || $this->restoreLinks($tracker);
        $this->log($tracker, $user, $current === null ? 'tracker_connected' : 'tracker_updated');

        return $tracker;
    }

    public function toggle(IssueTracker $tracker, User $user, bool $on): void
    {
        self::mark($tracker, ['is_active' => $on, 'error' => null]);
        $this->log($tracker, $user, $on ? 'tracker_resumed' : 'tracker_paused');
    }

    /**
     * Gỡ kết nối: xoá token, ticket và issue hai bên giữ nguyên. Liên kết cất lại để nối lại đúng nơi này thì khớp như cũ, không thì
     * lần nhập đầu biến mọi issue đang mở thành ticket thứ hai.
     */
    public function disconnect(IssueTracker $tracker, User $user): void
    {
        DB::transaction(function () use ($tracker): void {
            $this->archive($tracker);
            $tracker->delete();
        });
        $this->log($tracker, $user, 'tracker_disconnected');
    }

    /** Cất liên kết theo nơi đang lưu trong cơ sở dữ liệu (form có thể đã điền nơi mới vào $tracker) */
    private function archive(IssueTracker $tracker): void
    {
        $links = $tracker->links()->get(self::KEPT)->map->getAttributes()->all();
        $saved = DB::table('issue_trackers')->where('id', $tracker->id)->first(['base_url', 'target', 'remote_id', 'since', 'imported_at']);

        if ($links !== [] && $saved !== null) {
            DB::table('issue_link_archives')->insert([
                'project_id' => $tracker->project_id, 'provider' => $tracker->provider, ...(array) $saved, 'links' => json_encode($links), 'created_at' => now(),
            ]);
        }
    }

    /** Nối lại nơi đã từng nối: lấy lại các liên kết của ticket còn trong hệ thống, đồng bộ tiếp từ lần cuối */
    private function restoreLinks(IssueTracker $tracker): void
    {
        $archive = DB::table('issue_link_archives')->where('project_id', $tracker->project_id)->where('provider', $tracker->provider)->orderByDesc('id')->get()
            ->first(fn (object $a): bool => $a->base_url === $tracker->base_url && ($a->remote_id !== null && $tracker->remote_id !== null
                ? $a->remote_id === $tracker->remote_id : strcasecmp((string) $a->target, $tracker->target) === 0));

        if ($archive === null) {
            return;
        }

        /** @var list<array<string, mixed>> $links */
        $links = json_decode((string) $archive->links, true) ?: [];
        $alive = array_flip(WorkItem::withTrashed()->where('project_id', $tracker->project_id)->pluck('id')->all());

        foreach ($links as $link) {
            // ticket đã xoá vĩnh viễn: vẫn nhớ issue đó, người dùng đã bỏ thì không nhập lại
            $tracker->links()->create([
                ...$link, 'work_item_id' => isset($alive[$link['work_item_id'] ?? 0]) ? $link['work_item_id'] : null,
                'unlinked_work_item_id' => isset($alive[$link['unlinked_work_item_id'] ?? 0]) ? $link['unlinked_work_item_id'] : null,
            ]);
        }

        $tracker->forceFill(['since' => $archive->since ?? $tracker->since, 'imported_at' => $tracker->import_issues ? $archive->imported_at : null])->save();
        DB::table('issue_link_archives')->where('id', $archive->id)->delete();
    }

    /**
     * Một lượt đồng bộ của một kết nối.
     *
     * @return array{pushed: int, imported: int, updated: int, error: string|null, busy: bool}
     */
    public function sync(IssueTracker $tracker): array
    {
        $done = ['pushed' => 0, 'imported' => 0, 'updated' => 0, 'error' => null, 'busy' => false];
        $lock = self::lock($tracker);

        if (! $lock->get()) {
            return [...$done, 'busy' => true];
        }

        try {
            $owner = $this->owner($tracker);
            $token = self::token($tracker);

            if ($token === null || $owner === null) {
                return [...$done, 'error' => $this->failed($tracker, $token === null ? 'token_unreadable' : 'owner')];
            }

            $client = self::client($tracker, $token);
            $started = now();
            $this->rename($tracker, $client, $owner);
            $changed = $client->changed($tracker->since);
            $done['updated'] = $this->follow($tracker, $client, $owner, $changed) + $this->tell($tracker, $client, $owner);
            $done['imported'] = $this->import($tracker, $client, $owner);
            [$done['pushed'], $rejected] = $this->pushNew($tracker, $client, $owner);
            // bên kia đổi quá nhiều, chưa đọc hết: lần sau đọc tiếp từ issue cuối vừa đọc
            $last = count($changed) >= Tracker::LIMIT ? $changed[array_key_last($changed)]->updatedAt : null;
            $next = $last !== null && $last->isAfter($tracker->since) ? $last : $started->subMinutes(self::OVERLAP);
            self::mark($tracker, ['since' => $next, 'checked_at' => now(), ...($rejected > 0 ? [] : ['error' => null])]);

            return [...$done, 'error' => $rejected > 0 ? $this->failed($tracker, 'push_rejected') : null];
        } catch (ServiceError $e) {
            return [...$done, 'error' => $this->failed($tracker, self::reason($e), $e->detail)];
        } finally {
            $lock->release();
        }
    }

    /** Người dùng bấm tạo issue từ một ticket */
    public function push(IssueTracker $tracker, WorkItem $item, User $user): IssueLink
    {
        return $this->manual($tracker, function (Tracker $client) use ($tracker, $item, $user): IssueLink {
            $have = $tracker->links()->where('work_item_id', $item->id)->first();

            return $have ?? $this->create($tracker, $client, $item, $user);
        });
    }

    /** Nối ticket với issue có sẵn bên kia */
    public function link(IssueTracker $tracker, WorkItem $item, string $reference, User $user): IssueLink
    {
        return $this->manual($tracker, function (Tracker $client) use ($tracker, $item, $reference, $user): IssueLink {
            try {
                $id = $client->reference($reference) ?? throw ValidationException::withMessages(['reference' => __("integrations.error.reference_{$tracker->provider}")]);
                $issue = $client->find($id);
            } catch (ServiceError $e) {
                $text = ['not_found' => 'issue_missing', 'other_target' => 'other_target', 'pull_request' => 'pull_request'][$e->reason] ?? throw $e;

                throw ValidationException::withMessages(['reference' => __("integrations.error.{$text}", ['key' => $reference, 'target' => $tracker->target])]);
            }

            $used = $tracker->links()->where('external_id', $issue->id)->first();
            $holder = $used?->work_item_id === null || $used->work_item_id === $item->id ? null : WorkItem::withTrashed()->find($used->work_item_id);

            // ticket đã xoá vĩnh viễn không giữ issue nữa; ở thùng rác thì còn phục hồi được nên vẫn giữ
            if ($holder !== null && ! $holder->isPurged()) {
                throw ValidationException::withMessages(['reference' => __($holder->trashed() ? 'integrations.error.issue_used_trash' : 'integrations.error.issue_used', ['key' => $issue->key, 'ticket' => $holder->setRelation('project', $item->project)->key()])]);
            }

            if ($tracker->links()->where('work_item_id', $item->id)->where('external_id', '!=', $issue->id)->exists()) {
                throw ValidationException::withMessages(['reference' => __('integrations.error.ticket_linked', ['name' => $tracker->name()])]);
            }

            // hai bên đang khác trạng thái thì để nguyên; từ lần đổi sau mới đồng bộ
            return $this->attach($tracker, $item, $issue, 'linked', $user);
        });
    }

    /** Người dùng bấm Đồng bộ lại ở một ticket: đưa issue về đúng nhóm trạng thái của ticket */
    public function retry(IssueLink $link, WorkItem $item, User $user): void
    {
        $this->manual($link->tracker, function (Tracker $client) use ($link, $item, $user): IssueLink {
            $issue = $client->find($link->external_id);
            $want = self::want($client, self::local($item), $issue);
            $this->save($link, $item, $issue->group === $want ? $issue : $client->move($link->external_id, $want));
            $this->tickets->log($item, $user, 'issue_synced', ['issue' => "{$link->external_key} · {$link->remote_status}"]);

            return $link;
        });
    }

    public function unlink(IssueLink $link, WorkItem $item, User $user): void
    {
        $link->update(['work_item_id' => null, 'unlinked_work_item_id' => $item->id, 'error' => null]);
        $this->tickets->log($item, $user, 'issue_unlinked', [], ['issue' => "{$link->tracker->name()} {$link->external_key}"]);
    }

    public static function message(ServiceError $e, string $provider): string
    {
        return self::text(self::reason($e), $provider).($e->detail === null ? '' : " {$e->detail}");
    }

    public static function text(string $reason, string $provider): string
    {
        return __("integrations.error.{$reason}", ['name' => IssueTracker::NAMES[$provider] ?? $provider]);
    }

    /** Project bên kia vừa đổi tên, đổi mã: theo tên mới, liên kết giữ nguyên */
    private function rename(IssueTracker $tracker, Tracker $client, User $owner): void
    {
        $project = $client->project();

        // tên cũ giờ là của một project khác: số issue bên đó không liên quan gì tới ticket ở đây
        if ($tracker->remote_id !== null && $project['remote_id'] !== null && $project['remote_id'] !== $tracker->remote_id) {
            throw new ServiceError('not_found');
        }

        $renamed = $project['target'] !== $tracker->target;

        if ($renamed || $tracker->remote_id !== $project['remote_id']) {
            self::mark($tracker, ['target' => $project['target'], 'remote_id' => $project['remote_id'] ?? $tracker->remote_id]);
        }

        $renamed && $this->log($tracker, $owner, 'tracker_updated');
    }

    /**
     * Bên kia vừa đổi gì thì ticket theo.
     *
     * @param  list<RemoteIssue>  $changed
     */
    private function follow(IssueTracker $tracker, Tracker $client, User $owner, array $changed): int
    {
        $links = $tracker->links()->whereNotNull('work_item_id')->whereIn('external_id', array_map(fn (RemoteIssue $i): string => $i->id, $changed))->with('workItem')->get()->keyBy('external_id');
        $count = 0;

        foreach ($changed as $issue) {
            $link = $links->get($issue->id);

            if ($link?->workItem !== null) {
                $count += (int) $this->reconcile($link, $link->workItem->setRelation('project', $tracker->project), $issue, $client, $owner);
            } elseif ($link !== null && $issue->group !== $link->remote_group) {
                // ticket đang ở thùng rác: nhớ là issue đã đổi, phục hồi ticket thì đọc lại (tell)
                $link->update(['synced_at' => null]);
            }
        }

        return $count;
    }

    /** Ticket vừa đổi trạng thái ở đây thì báo sang bên kia; ticket vừa ra khỏi thùng rác thì đọc lại issue */
    private function tell(IssueTracker $tracker, Tracker $client, User $owner): int
    {
        $count = 0;
        $links = $tracker->links()->whereNotNull('work_item_id')->orderBy('synced_at')->with('workItem')->lazy(200)
            ->filter(fn (IssueLink $l): bool => $l->workItem !== null && ($l->synced_at === null || self::local($l->workItem->setRelation('project', $tracker->project)) !== $l->local_group))->take(self::BATCH);

        foreach ($links as $link) {
            /** @var WorkItem $item */
            $item = $link->workItem->setRelation('project', $tracker->project);
            $count += (int) $this->guard($link, $item, fn (): bool => $this->reconcile($link, $item, $client->find($link->external_id), $client, $owner));
        }

        return $count;
    }

    /** So hai bên với lần đồng bộ trước, bên nào đổi thì bên kia theo. Trả về có đổi gì không. */
    private function reconcile(IssueLink $link, WorkItem $item, RemoteIssue $issue, Tracker $client, User $owner): bool
    {
        $local = self::local($item);
        $want = self::want($client, $local, $issue);

        if ($local !== $link->local_group) {
            return $this->guard($link, $item, function () use ($link, $item, $issue, $client, $want, $owner): bool {
                $moved = $issue->group !== $want;
                $this->save($link, $item, $moved ? $client->move($link->external_id, $want) : $issue);
                $moved && $this->tickets->log($item, $owner, 'issue_synced', ['issue' => "{$link->external_key} · {$link->remote_status}"]);

                return $moved;
            });
        }

        // bug đang chờ test mà Dev mở lại issue: chưa sửa xong, về lại cột của Dev
        $reopened = $local === self::TESTING && $link->remote_group === 'done';
        $follows = $issue->group !== $link->remote_group && ($reopened || $want !== $issue->group) ? $this->statusFor($item, $issue->group) : $item->status;
        $changes = $follows !== $item->status;

        if ($changes) {
            $this->tickets->update($item, $owner, ['status' => $follows], via: $link->tracker->name());
            $this->tickets->log($item, $owner, 'issue_synced', ['issue' => "{$issue->key} · {$issue->status}"]);
        }

        if ($changes || $issue->group !== $link->remote_group || $issue->status !== $link->remote_status || $issue->key !== $link->external_key || $link->synced_at === null) {
            $this->save($link, $item, $issue);
        }

        return $changes;
    }

    /** Cột của ticket khi bên kia chuyển sang nhóm $group */
    private function statusFor(WorkItem $item, string $group): string
    {
        $statuses = $item->statuses();

        if ($group === 'done' && $item->type === WorkItemType::Bug) {
            // đã đóng ở đây rồi thì thôi; chưa thì chờ QA retest
            return $statuses->isClosed($item->status) ? $item->status : (self::testing($statuses) ?? $item->status);
        }

        return match ($group) {
            'done' => $statuses->closed(),
            'doing' => $statuses->all->firstWhere('category', 'doing')->key ?? $statuses->initial(),
            default => $statuses->initial(),
        };
    }

    /** Loại bên Jira không có ở dự án thì thêm luôn, như API và MCP; chủ kết nối không có quyền thêm thì là Task */
    private function typeOf(IssueTracker $tracker, RemoteIssue $issue, User $owner): string
    {
        if ($issue->type !== WorkItemType::Task || $issue->typeName === null) {
            return $issue->type->value;
        }

        $types = TicketTypes::for($tracker->project);
        $key = $types->resolve($issue->typeName) ?? $types->ensure($issue->typeName, $owner)['key'];

        return TicketTypes::for($tracker->project)->base($key) === WorkItemType::Task ? $key : $issue->type->value;
    }

    private function import(IssueTracker $tracker, Tracker $client, User $owner): int
    {
        if (! $tracker->import_issues) {
            return 0;
        }

        $first = $tracker->imported_at === null;
        $issues = $client->importable($tracker->import_filter, $first ? null : $tracker->since, $first ? self::FIRST_IMPORT : Tracker::LIMIT);
        // kể cả liên kết đã gỡ và ticket đang ở thùng rác: người dùng đã bỏ thì không nhập lại
        $known = $tracker->links()->whereIn('external_id', array_map(fn (RemoteIssue $i): string => $i->id, $issues))->pluck('external_id')->all();
        $count = 0;

        // số ticket tăng theo thứ tự issue
        foreach ($first ? array_reverse($issues) : $issues as $issue) {
            if ($issue->group === 'done' || in_array($issue->id, $known, true)) {
                continue;
            }

            // issue do hệ thống này tạo mà chưa kịp nối (đứt mạng lúc tạo): nối lại với đúng ticket, không tạo ticket thứ hai
            if (($number = IssueBody::source($tracker->project, $issue->description)) !== null
                && ($mine = WorkItem::withTrashed()->where('project_id', $tracker->project_id)->where('number', $number)->first()) !== null
                && ! $tracker->links()->where('work_item_id', $mine->id)->exists()) {
                $mine->trashed() || $this->attach($tracker, $mine->setRelation('project', $tracker->project), $issue, 'pushed', $owner);
                Cache::forget(self::unsure($tracker, $mine));

                continue;
            }

            $item = $this->tickets->create($tracker->project, $owner, [
                'type' => $this->typeOf($tracker, $issue, $owner), 'title' => mb_substr(SecretScanner::redact(trim($issue->title) ?: $issue->key), 0, 500),
                'description' => mb_substr(SecretScanner::redact($issue->description), 0, 50000) ?: null,
                // bên kia không có mức ưu tiên thì không gửi, để bug lấy mức mặc định của dự án
                ...($issue->priority === null ? [] : ['priority' => $issue->priority->value]),
                'status' => $issue->group === 'doing' ? (Statuses::for($tracker->project)->all->firstWhere('category', 'doing')->key ?? null) : null,
            ], [], ['source' => 'sync']);
            $this->attach($tracker, $item, $issue, 'imported', $owner);
            $count++;
        }

        if ($first) {
            $tracker->imported_at = now();
        }

        return $count;
    }

    /**
     * Bug tạo từ lúc bật tự gửi. Bug do AI mở chờ người xác nhận đúng là lỗi rồi mới gửi.
     *
     * @return array{0: int, 1: int} số bug đã gửi, số bug bên kia không nhận
     */
    private function pushNew(IssueTracker $tracker, Tracker $client, User $owner): array
    {
        if (! $tracker->push_bugs) {
            return [0, 0];
        }

        $bugs = WorkItem::query()->where('project_id', $tracker->project_id)->where('type', WorkItemType::Bug)->open()
            ->where('created_at', '>=', $tracker->push_from)->where('source', '!=', 'sync')
            ->whereDoesntHave('issueLinks', fn ($q) => $q->where('issue_tracker_id', $tracker->id))
            // người dùng đã gỡ bug này khỏi issue: không tự tạo issue khác
            ->whereNotIn('id', $tracker->links()->whereNotNull('unlinked_work_item_id')->select('unlinked_work_item_id'))
            ->where(fn ($q) => $q->where('source', '!=', 'ai')->orWhereHas('bug', fn ($b) => $b->whereNotNull('confirmed_at')))
            ->with('bug.testCase')->lazyById(200);
        $count = $rejected = $tries = 0;

        foreach ($bugs as $bug) {
            // lần trước đứt mạng giữa chừng, không biết bên kia đã tạo chưa: gửi lại là thành hai issue, để người dùng quyết định
            if (Cache::has(self::unsure($tracker, $bug))) {
                continue;
            }

            $key = "issue-rejected:{$tracker->id}:{$bug->id}";
            $last = Cache::get($key);
            // bên kia đã từ chối bug này: chỉ gửi lại khi bug hay kết nối được sửa, hoặc hôm sau
            $mark = "{$bug->updated_at?->getTimestamp()}|{$tracker->updated_at?->getTimestamp()}";

            if (is_array($last) && $last['mark'] === $mark && $last['at'] > now()->subDay()->getTimestamp()) {
                $rejected++;

                continue;
            }

            if ($tries++ >= self::BATCH) {
                break;
            }

            try {
                $this->create($tracker, $client, $bug->setRelation('project', $tracker->project), $owner);
                $count++;
            } catch (ServiceError $e) {
                // lỗi của riêng bug này thì bug sau vẫn gửi
                if (! in_array($e->status, self::REJECTED, true)) {
                    throw $e;
                }

                $rejected++;
                $reason = self::text('rejected', $tracker->provider).($e->detail === null ? '' : " {$e->detail}");
                Cache::put($key, ['mark' => $mark, 'at' => now()->getTimestamp(), 'reason' => $reason], now()->addDays(30));

                // ghi vào lịch sử của bug để người dùng biết sửa gì; thử lại hằng ngày mà vẫn lý do đó thì thôi
                if (! is_array($last) || $last['reason'] !== $reason) {
                    $this->tickets->log($bug, $owner, 'issue_pushed', ['issue' => $reason]);
                }
            }
        }

        return [$count, $rejected];
    }

    private function create(IssueTracker $tracker, Tracker $client, WorkItem $item, User $user): IssueLink
    {
        $key = self::unsure($tracker, $item);
        Cache::put($key, true, now()->addDays(30));

        try {
            $issue = $client->create((string) $item->title, IssueBody::for($item, $tracker->provider !== 'jira', self::BODY[$tracker->provider] ?? null), $item->type, $item->priority, $item->custom_type === null ? null : TicketTypes::for($item->project)->get($item->custom_type)?->name);
        } catch (ServiceError $e) {
            // có mã trả về nghĩa là bên kia đã từ chối, chưa tạo gì
            if ($e->status >= 400 && $e->status < 500) {
                Cache::forget($key);
            }

            throw $e;
        }

        $link = $this->attach($tracker, $item, $issue, 'pushed', $user);
        Cache::forget($key);
        $want = self::want($client, self::local($item), $issue);

        // ticket đang làm dở: issue mới tạo luôn nằm ở cột đầu
        if ($issue->group !== $want) {
            $this->guard($link, $item, function () use ($link, $item, $client, $want): bool {
                $this->save($link, $item, $client->move($link->external_id, $want));

                return true;
            }, false);
        }

        return $link;
    }

    private function attach(IssueTracker $tracker, WorkItem $item, RemoteIssue $issue, string $origin, User $user): IssueLink
    {
        $link = $tracker->links()->firstOrNew(['external_id' => $issue->id]);
        $link->fill(['work_item_id' => $item->id, 'unlinked_work_item_id' => null, 'origin' => $origin]);
        $this->save($link, $item, $issue);
        $this->tickets->log($item, $user, $origin === 'pushed' ? 'issue_pushed' : 'issue_linked', ['issue' => "{$tracker->name()} {$issue->key}"]);

        return $link;
    }

    private function save(IssueLink $link, WorkItem $item, RemoteIssue $issue): void
    {
        $link->fill([
            'external_key' => $issue->key, 'url' => mb_substr($issue->url, 0, 500), 'remote_status' => mb_substr($issue->status, 0, 100), 'remote_group' => $issue->group,
            'local_group' => self::local($item), 'error' => null, 'synced_at' => now(),
        ])->save();
    }

    /**
     * Lỗi của riêng một issue (không có bước chuyển, issue đã xoá): ghi vào liên kết, hiện ở ticket, không thử lại mỗi 5 phút.
     *
     * @param  callable(): bool  $work
     */
    private function guard(IssueLink $link, WorkItem $item, callable $work, bool $rethrow = true): bool
    {
        try {
            return $work();
        } catch (ServiceError $e) {
            if ($rethrow && in_array($e->reason, self::FATAL, true)) {
                throw $e;
            }

            $link->update(['error' => self::reason($e), 'local_group' => self::local($item), 'synced_at' => now()]);

            return false;
        }
    }

    /**
     * @param  callable(Tracker): IssueLink  $work
     */
    private function manual(IssueTracker $tracker, callable $work): IssueLink
    {
        $token = self::token($tracker) ?? throw ValidationException::withMessages(['issue' => self::text('token_unreadable', $tracker->provider)]);
        // chờ lượt đồng bộ nền xong để không tạo hai issue cho một bug
        $lock = self::lock($tracker);

        if (! rescue(fn () => $lock->block(15), false, false)) {
            throw ValidationException::withMessages(['issue' => __('integrations.busy')]);
        }

        try {
            return $work(self::client($tracker, $token));
        } catch (ServiceError $e) {
            throw ValidationException::withMessages(['issue' => self::message($e, $tracker->provider)]);
        } finally {
            $lock->release();
        }
    }

    /** @return array{0: string|null, 1: string} */
    private function address(string $provider, string $base, string $target): array
    {
        $base = trim($base);
        $clean = match (true) {
            $provider === 'github' || ($base === '' && $provider === 'gitlab') => null,
            $provider === 'jira' => BaseUrl::jira($base),
            default => BaseUrl::clean($base),
        };

        if ($clean === null && $provider !== 'github' && ($base !== '' || $provider === 'jira')) {
            throw ValidationException::withMessages(['base_url' => __($provider === 'jira' ? 'integrations.error.base_url_jira' : 'integrations.error.base_url')]);
        }

        $name = match ($provider) {
            'jira' => preg_match('/^[A-Z][A-Z0-9_]{1,99}$/', strtoupper(trim($target)), $m) ? $m[0] : null,
            'gitlab' => GitLab::path($target, $clean),
            default => GitHubRepo::name($target),
        };

        if ($name === null) {
            throw ValidationException::withMessages(['target' => __("integrations.error.target_{$provider}")]);
        }

        return [$clean, $name];
    }

    public static function client(IssueTracker $tracker, string $token): Tracker
    {
        return match ($tracker->provider) {
            'jira' => new JiraTracker((string) $tracker->base_url, $tracker->target, $tracker->account, $token, $tracker->bug_type, $tracker->remote_id),
            'gitlab' => new GitLabTracker(new GitLab($token, $tracker->base_url), $tracker->target, $tracker->base_url, $tracker->remote_id),
            default => new GitHubTracker(new GitHub($token), $tracker->target),
        };
    }

    /** Địa chỉ của project bên kia, để mở từ trang Kết nối */
    public static function url(IssueTracker $tracker): string
    {
        return match ($tracker->provider) {
            'jira' => "{$tracker->base_url}/browse/{$tracker->target}",
            'gitlab' => ($tracker->base_url ?? rtrim((string) config('services.gitlab.url', GitLab::HOST), '/'))."/{$tracker->target}/-/issues",
            default => rtrim((string) config('services.github.web'), '/')."/{$tracker->target}/issues",
        };
    }

    /** Nhóm trạng thái ở đây; bug chờ test là nhóm riêng để biết khi QA test lại không đạt và trả về cho Dev */
    private static function local(WorkItem $item): string
    {
        $statuses = $item->statuses();

        return $item->type === WorkItemType::Bug && $item->status === self::testing($statuses) ? self::TESTING : ($statuses->category($item->status) ?? 'todo');
    }

    /** Nhóm issue phải ở. Bug chờ test thì issue đóng hay đang làm đều đúng, không mở lại việc Dev đã xong. */
    private static function want(Tracker $client, string $local, RemoteIssue $issue): string
    {
        return match (true) {
            $local !== self::TESTING => $client->group($local),
            $issue->group === 'done' => 'done',
            default => $client->group('doing'),
        };
    }

    /** Cột chờ test của dự án: cột Testing, đã bỏ cột đó thì cột cuối của nhóm đang làm */
    private static function testing(Statuses $statuses): ?string
    {
        return $statuses->category('testing') === 'doing' ? 'testing' : $statuses->all->where('category', 'doing')->last()?->key;
    }

    /** Người nối còn quản lý dự án thì hệ thống mới được làm thay */
    private function owner(IssueTracker $tracker): ?User
    {
        $user = $tracker->editor;

        return $user !== null && $user->disabled_at === null && $user->canInProject($tracker->project, 'project.manage') ? $user : null;
    }

    private static function token(IssueTracker $tracker): ?string
    {
        try {
            return $tracker->getAttribute('token');
        } catch (DecryptException) {
            return null; // APP_KEY đã đổi
        }
    }

    private static function lock(IssueTracker $tracker): Lock
    {
        return Cache::lock("issue-sync:{$tracker->id}", 600);
    }

    private static function unsure(IssueTracker $tracker, WorkItem $item): string
    {
        return "issue-push:{$tracker->id}:{$item->id}";
    }

    private static function reason(ServiceError $e): string
    {
        return in_array($e->reason, ['token_invalid', 'forbidden', 'not_found', 'rate_limited', 'connection', 'not_api', 'rejected', 'no_transition', 'issue_type', 'issues_off'], true) ? $e->reason : 'failed';
    }

    /**
     * Không đổi updated_at: màn hình hiện giờ đó là lúc người đứng tên kết nối sửa cấu hình.
     *
     * @param  array<string, mixed>  $data
     */
    private static function mark(IssueTracker $tracker, array $data): void
    {
        IssueTracker::withoutTimestamps(fn () => $tracker->forceFill($data)->save());
    }

    /** Ghi nhật ký lần đầu gặp lỗi, không ghi lại mỗi 5 phút */
    private function failed(IssueTracker $tracker, string $reason, ?string $detail = null): string
    {
        if ($tracker->error !== $reason) {
            FailureLog::record('integration', 'tracker_sync_failed', ['provider' => $tracker->name(), 'target' => $tracker->target, 'reason' => trim(self::text($reason, $tracker->provider)." {$detail}")], $tracker->project);
        }

        self::mark($tracker, ['checked_at' => now(), 'error' => $reason]);

        return $reason;
    }

    private function log(IssueTracker $tracker, User $user, string $event): void
    {
        activity('integration')->causedBy($user)->performedOn($tracker->project)->event($event)->withProperties(['provider' => $tracker->name(), 'target' => $tracker->target])->log($event);
    }
}
