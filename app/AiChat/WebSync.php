<?php

namespace App\AiChat;

use App\Ingest\PullService;
use App\Models\AiChatSetting;
use App\Models\User;
use App\Support\FailureLog;

/**
 * Tự đưa bản sửa trên web về repo skills (docs/AI-CHAT.md). Server không ghi vào repo: khi có mục chờ về, nó gọi workflow
 * tm-pull.yml của repo; workflow chạy `tm sync pull`, commit rồi mới báo lại là đã về (ack).
 */
class WebSync
{
    public const WORKFLOW = 'tm-pull.yml';

    /** Cùng một bộ mục mà gọi chừng này lần vẫn chưa về thì thôi: sửa ở cả hai bên, hoặc workflow hỏng */
    public const MAX_ATTEMPTS = 3;

    public const RETRY_MINUTES = 30;

    /** @var (callable(string): GitHub)|null */
    private $factory;

    /** @param  (callable(string): GitHub)|null  $factory  test đưa client giả vào đây */
    public function __construct(private PullService $pull, ?callable $factory = null)
    {
        $this->factory = $factory;
    }

    /** Việc nền gọi định kỳ. Bộ mục còn đổi so với lần xem trước nghĩa là người dùng đang sửa: chờ yên rồi mới gọi, khỏi chạy workflow cho từng lần bấm Lưu. */
    public function check(AiChatSetting $setting): void
    {
        $mark = $this->look($setting);

        if ($mark === null) {
            return;
        }

        if ($mark !== $setting->web_seen) {
            $setting->update(['web_seen' => $mark]);

            return;
        }

        $same = $mark === $setting->web_sent;

        if ($same && $setting->web_sent_at?->gt(now()->subMinutes(self::RETRY_MINUTES))) {
            return;
        }

        if ($same && $setting->web_attempts >= self::MAX_ATTEMPTS) {
            if ($setting->web_error === null) {
                $this->fail($setting, 'stuck', null);
            }

            return;
        }

        $this->dispatch($setting, $mark, $same ? $setting->web_attempts + 1 : 1, null);
    }

    /** Người quản lý bấm Đưa về ngay: không chờ, đếm lại số lần thử. */
    public function now(AiChatSetting $setting, User $user): void
    {
        $mark = $this->look($setting);

        if ($mark !== null) {
            $setting->update(['web_seen' => $mark]);
            $this->dispatch($setting, $mark, 1, $user);
        }
    }

    /** Đếm mục đang chờ về repo; trả dấu của bộ mục đó, null khi không có gì để gọi */
    private function look(AiChatSetting $setting): ?string
    {
        // xem theo quyền của người nối repo; người đó rời dự án thì chờ Project Manager khác lưu lại cấu hình
        $user = $setting->editor;

        if ($user === null || $user->isDisabled() || ! $user->can('update', $setting->project)) {
            $setting->update(['web_checked_at' => now()]);

            if ($setting->web_error !== 'no_editor') {
                $this->fail($setting, 'no_editor', null);
            }

            return null;
        }

        $items = $this->pull->pending($setting->project, $user);
        $setting->update(['web_pending' => count($items), 'web_checked_at' => now()]);

        if ($items === []) {
            $setting->update(['web_seen' => null, 'web_sent' => null, 'web_attempts' => 0, 'web_error' => null]);

            return null;
        }

        return sha1((string) json_encode(array_map(fn (array $i) => [$i['type'], $i['key'], $i['version'], $i['deleted']], $items)));
    }

    private function dispatch(AiChatSetting $setting, string $mark, int $attempt, ?User $by): void
    {
        $setting->update(['web_sent' => $mark, 'web_sent_at' => now(), 'web_attempts' => $attempt]);

        try {
            $github = $this->factory ? ($this->factory)($setting->readToken()) : new GitHub($setting->readToken());
            $branch = $setting->branch ?? (string) ($github->repo($setting->repo)['default_branch'] ?? 'main');
            $github->dispatch($setting->repo, self::WORKFLOW, $branch);
        } catch (GitHubError $e) {
            // mạng hỏng hay GitHub giới hạn số lần gọi thì không tính là một lần thử
            if (in_array($e->reason, ['connection', 'rate_limited'], true)) {
                $setting->update(['web_attempts' => $attempt - 1]);
            }

            // ghi nhật ký một lần cho mỗi loại lỗi, không lặp theo từng lần thử
            if ($setting->web_error !== $e->reason || $by !== null) {
                $this->fail($setting, $e->reason, $by);
            }

            return;
        }

        $setting->update(['web_error' => null]);
        $log = activity('ai_chat')->performedOn($setting->project)->event('chat_web_sync');
        ($by === null ? $log : $log->causedBy($by))->withProperties(['repo' => $setting->repo, 'count' => $setting->web_pending])->log('chat_web_sync');
    }

    private function fail(AiChatSetting $setting, string $reason, ?User $by): void
    {
        $setting->update(['web_error' => $reason]);
        FailureLog::record('ai_chat', 'chat_web_sync_failed', ['repo' => $setting->repo, 'reason' => $reason, 'count' => $setting->web_pending], $setting->project, $by);
    }
}
