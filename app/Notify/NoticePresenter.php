<?php

namespace App\Notify;

use App\Models\AgentJob;
use App\Models\AiChat;
use App\Models\ApiToken;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\IngestBatch;
use App\Models\ModuleNote;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/** Dựng dòng thông báo từ bảng notifications: chuông trong app, email, Telegram, Slack dùng chung. */
final class NoticePresenter
{
    /**
     * Thông báo → dòng hiện ra. Tên ticket, lần chạy, job lấy lúc đọc: mục đã xoá hoặc project đã rời thì không hiện nữa.
     *
     * @param  Collection<int, DatabaseNotification>  $rows
     * @return list<array<string, mixed>>
     */
    public static function rows(User $user, Collection $rows): array
    {
        $projects = $user->accessibleProjects()->pluck('code', 'id');
        $items = WorkItem::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.work_item_id')->filter()->unique())->get()->keyBy('id');
        $runs = TestRun::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.test_run_id')->filter()->unique())->get()->keyBy('id');
        $jobs = AgentJob::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.agent_job_id')->filter()->unique())->with(['testRun', 'workItem', 'module'])->get()->keyBy('id');

        $chats = AiChat::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.ai_chat_id')->filter()->unique())->get()->keyBy('id');
        $notes = ModuleNote::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.module_note_id')->filter()->unique())->get()->keyBy('id');
        // lần chạy automation có test fail: số fail đếm lúc đọc, vì CI chia máy gửi nhiều file
        $ci = AutomationRun::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.automation_run_id')->filter()->unique())->get()->keyBy('id');
        $fails = $ci->isEmpty() ? collect() : AutomationResult::query()->whereIn('automation_run_id', $ci->keys())->where('result', 'fail')
            ->toBase()->selectRaw('automation_run_id, count(*) as total')->groupBy('automation_run_id')->pluck('total', 'automation_run_id');
        // token đã thu hồi (hoặc runner đã cấp token mới) thì không cần nhắc nữa
        $tokens = ApiToken::query()->where('tokenable_id', $user->id)->whereNull('revoked_at')->whereKey($rows->pluck('data.api_token_id')->filter()->unique())->get()
            ->filter(fn (ApiToken $token): bool => $token->project_id === null || $projects->has($token->project_id))->keyBy('id');
        // lô còn chờ đếm lúc đọc: duyệt hết rồi thì không hiện nữa
        $waitingIn = $rows->filter(fn (DatabaseNotification $n) => $n->data['kind'] === 'batch_waiting')->pluck('data.project_id')->intersect($projects->keys());
        $waiting = $waitingIn->isEmpty() ? collect() : IngestBatch::query()->whereIn('project_id', $waitingIn)->where('status', 'pending_review')
            ->toBase()->selectRaw('project_id, count(*) as total')->groupBy('project_id')->pluck('total', 'project_id');
        $batches = fn (DatabaseNotification $n): int => $n->data['kind'] === 'batch_waiting' ? (int) ($waiting[$n->data['project_id']] ?? 0) : 0;

        return array_values($rows->filter(fn (DatabaseNotification $n) => $batches($n) > 0 || $tokens->has($n->data['api_token_id'] ?? 0) || $chats->has($n->data['ai_chat_id'] ?? 0) || $fails->has($n->data['automation_run_id'] ?? 0) || $notes->has($n->data['module_note_id'] ?? 0) || $items->has($n->data['work_item_id'] ?? 0) || $runs->has($n->data['test_run_id'] ?? 0) || $jobs->has($n->data['agent_job_id'] ?? 0))->map(function (DatabaseNotification $n) use ($items, $runs, $jobs, $chats, $notes, $batches, $ci, $fails, $projects, $tokens): array {
            if ($token = $tokens->get($n->data['api_token_id'] ?? 0)) {
                return ['id' => $n->id, 'actor' => null, 'status' => null, 'read' => $n->read_at !== null, 'created_at' => $n->created_at?->toIso8601String(), ...self::token($token, $projects)];
            }

            if (($count = $batches($n)) > 0) {
                $code = $projects[$n->data['project_id']];

                return [
                    'id' => $n->id, 'kind' => 'batch_waiting', 'actor' => $n->data['actor'], 'status' => null, 'count' => $count,
                    'key' => $code, 'title' => null, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/imports?status=pending_review",
                ];
            }

            if ($fails->has($n->data['automation_run_id'] ?? 0) && $run = $ci->get($n->data['automation_run_id'])) {
                $code = $projects[$run->project_id];

                return [
                    'id' => $n->id, 'kind' => 'automation_failed', 'actor' => null, 'status' => null, 'count' => (int) $fails[$run->id],
                    'key' => "{$code}-A{$run->number}", 'title' => $run->name, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/automation/{$code}-A{$run->number}?show=fail",
                ];
            }

            if ($chat = $chats->get($n->data['ai_chat_id'] ?? 0)) {
                $code = $projects[$chat->project_id];

                return [
                    'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => null, 'status' => null,
                    'key' => $code, 'title' => $chat->title, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/chat/{$chat->id}",
                ];
            }

            if ($note = $notes->get($n->data['module_note_id'] ?? 0)) {
                $code = $projects[$note->project_id];

                return [
                    'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => null,
                    'key' => $note->code, 'title' => $note->title, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/requirements/ambiguities?open=".rawurlencode($note->code),
                ];
            }

            if ($job = $jobs->get($n->data['agent_job_id'] ?? 0)) {
                $code = $projects[$job->project_id];

                return [
                    'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => null,
                    'key' => "{$code}-J{$job->number}", 'title' => $job->target($code)['name'] ?? null, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/job/{$code}-J{$job->number}",
                ];
            }

            if ($run = $runs->get($n->data['test_run_id'] ?? 0)) {
                $code = $projects[$run->project_id];

                return [
                    'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => null, 'count' => $n->data['count'],
                    'key' => "{$code}-R{$run->number}", 'title' => $run->name, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/run/{$code}-R{$run->number}",
                ];
            }

            /** @var WorkItem $item */
            $item = $items[$n->data['work_item_id']];
            $code = $projects[$item->project_id];

            return [
                'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => $n->data['status'], 'status_name' => $n->data['status_name'] ?? null,
                'key' => "{$code}-{$item->number}", 'title' => $item->title, 'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
                'url' => "/projects/{$code}/ticket/{$code}-{$item->number}".(isset($n->data['comment_id']) ? "?comments=all#comment-{$n->data['comment_id']}" : ''),
            ];
        })->all());
    }

