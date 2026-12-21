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
 * (AssetExportTest). Ô trống để trống; ô vốn ghi "—" thì vẫn là "—".
 */
class MarkdownExport
{
    private const PLATFORM = ['web' => 'Web', 'mobile' => 'Mobile', 'api' => 'API'];

    private const LEVEL = ['high' => '🔴', 'elevated' => '🟠', 'medium' => '🟡', 'low' => '🟢'];

    private const NOTE_STATUS = ['open' => '❓', 'answered' => '✅', 'skipped' => '⏭️'];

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
            $lines = ["# Test Cases — Module {$first->module->name} (`{$first->module->prefix}`) · ".self::PLATFORM[$platform]." — {$group->count()} TC", ''];
            // chưa chia nhóm đứng trước: đặt sau một tiêu đề nhóm thì sẽ thành của nhóm đó
            $sections = $group->groupBy(fn (TestCase $t) => (string) json_encode([$t->round, $t->group_code, $t->group_name]))
                ->sortBy(fn (Collection $rows) => $rows->first()?->group_name === null ? [0, 0] : [1, 0]);
            $round = null;

            foreach ($sections as $rows) {
                $t = $rows->firstOrFail();
                $heading = $t->group_code === null ? (string) $t->group_name : "Nhóm {$t->group_code} — {$t->group_name}";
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
                array_push($lines, ...$this->table(TableDocument::TEST_CASE_COLUMNS, $rows->map(Cells::testCase(...))->all()), ...['']);
            }

            $folder = $this->folder($first->module);
            $files[$this->path('testcases', $folder)."{$platform}/test_cases_{$folder}_{$platform}.md"] = implode("\n", $lines);
        }

        return $files;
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
            $folder = $this->folder($module);
            $dir = $this->path('requirements', $folder);
            $shared = [];

            foreach ($rows->groupBy(fn (Requirement $r) => count($r->platforms ?? []) === 1 ? $r->platforms[0] : '') as $platform => $group) {
                if ($platform === '') {
                    $shared = $this->sections($group, withPlatforms: true);

                    continue;
                }

                $files["{$dir}{$platform}/requirements_{$folder}_{$platform}.md"] = implode("\n", [
                    "# Đặc tả Yêu cầu — Module {$module->name} (`{$module->prefix}`) · Nền tảng **".self::PLATFORM[$platform].'**', '',
                    ...$this->sections($group, withPlatforms: false),
                ]);
            }

            $extra = $whole ? [...$this->stories($rows), ...$this->notes($module), ...$this->changes($module)] : [];

            if ($shared !== [] || $extra !== []) {
                $files[$dir.'REQUIREMENTS_'.strtoupper(str_replace('-', '_', $folder)).'_SUMMARY.md'] = implode("\n", [
                    "# Đặc tả Yêu cầu — Module {$module->name} (`{$module->prefix}`)", '', ...$shared, ...$extra,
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
            array_push($lines, ...$this->table($columns, $rows->map(function (Requirement $r) use ($withPlatforms): array {
                $cells = Cells::requirement($r);

                if ($withPlatforms) {
                    array_splice($cells, 2, 0, [implode(' · ', array_map(fn ($p) => self::PLATFORM[$p] ?? $p, $r->platforms ?? []))]);
                }

                return $cells;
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
        $dash = fn (?string $text): string => $text ?? '—';
        $lines = [];

        if ($ambiguities = $notes->get('ambiguity')) {
            array_push($lines, '## Ambiguities', '', ...$this->table(TableDocument::AMBIGUITY_ALL_COLUMNS, $ambiguities->map(fn (ModuleNote $n) => [
                $n->code, $dash($n->title), $dash($n->impact), self::LEVEL[$n->level->value ?? ''] ?? '—', $dash($n->assumption),
                trim((self::NOTE_STATUS[$n->status->value ?? ''] ?? '❓').' '.$n->status_note), $dash($n->conclusion),
            ])->all()), ...['']);
        }

        if ($risks = $notes->get('risk')) {
            array_push($lines, '## Risks', '', ...$this->table(TableDocument::RISK_COLUMNS, $risks->map(fn (ModuleNote $n) => [
                $n->code, $dash($n->title), $dash($n->description), $dash($n->mitigation),
            ])->all()), ...['']);
        }

        return $lines;
    }

    /** @return list<string> */
    private function changes(Module $module): array
    {
        $changes = RequirementChange::query()->where('module_id', $module->id)->orderBy('changed_on')->orderBy('id')->get();
        $dash = fn (?string $text): string => $text ?? '—';

        return $changes->isEmpty() ? [] : ['## Nhật ký Thay đổi', '', ...$this->table(TableDocument::CHANGE_COLUMNS, $changes->map(fn (RequirementChange $c) => [
            $c->changed_on->format('d-m-Y'), $dash($c->source), $dash($c->affected_requirements), $dash($c->type), $c->summary, $dash($c->affected_test_cases),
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

    private function folder(Module $module): string
    {
        return $module->folder ?? strtolower($module->prefix);
    }

    private function path(string $branch, string $folder): string
    {
        return "docs/{$branch}/".($this->project->namespace !== null ? $this->project->namespace.'/' : '').$folder.'/';
    }
}
