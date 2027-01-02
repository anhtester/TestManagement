<?php

namespace App\Export;

use App\Ingest\TableDocument;
use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\RequirementChange;
use App\Models\TestCase;
use Illuminate\Support\Collection;

/**
 * Xuất lại Markdown đúng định dạng và đúng chỗ của file trong repo skills. Nhập lại các file này phải báo "không đổi"
 * (AssetExportTest). Ô trống để trống; ô vốn ghi "-" thì vẫn là "-".
 */
class MarkdownExport
{
    private const PLATFORM = ['web' => 'Web', 'mobile' => 'Mobile', 'api' => 'API'];

    /** @var array<string, int>|null thư mục => id module giữ tên file theo thư mục đó */
    private ?array $owners = null;

    public function __construct(private readonly Project $project) {}

    /**
     * Mỗi module, mỗi nền tảng một file.
     *
     * @param  Collection<int, TestCase>  $cases
     * @return array<string, string> đường dẫn => nội dung
     */
    public function testCases(Collection $cases): array
    {
        $files = [];

        foreach ($cases->groupBy(fn (TestCase $t) => $t->module_id.'|'.$t->platform->value) as $group) {
            $first = $group->firstOrFail();
            $platform = $first->platform->value;
            $lines = ["# Test Cases - Module {$first->module->name} (`{$first->module->prefix}`) · ".self::PLATFORM[$platform]." - {$group->count()} TC", ''];
            // chưa chia nhóm đứng trước, chưa có cả vòng thì trước hết: đặt sau một tiêu đề nhóm hay vòng thì sẽ thành của nhóm, vòng đó
            $sections = $group->groupBy(fn (TestCase $t) => (string) json_encode([$t->round, $t->group_code, $t->group_name]))
                ->sortBy(fn (Collection $rows) => $rows->first()?->group_name !== null || $rows->first()?->group_code !== null ? 2 : ($rows->first()->round === null ? 0 : 1));
            $round = null;

            foreach ($sections as $rows) {
                $t = $rows->firstOrFail();
                $heading = self::groupHeading($t->group_code, $t->group_name);
                $inName = $t->round !== null && str_contains($heading, 'Vòng '.substr($t->round, 1));

                // vòng không nằm trong tên nhóm thì là mục cha, để không đổi tên nhóm
                if ($t->round !== null && ! $inName) {
                    if ($t->round !== $round) {
                        array_push($lines, '## Vòng '.substr($t->round, 1), '');
                    }

                    if ($heading !== '') {
                        array_push($lines, "### {$heading}", '');
                    }
                } elseif ($heading !== '') {
                    array_push($lines, "## {$heading}", '');
                }

                $round = $inName ? null : $t->round;
                $extra = Cells::extraColumns($rows);
                array_push($lines, ...$this->table([...TableDocument::TEST_CASE_COLUMNS, ...$extra], $rows->map(fn (TestCase $t) => [...Cells::testCase($t), ...Cells::extra($t, $extra)])->all()), ...['']);
            }

            $files[$this->testCasePath($first->module, $platform)] = implode("\n", $lines);
        }

        return $files;
    }

    /**
     * Tiêu đề nhóm, viết sao cho TableDocument::group() đọc lại đúng mã và tên đó. Cách viết của repo skills ("Nhóm A - Tên") chỉ
     * nhận mã một tới ba chữ cái kèm tên; còn lại ghi mã trong dấu `…`.
     */
    public static function groupHeading(?string $code, ?string $name): string
    {
        $name = trim((string) $name);

        return match (true) {
            $code === null && $name === '' => '',
            $code === null => preg_match('/^(?:Vòng\s*[1-4]|[\d.]+\s|Nhóm\s)/u', $name) ? "Nhóm `-` - {$name}" : $name,
            $name !== '' && preg_match('/^[A-Z]{1,3}\d?$/', $code) === 1 => "Nhóm {$code} - {$name}",
            default => "Nhóm `{$code}`".($name === '' ? '' : " - {$name}"),
        };
    }

