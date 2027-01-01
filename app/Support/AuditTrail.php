<?php

namespace App\Support;

use App\Models\AgentJob;
use App\Models\AiChat;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\AutomationRun;
use App\Models\ChangeRequest;
use App\Models\Checklist;
use App\Models\IngestBatch;
use App\Models\Milestone;
use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\Role;
use App\Models\Runner;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

/**
 * Đọc audit log: phạm vi theo project, bộ lọc, tên đối tượng. Dùng chung cho màn xem, xuất CSV và hộp Lịch sử.
 *
 * @phpstan-type AuditFilters array{log: string, event: string, causer: string, from: string, to: string, q: string, tz: string}
 */
class AuditTrail
{
    /** Nhóm nhật ký và các thao tác của từng nhóm. Thêm thao tác mới thì thêm vào đây và lang/*.json (audit.event.*). */
    public const EVENTS = [
        'auth' => [
            'login', 'logout', 'login_failed', 'registered', 'email_verified', 'password_changed', 'password_reset',
            'two_factor_enabled', 'two_factor_disabled', 'two_factor_failed', 'recovery_codes_generated', 'recovery_code_used',
            'sso_linked', 'sso_unlinked',
        ],
        'user' => ['created', 'updated', 'deleted', 'invited', 'invitation_accepted', 'sso_signup'],
        'project' => ['created', 'updated', 'deleted', 'restored', 'demo_created', 'label_created', 'label_updated', 'label_deleted', 'status_created', 'status_updated', 'status_deleted', 'type_created', 'type_updated', 'type_deleted', 'environment_added', 'environment_removed'],
        'module' => ['created', 'updated', 'deleted', 'restored'],
        'member' => ['member_added', 'member_removed', 'member_roles_changed', 'permission_changed', 'permissions_reset'],
        'role' => ['role_created', 'role_updated', 'role_permissions_changed', 'role_deleted'],
        'requirement' => ['created', 'updated', 'deleted', 'restored', 'exported'],
        'test_case' => ['created', 'updated', 'deleted', 'restored', 'exported'],
        'work_item' => [
            'created', 'updated', 'deleted', 'restored', 'comment_added', 'comment_updated', 'comment_deleted',
            'attachment_added', 'attachment_removed', 'link_added', 'link_removed', 'issue_pushed', 'issue_linked', 'issue_synced', 'issue_unlinked', 'test_case_attached', 'test_case_detached',
            'bug_confirmed', 'bug_retested', 'exported',
        ],
        'test_run' => [
            'created', 'updated', 'deleted', 'restored', 'result_recorded', 'evidence_added', 'evidence_removed',
            'run_assigned', 'run_cases_added', 'run_case_removed', 'exported',
        ],
        'automation_run' => ['created', 'updated', 'deleted', 'restored', 'report_added', 'report_removed'],
        'automation' => ['github_connected', 'github_updated', 'github_paused', 'github_resumed', 'github_disconnected', 'github_fetch_failed'],
        'integration' => ['tracker_connected', 'tracker_updated', 'tracker_paused', 'tracker_resumed', 'tracker_disconnected', 'tracker_sync_failed'],
        'milestone' => ['created', 'updated', 'deleted', 'restored', 'criterion_waive', 'criterion_unwaive', 'criterion_met', 'criterion_not_met', 'criterion_pending', 'exported'],
        'test_suite' => ['created', 'updated', 'deleted', 'restored', 'suite_cases_changed'],
        'checklist' => ['created', 'updated', 'deleted', 'restored', 'checklist_started', 'checklist_finished', 'exported'],
        'change_request' => ['created', 'updated', 'deleted', 'restored', 'impact_resolved'],
        'module_note' => ['created', 'updated', 'deleted', 'restored'],
        'project_document' => ['created', 'updated', 'deleted', 'restored'],
        'trash' => ['restored', 'purged', 'trash_emptied'],
        'ingest' => ['batch_applied', 'batch_pending', 'batch_approved', 'batch_rejected', 'batch_reverted'],
        'token' => ['token_created', 'token_trusted', 'token_untrusted', 'token_revoked'],
        'runner' => [
            'runner_created', 'runner_updated', 'runner_token_renewed', 'runner_revoked',
            'job_created', 'job_started', 'job_finished', 'job_cancelled',
        ],
        'ai_chat' => ['chat_connected', 'chat_settings_updated', 'chat_disconnected', 'chat_started', 'chat_message_sent', 'chat_closed', 'chat_failed', 'chat_web_sync', 'chat_web_sync_failed'],
        'backup' => ['backup_created', 'backup_downloaded', 'backup_deleted', 'backup_failed', 'backup_restored', 'backup_restore_failed', 'database_upgraded', 'database_upgrade_failed'],
        'notify' => ['notify_settings_updated', 'notify_telegram_removed', 'notify_mail_removed', 'mail_failed', 'notify_failed', 'channel_linked', 'channel_unlinked'],
        'general' => ['general_settings_updated'],
        'sso' => ['sso_settings_updated', 'sso_keys_removed', 'recaptcha_updated', 'recaptcha_removed'],
        'cleanup' => ['data_cleaned', 'cleanup_settings_updated', 'data_wiped', 'demo_removed'],
        'audit' => ['exported', 'audit_cleared'],
    ];

