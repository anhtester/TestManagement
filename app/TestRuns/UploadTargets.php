<?php

namespace App\TestRuns;

use App\Ingest\Message;
use App\Ingest\RunPushService;
use App\Models\Project;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;

/** Máy gọi (REST, MCP) xin link tải một file lên: tìm chỗ đính kèm, kiểm quyền, trả về lệnh gửi file. */
class UploadTargets
{
    public function __construct(private UploadService $uploads) {}

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'run' => ['required_without:key', 'nullable', 'string', 'max:120'],
            'tc_id' => ['required_with:run', 'nullable', 'string', 'max:60'],
            'key' => ['nullable', 'string', 'max:120', 'prohibits:run,tc_id'],
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  đã qua rules()
     * @return array<string, mixed>
     */
    public function request(Project $project, User $user, array $data): array
    {
        $missing = isset($data['key']) ? ($user->canInProject($project, 'comment.create') ? null : 'comment.create') : RunPushService::missing($user, $project);
        abort_unless($missing === null, 403, Message::get('denied', ['permission' => __('perm.'.$missing)]));
        $target = isset($data['key'])
            ? WorkItem::query()->forKey($project, $data['key'])->firstOrFail()
            : TestRun::query()->forKey($project, (string) $data['run'])->firstOrFail()->results()
                ->whereHas('testCase', fn ($q) => $q->where('tc_id', $data['tc_id']))->firstOrFail();
        $upload = $this->uploads->start($project, $target, $user, $data['name'], (int) $data['size']);
        $url = url($this->uploads->path($upload));

        return [
            'method' => 'PUT', 'url' => $url, 'expires_at' => $upload->expires_at->toIso8601String(),
            'command' => 'curl -sS -T "<path to the file>" "'.$url.'"',
            'note' => 'Send the raw file as the request body. The answer {"done": true} means it is attached. If a server limits request size, send parts in order with &offset=<bytes already sent>.',
        ];
    }
}
