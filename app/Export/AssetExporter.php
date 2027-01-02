<?php

namespace App\Export;

use App\Enums\Platform;
use App\Ingest\TableDocument;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Queries\NoteQuery;
use App\Queries\RequirementQuery;
use App\Queries\TestCaseQuery;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Xuất requirement, test case đang hiện trên màn danh sách (theo bộ lọc) ra Markdown, Excel hoặc CSV.
 * Markdown và Excel nhập lại được. Có từ hai file trở lên thì gói vào một file .zip.
 */
class AssetExporter
{
    public const FORMATS = ['md', 'xlsx', 'csv'];

    public function __construct(private readonly Project $project) {}

    /** Mã dự án trong tên file. Dự án tên WEB, MOBILE, API: thêm chữ để lúc nhập lại không bị hiểu là nền tảng */
    private function code(): string
    {
        $code = strtolower($this->project->code);

        return Platform::tryFrom($code) === null ? $code : "project-{$code}";
    }

    /** @param  array<string, string>  $filters */
    public function testCases(array $filters, string $format): Response
    {
        $ids = TestCaseQuery::page(new Request, $this->project, $filters, PHP_INT_MAX)->items();
        $cases = $this->load($ids, fn (array $chunk) => TestCase::query()->whereIn('id', $chunk)->with('module')->get());
        $code = $this->code();
        $this->log('test_case', $format, $cases->count(), $filters);

        if ($format === 'csv') {
            $extra = Cells::extraColumns($cases);

            return Csv::download("test_cases_{$code}.csv", [...TableDocument::TEST_CASE_COLUMNS, ...$extra], $cases->map(fn (TestCase $t) => ExcelFile::lines([...Cells::testCase($t), ...Cells::extra($t, $extra)])));
        }

        if ($format === 'md') {
            return $this->download((new MarkdownExport($this->project))->testCases($cases), "test_cases_{$code}");
        }

        // Excel không có cột nền tảng: mỗi nền tảng một file, tên file nói nền tảng để nhập lại không phải chọn
        $files = [];

        foreach ($cases->groupBy(fn (TestCase $t) => $t->platform->value) as $platform => $rows) {
            $extra = Cells::extraColumns($rows);
            $files["test_cases_{$code}_{$platform}.xlsx"] = ExcelFile::content('TestCases', [...TableDocument::TEST_CASE_COLUMNS, ...$extra], $rows->map(fn (TestCase $t) => [...Cells::testCase($t), ...Cells::extra($t, $extra)]));
        }

        return $this->download($files ?: ["test_cases_{$code}.xlsx" => ExcelFile::content('TestCases', TableDocument::TEST_CASE_COLUMNS, [])], "test_cases_{$code}");
    }

    /** @param  array<string, string>  $filters */
    public function requirements(array $filters, string $format): Response
    {
        $ids = RequirementQuery::page(new Request, $this->project, $filters, PHP_INT_MAX)->items();
        $requirements = $this->load($ids, fn (array $chunk) => Requirement::query()->whereIn('id', $chunk)->with(['module', 'story'])->get());
        $code = $this->code();
        $this->log('requirement', $format, $requirements->count(), $filters);

        $extra = Cells::extraColumns($requirements);
        $columns = [...TableDocument::REQUIREMENT_COLUMNS, ...$extra];
        $cells = fn (Requirement $r) => [...Cells::requirement($r, text: true), ...Cells::extra($r, $extra)];

        if ($format === 'csv') {
            return Csv::download("requirements_{$code}.csv", $columns, $requirements->map(fn (Requirement $r) => ExcelFile::lines($cells($r))));
        }

        if ($format === 'xlsx') {
            return $this->download(["requirements_{$code}.xlsx" => ExcelFile::content('Requirements', $columns, $requirements->map($cells))], '');
        }

        // không lọc gì ngoài module: xuất trọn tài liệu của module, kèm Story, AMB, RISK, nhật ký thay đổi
        $module = $filters['module'] ?? '';
        $whole = array_filter($filters, fn ($value, $key) => $value !== '' && $key !== 'module', ARRAY_FILTER_USE_BOTH) === [];

        return $this->download((new MarkdownExport($this->project))->requirements($requirements, $whole, $module === '' ? null : $module), "requirements_{$code}");
    }

    /**
     * AMB, RISK đang lọc ra Excel hoặc CSV (đợt 2). Mức độ, trạng thái ghi bằng chữ; nhập lại hiểu cả chữ lẫn ký hiệu.
     * Markdown của AMB, RISK đi cùng file requirement của module (nút Xuất ở trang Requirement).
     *
     * @param  array<string, string>  $filters
     */
    public function notes(string $kind, array $filters, string $format): Response
    {
        $ids = NoteQuery::page(new Request, $this->project, $kind, $filters, PHP_INT_MAX)->items();
        $notes = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (ModuleNote::query()->whereIn('id', $chunk)->get() as $note) {
                $notes[$note->id] = $note;
            }
        }

        // giữ đúng thứ tự của danh sách
        $rows = collect($ids)->map(fn (int $id) => $notes[$id] ?? null)->filter()->values();
        $code = $this->code();
        [$name, $sheet, $columns] = $kind === 'risk' ? ['risks', 'Risks', TableDocument::RISK_COLUMNS] : ['ambiguities', 'Ambiguities', TableDocument::AMBIGUITY_ALL_COLUMNS];
        $cells = fn (ModuleNote $n): array => $kind === 'risk' ? Cells::risk($n) : Cells::ambiguity($n, text: true);
        $this->log('requirement', $format, $rows->count(), [...$filters, 'kind' => $kind]);

        return $format === 'csv'
            ? Csv::download("{$name}_{$code}.csv", $columns, $rows->map(fn (ModuleNote $n) => ExcelFile::lines($cells($n))))
            : $this->download(["{$name}_{$code}.xlsx" => ExcelFile::content($sheet, $columns, $rows->map($cells))], '');
    }

    /**
     * Giữ đúng thứ tự của danh sách.
     *
     * @template T of Requirement|TestCase
     *
     * @param  array<int, int>  $ids
     * @param  callable(list<int>): Collection<int, T>  $query
     * @return Collection<int, T>
     */
    private function load(array $ids, callable $query): Collection
    {
        $items = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($query($chunk) as $item) {
                $items[$item->id] = $item;
            }
        }

        return collect($ids)->map(fn (int $id) => $items[$id] ?? null)->filter()->values();
    }

    /** @param  array<string, string>  $files  tên => nội dung */
    private function download(array $files, string $name): Response
    {
        if (count($files) === 1) {
            $path = (string) array_key_first($files);
            $type = str_ends_with($path, '.xlsx') ? ExcelFile::MIME : 'text/markdown; charset=UTF-8';

            return response()->streamDownload(fn () => print ($files[$path]), basename($path), ['Content-Type' => $type, 'Cache-Control' => 'no-store']);
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không tạo được file zip.');
        }

        // không có gì để xuất: vẫn trả một gói mở được
        foreach ($files ?: ['README.md' => __('export.empty')] as $entry => $content) {
            $zip->addFromString($entry, $content);
        }

        $zip->close();

        return (new BinaryFileResponse($path, 200, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']))
            ->setContentDisposition('attachment', "{$name}.zip")->deleteFileAfterSend();
    }

    /** @param  array<string, string>  $filters */
    private function log(string $type, string $format, int $rows, array $filters): void
    {
        activity($type)->performedOn($this->project)->event('exported')
            ->withProperties(['format' => $format, 'rows' => $rows, 'filters' => array_filter($filters, fn ($v) => $v !== '')])->log('exported');
    }
}
