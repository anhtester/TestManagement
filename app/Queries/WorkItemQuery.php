<?php

namespace App\Queries;

use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\RetestResult;
use App\Enums\Severity;
use App\Enums\WorkItemType;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use App\Reports\DefectTrends;
use App\Reports\ReleaseReport;
use App\Support\Search;
use App\Support\Sort;
use App\WorkItems\Statuses;
use App\WorkItems\TicketTypes;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Lọc ticket cho Kanban, backlog, danh sách, REST API và MCP. */
class WorkItemQuery
{
    /** Giá trị lọc "không có" của người phụ trách, Epic */
    public const NONE = 'none';

    /** Giá trị lọc "của tôi" */
    public const ME = 'me';

    /** @return array<string, list<mixed>> */
    public static function rules(Project $project): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            // khoá hoặc tên loại, kể cả loại dự án tự thêm
            'type' => ['nullable', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) use ($project): void {
                if (TicketTypes::for($project)->resolve((string) $value) === null) {
                    $fail(__('tickets.error.type'));
                }
            }],
            'status' => ['nullable', 'string', 'max:20'],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'assignee' => ['nullable', 'string', 'regex:/^(none|me|\d{1,18})$/'],
            'epic' => ['nullable', 'string', 'regex:/^(none|\d{1,9})$/'],   // số của Epic: 12 trong CRM-12
            'label' => ['nullable', 'integer', 'min:1'],
            'module' => ['nullable', 'string', 'max:30'],
            'severity' => ['nullable', Rule::in([self::NONE, ...array_column(Severity::cases(), 'value')])],
            'platform' => ['nullable', Rule::enum(Platform::class)],  // của bug; bug không ghi nền tảng thì tính cho mọi nền tảng
            'milestone' => ['nullable', 'string', 'max:120'],        // slug, hoặc none
            'release' => ['nullable', 'string', 'max:120'],          // slug của mốc: bug đang mở trong phạm vi mốc đó
            'state' => ['nullable', Rule::in(['open', 'closed'])],
            'due' => ['nullable', Rule::in(['overdue'])],            // chưa xong mà đã qua hạn
            'tc_id' => ['nullable', 'string', 'max:60'],             // bug của test case này
            'confirm' => ['nullable', Rule::in(['waiting'])],         // bug do AI mở, chưa ai xác nhận
            'req_id' => ['nullable', 'string', 'max:60'],            // bug của test case gắn requirement này
            'defect' => ['nullable', Rule::in(['real', 'old', 'not_fixed'])],
            'found' => ['nullable', 'date_format:Y-m'],              // tháng phát hiện
            'resolved' => ['nullable', 'date_format:Y-m'],           // tháng đóng
        ];
    }

    /** @return array<string, string|Closure> cột cho sắp trên bảng ticket ở web */
    public static function sortColumns(Project $project): array
    {
        return [
            'ticket' => 'number',
            // theo thứ tự cột trạng thái của dự án, không theo chữ cái
            'status' => Sort::rank('work_items.status', Statuses::for($project)->keys()),
            'assignee' => Sort::blankLast('work_items.assignee_id', User::query()->select('name')->whereColumn('users.id', 'work_items.assignee_id')),
            'priority' => Sort::rank('work_items.priority', ['low', 'medium', 'high', 'critical']),
            'due' => Sort::blankLast('work_items.due_date'),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<WorkItem>
     */
    public static function filtered(Project $project, User $user, array $filters): Builder
    {
        $f = fn (string $key) => $filters[$key] ?? '';
        $query = WorkItem::query()->where('work_items.project_id', $project->id)
            ->when($f('type') !== '', fn ($q) => TicketTypes::for($project)->filter($q, $f('type')))
            ->when($f('status') !== '', fn ($q) => $q->where('status', Statuses::for($project)->resolve($f('status')) ?? $f('status')))
            ->when($f('priority') !== '', fn ($q) => $q->where('priority', $f('priority')))
            ->when($f('assignee') === self::NONE, fn ($q) => $q->whereNull('assignee_id'))
            ->when($f('assignee') === self::ME, fn ($q) => $q->where('assignee_id', $user->id))
            ->when(ctype_digit($f('assignee')), fn ($q) => $q->where('assignee_id', (int) $f('assignee')))
            ->when($f('label') !== '', fn ($q) => $q->whereHas('labels', fn ($l) => $l->whereKey((int) $f('label'))))
            ->when($f('severity') === self::NONE, fn ($q) => $q->where('type', WorkItemType::Bug)->whereDoesntHave('bug', fn ($b) => $b->whereNotNull('severity')))
            ->when(! in_array($f('severity'), ['', self::NONE], true), fn ($q) => $q->whereHas('bug', fn ($b) => $b->where('severity', $f('severity'))))
            ->when($f('platform') !== '', fn ($q) => $q->whereHas('bug', fn ($b) => $b->where(fn ($w) => $w->whereNull('platform')->orWhere('platform', $f('platform')))))
            ->when($f('confirm') !== '', fn ($q) => $q->where('type', WorkItemType::Bug)->where('source', 'ai')->whereHas('bug', fn ($b) => $b->whereNull('confirmed_at')->whereNull('resolution'))->open())
            ->when($f('milestone') === self::NONE, fn ($q) => $q->whereDoesntHave('milestone')) // mốc ở thùng rác: trang ticket cũng hiện là không có mốc
            ->when(! in_array($f('milestone'), ['', self::NONE], true), fn ($q) => $q->whereIn('milestone_id', Milestone::query()->where('project_id', $project->id)->where('slug', $f('milestone'))->select('id')))
            ->when($f('state') !== '', fn ($q) => $f('state') === 'open' ? $q->open() : $q->closed())
            // "hôm nay" theo giờ của đội, như nhãn Quá hạn trên màn hình
            ->when($f('due') !== '', fn ($q) => $q->open()->where('due_date', '<', now((string) config('app.local_timezone'))->format('Y-m-d')))
            ->when($f('tc_id') === self::NONE, fn ($q) => $q->where('type', WorkItemType::Bug)->whereDoesntHave('bug.testCase'))
            ->when(! in_array($f('tc_id'), ['', self::NONE], true), fn ($q) => $q->whereHas('bug', fn ($b) => $b->whereIn('test_case_id', TestCase::query()->where('project_id', $project->id)->where('tc_id', $f('tc_id'))->select('id'))))
            ->when($f('req_id') === self::NONE, fn ($q) => $q->where('type', WorkItemType::Bug)->whereDoesntHave('bug.testCase.requirements'))
            ->when(! in_array($f('req_id'), ['', self::NONE], true), fn ($q) => $q->whereHas('bug.testCase.requirements', fn ($r) => $r->where('req_id', $f('req_id'))));

        // bug không ghi module thì thuộc module của test case tìm ra nó, như mọi báo cáo
        if ($f('module') === self::NONE) {
            $query->whereNull('work_items.module_id')->whereDoesntHave('bug.testCase');
        } elseif ($f('module') !== '') {
            $module = $project->modules()->reorder()->where('prefix', $f('module'))->select('id');
            $query->where(fn ($q) => $q->whereIn('work_items.module_id', $module)
                ->orWhere(fn ($w) => $w->whereNull('work_items.module_id')->whereHas('bug.testCase', fn ($c) => $c->whereIn('module_id', $module))));
        }

        if ($f('release') !== '') {
            $milestone = Milestone::query()->where('project_id', $project->id)->where('slug', $f('release'))->first();
            $query->whereIn('work_items.id', $milestone === null ? [] : ReleaseReport::openBugIds($project, $milestone));
        }

        if ($f('defect').$f('found').$f('resolved') !== '') {
            self::defects($query, $f('defect'), $f('found'), $f('resolved'));
        }

        if ($f('epic') !== '') {
            $epics = WorkItem::query()->where('project_id', $project->id)->where('type', WorkItemType::Epic)
                ->when($f('epic') !== self::NONE, fn ($q) => $q->where('number', (int) $f('epic')))->select('id');
            // Subtask thuộc Epic của ticket cha
            $inEpic = fn ($q) => $q->whereIn('parent_id', $epics)
                ->orWhereIn('parent_id', WorkItem::query()->where('project_id', $project->id)->whereIn('parent_id', $epics)->select('id'));
            $f('epic') === self::NONE
                ? $query->where('type', '!=', WorkItemType::Epic)->where(fn ($q) => $q->whereNull('parent_id')->orWhereNot($inEpic))
                : $query->where($inEpic);
        }

        return $f('q') === '' ? $query : $query->whereIn('work_items.id', self::search($project, $f('q')));
    }

    /**
     * Bộ lọc của trang Xu hướng lỗi: chỉ lỗi thật (bỏ trùng, không tái hiện, không phải lỗi); lỗi mở lâu; lỗi từng sửa chưa hết;
     * tháng phát hiện, tháng đóng.
     *
     * @param  Builder<WorkItem>  $query
     */
    private static function defects(Builder $query, string $kind, string $found, string $resolved): void
    {
        $query->where('type', WorkItemType::Bug)
            ->whereDoesntHave('bug', fn ($b) => $b->whereIn('resolution', array_column(DefectTrends::NOT_DEFECTS, 'value')));
        $tz = (string) config('app.local_timezone');
        // ngày phát hiện là ngày theo giờ của đội; không ghi thì lấy lúc tạo, lưu giờ UTC (DefectTrends::foundOn)
        $foundIn = fn (CarbonImmutable $from, CarbonImmutable $to) => $query->whereHas('bug', fn ($b) => $b->where(fn ($w) => $w
            ->where(fn ($d) => $d->whereNotNull('found_on')->where('found_on', '>=', $from->toDateString())->where('found_on', '<', $to->toDateString()))
            ->orWhere(fn ($d) => $d->whereNull('found_on')->where('work_items.created_at', '>=', $from->utc())->where('work_items.created_at', '<', $to->utc()))));

        if ($kind === 'old') {
            $since = CarbonImmutable::now($tz)->subDays(DefectTrends::OLD_DAYS);
            $query->open()->whereHas('bug', fn ($b) => $b->where(fn ($w) => $w->where('found_on', '<', $since->addDay()->toDateString())
                ->orWhere(fn ($d) => $d->whereNull('found_on')->where('work_items.created_at', '<=', $since->utc()))));
        } elseif ($kind === 'not_fixed') {
            $query->whereHas('retests', fn ($r) => $r->where('result', RetestResult::NotFixed));
        }

        if ($found !== '') {
            $month = CarbonImmutable::createFromFormat('!Y-m', $found, $tz);
            $foundIn($month, $month->addMonth());
        }

        if ($resolved !== '') {
            $month = CarbonImmutable::createFromFormat('!Y-m', $resolved, $tz);
            $query->closed()->where('work_items.resolved_at', '>=', $month->utc())->where('work_items.resolved_at', '<', $month->addMonth()->utc());
        }
    }

    /**
     * Tìm theo mã, tiêu đề, mô tả; không phân biệt dấu (Search).
     *
     * @return list<int>
     */
    private static function search(Project $project, string $q): array
    {
        $words = Search::words($q);
        $found = [];

        foreach (WorkItem::query()->where('project_id', $project->id)->toBase()->select(['id', 'number', 'external_code', 'title', 'description'])->cursor() as $row) {
            if (Search::matches($words, "{$project->code}-{$row->number}", $row->external_code, $row->title, $row->description)) {
                $found[] = (int) $row->id;
            }
        }

        return $found;
    }
}
