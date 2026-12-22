<?php

namespace App\Http\Controllers;

use App\Models\AgentJob;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Thông báo trong app (chuông trên thanh đầu trang): được giao, bị nhắc tên, ticket đang theo dõi có thay đổi. */
class NotificationController extends Controller
{
    private const LIMIT = 50;

    private const PER_PAGE = 30;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'unread' => $user->unreadNotifications()->count(),
            'items' => $this->present($user, $user->notifications()->limit(self::LIMIT)->get()),
        ]]);
    }

    /** Trang xem tất cả thông báo (người dùng yêu cầu 22-12-2026): lọc chưa đọc, phân trang */
    public function page(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $request->validate(['filter' => ['nullable', Rule::in(['unread'])]])['filter'] ?? '';
        $page = ($filter === 'unread' ? $user->unreadNotifications() : $user->notifications())->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('notifications', [
            'filter' => $filter,
            'unreadCount' => $user->unreadNotifications()->count(),
            'notices' => [...$page->toArray(), 'data' => $this->present($user, collect($page->items()))],
        ]);
    }

    /**
     * Thông báo → dòng hiện ra. Tên ticket, lần chạy, job lấy lúc đọc: mục đã xoá hoặc project đã rời thì không hiện nữa.
     *
     * @param  Collection<int, DatabaseNotification>  $rows
     * @return list<array<string, mixed>>
     */
    private function present(User $user, Collection $rows): array
    {
        $projects = $user->accessibleProjects()->pluck('code', 'id');
        $items = WorkItem::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.work_item_id')->filter()->unique())->get()->keyBy('id');
        $runs = TestRun::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.test_run_id')->filter()->unique())->get()->keyBy('id');
        $jobs = AgentJob::query()->whereIn('project_id', $projects->keys())->whereKey($rows->pluck('data.agent_job_id')->filter()->unique())->with('testRun')->get()->keyBy('id');

        return array_values($rows->filter(fn (DatabaseNotification $n) => $items->has($n->data['work_item_id'] ?? 0) || $runs->has($n->data['test_run_id'] ?? 0) || $jobs->has($n->data['agent_job_id'] ?? 0))->map(function (DatabaseNotification $n) use ($items, $runs, $jobs, $projects): array {
            if ($job = $jobs->get($n->data['agent_job_id'] ?? 0)) {
                $code = $projects[$job->project_id];

                return [
                    'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => null,
                    'key' => "{$code}-J{$job->number}", 'title' => $job->testRun?->name, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/job/{$code}-J{$job->number}",
                ];
            }

            if ($run = $runs->get($n->data['test_run_id'] ?? 0)) {
                $code = $projects[$run->project_id];

                return [
                    'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => null, 'count' => $n->data['count'],
                    'key' => "{$code}-R{$run->number}", 'title' => $run->name, 'read' => $n->read_at !== null,
                    'created_at' => $n->created_at?->toIso8601String(), 'url' => "/projects/{$code}/run/{$code}-R{$run->number}",
                ];
            }

            /** @var WorkItem $item */
            $item = $items[$n->data['work_item_id']];
            $code = $projects[$item->project_id];

            return [
                'id' => $n->id, 'kind' => $n->data['kind'], 'actor' => $n->data['actor'], 'status' => $n->data['status'], 'status_name' => $n->data['status_name'] ?? null,
                'key' => "{$code}-{$item->number}", 'title' => $item->title, 'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
                'url' => "/projects/{$code}/ticket/{$code}-{$item->number}".(isset($n->data['comment_id']) ? "#comment-{$n->data['comment_id']}" : ''),
            ];
        })->all());
    }

    /** Đánh dấu đã đọc: một thông báo, hoặc tất cả khi không gửi id */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => ['nullable', 'uuid']]);
        $request->user()->unreadNotifications()->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id))->update(['read_at' => now()]);

        return response()->json(['data' => ['unread' => $request->user()->unreadNotifications()->count()]]);
    }
}
