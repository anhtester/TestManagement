<?php

namespace App\Mcp\Tools;

use App\Enums\TestOutcome;
use App\Ingest\RunPushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_report_result')]
#[Description('Record results in a test run. Report only what you really observed: pass needs every expected result checked; if one could not be checked, use blocked. Reporting the same test case again replaces its result; the old one stays in the history. A test case that is not in the run yet is added.')]
#[IsIdempotent]
class ReportResult extends TmRunTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'run' => $schema->string()->description('Run key such as CRM-R12, or a run_… code.')->required(),
            'results' => $schema->array()->items($schema->object([
                'tc_id' => $schema->string()->required(),
                'result' => $schema->string()->enum(TestOutcome::class)->required(),
                'failed_step' => $schema->string()->description('Step number, with the variant code if there is one: "4 · b".'),
                'duration' => $schema->integer()->description('Seconds spent running this test case, if you measured it.'),
                'actual' => $schema->string()->description('For fail: what happened instead of the expected result.'),
                'note' => $schema->string()->description('For blocked or skipped: why, and what is needed to run it.'),
            ]))->min(1)->max(RunPushService::MAX_RESULTS)->required(),
            'finish' => $schema->boolean()->description('true: close the run after these results, if none of them was refused.'),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $run = $this->testRun($request);
        $request->validate(['results' => ['required', 'array', 'list', 'max:'.RunPushService::MAX_RESULTS], 'finish' => ['nullable', 'boolean']]);
        $results = array_values((array) $request->get('results'));

        foreach ($results as $row) {
            $this->ensureJobCase(is_array($row) && is_string($row['tc_id'] ?? null) ? $row['tc_id'] : null);
        }

        // job chạy lại vài mục không được đóng cả lần chạy
        $finish = (bool) $request->get('finish') && $this->token()->job?->result_ids === null;

        $answer = $this->write($request, fn (RunPushService $push, ?string $model, ?string $key) => $push->report($this->project(), $this->token(), $this->user(), $run, $results, $finish, 'mcp', $model, $key));

        return [...$answer, 'run_status' => $run->refresh()->status]; // để agent biết lần chạy đã đóng chưa
    }
}
