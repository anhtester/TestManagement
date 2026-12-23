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
        'project' => ['created', 'updated', 'deleted', 'restored', 'demo_created', 'label_created', 'label_updated', 'label_deleted', 'status_created', 'status_updated', 'status_deleted', 'environment_added', 'environment_removed'],
        'module' => ['created', 'updated', 'deleted', 'restored'],
        'member' => ['member_added', 'member_removed', 'member_roles_changed', 'permission_changed', 'permissions_reset'],
        'role' => ['role_created', 'role_updated', 'role_permissions_changed', 'role_deleted'],
        'requirement' => ['created', 'updated', 'deleted', 'restored', 'exported'],
        'test_case' => ['created', 'updated', 'deleted', 'restored', 'exported'],
        'work_item' => [
            'created', 'updated', 'deleted', 'restored', 'comment_added', 'comment_updated', 'comment_deleted',
            'attachment_added', 'attachment_removed', 'link_added', 'link_removed', 'test_case_attached', 'test_case_detached',
            'bug_confirmed', 'bug_retested', 'exported',
        ],
        'test_run' => [
            'created', 'updated', 'deleted', 'restored', 'result_recorded', 'evidence_added', 'evidence_removed',
            'run_assigned', 'run_cases_added', 'run_case_removed', 'exported',
        ],
        'automation_run' => ['created', 'updated', 'deleted', 'restored', 'report_added', 'report_removed'],
        'automation' => ['github_connected', 'github_updated', 'github_paused', 'github_resumed', 'github_disconnected', 'github_fetch_failed'],
        'milestone' => ['created', 'updated', 'deleted', 'restored', 'criterion_waive', 'criterion_unwaive', 'criterion_met', 'criterion_not_met', 'criterion_pending', 'exported'],
        'test_suite' => ['created', 'updated', 'deleted', 'restored', 'suite_cases_changed'],
        'checklist' => ['created', 'updated', 'deleted', 'restored', 'checklist_started', 'checklist_finished', 'exported'],
        'change_request' => ['created', 'updated', 'deleted', 'restored', 'impact_resolved'],
        'module_note' => ['created', 'updated', 'deleted', 'restored'],
        'project_document' => ['created', 'updated', 'deleted', 'restored'],
        'trash' => ['restored', 'purged'],
        'ingest' => ['batch_applied', 'batch_pending', 'batch_approved', 'batch_rejected', 'batch_reverted'],
        'token' => ['token_created', 'token_trusted', 'token_untrusted', 'token_revoked'],
        'runner' => [
            'runner_created', 'runner_updated', 'runner_token_renewed', 'runner_revoked',
            'job_created', 'job_started', 'job_finished', 'job_cancelled',
        ],
        'ai_chat' => ['chat_connected', 'chat_settings_updated', 'chat_disconnected', 'chat_started', 'chat_message_sent', 'chat_closed', 'chat_failed', 'chat_web_sync', 'chat_web_sync_failed'],
        'backup' => ['backup_created', 'backup_downloaded', 'backup_deleted', 'backup_failed'],
        'notify' => ['notify_settings_updated', 'notify_telegram_removed', 'notify_mail_removed', 'mail_failed', 'notify_failed', 'channel_linked', 'channel_unlinked'],
        'sso' => ['sso_settings_updated', 'sso_keys_removed'],
        'cleanup' => ['data_cleaned', 'cleanup_settings_updated', 'data_wiped', 'demo_removed'],
        'audit' => ['exported'],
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
     * Tìm theo mã đối tượng (TC ID, REQ ID, CRM-12, prefix, mã project), tên / email người làm, IP và nội dung kèm theo.
     *
     * @param  Builder<AuditLog>  $query
     */
    private static function search(Builder $query, string $term): void
    {
        // "%" và "_" là chữ thường; cột JSON được CSDL so theo từng byte nên phải lower() cả hai phía
        $like = Search::like($term);
        $json = Search::like(mb_strtolower($term));
        $has = fn (string ...$columns) => fn ($q) => $q->where(function ($w) use ($columns, $like): void {
            foreach ($columns as $column) {
                $w->orWhereRaw("{$column} like ? escape '!'", [$like]);
            }
        });
        $people = User::query()->where($has('name', 'email'))->select('id');

        $subjects = [
            User::class => $people,
            Project::class => Project::withTrashed()->where($has('code'))->select('id'),
            Module::class => Module::withTrashed()->where($has('prefix'))->select('id'),
            Requirement::class => Requirement::withTrashed()->where($has('req_id'))->select('id'),
            TestCase::class => TestCase::withTrashed()->where($has('tc_id'))->select('id'),
            ModuleNote::class => ModuleNote::withTrashed()->where($has('code'))->select('id'),
            ProjectDocument::class => ProjectDocument::withTrashed()->where($has('path', 'title'))->select('id'),
        ];

        // mã ticket ghép từ mã project và số thứ tự
        if (preg_match('/^([A-Z][A-Z0-9]*)-(\d{1,9})$/i', $term, $m)) {
            $subjects[WorkItem::class] = WorkItem::withTrashed()->where('number', (int) $m[2])
                ->whereIn('project_id', Project::withTrashed()->where('code', strtoupper($m[1]))->select('id'))->select('id');
        }

        if (preg_match('/^([A-Z][A-Z0-9]*)-R(\d{1,9})$/i', $term, $m)) {
            $subjects[TestRun::class] = TestRun::withTrashed()->where('number', (int) $m[2])
                ->whereIn('project_id', Project::withTrashed()->where('code', strtoupper($m[1]))->select('id'))->select('id');
        }

        if (preg_match('/^([A-Z][A-Z0-9]*)-A(\d{1,9})$/i', $term, $m)) {
            $subjects[AutomationRun::class] = AutomationRun::withTrashed()->where('number', (int) $m[2])
                ->whereIn('project_id', Project::withTrashed()->where('code', strtoupper($m[1]))->select('id'))->select('id');
        }

        if (preg_match('/^([A-Z][A-Z0-9]*)-J(\d{1,9})$/i', $term, $m)) {
            $subjects[AgentJob::class] = AgentJob::query()->where('number', (int) $m[2])
                ->whereIn('project_id', Project::withTrashed()->where('code', strtoupper($m[1]))->select('id'))->select('id');
        }

        $query->where(function (Builder $q) use ($like, $json, $people, $subjects): void {
            $q->whereRaw("event like ? escape '!'", [$like])
                ->orWhereRaw("lower(properties) like ? escape '!'", [$json])
                ->orWhere(fn ($w) => $w->where('causer_type', User::class)->whereIn('causer_id', $people));

            foreach ($subjects as $type => $ids) {
                $q->orWhere(fn ($w) => $w->where('subject_type', $type)->whereIn('subject_id', $ids));
            }
        });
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

            foreach (in_array($log->subject_type, [WorkItem::class, AutomationRun::class, ModuleNote::class], true) ? ['attributes', 'old'] : [] as $side) {
                foreach (['assignee_id', 'parent_id', 'module_id', 'milestone_id'] as $field) {
                    if (is_int($value = $changes[$log->id][$side][$field] ?? null)) {
                        $places[$field][$value][] = [$log->id, $side];
                    }
                }
            }
        }

        foreach ($places as $field => $byId) {
            $ids = array_keys($byId);
            $names = match ($field) {
                'assignee_id' => User::query()->whereKey($ids)->pluck('name', 'id')->all(),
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
