<?php

namespace App\Mcp\Tools;

use App\Enums\Platform;
use App\Ingest\ImportFiles;
use App\Ingest\Payload;
use App\Ingest\PushService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

/** Một vài file Markdown của repo skills, đọc bằng đúng bộ đọc của màn Nhập (như REST /files). Cả thư mục thì dùng tm sync push. */
#[Name('tm_push_files')]
#[Description('Send a few Markdown files of the skills repo as they are, read by the same importer as the web: checklist_*.md, the execution_report.md of a run or a checklist, impact_*.md (change request), BUG_*.md, requirement and test case files. Any other Markdown file (test plan, user guide, analysis report) is stored as a document, as it is. Use it for files the other tools do not cover; for a whole docs folder use the `tm sync push` command. Each file is one batch. Try dry_run first and read the blocked rows; dry_run writes nothing, so a file that needs another file of the same call (the execution report of a new checklist) shows blocked until that file is really sent. Send test case files before files that point to their TC IDs.')]
#[IsIdempotent]
class PushFiles extends TmWriteTool
{
    protected const PERMISSIONS = ['requirement.import', 'test_case.import', 'test_run.manage', 'plan.manage', 'requirement.edit'];

    /** Ít hơn REST: nội dung đi qua ngữ cảnh của model */
    public const MAX_FILES = 20;

    public function schema(JsonSchema $schema): array
    {
        return [
            'files' => $schema->array()->items($schema->object([
                'path' => $schema->string()->description('Path from the repo root, starting with docs/, for example docs/checklists/login/checklist_smoke_20261222.md. The path tells the module and platform.')->required(),
                'content' => $schema->string()->description('The whole file, unchanged.')->required(),
                'platform' => $schema->string()->enum(Platform::class)->description('Only when the path does not show it.'),
            ]))->min(1)->max(self::MAX_FILES)->required(),
            'dry_run' => $schema->boolean()->description('true: only show what would change, write nothing.'),
            'model' => $schema->string()->description('Name of the AI model making this change, kept in the history.'),
        ];
    }

    protected function run(Request $request): array
    {
        $unknown = array_diff(array_keys($request->all()), ['files', 'dry_run', 'model']);
        abort_if($unknown !== [], 422, __('ingest.unknown_field', ['fields' => implode(', ', $unknown)]));
        $data = $request->validate([
            ...ImportFiles::rules(), 'files' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_FILES],
            'dry_run' => ['nullable', 'boolean'], 'model' => ['nullable', 'string', 'max:100'],
        ]);
        $dryRun = (bool) ($data['dry_run'] ?? false);
        $this->throttle(); // như REST: xem trước cũng tính vào giới hạn ghi
        set_time_limit(300);
        $results = app(PushService::class)->files($this->project(), $this->token(), $this->user(), array_values($data['files']), $dryRun, null, $data['model'] ?? null, 'mcp');

        return ['files' => array_map(function (array $result) use ($dryRun): array {
            $file = array_filter(Payload::file($result, $dryRun), fn ($value) => $value !== null && $value !== []);

            if (($file['status'] ?? '') === 'pending_review') {
                $file['next'] = 'Nothing has been written for this file: a Project Manager must approve it on the web. Tell the user, do not send it again.';
            }

            return $file;
        }, $results)];
    }
}
