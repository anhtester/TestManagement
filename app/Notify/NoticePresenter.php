<?php

namespace App\Notify;

use App\Models\AgentJob;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/** Dựng dòng thông báo từ bảng notifications: chuông trong app, email, Telegram, Slack dùng chung. */
final class NoticePresenter
{
    /**
     * Thông báo → dòng hiện ra. Tên ticket, lần chạy, job lấy lúc đọc: mục đã xoá hoặc project đã rời thì không hiện nữa.
     *
     * @param  Collection<int, DatabaseNotification>  $rows
     * @return list<array<string, mixed>>
     */
    public static function rows(User $user, Collection $rows): array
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

    /**
     * Một thông báo thành chữ để gửi ra ngoài app, theo ngôn ngữ đang đặt (App::setLocale trước khi gọi).
     *
     * @return array{text: string, key: string, title: string|null, url: string, kind: string}|null
     */
    public static function message(User $user, DatabaseNotification $notification): ?array
    {
        $row = self::rows($user, collect([$notification]))[0] ?? null;

        if ($row === null) {
            return null;
        }

        $status = $row['status'] === null ? null : ($row['status_name'] ?? __("tickets.status.{$row['status']}"));
        $text = __("notices.{$row['kind']}", [
            'actor' => (string) $row['actor'], 'key' => $row['key'], 'count' => (string) ($row['count'] ?? ''), 'status' => (string) $status,
        ]);

        return ['text' => $text, 'key' => $row['key'], 'title' => $row['title'], 'url' => url($row['url']), 'kind' => $row['kind']];
    }
}