    /** Đối tượng có mã riêng trong project */
    public const PROJECT_ITEMS = ['requirement' => Requirement::class, 'test_case' => TestCase::class, 'work_item' => WorkItem::class, 'module_note' => ModuleNote::class, 'project_document' => ProjectDocument::class, 'test_run' => TestRun::class, 'automation_run' => AutomationRun::class, 'milestone' => Milestone::class, 'test_suite' => TestSuite::class, 'checklist' => Checklist::class, 'change_request' => ChangeRequest::class];

    /** Giá trị lọc "người làm" cho dòng không gắn tài khoản nào */
    public const SYSTEM = 'system';

    /** @return list<string> */
    public static function allEvents(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::EVENTS))));
    }

    /**
     * Nhật ký toàn hệ thống, hoặc chỉ những dòng có đối tượng thuộc một project.
     *
     * @return Builder<AuditLog>
     */
    public static function query(?Project $project): Builder
    {
        $query = AuditLog::query();

        if ($project === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($project): void {
            $q->where(fn ($w) => $w->where('subject_type', Project::class)->where('subject_id', $project->id));

            $q->orWhere(fn ($w) => $w->where('subject_type', IngestBatch::class)
                ->whereIn('subject_id', IngestBatch::query()->where('project_id', $project->id)->select('id')));

            foreach ([ApiToken::class, Runner::class, AgentJob::class, AiChat::class] as $model) {
                $q->orWhere(fn ($w) => $w->where('subject_type', $model)
                    ->whereIn('subject_id', $model::query()->where('project_id', $project->id)->select('id')));
            }

            foreach ([Module::class, ...array_values(self::PROJECT_ITEMS)] as $model) {
                $q->orWhere(fn ($w) => $w->where('subject_type', $model)
                    ->whereIn('subject_id', $model::withTrashed()->where('project_id', $project->id)->select('id')));
            }
        });
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @param  AuditFilters  $filters
     * @return Builder<AuditLog>
     */
    public static function filter(Builder $query, array $filters): Builder
    {
        // ngày người dùng chọn là ngày theo múi giờ của họ; cơ sở dữ liệu lưu UTC
        $day = fn (string $date) => CarbonImmutable::parse($date, $filters['tz'])->startOfDay();

        return $query
            ->when($filters['log'] !== '', fn ($q) => $q->where('log_name', $filters['log']))
            ->when($filters['event'] !== '', fn ($q) => $q->where('event', $filters['event']))
            ->when($filters['causer'] === self::SYSTEM, fn ($q) => $q->whereNull('causer_id'))
            ->when(ctype_digit($filters['causer']), fn ($q) => $q->where('causer_type', User::class)->where('causer_id', (int) $filters['causer']))
            ->when($filters['from'] !== '', fn ($q) => $q->where('created_at', '>=', $day($filters['from'])->utc()))
            ->when($filters['to'] !== '', fn ($q) => $q->where('created_at', '<', $day($filters['to'])->addDay()->utc()))
            ->when($filters['q'] !== '', fn ($q) => self::search($q, $filters['q']));
    }

    /**
     * Các dòng Admin xoá được: đúng bộ lọc, tạo từ ngày đã chọn trở về trước (null: mọi ngày). Dòng ghi những lần xoá trước
     * luôn được giữ, để còn biết ai đã xoá, lúc nào, bao nhiêu dòng.
     *
     * @param  AuditFilters  $filters
     * @return Builder<AuditLog>
     */
    public static function clearable(array $filters, ?string $before): Builder
    {
        return self::filter(self::query(null), $filters)
            ->where(fn ($q) => $q->whereNull('event')->orWhere('event', '!=', 'audit_cleared'))
            ->when($before !== null, fn ($q) => self::filter($q, [...array_fill_keys(['log', 'event', 'causer', 'from', 'q'], ''), 'to' => (string) $before, 'tz' => $filters['tz']]));
    }

    /**
     * Xoá hẳn nhật ký (chỉ trang Quản trị gọi, người dùng yêu cầu 28-12-2026). Xoá từng đợt để bảng lớn không bị khoá lâu;
     * dòng ghi thêm trong lúc đang xoá thì để lại.
     *
     * @param  AuditFilters  $filters
     */
    public static function clear(array $filters, ?string $before): int
    {
        $query = self::clearable($filters, $before)->where('id', '<=', (int) AuditLog::query()->max('id'));
        $deleted = 0;

        // truy vấn thẳng: model AuditLog chặn xoá từng dòng
        while (($ids = (clone $query)->orderBy('id')->limit(1000)->pluck('id')->all()) !== []) {
            $deleted += DB::table('activity_log')->whereIn('id', $ids)->delete();
        }

        return $deleted;
    }

    /**
     * Tìm theo mọi thứ đọc được trên dòng nhật ký: mã hoặc tên đối tượng (TC ID, REQ ID, CRM-12, prefix, mốc release, token…),
     * tên / email người làm, IP và nội dung kèm theo. Từ nào đã gõ cũng phải có mặt, không cần đúng thứ tự.
     *
     * @param  Builder<AuditLog>  $query
     */
    private static function search(Builder $query, string $term): void
    {
        foreach (array_unique(Search::terms($term)) as $word) {
            self::searchWord($query, $word);
        }
    }

    /** @param  Builder<AuditLog>  $query */
    private static function searchWord(Builder $query, string $word): void
    {
        $people = self::idsOf($word, User::query(), 'name', 'email');
        $subjects = [
            User::class => $people,
            Project::class => self::idsOf($word, Project::withTrashed(), 'code'),
            Module::class => self::idsOf($word, Module::withTrashed(), 'prefix'),
            Requirement::class => self::idsOf($word, Requirement::withTrashed(), 'req_id'),
            TestCase::class => self::idsOf($word, TestCase::withTrashed(), 'tc_id'),
            ModuleNote::class => self::idsOf($word, ModuleNote::withTrashed(), 'code'),
            ProjectDocument::class => self::idsOf($word, ProjectDocument::withTrashed(), 'path', 'title'),
            Milestone::class => self::idsOf($word, Milestone::withTrashed(), 'slug', 'name'),
            TestSuite::class => self::idsOf($word, TestSuite::withTrashed(), 'name'),
            Checklist::class => self::idsOf($word, Checklist::withTrashed(), 'code', 'title'),
            ChangeRequest::class => self::idsOf($word, ChangeRequest::withTrashed(), 'code', 'title'),
            IngestBatch::class => self::idsOf($word, IngestBatch::query(), 'code', 'file_name'),
            ApiToken::class => self::idsOf($word, ApiToken::query(), 'name'),
            Runner::class => self::idsOf($word, Runner::query(), 'name'),
            AiChat::class => self::idsOf($word, AiChat::query(), 'title'),
            // tên vai trò có sẵn nằm trong file ngôn ngữ, không có trong CSDL
            Role::class => Role::query()->get()->filter(fn (Role $r) => Search::matches(Search::words($word), $r->displayName()))->modelKeys(),
        ];

        // mã ghép từ mã project và số thứ tự: ticket CRM-12, lần chạy CRM-R4, automation CRM-A7, job CRM-J3
        if (preg_match('/^([A-Z][A-Z0-9]*)-([RAJ]?)(\d{1,9})$/i', $word, $m)) {
            $numbered = match (strtoupper($m[2])) {
                'R' => TestRun::withTrashed(), 'A' => AutomationRun::withTrashed(), 'J' => AgentJob::query(), default => WorkItem::withTrashed(),
            };
            $subjects[$numbered->getModel()::class] = $numbered->where('number', (int) $m[3])
                ->whereIn('project_id', Project::withTrashed()->where('code', strtoupper($m[1]))->select('id'))->select('id');
        }

        $query->where(function (Builder $q) use ($word, $people, $subjects): void {
            $q->where(fn ($w) => Search::inDatabase($w, $word, 'event', 'properties'))
                ->orWhere(fn ($w) => $w->where('causer_type', User::class)->whereIn('causer_id', $people));

            foreach ($subjects as $type => $ids) {
                $q->orWhere(fn ($w) => $w->where('subject_type', $type)->whereIn('subject_id', $ids));
            }
        });
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $items
     * @param  literal-string  ...$columns
     * @return Builder<T> id của các mục có từ này
     */
    private static function idsOf(string $word, Builder $items, string ...$columns): Builder
    {
        Search::inDatabase($items, $word, ...$columns);

        return $items->select('id');
    }

    /**
     * Nạp sẵn người làm và đối tượng (kể cả đối tượng đang trong thùng rác), tránh truy vấn từng dòng.
     *
     * @param  Builder<AuditLog>  $query
     * @return Builder<AuditLog>
     */
    public static function withRelations(Builder $query): Builder
    {
        return $query->with([
            'causer',
            'subject' => fn (MorphTo $morph) => $morph->morphWith(array_fill_keys([WorkItem::class, TestRun::class, AutomationRun::class, AgentJob::class], ['project' => fn ($q) => $q->withTrashed()])),
        ]);
    }

    /**
     * Nhật ký ticket lưu số nội bộ của người phụ trách, ticket cha, module: đổi ra tên và mã để đọc được.
     *
     * @param  iterable<AuditLog>  $logs
     * @return array<int, array<string, mixed>|null> id nhật ký => thay đổi
     */
    public static function readableChanges(iterable $logs): array
    {
        $changes = $places = [];

        foreach ($logs as $log) {
            $changes[$log->id] = $log->attribute_changes === null ? null : collect($log->attribute_changes)->all();

            foreach (in_array($log->subject_type, [WorkItem::class, AutomationRun::class, ModuleNote::class, Module::class], true) ? ['attributes', 'old'] : [] as $side) {
                foreach (['assignee_id', 'bug_assignee_id', 'parent_id', 'module_id', 'milestone_id'] as $field) {
                    if (is_int($value = $changes[$log->id][$side][$field] ?? null)) {
                        $places[$field][$value][] = [$log->id, $side];
                    }
                }
            }
        }

        foreach ($places as $field => $byId) {
            $ids = array_keys($byId);
            $names = match ($field) {
                'assignee_id', 'bug_assignee_id' => User::query()->whereKey($ids)->pluck('name', 'id')->all(),
                'module_id' => Module::withTrashed()->whereKey($ids)->pluck('prefix', 'id')->all(),
                'milestone_id' => Milestone::withTrashed()->whereKey($ids)->pluck('name', 'id')->all(),
                default => WorkItem::withTrashed()->with(['project' => fn ($q) => $q->withTrashed()])->whereKey($ids)->get()
                    ->mapWithKeys(fn (WorkItem $w) => [$w->id => $w->key()])->all(),
            };

            foreach ($byId as $id => $where) {
                foreach ($where as [$logId, $side]) {
                    $changes[$logId][$side][$field] = $names[$id] ?? "#{$id}";
                }
            }
        }

        return $changes;
    }

    /**
     * Lịch sử ticket cho người không xem được test case: bỏ TC ID và mã lần chạy, như trang ticket (docs/BUGS.md, L-34).
     *
     * @param  array<string, mixed>|null  $changes
     * @return array<string, mixed>|null
     */
    public static function withoutCases(?array $changes): ?array
    {
        $hidden = ['test_case' => 1, 'test_run' => 1, 'tc_id' => 1];
        $changes = array_filter(array_map(fn ($side) => array_diff_key((array) $side, $hidden), $changes ?? []));

        return $changes === [] ? null : $changes;
    }

    /** Loại đối tượng: khoá dịch audit.type.* */
    public static function subjectType(AuditLog $log): ?string
    {
        return match ($log->subject_type) {
            User::class => 'user',
            Project::class => 'project',
            Module::class => 'module',
            Role::class => 'role',
            Requirement::class => 'requirement',
            TestCase::class => 'test_case',
            WorkItem::class => 'work_item',
            ModuleNote::class => 'module_note',
            ProjectDocument::class => 'project_document',
            TestRun::class => 'test_run',
            AutomationRun::class => 'automation_run',
            Milestone::class => 'milestone',
            TestSuite::class => 'test_suite',
            Checklist::class => 'checklist',
            ChangeRequest::class => 'change_request',
            IngestBatch::class => 'ingest',
            ApiToken::class => 'token',
            Runner::class => 'runner',
            AgentJob::class => 'agent_job',
            AiChat::class => 'ai_chat',
            default => null,
        };
    }

    /**
     * Trang của mục nói tới trong một dòng nhật ký; null khi mục đã xoá, ở thùng rác, hoặc không có trang riêng.
     *
     * @param  array<int, string>  $codes  id dự án => mã
     */
    public static function subjectUrl(AuditLog $log, array $codes): ?string
    {
        /** @var Model|null $subject */
        $subject = $log->subject;

        if ($subject === null || $subject->getAttribute('deleted_at') !== null) {
            return null;
        }

        $code = $codes[(int) ($subject instanceof Project ? $subject->id : $subject->getAttribute('project_id'))] ?? null;
        $open = fn (string $page, string $key): string => "{$page}?open=".rawurlencode($key);
        $page = match (true) {
            $subject instanceof Project => '',
            $subject instanceof Module => 'test-cases?module='.rawurlencode($subject->prefix),
            $subject instanceof Requirement => $open('requirements', $subject->req_id),
            $subject instanceof TestCase => $open('test-cases', $subject->tc_id),
            $subject instanceof ModuleNote => $open('requirements/'.($subject->kind === 'risk' ? 'risks' : 'ambiguities'), $subject->code),
            $subject instanceof ProjectDocument => $open('requirements/documents', $subject->path),
            $subject instanceof WorkItem => 'ticket/'.$subject->key(),
            $subject instanceof TestRun => 'run/'.$subject->key(),
            $subject instanceof AutomationRun => 'automation/'.$subject->key(),
            $subject instanceof AgentJob => 'job/'.$subject->key(),
            $subject instanceof Milestone => 'plans/'.$subject->slug,
            $subject instanceof TestSuite => "test-cases?suite={$subject->id}",
            $subject instanceof Checklist => "plans/checklists/{$subject->id}",
            $subject instanceof ChangeRequest => "requirements/change-requests/{$subject->id}",
            $subject instanceof IngestBatch => 'imports/'.$subject->code,
            default => null,
        };

        return $code === null || $page === null ? null : rtrim("/projects/{$code}/{$page}", '/');
    }

    /** Mã người đọc nhận ra được: TC ID, REQ ID, CRM-12, prefix, mã project, tên người */
    public static function subjectLabel(AuditLog $log): ?string
    {
        if ($log->subject_id === null) {
            return null;
        }

        /** @var Model|null $subject */
        $subject = $log->subject;

        return match (true) {
            $subject instanceof User => $subject->name,
            $subject instanceof Project => $subject->code,
            $subject instanceof Module => $subject->prefix,
            $subject instanceof Role => $subject->displayName(),
            $subject instanceof Requirement => $subject->req_id,
            $subject instanceof TestCase => $subject->tc_id,
            $subject instanceof WorkItem => $subject->key(),
            $subject instanceof TestRun, $subject instanceof AutomationRun, $subject instanceof Milestone, $subject instanceof TestSuite, $subject instanceof Checklist, $subject instanceof ChangeRequest => $subject->key(),
            $subject instanceof ModuleNote => $subject->code,
            $subject instanceof ProjectDocument => $subject->path,
            // lô gọi qua API không có tên file: dùng mã lô
            $subject instanceof IngestBatch => $subject->file_name !== null ? basename($subject->file_name) : $subject->code,
            $subject instanceof ApiToken, $subject instanceof Runner => $subject->name,
            $subject instanceof AgentJob => $subject->key(),
            $subject instanceof AiChat => '#'.$subject->issue_number.' '.$subject->title,
            // vai trò đã xoá: lấy tên đã ghi trong nhật ký; tài khoản đã xoá hẳn: chỉ còn số
            default => (string) ($log->properties->get('name') ?? $log->properties->get('role') ?? '#'.$log->subject_id),
        };
    }
}
