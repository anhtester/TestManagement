<?php

namespace App\Auth;

use GuzzleHttp\RequestOptions;
use Illuminate\Support\Arr;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

/**
 * Đăng nhập Microsoft (Entra ID, Microsoft 365). Luôn đi qua đúng một tenant Admin đã khai: quản trị viên của tenant bất kỳ đặt được
 * email của người khác cho tài khoản mình, nên không dùng địa chỉ chung "common" để khớp tài khoản theo email.
 */
class MicrosoftLogin extends AbstractProvider implements ProviderInterface
{
    /** Mã tenant (GUID) hoặc tên miền của tổ chức; common, organizations, consumers không có dấu chấm nên không lọt */
    public const TENANT = '/^([0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}|[a-z0-9-]+(\.[a-z0-9-]+)+)$/i';

    /** @var list<string> */
    protected $scopes = ['openid', 'profile', 'email', 'User.Read'];

    protected $scopeSeparator = ' ';

    private string $tenant = '';

    public function setTenant(string $tenant): static
    {
        $this->tenant = $tenant;

        return $this;
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->endpoint('authorize'), $state);
    }

    protected function getTokenUrl(): string
    {
        return $this->endpoint('token');
    }

    /**
     * @param  string  $token
     * @return array<string, mixed>
     */
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get('https://graph.microsoft.com/v1.0/me', [
            RequestOptions::QUERY => ['$select' => 'id,displayName,mail,userPrincipalName'],
            RequestOptions::HEADERS => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
        ]);

        return (array) json_decode((string) $response->getBody(), true);
    }

    /** @param  array<string, mixed>  $user */
    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            'id' => Arr::get($user, 'id'),
            'name' => Arr::get($user, 'displayName'),
            'nickname' => Arr::get($user, 'userPrincipalName'),
            'email' => Arr::get($user, 'mail') ?: Arr::get($user, 'userPrincipalName'),
        ]);
    }

    private function endpoint(string $name): string
    {
        return 'https://login.microsoftonline.com/'.rawurlencode($this->tenant)."/oauth2/v2.0/{$name}";
    }
}