    /**
     * Requirement của đúng một nền tảng vào file của nền tảng đó; dùng chung nhiều nền tảng, hoặc chưa ghi nền tảng, thì
     * vào file index của module, có thêm cột Nền tảng như tài liệu gốc.
     *
     * @param  Collection<int, Requirement>  $requirements
     * @param  bool  $whole  cả module: file index kèm bảng Story, AMB, RISK, nhật ký thay đổi
     * @return array<string, string>
     */
    public function requirements(Collection $requirements, bool $whole, ?string $prefix = null): array
    {
        $files = [];
        $byModule = $requirements->groupBy('module_id');
        $modules = $this->project->modules()->when($prefix !== null, fn ($q) => $q->where('prefix', $prefix))
            ->when(! $whole, fn ($q) => $q->whereIn('id', $byModule->keys()))->get();

        foreach ($modules as $module) {
            $rows = $byModule->get($module->id, new Collection);
            $shared = [];

            foreach ($rows->groupBy(fn (Requirement $r) => count($r->platforms ?? []) === 1 ? $r->platforms[0] : '') as $platform => $group) {
                if ($platform === '') {
                    $shared = $this->sections($group, withPlatforms: true);

                    continue;
                }

                $files[$this->requirementPath($module, $platform)] = implode("\n", [
                    "# Đặc tả Yêu cầu - Module {$module->name} (`{$module->prefix}`) · Nền tảng **".self::PLATFORM[$platform].'**', '',
                    ...$this->sections($group, withPlatforms: false),
                ]);
            }

            $extra = $whole ? [...$this->stories($rows), ...$this->notes($module), ...$this->changes($module)] : [];

            if ($shared !== [] || $extra !== []) {
                $files[$this->requirementPath($module)] = implode("\n", [
                    "# Đặc tả Yêu cầu - Module {$module->name} (`{$module->prefix}`)", '', ...$shared, ...$extra,
                ]);
            }
        }

        return $files;
    }

    /**
     * Mỗi User Story một mục: mã Story ở tiêu đề là chỗ nối requirement với Story khi nhập lại.
     *
     * @param  Collection<int, Requirement>  $requirements
     * @return list<string>
     */
    private function sections(Collection $requirements, bool $withPlatforms): array
    {
        $lines = [];
        $columns = TableDocument::REQUIREMENT_COLUMNS;

        if ($withPlatforms) {
            array_splice($columns, 2, 0, ['Nền tảng']);
        }

        foreach ($requirements->groupBy(fn (Requirement $r) => (string) $r->story?->external_code)->sortKeys() as $code => $rows) {
            $lines[] = $code === '' ? '## Chưa gắn User Story' : "## {$rows->firstOrFail()->story?->title} ({$code})";
            $lines[] = '';
            $extra = Cells::extraColumns($rows);
            array_push($lines, ...$this->table([...$columns, ...$extra], $rows->map(function (Requirement $r) use ($withPlatforms, $extra): array {
                $cells = Cells::requirement($r);

                if ($withPlatforms) {
                    array_splice($cells, 2, 0, [implode(' · ', array_map(fn ($p) => self::PLATFORM[$p] ?? $p, $r->platforms ?? []))]);
                }

                return [...$cells, ...Cells::extra($r, $extra)];
            })->all()), ...['']);
        }

        return $lines;
    }

    /**
     * @param  Collection<int, Requirement>  $requirements
     * @return list<string>
     */
    private function stories(Collection $requirements): array
    {
        $rows = $requirements->filter(fn (Requirement $r) => $r->story?->external_code !== null)
            ->groupBy(fn (Requirement $r) => (string) $r->story?->external_code)->sortKeys()
            ->map(fn (Collection $group, string $code) => [
                $code, (string) $group->firstOrFail()->story?->title, $group->pluck('req_id')->implode(' · '), (string) $group->count(),
            ]);

        return $rows->isEmpty() ? [] : ['## Phân rã Epic / Story', '', ...$this->table(['Story ID', 'Tên Story', 'REQ bao phủ', 'Số REQ'], $rows->values()->all()), ''];
    }

