<?php

namespace App\Integrations\Trackers;

use App\Enums\Priority;
use App\Enums\WorkItemType;
use App\Integrations\GitLab;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class GitLabTracker extends GitTracker
{
    public function __construct(private GitLab $api, private string $target, private ?string $base = null, private ?string $remoteId = null) {}

    public function connect(): array
    {
        $login = $this->api->user()['login'] ?? null;

        return [...$this->project(), 'login' => $login, 'bug_type' => null];
    }

    public function project(): array
    {
        // hỏi theo id: project đổi tên thì đường dẫn cũ chỉ còn là một lệnh chuyển hướng
        $project = $this->api->repo($this->remoteId ?? $this->target);

        if (! $project['issues']) {
            throw self::noIssues('GitLab');
        }

        return ['target' => $this->target = (string) $project['full_name'], 'remote_id' => $project['id']];
    }

    public function find(string $id): RemoteIssue
    {
        return $this->issue($this->api->issue($this->target, (int) $id));
    }

    public function create(string $title, string $markdown, WorkItemType $type, ?Priority $priority = null, ?string $typeName = null): RemoteIssue
    {
        return $this->issue($this->api->createIssue($this->target, [
            'title' => mb_substr($title, 0, 255), 'description' => self::harmless($markdown), ...($type === WorkItemType::Bug ? ['labels' => 'bug'] : []),
        ]));
    }

    public function move(string $id, string $group): RemoteIssue
    {
        return $this->issue($this->api->updateIssue($this->target, (int) $id, ['state_event' => $group === 'done' ? 'close' : 'reopen']));
    }

    protected function owns(string $address): bool
    {
        return self::same($address, GitLab::path($address, $this->base), strtolower((string) parse_url($this->base ?? GitLab::HOST, PHP_URL_HOST)), $this->target);
    }

    protected function page(int $page, ?CarbonInterface $since, ?string $labels, bool $open): array
    {
        return $this->api->issues($this->target, array_filter([
            'per_page' => 100, 'page' => $page, 'order_by' => $since === null ? 'created_at' : 'updated_at', 'sort' => $since === null ? 'desc' : 'asc', 'updated_after' => $since === null ? null : self::time($since), 'labels' => $labels, 'state' => $open ? 'opened' : null,
        ]));
    }

    protected function issue(array $data): RemoteIssue
    {
        $closed = ($data['state'] ?? '') === 'closed';

        return new RemoteIssue(
            id: (string) $data['iid'], key: "#{$data['iid']}", url: (string) ($data['web_url'] ?? ''), title: (string) $data['title'], description: (string) ($data['description'] ?? ''),
            status: $closed ? 'closed' : 'open', group: $closed ? 'done' : 'todo',
            type: ($data['issue_type'] ?? '') === 'incident' ? WorkItemType::Bug : self::type($data['labels'] ?? []),
            updatedAt: isset($data['updated_at']) ? CarbonImmutable::parse($data['updated_at'])->utc() : null,
        );
    }
}
