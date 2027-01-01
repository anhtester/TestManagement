<?php

namespace App\Export;

use App\Models\Checklist;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Xuất cả dự án thành một file zip (đợt 2): đúng cây thư mục docs/ của repo skills để chép thẳng vào repo hoặc nhập lại.
 * requirement (kèm Story, AMB, RISK, nhật ký thay đổi) và test case dạng Markdown, BUG_*.md, execution_report.md của từng
 * lần chạy, checklist_*.md, tài liệu trong kho, và danh sách ticket dạng Excel. Phần nào người xuất không có quyền xem thì không có trong gói.
 */
class ProjectExporter
{
    public function __construct(private readonly Project $project) {}

    public function zip(User $user): BinaryFileResponse
    {
        $project = $this->project;
        $code = strtolower($project->code);
        $files = [];
        $counts = [];
        $markdown = new MarkdownExport($project);

        if ($user->can('viewRequirements', $project)) {
            $requirements = Requirement::query()->where('project_id', $project->id)->with(['module', 'story'])->orderByRaw('length(req_id)')->orderBy('req_id')->get();
            $files += $markdown->requirements($requirements, true);
            $counts['requirements'] = $requirements->count();
            $documents = ProjectDocument::query()->where('project_id', $project->id)->orderBy('path')->get(['path', 'content']);
            $files += $documents->pluck('content', 'path')->map(strval(...))->all();
            $counts['documents'] = $documents->count();
        }

        if ($user->can('viewTestCases', $project)) {
            $cases = TestCase::query()->where('project_id', $project->id)->with('module')->orderByRaw('length(tc_id)')->orderBy('tc_id')->get();
            $files += $markdown->testCases($cases);
            $counts['test_cases'] = $cases->count();
        }

        if ($user->can('viewRuns', $project)) {
            $runs = TestRun::query()->where('project_id', $project->id)->with(['module', 'results.testCase'])->orderBy('number')->get();

            foreach ($runs as $run) {
                $files[RunMarkdown::path($project, $run)] = RunMarkdown::render($project, $run->setRelation('project', $project));
            }

            $checklists = Checklist::query()->where('project_id', $project->id)->with(['items', 'module'])->orderBy('id')->get();

            foreach ($checklists as $checklist) {
                $files[ChecklistMarkdown::path($project, $checklist)] = ChecklistMarkdown::render($checklist);
            }

            $counts += ['runs' => $runs->count(), 'checklists' => $checklists->count()];
        }

        $sees = $user->can('viewTestCases', $project);
        $tickets = WorkItem::query()->where('project_id', $project->id)->orderBy('number');
        $bugs = TicketExporter::visible($sees, (clone $tickets)->where('type', 'bug')->with(TicketExporter::WITH)->get());
        $files[MarkdownExport::branch($project, 'bugs').'README.md'] = BugMarkdown::index($bugs);

        foreach ($bugs as $bug) {
            $files[BugMarkdown::path($project, $bug)] = BugMarkdown::render($project, $bug);
        }

        $all = TicketExporter::visible($sees, $tickets->with(TicketExporter::WITH)->get());
        $files["tickets/tickets_{$code}.xlsx"] = ExcelFile::content('Tickets', TicketExporter::COLUMNS, $all->map(fn (WorkItem $w) => TicketExporter::row($w)));
        $counts += ['bugs' => $bugs->count(), 'tickets' => $all->count()];
        $files = ['README.md' => $this->readme($counts)] + $files;

        activity('project')->causedBy($user)->performedOn($project)->event('exported')->withProperties(['format' => 'zip', ...$counts])->log('exported');

        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được file zip.');
        }

        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }

        $zip->close();

        return response()->download($path, "{$code}_".now()->setTimezone((string) config('app.local_timezone'))->format('Ymd_Hi').'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])->deleteFileAfterSend();
    }

    /** @param  array<string, int>  $counts */
    private function readme(array $counts): string
    {
        $lines = [
            '# '.$this->project->code.' · '.$this->project->name, '',
            __('export.project_readme', ['date' => now()->setTimezone((string) config('app.local_timezone'))->format('d-m-Y H:i')]), '',
        ];

        foreach ($counts as $key => $count) {
            $lines[] = '- '.__("export.project_count.{$key}", ['count' => $count]);
        }

        return implode("\n", [...$lines, '', __('export.project_import'), '', __('export.project_missing'), '']);
    }
}
