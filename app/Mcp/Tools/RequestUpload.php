<?php

namespace App\Mcp\Tools;

use App\TestRuns\UploadTargets;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tm_request_upload')]
#[Description('Get a link to upload one screenshot, video, or log as evidence. Files never go through MCP: run the returned command to send the file. Give run and tc_id to attach it to a test result, or key to attach it to a ticket. Make sure no password or token is visible in the file.')]
class RequestUpload extends TmWriteTool
{
    protected const PERMISSIONS = ['test_run.manage', 'comment.create'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'run' => $schema->string()->description('Run key such as CRM-R12, or a run_… code.'),
            'tc_id' => $schema->string()->description('Test case in that run.'),
            'key' => $schema->string()->description('Ticket key such as CRM-12, instead of run and tc_id.'),
            'name' => $schema->string()->description('File name with its extension.')->required(),
            'size' => $schema->integer()->min(1)->description('Exact file size in bytes.')->required(),
        ];
    }

    protected function run(Request $request): array
    {
        $data = $request->validate(UploadTargets::rules());
        $this->ensureJobRun($data['run'] ?? null);
        $this->ensureJobCase($data['tc_id'] ?? null);
        $this->ensureJobBug($data['key'] ?? null);

        return app(UploadTargets::class)->request($this->project(), $this->user(), $data);
    }
}
