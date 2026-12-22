<?php

namespace App\Http\Controllers;

use App\Models\AgentJob;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** Thông báo trong app (chuông trên thanh đầu trang): được giao, bị nhắc tên, ticket đang theo dõi có thay đổi. */
class NotificationController extends Controller
{
    private const LIMIT = 50;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $rows = $user->notifications()->limit(self::LIMIT)->get();
        $projects = $user->accessibleProjects()->pluck('code', 'id');
        // tên ticket lấy lúc đọc: ticket đã xoá hoặc project đã rời thì không hiện nữa
        $items = WorkItem::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.work_item_id')->filter()->unique())->get()->keyBy('id');

        $runs = TestRun::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.test_run_id')->filter()->unique())->get()->keyBy('id');
        $jobs = AgentJob::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.agent_job_id')->filter()->unique())->with('testRun')->get()->keyBy('id');

        return response()->json(['data' => [
            'unread' => $user->unreadNotifications()->count(),
            'items' => $rows->filter(fn (DatabaseNotification $n) => $items->has($n->data['work_item_id'] ?? 0) || $runs->has($n->data['test_run_id'] ?? 0) || $jobs->has($n->data['agent_job_id'] ?? 0))->map(function (DatabaseNotification $n) use ($items, $runs, $jobs, $projects): array {
                if ($job = $jobs->get($n->data['agent_job_id'] ?? 0)) {
                    $code = $projects[$job->project_id];

                    return [
                        'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => null,
                        'key' => "{$code}-J{$job->number}", 'title' => $job->testRun?->name, 'read' => $n->read_at !== null,
                        'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/jobs/{$code}-J{$job->number}",
                    ];
                }

                if ($run = $runs->get($n->data['test_run_id'] ?? 0)) {
                    $code = $projects[$run->project_id];

                    return [
                        'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => null, 'count' => $n->data['count'],
                        'key' => "{$code}-R{$run->number}", 'title' => $run->name, 'read' => $n->read_at !== null,
                        'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/runs/{$code}-R{$run->number}",
                    ];
                }

                /** @var WorkItem $item */
                $item = $items[$n->data['work_item_id']];
                $code = $projects[$item->project_id];

                return [
                    'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => $n->data['status'], 'status_name' => $n->data['status_name'] ?? null,
                    'key' => "{$code}-{$item->number}", 'title' => $item->title, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(),
                    'url' => "/projects/{$code}/tickets/{$code}-{$item->number}".(isset($n->data['comment_id']) ? "#comment-{$n->data['comment_id']}" : ''),
                ];
            })->values(),
        ]]);
    }

    /** Đánh dấu đã đọc: một thông báo, hoặc tất cả khi không gửi id */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => ['nullable', 'uuid']]);
        $request->user()->unreadNotifications()->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id))->update(['read_at' => now()]);

        return response()->json(['data' => ['unread' => $request->user()->unreadNotifications()->count()]]);
    }
}
