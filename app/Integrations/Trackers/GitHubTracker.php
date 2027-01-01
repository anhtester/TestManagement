<?php

namespace App\Integrations\Trackers;

use App\AiChat\GitHub;
use App\Enums\Priority;
use App\Enums\WorkItemType;
use App\Integrations\ServiceError;
use App\Support\GitHubRepo;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class GitHubTracker extends GitTracker
{
    public function __construct(private GitHub $api, private string $target) {}

    public function connect(): array
    {
        $login = $this->api->user()['login'] ?? null;
        $project = $this->project();
        $this->page(1, now(), null, true); // token chưa được cấp quyền Issues thì báo ngay lúc nối

        return [...$project, 'login' => $login, 'bug_type' => null];
    }

    public function project(): array
    {
        $repo = $this->api->repo($this->target);   // tên cũ: GitHub tự chuyển sang repo đã đổi tên

        if (! ($repo['has_issues'] ?? true)) {
            throw self::noIssues('GitHub');
        }

        return ['target' => $this->target = (string) ($repo['full_name'] ?? $this->target), 'remote_id' => isset($repo['id']) ? (string) $repo['id'] : null];
    }

    public function find(string $id): RemoteIssue
    {
        try {
            $data = $this->gone('not_found', fn (): array => $this->api->issue($this->target, (int) $id));
        } catch (ServiceError $e) {
            if ($e->reason === 'forbidden') {
                $this->page(1, now(), null, true); // vẫn đọc được issue khác thì số này là pull request, token không có quyền đó
                throw new ServiceError('pull_request', $e->status, 'GitHub');
            }

            throw $e;
        }

        return isset($data['pull_request']) ? throw new ServiceError('pull_request', 0, 'GitHub') : $this->issue($data);
    }

    public function create(string $title, string $markdown, WorkItemType $type, ?Priority $priority = null, ?string $typeName = null): RemoteIssue
    {
        return $this->issue($this->gone('issues_off', fn (): array => $this->api->createIssue($this->target, mb_substr($title, 0, 255), self::harmless($markdown), $type === WorkItemType::Bug ? ['bug'] : [])));
    }

    public function move(string $id, string $group): RemoteIssue
    {
        return $this->issue($this->gone('not_found', fn (): array => $this->api->setState($this->target, (int) $id, $group === 'done' ? 'closed' : 'open')));
    }

    /**
     * GitHub trả 410 cho cả hai việc: issue đã bị xoá (khi đọc, sửa) và repo tắt mục Issues (khi tạo).
     *
     * @param  callable(): array<string, mixed>  $call
     * @return array<string, mixed>
     */
    private function gone(string $reason, callable $call): array
    {
        try {
            return $call();
        } catch (ServiceError $e) {
            throw $e->status === 410 ? new ServiceError($reason, 410, 'GitHub') : $e;
        }
    }

    protected function owns(string $address): bool
    {
        return self::same($address, GitHubRepo::name($address), 'github.com', $this->target);
    }

    protected function page(int $page, ?CarbonInterface $since, ?string $labels, bool $open): array
    {
        return $this->api->issues($this->target, array_filter([
            'per_page' => 100, 'page' => $page, 'sort' => $since === null ? 'created' : 'updated', 'direction' => $since === null ? 'desc' : 'asc', 'since' => $since === null ? null : self::time($since), 'labels' => $labels, 'state' => $open ? 'open' : 'all',
        ]));
    }

    protected function issue(array $data): RemoteIssue
    {
        $closed = ($data['state'] ?? '') === 'closed';

        return new RemoteIssue(
            id: (string) $data['number'], key: "#{$data['number']}", url: (string) ($data['html_url'] ?? ''), title: (string) $data['title'], description: (string) ($data['body'] ?? ''),
            status: $closed ? 'closed' : 'open', group: $closed ? 'done' : 'todo', type: self::type($data['labels'] ?? []),
            updatedAt: isset($data['updated_at']) ? CarbonImmutable::parse($data['updated_at'])->utc() : null,
        );
    }
}
