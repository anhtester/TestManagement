<?php

namespace App\Notify;

use App\Models\SystemSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Telegram Bot API, chỉ gọi ra ngoài bằng HTTP (không cần webhook, chạy được trên shared hosting):
 * getMe kiểm token, sendMessage gửi tin, getUpdates đọc lệnh /start <mã> để nối tài khoản.
 */
class Telegram
{
    public function __construct(private ?string $token = null) {}

    public static function fromSettings(): self
    {
        return new self(SystemSetting::secret('telegram.token'));
    }

    /** @return array{id: int, username: string, first_name?: string} */
    public function me(): array
    {
        $me = $this->call('getMe');

        return ['id' => (int) ($me['id'] ?? 0), 'username' => (string) ($me['username'] ?? ''), 'first_name' => (string) ($me['first_name'] ?? '')];
    }

    public function send(string $chatId, string $html): void
    {
        $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function updates(int $offset): array
    {
        return array_values($this->call('getUpdates', ['offset' => $offset, 'timeout' => 0, 'allowed_updates' => ['message']]));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<mixed>
     */
    private function call(string $method, array $params = []): array
    {
        if ($this->token === null || $this->token === '') {
            throw new NotifyError('token_invalid');
        }

        $base = rtrim((string) config('services.telegram.api'), '/');

        try {
            /** @var Response $res */
            $res = Http::timeout(15)->acceptJson()->post("{$base}/bot{$this->token}/{$method}", $params);
        } catch (ConnectionException) {
            throw new NotifyError('connection');
        }

        if ($res->successful() && $res->json('ok') === true) {
            return (array) $res->json('result');
        }

        throw new NotifyError(match ($res->status()) {
            401, 404 => 'token_invalid',
            400, 403 => 'chat_blocked',
            default => 'failed',
        }, (string) $res->json('description', ''));
    }

    /** Chữ đưa vào tin HTML của Telegram */
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
