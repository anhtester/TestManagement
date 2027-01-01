<?php

namespace App\Integrations;

use App\Automation\CiClient;
use Illuminate\Http\Client\PendingRequest;

/**
 * GitLab REST API v4, gitlab.com hoặc máy chủ tự dựng: đọc pipeline và artifact (App\Automation\CiFetcher), đọc ghi issue
 * (Trackers\GitLabIssues). Token gửi dạng Bearer: khi GitLab chuyển hướng lúc tải artifact sang kho file ở máy chủ khác,
 * Guzzle tự bỏ header Authorization, còn header PRIVATE-TOKEN thì đi theo.
 */
class GitLab extends RestClient implements CiClient
{
    protected const SERVICE = 'GitLab';

    public const HOST = 'https://gitlab.com';

    public function __construct(private string $token, ?string $base = null)
    {
        parent::__construct(rtrim($base ?? (string) config('services.gitlab.url', self::HOST), '/').'/api/v4');
    }

    protected function auth(PendingRequest $http): PendingRequest
    {
        return $http->withToken($this->token);
    }

    /** nhóm/nhóm-con/dự-án, hoặc địa chỉ của dự án; null nếu không đúng dạng */
    public static function path(string $input, ?string $base = null): ?string
    {
        $input = trim($input);

        if (preg_match('~^https?://~i', $input)) {
            // máy chủ đặt GitLab trong thư mục con: bỏ phần thư mục đó
            $prefix = (string) parse_url((string) $base, PHP_URL_PATH);
            $path = (string) parse_url($input, PHP_URL_PATH);
            $input = $prefix !== '' && str_starts_with($path, "{$prefix}/") ? substr($path, strlen($prefix)) : $path;
        }

        $input = (string) preg_replace(['~^git@[^:]+:~i', '~/-/.*$~', '~(?:\.git)?/*$~i', '~^/+~'], '', $input);

        return strlen($input) <= 255 && preg_match('~^[\w.-]+(?:/[\w.-]+)+$~', $input) ? $input : null;
    }

    public function user(): array
    {
        try {
            $user = $this->json(fn () => $this->http()->get('user'));
        } catch (ServiceError $e) {
            // token của project hay nhóm, hoặc phạm vi không gồm hồ sơ người dùng: vẫn dùng được
            return $e->reason === 'forbidden' ? [] : throw $e;
        }

        return ['login' => $user['username'] ?? null];
    }

    public function repo(string $repo): array
    {
        $project = $this->json(fn () => $this->http()->get($this->project($repo)));

        return ['id' => isset($project['id']) ? (string) $project['id'] : null, 'full_name' => $project['path_with_namespace'] ?? $repo, 'issues' => ($project['issues_access_level'] ?? 'enabled') !== 'disabled'];
    }

    /** GitLab chỉ có một file CI cho mỗi dự án: không có gì để chọn */
    public function workflows(string $repo): array
    {
        return [];
    }

    public function runs(string $repo, ?string $workflow, ?string $branch, ?string $since, int $perPage = 100, int $page = 1): array
    {
        // updated_after: pipeline chạy lại vẫn mang số cũ, chỉ đổi giờ cập nhật
        $query = array_filter(['scope' => 'finished', 'ref' => $branch, 'updated_after' => $since, 'per_page' => $perPage, 'page' => $page]);
        $pipelines = $this->json(fn () => $this->http()->get($this->project($repo).'/pipelines', $query));

        return array_values(array_map(fn (array $p): array => [
            'id' => (int) $p['id'], 'run_attempt' => 1, 'run_number' => $p['iid'] ?? $p['id'], 'name' => trim((string) ($p['name'] ?? '')) ?: 'Pipeline',
            'head_branch' => $p['ref'] ?? null, 'head_sha' => $p['sha'] ?? null, 'html_url' => $p['web_url'] ?? '',
            'conclusion' => ['success' => 'success', 'failed' => 'failure', 'canceled' => 'cancelled'][$p['status'] ?? ''] ?? ($p['status'] ?? null),
            'created_at' => $p['created_at'], 'settled_at' => $p['updated_at'] ?? $p['created_at'],
        ], array_filter($pipelines, is_array(...))));
    }

    public function artifacts(string $repo, int $run): array
    {
        $found = [];

        for ($page = 1; $page <= 5; $page++) {
            $jobs = $this->json(fn () => $this->http()->get($this->project($repo)."/pipelines/{$run}/jobs", ['per_page' => 100, 'page' => $page]));

            foreach ($jobs as $job) {
                // chỉ job có file nén tải được; log và báo cáo riêng của GitLab không tính
                if (isset($job['artifacts_file']['size'])) {
                    $found[] = [
                        'id' => (int) $job['id'], 'name' => (string) $job['name'], 'size_in_bytes' => (int) $job['artifacts_file']['size'],
                        'expired' => false, 'created_at' => $job['finished_at'] ?? $job['created_at'],
                    ];
                }
            }

            if (count($jobs) < 100) {
                break;
            }
        }

        return $found;
    }

    public function checkDownload(string $repo, int $artifact): void
    {
        // chỉ hỏi có tải được không: máy chủ trả file hoặc địa chỉ kho file, chưa đọc nội dung
        $response = $this->send(fn () => $this->http()->withOptions(['stream' => true])->get($this->project($repo)."/jobs/{$artifact}/artifacts"));

        if (! $response->redirect()) {
            $this->check($response);
        }

        $response->toPsrResponse()->getBody()->close();
    }

    public function source(string $repo, string $path, string $commit): ?string
    {
        $response = $this->send(fn () => $this->http()->accept('*/*')->get($this->project($repo).'/repository/files/'.rawurlencode($path).'/raw', ['ref' => $commit]));

        return $response->successful() ? $response->body() : null;
    }

    public function download(string $repo, int $artifact, string $path): void
    {
        $this->check($this->send(fn () => $this->http()->withOptions(['allow_redirects' => true])->accept('*/*')->timeout(300)->sink($path)
            ->get($this->project($repo)."/jobs/{$artifact}/artifacts")));
    }

    /** @return array<string, mixed> */
    public function issue(string $repo, int $number): array
    {
        return $this->json(fn () => $this->http()->get($this->project($repo)."/issues/{$number}"));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function issues(string $repo, array $query): array
    {
        return array_values($this->json(fn () => $this->http()->get($this->project($repo).'/issues', $query)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createIssue(string $repo, array $data): array
    {
        return $this->json(fn () => $this->http()->post($this->project($repo).'/issues', $data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateIssue(string $repo, int $number, array $data): array
    {
        return $this->json(fn () => $this->http()->put($this->project($repo)."/issues/{$number}", $data));
    }

    private function project(string $repo): string
    {
        return 'projects/'.rawurlencode($repo);
    }
}
