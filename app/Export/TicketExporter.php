<?php

namespace App\Export;

use App\Models\BugRetest;
use App\Models\Label;
use App\Models\Project;
use App\Models\WorkItem;
use App\Support\Csv;
use App\WorkItems\TicketTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Xuất ticket theo bộ lọc đang xem (người dùng yêu cầu 22-12-2026: "export ngược lại đầy đủ").
 * - xlsx, csv: mọi loại ticket, để xem, báo cáo, đưa sang công cụ khác. Ticket làm trên web nên không nhập lại.
 * - md: riêng Bug, mỗi bug một file BUG_*.md kèm danh mục, đúng cây docs/bugs/ của repo skills; nhập lại được.
 */
final class TicketExporter
{
    public const FORMATS = ['xlsx', 'csv', 'md'];

    public const COLUMNS = [
        'Mã', 'Loại', 'Tiêu đề', 'Trạng thái', 'Priority', 'Severity', 'Người phụ trách', 'Người báo', 'Epic / ticket cha', 'Module',
        'Nhãn', 'Hạn', 'Mốc release', 'Test case', 'Mã bug', 'Tạo lúc', 'Cập nhật lúc', 'Xong lúc', 'Mô tả',
    ];

    /** Quan hệ cần nạp để dựng một dòng hoặc một BUG_*.md */
    public const WITH = ['project', 'parent', 'module', 'milestone', 'assignee', 'reporter', 'labels', 'bug.testCase.module', 'bug.testResult.run', 'retests.testResult.run'];

    /** @param  bool  $cases  người xuất xem được test case; không thì bỏ TC ID, kịch bản khỏi file */
    public function __construct(private readonly Project $project, private readonly bool $cases = true) {}

    /**
     * @param  Builder<WorkItem>  $query  đã lọc theo quyền xem và bộ lọc
     * @param  array<string, string>  $filters
     */
    public function download(Builder $query, string $format, array $filters): Response
    {
        $code = strtolower($this->project->code);
        $with = self::WITH;

        if ($format === 'md') {
            $bugs = self::visible($this->cases, (clone $query)->where('type', 'bug')->with($with)->orderBy('number')->get());
            $this->log('md', $bugs->count(), $filters);
            $files = [MarkdownExport::branch($this->project, 'bugs').'README.md' => BugMarkdown::index($bugs)];

            foreach ($bugs as $bug) {
                $files[BugMarkdown::path($this->project, $bug)] = BugMarkdown::render($this->project, $bug);
            }

            return $this->zip($files, "bugs_{$code}");
        }

        $items = self::visible($this->cases, $query->with($with)->orderBy('number')->get());
        $this->log($format, $items->count(), $filters);
        $rows = $items->map(fn (WorkItem $w) => self::row($w));

        return $format === 'csv'
            ? Csv::download("tickets_{$code}.csv", self::COLUMNS, $rows->map(fn (array $r) => ExcelFile::lines($r)))
            : response()->streamDownload(fn () => print (ExcelFile::content('Tickets', self::COLUMNS, $rows)), "tickets_{$code}.xlsx", ['Content-Type' => ExcelFile::MIME, 'Cache-Control' => 'no-store']);
    }

    /**
     * Người xuất không xem được test case: bỏ TC ID và mã lần chạy, kể cả ở lịch sử retest. Dùng chung với ProjectExporter.
     *
     * @param  Collection<int, WorkItem>  $items
     * @return Collection<int, WorkItem>
     */
    public static function visible(bool $cases, Collection $items): Collection
    {
        return $cases ? $items : $items->each(function (WorkItem $w): void {
            $w->bug?->setRelation('testCase', null)->setRelation('testResult', null);
            $w->retests->each(fn (BugRetest $r) => $r->setRelation('testResult', null));
        });
    }

    /** @return list<string> */
    public static function row(WorkItem $w): array
    {
        $date = fn ($d) => $d?->format('d-m-Y') ?? '';
        $time = fn ($d) => $d?->copy()->setTimezone((string) config('app.local_timezone'))->format('d-m-Y H:i') ?? '';

        return [
            $w->key(), TicketTypes::for($w->project)->label($w->typeKey(), 'vi'), (string) $w->title,
            (string) $w->statuses()->get($w->status)?->label(), (string) $w->priority?->value, (string) $w->bug?->severity?->value,
            (string) $w->assignee?->name, (string) $w->reporter?->name, $w->parent ? $w->parent->key().' · '.$w->parent->title : '',
            (string) $w->module?->name, $w->labels->map(fn (Label $l) => $l->name)->implode(', '), $date($w->due_date), (string) $w->milestone?->name,
            (string) $w->bug?->testCase?->tc_id, $w->type->value === 'bug' ? BugMarkdown::code($w) : '',
            $time($w->created_at), $time($w->updated_at), $time($w->resolved_at), (string) $w->description,
        ];
    }

    /** @param  array<string, string>  $filters */
    private function log(string $format, int $rows, array $filters): void
    {
        activity('work_item')->performedOn($this->project)->event('exported')
            ->withProperties(['format' => $format, 'rows' => $rows, 'filters' => array_filter($filters, fn ($v) => $v !== '')])->log('exported');
    }

    /** @param  array<string, string>  $files */
    private function zip(array $files, string $name): Response
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được file zip.');
        }

        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }

        $zip->close();

        return (new BinaryFileResponse($path, 200, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']))
            ->setContentDisposition('attachment', "{$name}.zip")->deleteFileAfterSend();
    }
}
