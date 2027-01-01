<?php

namespace App\Integrations\Trackers;

use App\Enums\Priority;
use App\Enums\WorkItemType;
use App\Integrations\RestClient;
use App\Integrations\ServiceError;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;

/**
 * Jira REST API v2, chạy được với Jira Cloud (email + API token) và Jira tự dựng (Personal Access Token). Dùng v2 vì mô tả là
 * chuỗi ở cả hai loại; v3 của Cloud bắt gửi cây tài liệu ADF.
 */
class JiraTracker extends RestClient implements Tracker
{
    protected const SERVICE = 'Jira';

    private const PRIORITIES = ['critical' => 'Highest', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];

    private const FIELDS = 'summary,description,status,issuetype,priority,project,updated';

    /** Khoá nhóm trạng thái của Jira; id cố định 2, 4, 3 phòng máy chủ đổi khoá */
    private const GROUPS = ['new' => 'todo', 'indeterminate' => 'doing', 'done' => 'done', '2' => 'todo', '4' => 'doing', '3' => 'done'];

    private bool $cloud;

    private string $site;

    public function __construct(string $base, private string $target, private ?string $account, private string $token, private ?string $bugType = null, private ?string $remoteId = null)
    {
        parent::__construct(rtrim($base, '/').'/rest/api/2');
        $this->cloud = str_ends_with((string) parse_url($base, PHP_URL_HOST), '.atlassian.net');
        $this->site = rtrim($base, '/');
    }

    protected function auth(PendingRequest $http): PendingRequest
    {
        return $this->account !== null ? $http->withBasicAuth($this->account, $this->token) : $http->withToken($this->token);
    }

    public function connect(): array
    {
        $me = $this->json(fn () => $this->http()->get('myself'));

        return [...$this->project(), 'login' => $me['displayName'] ?? $me['name'] ?? null, 'bug_type' => $this->typeFor(WorkItemType::Bug)];
    }

    public function project(): array
    {
        $project = $this->json(fn () => $this->http()->get('project/'.rawurlencode($this->remoteId ?? $this->target)));

        return ['target' => $this->target = (string) ($project['key'] ?? $this->target), 'remote_id' => isset($project['id']) ? (string) $project['id'] : null];
    }

    public function reference(string $input): ?string
    {
        $input = trim($input);

        if (! preg_match('~(?:^|/|=)(([A-Z][A-Z0-9_]+)-\d+)(?:$|[/?#&])~', strtoupper($input), $m)) {
            return null;
        }

        $host = preg_match('~^https?://~i', $input) ? parse_url($input, PHP_URL_HOST) : null;

        // đồng bộ chỉ hỏi project đang nối: issue của project khác nối vào sẽ không bao giờ đổi theo
        if ($m[2] !== $this->target || ($host !== null && strcasecmp((string) $host, (string) parse_url($this->site, PHP_URL_HOST)) !== 0)) {
            throw $this->error('other_target');
        }

        return $m[1];
    }

    public function find(string $id): RemoteIssue
    {
        return $this->issue($this->json(fn () => $this->http()->get('issue/'.rawurlencode($id), ['fields' => self::FIELDS])));
    }

    public function changed(CarbonInterface $since): array
    {
        return $this->search($this->since($since).' ORDER BY updated ASC', self::LIMIT);
    }

    public function importable(?string $filter, ?CarbonInterface $since, int $limit): array
    {
        $filter = trim((string) preg_replace('/\border\s+by\b.*$/is', '', (string) $filter));

        return $this->search(implode(' AND ', array_filter([$filter === '' ? '' : "({$filter})", $since === null ? 'statusCategory != Done' : $this->since($since)])).' ORDER BY '.($since === null ? 'created DESC' : 'updated ASC'), $limit);
    }

    public function create(string $title, string $markdown, WorkItemType $type, ?Priority $priority = null, ?string $typeName = null): RemoteIssue
    {
        try {
            $kind = $this->typeFor($type, $typeName);
        } catch (ServiceError $e) {
            // mới hỏi loại issue, chưa gửi gì: báo mã 4xx để lần sau còn gửi, không bị coi là đứt giữa chừng
            throw $this->error($e->reason, 424, $e->detail);
        }

        $fields = [
            'project' => ['key' => $this->target], 'issuetype' => ['name' => $kind],
            'summary' => mb_substr((string) preg_replace('/\s+/u', ' ', $title), 0, 255), 'description' => mb_substr(JiraMarkup::fromMarkdown($markdown), 0, 32000),
        ];
        $send = fn (array $extra): array => $this->json(fn () => $this->http()->post('issue', ['fields' => [...$fields, ...$extra]]));

        try {
            $made = $send($priority === null ? [] : ['priority' => ['name' => self::PRIORITIES[$priority->value]]]);
        } catch (ServiceError $e) {
            // project đặt tên mức ưu tiên khác, hoặc ẩn trường này: Jira từ chối, chưa tạo gì. Vẫn gửi bug, để mức mặc định bên đó.
            $made = $priority !== null && $e->reason === 'rejected' ? $send([]) : throw $e;
        }

        // issue đã có bên kia: đọc lại không được (giới hạn số lần gọi, issue bị hạn chế người xem) cũng không được coi là chưa tạo
        try {
            return $this->find((string) $made['key']);
        } catch (ServiceError) {
            return new RemoteIssue(id: (string) $made['id'], key: (string) $made['key'], url: "{$this->site}/browse/{$made['key']}", title: $title, description: '', status: '', group: 'todo', type: $type);
        }
    }

