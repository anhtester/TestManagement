<?php

namespace App\Automation;

/**
 * Nơi chạy CI mà hệ thống tự lấy kết quả: GitHub Actions, GitLab CI. Mọi nơi trả về cùng một dạng, đặt tên theo GitHub, để
 * CiFetcher không phải biết đang hỏi ai. Lỗi ném App\Integrations\ServiceError.
 */
interface CiClient
{
    /** @return array<string, mixed> login: tên tài khoản của token, có thể trống */
    public function user(): array;

    /** @return array<string, mixed> full_name */
    public function repo(string $repo): array;

    /** @return list<array<string, mixed>> name, path */
    public function workflows(string $repo): array;

    /**
     * Lượt chạy đã kết thúc, mới nhất trước.
     *
     * @return list<array<string, mixed>> id, run_attempt, run_number, name, head_branch, head_sha, conclusion, html_url, created_at
     */
    public function runs(string $repo, ?string $workflow, ?string $branch, ?string $since, int $perPage = 100, int $page = 1): array;

    /** @return list<array<string, mixed>> id, name, size_in_bytes, expired, created_at */
    public function artifacts(string $repo, int $run): array;

    /** Token tải được artifact không, chưa tải gì */
    public function checkDownload(string $repo, int $artifact): void;

    /** Nội dung một file mã nguồn ở đúng commit; null nếu không có hoặc token không được đọc mã nguồn */
    public function source(string $repo, string $path, string $commit): ?string;

    /** Tải artifact (.zip) thẳng ra file */
    public function download(string $repo, int $artifact, string $path): void;
}
