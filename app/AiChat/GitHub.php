<?php

namespace App\AiChat;

use App\Automation\CiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gọi REST API của GitHub bằng token của dự án: Chat AI (đọc repo, issue, comment) và tự lấy kết quả automation
 * (App\Automation\CiFetcher: đọc lượt chạy Actions, tải artifact).
 * Địa chỉ API đổi được (services.github.api) cho GitHub Enterprise và để thử với máy chủ giả.
 */
class GitHub implements CiClient
{
    /** Số trang comment đọc tối đa mỗi lần (100 comment một trang) */
    private const MAX_PAGES = 10;

    public function __construct(private string $token) {}

    /** @return array<string, mixed> */
    public function user(): array
    {
        return $this->json(fn () => $this->http()->get('user'));
    }

    /** @return array<string, mixed> */
    public function repo(string $repo): array
    {
        return $this->json(fn () => $this->http()->get("repos/{$repo}"));
    }

    public function hasFile(string $repo, string $path, ?string $ref): bool
    {
        $response = $this->send(fn () => $this->http()->get("repos/{$repo}/contents/{$path}", array_filter(['ref' => $ref])));

        if ($response->status() === 404) {
            return false;
        }

        $this->json($response);

        return true;
    }

    /**
     * @param  list<string>  $labels
     * @return array<string, mixed>
     */
    public function createIssue(string $repo, string $title, string $body, array $labels = []): array
    {
        return $this->json(fn () => $this->http()->post("repos/{$repo}/issues", ['title' => $title, 'body' => $body, ...($labels === [] ? [] : ['labels' => $labels])]));
    }

    /** @return array<string, mixed> */
    public function comment(string $repo, int $number, string $body): array
    {
        return $this->json(fn () => $this->http()->post("repos/{$repo}/issues/{$number}/comments", ['body' => $body]));
    }

    /** @return array<string, mixed> */
    public function issue(string $repo, int $number): array
    {
        return $this->json(fn () => $this->http()->get("repos/{$repo}/issues/{$number}"));
    }

    public function close(string $repo, int $number): void
    {
        $this->setState($repo, $number, 'closed');
    }

    /** @return array<string, mixed> */
    public function setState(string $repo, int $number, string $state): array
    {
        return $this->json(fn () => $this->http()->patch("repos/{$repo}/issues/{$number}", ['state' => $state]));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>> cả pull request: GitHub coi đó cũng là issue
     */
    public function issues(string $repo, array $query): array
    {
        return array_values($this->json(fn () => $this->http()->get("repos/{$repo}/issues", $query)));
    }

    /** @return list<array<string, mixed>> */
    public function comments(string $repo, int $number): array
    {
        $all = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $batch = $this->json(fn () => $this->http()->get("repos/{$repo}/issues/{$number}/comments", ['per_page' => 100, 'page' => $page]));
            array_push($all, ...array_values($batch));

            if (count($batch) < 100) {
                break;
            }
        }

        return $all;
    }

    /** Gọi một workflow có workflow_dispatch; token cần quyền Actions: Read and write */
    public function dispatch(string $repo, string $workflow, string $branch): void
    {
        $this->json(fn () => $this->http()->post("repos/{$repo}/actions/workflows/".rawurlencode($workflow).'/dispatches', ['ref' => $branch]));
    }

    /** @return list<array<string, mixed>> workflow của repo: name, path */
    public function workflows(string $repo): array
    {
        return array_values((array) ($this->json(fn () => $this->http()->get("repos/{$repo}/actions/workflows", ['per_page' => 100]))['workflows'] ?? []));
    }

    /**
     * Lượt chạy đã kết thúc, mới nhất trước.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(string $repo, ?string $workflow, ?string $branch, ?string $since, int $perPage = 100, int $page = 1): array
    {
        $path = "repos/{$repo}/actions/".($workflow === null ? 'runs' : 'workflows/'.rawurlencode($workflow).'/runs');
        $query = array_filter(['status' => 'completed', 'branch' => $branch, 'created' => $since === null ? null : ">={$since}", 'per_page' => $perPage, 'page' => $page]);

        return array_values((array) ($this->json(fn () => $this->http()->get($path, $query))['workflow_runs'] ?? []));
    }

    /** @return list<array<string, mixed>> */
    public function artifacts(string $repo, int $run): array
    {
        return array_values((array) ($this->json(fn () => $this->http()->get("repos/{$repo}/actions/runs/{$run}/artifacts", ['per_page' => 100]))['artifacts'] ?? []));
    }

    /** Token tải được artifact không: GitHub trả địa chỉ tải (302), chưa tải gì. Repo public vẫn cần quyền này. */
    public function checkDownload(string $repo, int $artifact): void
    {
        $response = $this->send(fn () => $this->http()->withoutRedirecting()->get("repos/{$repo}/actions/artifacts/{$artifact}/zip"));

        if (! $response->redirect()) {
            $this->json($response);
        }
    }

    public function source(string $repo, string $path, string $commit): ?string
    {
        $path = implode('/', array_map(rawurlencode(...), explode('/', $path)));
        $response = $this->send(fn () => $this->http()->accept('application/vnd.github.raw+json')->get("repos/{$repo}/contents/{$path}", ['ref' => $commit]));

        return $response->successful() ? $response->body() : null;
    }

    /** Tải artifact (.zip) thẳng ra file, không giữ trong bộ nhớ */
    public function download(string $repo, int $artifact, string $path): void
    {
        // chỉ xem mã trả về: đọc thân phản hồi là kéo cả file zip vào bộ nhớ
        $this->check($this->send(fn () => $this->http()->timeout(300)->sink($path)->get("repos/{$repo}/actions/artifacts/{$artifact}/zip")));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.github.api'), '/').'/')
            ->withToken($this->token)
            ->accept('application/vnd.github+json')
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->withUserAgent('TestManagement')
            ->connectTimeout(5)
            ->timeout(20);
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException) {
            throw new GitHubError('connection');
        }
    }

    /**
     * @param  Response|callable(): Response  $response
     * @return array<mixed>
     */
    private function json(Response|callable $response): array
    {
        $response = $response instanceof Response ? $response : $this->send($response);
        $this->check($response);

        return (array) $response->json();
    }

    private function check(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $limited = $status === 429 || ($status === 403 && $response->header('x-ratelimit-remaining') === '0');

        throw new GitHubError(match (true) {
            $limited => 'rate_limited',
            $status === 401 => 'token_invalid',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 410 => 'issues_disabled',
            default => 'failed',
        }, $status);
    }
}
