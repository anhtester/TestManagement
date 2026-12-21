<?php

namespace App\Mcp\Tools;

use App\Ingest\Message;
use App\Reports\Traceability;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** @phpstan-import-type Row from Traceability */
#[Name('tm_get_traceability')]
#[Description('Traceability computed from current data: story, requirement, test cases with their latest result, automation, and open bugs. Coverage per requirement is none, checklist, manual, partial, automated, or excluded. Without module: one summary per module. With module: every requirement.')]
#[IsReadOnly]
class GetTraceability extends TmTool
{
    /** Cần xem được cả requirement lẫn test case: phần còn lại kiểm trong run() */
    protected const PERMISSIONS = ['test_case.view'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $schema->string()->description('Module prefix, for example LOGIN.'),
            'only_gaps' => $schema->boolean()->description('true: only requirements without a test case in use.'),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(['module' => ['nullable', 'string', 'max:30'], 'only_gaps' => ['nullable', 'boolean']]);
        $project = $this->project();
        abort_unless($this->user()->canInProject($project, 'requirement.view'), 403, Message::get('denied', ['permission' => __('perm.requirement.view')]));

        $modules = $project->modules()->pluck('prefix', 'id');
        $rows = Traceability::requirements($project, isset($data['module']) ? array_values($modules->filter(fn (string $prefix) => $prefix === $data['module'])->keys()->map(fn ($id): int => (int) $id)->all()) : null);

        if (! isset($data['module'])) {
            $byModule = [];

            foreach ($rows as $row) {
                $byModule[(string) $modules[$row['module_id']]][] = $row;
            }

            return ['total' => $this->summary($rows), 'modules' => array_map($this->summary(...), $byModule)];
        }

        $shown = ($data['only_gaps'] ?? false) ? array_filter($rows, fn (array $r) => in_array($r['coverage'], ['none', 'checklist'], true)) : $rows;

        return [
            'module' => $data['module'], 'total' => $this->summary($rows),
            'requirements' => array_values(array_map(fn (array $r) => [
                'req_id' => $r['key'], 'title' => $r['title'], 'status' => $r['status'], 'story' => $r['story']['code'] ?? $r['story']['key'] ?? null, 'coverage' => $r['coverage'],
                'test_cases' => array_map(fn (array $c) => ['tc_id' => $c['key'], 'platform' => $c['platform'], 'last_result' => $c['result'], 'automated' => $c['automated']], $r['test_cases']),
                'open_bugs' => array_column($r['open_bugs'], 'key'),
            ], $shown)),
        ];
    }

    /**
     * @param  list<Row>  $rows
     * @return array<string, mixed>
     */
    private function summary(array $rows): array
    {
        $s = Traceability::summary($rows);

        return ['requirements' => $s['in_scope'], 'covered' => $s['covered'], 'coverage' => $s['coverage'], 'test_cases' => $s['cases'], 'automated' => $s['automated'], 'last_results' => $s['results']];
    }
}
