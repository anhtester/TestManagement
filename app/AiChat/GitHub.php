<?php

namespace App\AiChat;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gọi REST API của GitHub bằng token của dự án. Chỉ những việc Chat AI cần: đọc repo, mở issue, comment, đọc comment.
 * Địa chỉ API đổi được (services.github.api) cho GitHub Enterprise và để thử với máy chủ giả.
 */
class GitHub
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

    /** @return array<string, mixed> */
    public function createIssue(string $repo, string $title, string $body): array
    {
        return $this->json(fn () => $this->http()->post("repos/{$repo}/issues", ['title' => $title, 'body' => $body]));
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
        $this->json(fn () => $this->http()->patch("repos/{$repo}/issues/{$number}", ['state' => 'closed']));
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

        if ($response->successful()) {
            return (array) $response->json();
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
