<?php

namespace App\Integrations;

use App\Ingest\SecretScanner;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Phần chung khi gọi REST API của GitLab, Jira: gọi, đọc JSON, đổi mã lỗi thành lý do người dùng hiểu được. */
abstract class RestClient
{
    protected const SERVICE = '';

    public function __construct(protected string $base) {}

    abstract protected function auth(PendingRequest $http): PendingRequest;

    protected function http(): PendingRequest
    {
        // không đi theo chuyển hướng: token chỉ gửi tới đúng máy chủ người dùng đã nhập
        return $this->auth(Http::baseUrl($this->base.'/'))->acceptJson()->withUserAgent('TestManagement')->withoutRedirecting()->connectTimeout(5)->timeout(20);
    }

    /** @param  callable(): Response  $call */
    protected function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException) {
            throw $this->error('connection');
        }
    }

    /**
     * @param  callable(): Response  $call
     * @return array<mixed>
     */
    protected function json(callable $call): array
    {
        $response = $this->send($call);
        $this->check($response);
        $data = $response->json();

        // máy chủ trả trang HTML (trang đăng nhập SSO, sai địa chỉ) thay vì JSON
        if ($data === null && trim($response->body()) !== '') {
            throw $this->error('not_api', $response->status());
        }

        return (array) $data;
    }

    protected function check(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();

        throw $this->error(match (true) {
            $status === 429 => 'rate_limited',
            $status === 401 => 'token_invalid',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status >= 300 && $status < 400 => 'not_api',
            $status === 400 || $status === 422 => 'rejected',
            default => 'failed',
        }, $status, $this->detail($response));
    }

    protected function error(string $reason, int $status = 0, ?string $detail = null): ServiceError
    {
        return new ServiceError($reason, $status, static::SERVICE, $detail);
    }

    /** Câu báo lỗi trong thân trả về (thiếu trường bắt buộc nào…), để người dùng biết sửa gì */
    private function detail(Response $response): ?string
    {
        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        $parts = [];
        $collect = function (mixed $value, string $name = '') use (&$collect, &$parts): void {
            foreach (is_array($value) ? $value : [$value] as $key => $text) {
                $label = is_string($key) ? $key : $name;
                is_array($text) ? $collect($text, $label) : $parts[] = ($label === '' ? '' : "{$label}: ").$text;
            }
        };
        $collect(array_filter([$data['errorMessages'] ?? null, $data['errors'] ?? null, $data['message'] ?? $data['error'] ?? null]));

        return $parts === [] ? null : SecretScanner::redact(Str::limit(implode(' · ', array_unique($parts)), 300));
    }
}