    /**
     * Token sắp hết hạn, đã hết hạn: số ngày tính lúc đọc, theo ngày của đội.
     *
     * @param  Collection<int, string>  $projects  id → mã dự án
     * @return array<string, mixed>
     */
    private static function token(ApiToken $token, Collection $projects): array
    {
        $timezone = (string) config('app.local_timezone');
        $left = $token->expires_at === null ? 0 : (int) CarbonImmutable::today($timezone)->diffInDays(CarbonImmutable::instance($token->expires_at)->setTimezone($timezone)->startOfDay());
        $code = $projects[$token->project_id] ?? null;

        return [
            'kind' => match (true) {
                $token->state() === 'expired' => 'token_expired',
                $left === 0 => 'token_today',
                default => 'token_expiring',
            },
            'count' => $left, 'key' => $token->name,
            'title' => $code === null ? __('tokens.personal') : "{$code} · {$token->project?->name}",
            'url' => match (true) {
                $code === null => '/settings/tokens',
                $token->kind === 'runner' => "/projects/{$code}/jobs/runners",
                default => "/projects/{$code}/tokens",
            },
        ];
    }

    /**
     * Một thông báo thành chữ để gửi ra ngoài app, theo ngôn ngữ đang đặt (App::setLocale trước khi gọi).
     *
     * @return array{text: string, key: string, title: string|null, url: string, kind: string}|null
     */
    public static function message(User $user, DatabaseNotification $notification): ?array
    {
        $row = self::rows($user, collect([$notification]))[0] ?? null;

        if ($row === null) {
            return null;
        }

        $status = $row['status'] === null ? null : ($row['status_name'] ?? __("tickets.status.{$row['status']}"));
        $text = __("notices.{$row['kind']}", [
            'actor' => (string) $row['actor'], 'key' => $row['key'], 'count' => (string) ($row['count'] ?? ''), 'status' => (string) $status,
        ]);

        return [
            'text' => is_string($text) ? $text : '', 'key' => (string) $row['key'], 'title' => $row['title'] === null ? null : (string) $row['title'],
            'url' => url()->to((string) $row['url']), 'kind' => (string) $row['kind'],
        ];
    }

    /**
     * Số thông báo chưa đọc trên chuông. Thông báo của mục đã xoá hoặc dự án đã rời không hiện được nữa, nên được đánh
     * dấu đã đọc luôn: chuông không báo số mà mở ra trống.
     */
    public static function unreadCount(User $user): int
    {
        $unread = $user->unreadNotifications()->limit(200)->get();

        if ($unread->isEmpty()) {
            return 0;
        }

        $shown = array_column(self::rows($user, $unread), 'id');
        $stale = $unread->pluck('id')->diff($shown);

        if ($stale->isNotEmpty()) {
            $user->unreadNotifications()->whereKey($stale->all())->update(['read_at' => now()]);
        }

        return count($shown);
    }

    /**
     * Người dùng đã mở trang của mục (ticket, lần chạy, lần chạy automation, job, hội thoại Chat AI): thông báo chưa đọc về mục đó thành đã đọc, dù vào bằng
     * chuông, link trong email / Telegram / Slack hay gõ địa chỉ.
     *
     * @param  'work_item_id'|'test_run_id'|'agent_job_id'|'module_note_id'|'automation_run_id'|'ai_chat_id'|'api_token_id'  $field
     * @param  int|list<int>  $id
     */
    public static function markSeen(?User $user, string $field, int|array $id): void
    {
        $user?->unreadNotifications()->whereIn("data->{$field}", (array) $id)->update(['read_at' => now()]);
    }
}
