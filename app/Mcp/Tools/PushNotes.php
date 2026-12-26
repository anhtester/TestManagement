<?php

namespace App\Mcp\Tools;

use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tm_push_notes')]
#[Description('Create or update open questions (AMB), risks (RISK), and change log entries of a module. To record an answer, send the amb_id with status answered and the conclusion. Never decide an open question yourself: only record what the PO or BA answered.')]
#[IsIdempotent]
#[IsDestructive(false)]
class PushNotes extends TmWriteTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'ambiguities' => $schema->array()->items($schema->object([
                'amb_id' => $schema->string()->description('AMB-<MODULE>-<number>.')->required(),
                'question' => $schema->string()->description('Required for a new question.'),
                'impact' => $schema->string()->nullable()->description('What goes wrong if nobody answers.'),
                'level' => $schema->string()->enum(NoteLevel::class),
                'assumption' => $schema->string()->nullable()->description('What testers assume until there is an answer.'),
                'status' => $schema->string()->enum(NoteStatus::class),
                'status_note' => $schema->string()->nullable(),
                'conclusion' => $schema->string()->nullable(),
            ])->withoutAdditionalProperties()),
            'risks' => $schema->array()->items($schema->object([
                'risk_id' => $schema->string()->description('RISK-<MODULE>-<number>.')->required(),
                'title' => $schema->string()->description('Required for a new risk.'),
                'description' => $schema->string()->nullable(),
                'mitigation' => $schema->string()->nullable(),
            ])->withoutAdditionalProperties()),
            'changes' => $schema->array()->items($schema->object([
                'module' => $schema->string()->description('Module prefix.')->required(),
                'date' => $schema->string()->description('YYYY-MM-DD.')->required(),
                'time' => $schema->string()->description('HH:MM, when known.')->nullable(),
                'summary' => $schema->string()->required(),
                'type' => $schema->string()->nullable(),
                'source' => $schema->string()->nullable(),
                'affected_requirements' => $schema->string()->nullable(),
                'affected_test_cases' => $schema->string()->nullable(),
            ])->withoutAdditionalProperties()),
            ...$this->common($schema),
        ];
    }

    protected function run(Request $request): array
    {
        return $this->push($request, ['ambiguities', 'risks', 'changes']);
    }
}
