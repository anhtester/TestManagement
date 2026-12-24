<?php

namespace App\Auth;

use GuzzleHttp\RequestOptions;
use Laravel\Socialite\Two\GitlabProvider;

/** Đăng nhập GitLab. Bản của Socialite còn gọi API v3, GitLab đã bỏ từ lâu: đọc hồ sơ bằng v4, token đặt ở header. */
class GitLabLogin extends GitlabProvider
{
    /**
     * @param  string  $token
     * @return array<string, mixed>
     */
    protected function getUserByToken($token)
    {
        $response = $this->getHttpClient()->get($this->host.'/api/v4/user', [
            RequestOptions::HEADERS => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
        ]);

        return (array) json_decode((string) $response->getBody(), true);
    }
}