    /** @return list<string> */
    private function notes(Module $module): array
    {
        $notes = ModuleNote::query()->where('module_id', $module->id)->orderByRaw('length(code)')->orderBy('code')->get()->groupBy('kind');
        $lines = [];

        if ($ambiguities = $notes->get('ambiguity')) {
            array_push($lines, '## Ambiguities', '', ...$this->table(TableDocument::AMBIGUITY_ALL_COLUMNS, $ambiguities->map(fn (ModuleNote $n) => Cells::ambiguity($n))->all()), ...['']);
        }

        if ($risks = $notes->get('risk')) {
            array_push($lines, '## Risks', '', ...$this->table(TableDocument::RISK_COLUMNS, $risks->map(Cells::risk(...))->all()), ...['']);
        }

        return $lines;
    }

    /** @return list<string> */
    private function changes(Module $module): array
    {
        $changes = RequirementChange::query()->where('module_id', $module->id)->orderBy('changed_on')->orderBy('id')->get();
        $dash = fn (?string $text): string => $text ?? '-';

        return $changes->isEmpty() ? [] : ['## Nhật ký Thay đổi', '', ...$this->table(TableDocument::CHANGE_COLUMNS, $changes->map(fn (RequirementChange $c) => [
            trim($c->changed_on->format('d-m-Y').' '.$c->changed_time), $dash($c->source), $dash($c->affected_requirements), $dash($c->type), $c->summary, $dash($c->affected_test_cases),
        ])->all()), ''];
    }

    /**
     * @param  list<string>  $columns
     * @param  array<int, list<string>>  $rows
     * @return list<string>
     */
    private function table(array $columns, array $rows): array
    {
        $line = fn (array $cells): string => '| '.implode(' | ', array_map(
            fn (string $cell) => str_replace('|', '\\|', trim((string) preg_replace('/\R/u', '<br>', $cell))), $cells,
        )).' |';

        return [$line($columns), '|'.str_repeat('---|', count($columns)), ...array_map($line, array_values($rows))];
    }

    public function testCasePath(Module $module, string $platform): string
    {
        return self::branch($this->project, 'testcases')."{$this->folder($module)}/{$platform}/test_cases_{$this->name($module)}_{$platform}.md";
    }

    /** File của một nền tảng; không nêu nền tảng là file index của module */
    public function requirementPath(Module $module, ?string $platform = null): string
    {
        $dir = self::branch($this->project, 'requirements').$this->folder($module).'/';

        return $platform !== null ? "{$dir}{$platform}/requirements_{$this->name($module)}_{$platform}.md"
            : $dir.'REQUIREMENTS_'.strtoupper(str_replace('-', '_', $this->name($module))).'_SUMMARY.md';
    }

    private function folder(Module $module): string
    {
        return $module->folder ?: strtolower($module->prefix);
    }

    /**
     * Tên module trong tên file: tên thư mục như repo skills. Nhiều module chung một thư mục thì module tạo trước giữ tên đó,
     * module sau thêm prefix; không thì file sau đè file trước và mất dữ liệu trong gói xuất.
     */
    private function name(Module $module): string
    {
        $this->owners ??= $this->project->modules()->reorder('id')->get()->unique($this->folder(...))->mapWithKeys(fn (Module $m) => [$this->folder($m) => $m->id])->all();
        $folder = $this->folder($module);

        return ($this->owners[$folder] ?? $module->id) === $module->id ? $folder : $folder.'_'.strtolower($module->prefix);
    }

    /** Nhánh docs/ của dự án, kèm thư mục hệ thống (_book-api): thiếu thư mục này thì khi nhập lại file bị coi là của hệ thống khác */
    public static function branch(Project $project, string $branch): string
    {
        return "docs/{$branch}/".($project->namespace !== null ? $project->namespace.'/' : '');
    }
}