    public function move(string $id, string $group): RemoteIssue
    {
        $path = 'issue/'.rawurlencode($id).'/transitions';

        foreach ($this->json(fn () => $this->http()->get($path))['transitions'] ?? [] as $step) {
            if (self::groupOf($step['to'] ?? []) === $group) {
                $this->json(fn () => $this->http()->post($path, ['transition' => ['id' => (string) $step['id']]]));

                return $this->find($id);
            }
        }

        throw $this->error('no_transition');
    }

    public function group(string $local): string
    {
        return $local;
    }

    /** Thời gian trong JQL tính theo múi giờ của chủ token: dùng số phút trước đây cho khỏi lệch */
    private function since(CarbonInterface $since): string
    {
        return 'updated >= "-'.(max(0, (int) ceil(abs(now()->diffInMinutes($since)))) + 1).'m"';
    }

    /** @return list<RemoteIssue> */
    private function search(string $jql, int $limit): array
    {
        $jql = 'project = "'.str_replace(['\\', '"'], '', $this->target).'" AND '.$jql;
        $found = [];
        $next = null;

        do {
            // Jira Cloud bỏ /search cũ; Jira tự dựng chưa có /search/jql
            $page = $this->json(fn () => $this->http()->get($this->cloud ? 'search/jql' : 'search', array_filter([
                'jql' => $jql, 'fields' => self::FIELDS, 'maxResults' => min(100, $limit), 'nextPageToken' => $this->cloud ? $next : null, 'startAt' => $this->cloud ? null : count($found),
            ], fn ($v) => $v !== null)));
            $issues = $page['issues'] ?? [];
            array_push($found, ...$issues);
            $next = $page['nextPageToken'] ?? null;
            $more = $issues !== [] && ($this->cloud ? $next !== null && ! ($page['isLast'] ?? false) : count($found) < (int) ($page['total'] ?? 0));
        } while ($more && count($found) < $limit);

        // điều kiện người dùng gõ có thể kéo theo project khác
        $own = array_filter($found, fn (array $i): bool => strcasecmp((string) ($i['fields']['project']['key'] ?? ''), $this->target) === 0);

        return array_map($this->issue(...), array_slice(array_values($own), 0, $limit));
    }

    /** @param  array<string, mixed>  $data */
    private function issue(array $data): RemoteIssue
    {
        $f = $data['fields'] ?? [];
        $type = (string) ($f['issuetype']['name'] ?? '');

        return new RemoteIssue(
            id: (string) $data['id'], key: (string) $data['key'], url: "{$this->site}/browse/{$data['key']}",
            title: (string) ($f['summary'] ?? ''), description: JiraMarkup::toMarkdown(is_string($f['description'] ?? null) ? $f['description'] : ''),
            status: (string) ($f['status']['name'] ?? ''), group: self::groupOf($f['status'] ?? []) ?? 'todo',
            type: match (true) {
                strcasecmp($type, (string) $this->bugType) === 0, in_array(mb_strtolower($type), ['bug', 'lỗi', 'defect'], true) => WorkItemType::Bug,
                strcasecmp($type, 'Epic') === 0 => WorkItemType::Epic,
                in_array(mb_strtolower($type), ['story', 'user story', 'câu chuyện'], true) => WorkItemType::Story,
                default => WorkItemType::Task,
            },
            priority: match (mb_strtolower((string) ($f['priority']['name'] ?? ''))) {
                'highest', 'blocker', 'critical' => Priority::Critical, 'high', 'major' => Priority::High,
                'medium' => Priority::Medium, 'low', 'lowest', 'minor', 'trivial' => Priority::Low, default => null,
            },
            updatedAt: isset($f['updated']) ? CarbonImmutable::parse($f['updated'])->utc() : null,
            typeName: $type === '' || ($f['issuetype']['subtask'] ?? false) ? null : $type,
        );
    }

    /** @param  array<string, mixed>  $status */
    private static function groupOf(array $status): ?string
    {
        $category = $status['statusCategory'] ?? [];

        return self::GROUPS[(string) ($category['key'] ?? '')] ?? self::GROUPS[(string) ($category['id'] ?? '')] ?? null;
    }

    /** Tên loại issue của project ứng với loại ticket; project không có thì dùng loại của bug */
    private function typeFor(WorkItemType $type, ?string $typeName = null): string
    {
        $types = $this->json(fn () => $this->http()->get('project/'.rawurlencode($this->target)))['issueTypes'] ?? [];
        $names = array_values(array_map(fn (array $t): string => (string) $t['name'], array_filter($types, fn (array $t): bool => ! ($t['subtask'] ?? false))));
        $pick = function (array $wanted) use ($names): ?string {
            foreach ($wanted as $name) {
                foreach ($names as $have) {
                    if (mb_strtolower($have) === mb_strtolower((string) $name)) {
                        return $have;
                    }
                }
            }

            return null;
        };
        $bug = $this->bugType === null ? $pick(['Bug', 'Lỗi', 'Defect', 'Task', 'Nhiệm vụ', 'Tác vụ']) ?? $names[0] ?? 'Bug'
            : $pick([$this->bugType]) ?? throw $this->error('issue_type', 0, implode(', ', $names));

        return match ($type) {
            WorkItemType::Bug => $bug,
            WorkItemType::Epic => $pick(['Epic']) ?? $bug,
            WorkItemType::Story => $pick(['Story', 'User Story', 'Câu chuyện', 'Task', 'Tác vụ']) ?? $bug,
            default => $pick([...($typeName === null ? [] : [$typeName]), 'Task', 'Tác vụ', 'Nhiệm vụ']) ?? $bug,
        };
    }
}
