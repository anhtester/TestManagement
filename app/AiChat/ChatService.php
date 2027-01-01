<?php

namespace App\AiChat;

use App\Ingest\SecretScanner;
use App\Models\AiChat;
use App\Models\AiChatMessage;
use App\Models\AiChatSetting;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ChatFinishedNotification;
use App\Support\FailureLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chat AI (docs/AI-CHAT.md): mỗi hội thoại là một issue trên repo skills hoặc repo code của dự án ở GitHub. Tin gửi từ web thành thân issue hoặc
 * comment có @claude; workflow Claude Code trong repo chạy agent, trả lời bằng comment, đẩy nhánh / PR, rồi
 * tm sync push đưa dữ liệu về hệ thống. Server chỉ mở issue và đọc comment: không chạy agent, không giữ khoá AI.
 */
class ChatService
{
    /** Cụm gọi agent của claude-code-action (trigger_phrase mặc định) */
    public const TRIGGER = '@claude';

    /** Workflow mẫu đặt trong repo skills; thiếu thì hệ thống nhắc */
    public const WORKFLOW = '.github/workflows/claude.yml';

    /** Đọc lại GitHub không dày hơn mức này, dù nhiều người cùng mở hội thoại */
    public const SYNC_EVERY = 5;

    /** Gửi rồi mà quá chừng này phút chưa thấy agent trả lời thì nhắc kiểm tra workflow */
    public const NO_REPLY_MINUTES = 3;

    /** Im lặng quá chừng này phút thì thôi chờ và báo người gửi. Dài hơn timeout-minutes (60) của workflow mẫu */
    public const GIVE_UP_MINUTES = 90;

    /** Comment do workflow ghi (GITHUB_TOKEN), khác comment của agent (claude[bot]) */
    private const ACTIONS_BOT = 'github-actions[bot]';

    /** Giây chờ comment báo đang chạy test sau khi agent xong */
    public const CHECKS_GRACE = 30;

    /** Bản nháp của agent (chưa có dòng "Claude finished") đứng yên chừng này phút thì mới coi là câu trả lời cuối */
    public const DRAFT_MINUTES = 15;

    public const MAX_PROMPT = 20000;

    /** @var (callable(string): GitHub)|null */
    private $factory;

    /** @param  (callable(string): GitHub)|null  $factory  test đưa client giả vào đây */
    public function __construct(?callable $factory = null)
    {
        $this->factory = $factory;
    }

    public function client(string $token): GitHub
    {
        return $this->factory ? ($this->factory)($token) : new GitHub($token);
    }

    /**
     * Nối dự án với repo, hoặc sửa repo đã nối ($current). Token để trống thì giữ token cũ. Kiểm thật với GitHub trước khi lưu.
     *
     * @param  'skills'|'code'  $kind
     * @return list<string> cảnh báo (đuôi khoá ai_chat.warn.*): lưu được nhưng agent có thể chưa chạy
     */
    public function configure(Project $project, User $user, string $repo, ?string $branch, ?string $token, string $kind = 'skills', ?AiChatSetting $current = null, bool $syncWeb = false): array
    {
        $kind = $current->kind ?? $kind;
        $others = AiChatSetting::query()->where('project_id', $project->id)->when($current, fn ($q) => $q->whereKeyNot($current->id))->get();

        if ($kind === 'skills' && $others->contains('kind', 'skills')) {
            throw ValidationException::withMessages(['repo' => __('ai_chat.error.one_skills')]);
        }

        $token = $token !== null && $token !== '' ? $token : rescue(fn () => $current?->token, report: false);

        if ($token === null) {
            throw ValidationException::withMessages(['token' => __('ai_chat.error.token_required')]);
        }

        $github = $this->client($token);

        try {
            $login = (string) ($github->user()['login'] ?? '');
            $info = $github->repo($repo);
        } catch (GitHubError $e) {
            throw ValidationException::withMessages([$e->reason === 'not_found' ? 'repo' : 'token' => __('ai_chat.error.'.$e->reason)]);
        }

        // claude-code-action chỉ chạy khi người mở issue / comment có quyền ghi vào repo
        if (isset($info['permissions']) && ! ($info['permissions']['push'] ?? false)) {
            throw ValidationException::withMessages(['token' => __('ai_chat.error.no_write', ['login' => $login])]);
        }

        if (($info['has_issues'] ?? true) === false) {
            throw ValidationException::withMessages(['repo' => __('ai_chat.error.issues_disabled')]);
        }

        $name = (string) ($info['full_name'] ?? $repo);

        if ($others->contains(fn (AiChatSetting $s) => strcasecmp($s->repo, $name) === 0)) {
            throw ValidationException::withMessages(['repo' => __('ai_chat.error.repo_used')]);
        }

        $syncWeb = $syncWeb && $kind === 'skills';
        $warnings = [];

        try {
            if (! $github->hasFile($repo, self::WORKFLOW, $branch)) {
                $warnings[] = 'workflow_missing';
            }

            if ($syncWeb && ! $github->hasFile($repo, '.github/workflows/'.WebSync::WORKFLOW, $branch)) {
                $warnings[] = 'pull_missing';
            }
        } catch (GitHubError) {
            $warnings[] = 'workflow_unknown';
        }

        if (($info['private'] ?? true) === false) {
            $warnings[] = 'public_repo';
        }

        $setting = ($current ?? new AiChatSetting(['project_id' => $project->id, 'kind' => $kind]))->fill([
            'repo' => $name,
            'branch' => $branch,
            'token' => $token,
            'token_hint' => '…'.Str::substr($token, -4),
            'github_login' => $login !== '' ? $login : null,
            'updated_by' => $user->id,
            'sync_web' => $syncWeb,
            // vừa đổi token hay repo: quên lỗi cũ, thử lại từ đầu
            'web_sent' => null, 'web_attempts' => 0, 'web_error' => null,
        ]);
        $setting->save();
        $this->log($project, $user, $current ? 'chat_settings_updated' : 'chat_connected', ['repo' => $setting->repo, 'login' => $login]);

        return $warnings;
    }

    public function disconnect(AiChatSetting $setting, User $user): void
    {
        $setting->delete();
        $this->log($setting->project, $user, 'chat_disconnected', ['repo' => $setting->repo]);
    }

    /** @param  AiChatSetting|null  $setting  repo nhận việc; null = repo skills, không có thì repo đầu tiên */
    public function start(Project $project, User $user, string $prompt, ?AiChatSetting $setting = null): AiChat
    {
        $setting ??= AiChatSetting::query()->where('project_id', $project->id)->orderByRaw("case when kind = 'skills' then 0 else 1 end")->orderBy('id')->first()
            ?? throw ValidationException::withMessages(['body' => __('ai_chat.error.not_connected')]);
        $this->guard($prompt);
        $title = Str::limit((string) Str::of($prompt)->trim()->explode("\n")->first(), 80, '…');

        $issue = $this->call(fn () => $this->client($setting->readToken())->createIssue($setting->repo, $title, $this->compose($prompt, $project, $user, $setting)), $project, $user);

        $now = now(); // một mốc cho cả lần gửi: lệch một giây là tin này bị coi là gửi trước lúc bắt đầu chờ, xong không ai được báo

        return DB::transaction(function () use ($project, $user, $setting, $issue, $title, $prompt, $now): AiChat {
            $chat = AiChat::query()->create([
                'project_id' => $project->id, 'user_id' => $user->id, 'title' => $title, 'repo' => $setting->repo, 'kind' => $setting->kind,
                'issue_number' => (int) $issue['number'], 'last_message_at' => $now, 'waiting_since' => $now, 'synced_at' => $now,
            ]);
            $chat->messages()->create([
                'github_id' => null, 'user_id' => $user->id, 'author' => (string) ($issue['user']['login'] ?? $setting->github_login ?? ''),
                'body' => $prompt, 'posted_at' => $now,
            ]);
            $this->log($chat, $user, 'chat_started', ['issue' => $chat->issue_number, 'prompt' => $this->excerpt($prompt)]);

            return $chat;
        });
    }

    public function send(AiChat $chat, User $user, string $prompt): AiChatMessage
    {
        if ($chat->state !== 'open') {
            throw ValidationException::withMessages(['body' => __('ai_chat.error.closed')]);
        }

        $setting = $this->setting($chat);
        $this->guard($prompt);
        $comment = $this->call(fn () => $this->client($setting->readToken())->comment($chat->repo, $chat->issue_number, $this->compose($prompt, $chat->project, $user, $setting)), $chat, $user);

        $now = now(); // như start()

        return DB::transaction(function () use ($chat, $user, $comment, $prompt, $now): AiChatMessage {
            $locked = AiChat::query()->lockForUpdate()->findOrFail($chat->id);
            // việc nền có thể đã đọc comment này về trước khi ghi xong ở đây
            $message = $chat->messages()->updateOrCreate(['github_id' => (int) $comment['id']], [
                'user_id' => $user->id, 'author' => (string) ($comment['user']['login'] ?? ''), 'is_bot' => false,
                'body' => $prompt, 'posted_at' => $now,
            ]);
            $chat->update(['last_message_at' => $now, 'waiting_since' => $locked->waiting_since ?? $now]);
            $this->log($chat, $user, 'chat_message_sent', ['issue' => $chat->issue_number, 'prompt' => $this->excerpt($prompt)]);

            return $message;
        });
    }

    public function close(AiChat $chat, User $user): void
    {
        $setting = $this->setting($chat);
        $this->call(function () use ($setting, $chat): array {
            $this->client($setting->readToken())->close($chat->repo, $chat->issue_number);

            return [];
        }, $chat, $user);
        $chat->update(['state' => 'closed', 'waiting_since' => null]);
        $this->log($chat, $user, 'chat_closed', ['issue' => $chat->issue_number]);
    }

    /**
     * Đọc trạng thái issue và comment mới về bản sao, agent xong thì báo người gửi. Lỗi GitHub không làm hỏng trang: trả về
     * lý do để hiện cảnh báo. Trang đang mở và việc nền cùng gọi vào đây, nên mỗi lúc một hội thoại chỉ một nơi đọc.
     *
     * @return string|null đuôi khoá ai_chat.error.* khi không đọc được
     */
    public function sync(AiChat $chat, bool $force = false): ?string
    {
        if (! $force && $chat->synced_at?->gt(now()->subSeconds(self::SYNC_EVERY))) {
            return null;
        }

        $lock = Cache::lock("ai-chat:sync:{$chat->id}", 120);

        if (! $lock->get()) {
            return null;
        }

        try {
            $error = $this->read($chat);
            $this->settle($chat, $error);

            return $error;
        } finally {
            $lock->release();
        }
    }

    /** @return string|null đuôi khoá ai_chat.error.* khi không đọc được */
    private function read(AiChat $chat): ?string
    {
        $setting = $this->settingOf($chat);

        if ($setting === null) {
            return 'not_connected';
        }

        try {
            $github = $this->client($setting->readToken());
            $issue = $github->issue($chat->repo, $chat->issue_number);
            $comments = $github->comments($chat->repo, $chat->issue_number);
        } catch (GitHubError $e) {
            $chat->update(['synced_at' => now()]);

            return $e->reason;
        }

        DB::transaction(function () use ($chat, $issue, $comments): void {
            $known = $chat->messages()->whereNotNull('github_id')->get()->keyBy('github_id');
            $links = ['pr_url' => $chat->pr_url, 'branch_url' => $chat->branch_url];
            $last = $chat->last_message_at;

            foreach ($comments as $comment) {
                $id = (int) $comment['id'];
                $posted = Carbon::parse((string) $comment['created_at']);
                $edited = ($comment['updated_at'] ?? null) && $comment['updated_at'] !== $comment['created_at'] ? Carbon::parse((string) $comment['updated_at']) : null;
                $bot = ($comment['user']['type'] ?? '') === 'Bot' || str_ends_with((string) ($comment['user']['login'] ?? ''), '[bot]');
                /** @var AiChatMessage|null $message */
                $message = $known->get($id);

                if ($message?->user_id !== null) {
                    continue; // tin gửi từ web: giữ chữ người dùng gõ, không thay bằng bản có @claude và chân trang
                }

                $values = [
                    'author' => (string) ($comment['user']['login'] ?? ''), 'is_bot' => $bot,
                    'body' => (string) ($comment['body'] ?? ''), 'posted_at' => $posted, 'edited_at' => $edited,
                ];
                $message ? $message->update($values) : $chat->messages()->create(['github_id' => $id, ...$values]);
                $last = $last === null || $posted->gt($last) ? $posted : $last;

                if ($bot) {
                    $links = $this->links($chat->repo, $values['body'], $links);
                }
            }

            $chat->update([
                'state' => ($issue['state'] ?? 'open') === 'closed' ? 'closed' : 'open',
                'last_message_at' => $last, 'synced_at' => now(), ...$links,
            ]);
        });

        return null;
    }

    /** Hội thoại đang chờ mà agent đã xong, báo lỗi hoặc im lặng quá lâu: thôi chờ và báo một lần cho những người đã gửi lệnh */
    private function settle(AiChat $chat, ?string $error): void
    {
        $sent = DB::transaction(function () use ($chat): ?array {
            // khoá dòng: người dùng gửi thêm lệnh đúng lúc này thì lệnh đó không bị coi là đã trả lời
            $row = AiChat::query()->lockForUpdate()->find($chat->id);

            if ($row === null || $row->waiting_since === null) {
                return null;
            }

            $messages = $row->messages()->with('user')->get();
            $outcome = self::outcome($row, $messages);

            if ($outcome === null && $row->state !== 'closed') {
                $last = $messages->map(fn (AiChatMessage $m) => $m->edited_at ?? $m->posted_at)->push($row->waiting_since)->max();

                if ($last->gt(now()->subMinutes(self::GIVE_UP_MINUTES))) {
                    return null;
                }

                $outcome = 'no_reply';
            }

            $since = $row->waiting_since;
            $row->update(['waiting_since' => null]);
            $users = $messages->filter(fn (AiChatMessage $m) => $m->user !== null && $m->posted_at->gte($since))->pluck('user')->unique('id')->values();

            // issue bị đóng khi chưa có trả lời: người đóng đã biết, không báo
            return $outcome === null ? null : [$outcome, $users];
        });

        if ($sent === null) {
            return;
        }

        [$outcome, $users] = $sent;
        $chat->refresh();

        if ($outcome === 'no_reply') {
            FailureLog::record('ai_chat', 'chat_failed', ['reason' => $error ?? 'no_reply'], $chat);
        }

        ChatFinishedNotification::send($chat, $users, $outcome);
    }

    /**
     * Comment của agent có HTML GitHub dùng để trang trí (icon xoay `<img>`, `<details>` thu gọn, `<br>`). Trang
     * không hiện HTML thô, nên đổi về Markdown: bỏ ảnh, tiêu đề `<summary>` thành chữ đậm, bỏ thẻ bọc.
     */
    public static function readable(string $body): string
    {
        $body = preg_replace(['/<!--.*?-->/s', '/<img\b[^>]*>/i'], '', $body) ?? $body;
        $body = preg_replace('/<summary\b[^>]*>\s*(.*?)\s*<\/summary>/is', "**$1**\n\n", $body) ?? $body;
        $body = preg_replace('/<br\s*\/?>/i', "\n", $body) ?? $body;
        $body = preg_replace('/<\/?(details|sub|sup|div|span|p|picture|source)\b[^>]*>/i', '', $body) ?? $body;

        $body = preg_replace('/[ \t]+\n/', "\n", $body) ?? $body;

        return trim(preg_replace("/\n{3,}/", "\n\n", $body) ?? $body);
    }

    /**
     * Trạng thái để hiện cho người dùng, tính từ tin cuối của agent so với tin cuối của người.
     * queued: đã gửi, agent chưa nhận · working · done · failed · no_reply: quá lâu không thấy agent · closed
     *
     * @param  Collection<int, AiChatMessage>  $messages
     */
    public static function status(AiChat $chat, Collection $messages): string
    {
        if ($chat->state === 'closed') {
            return 'closed';
        }

        $ask = self::ask($messages);
        $reply = self::reply($messages);

        if ($reply !== null) {
            return self::outcome($chat, $messages) ?? 'working';
        }

        if ($ask === null) {
            return 'done';
        }

        return $ask->posted_at->lt(now()->subMinutes(self::NO_REPLY_MINUTES)) ? 'no_reply' : 'queued';
    }

    /**
     * Kết quả của lệnh gần nhất, null khi agent chưa trả lời hoặc còn đang làm. Repo code: agent xong rồi workflow còn
     * chạy test, ghi kết quả thành comment có dấu tm-checks, nên phải chờ dấu đó.
     *
     * @param  Collection<int, AiChatMessage>  $messages
     * @return 'done'|'failed'|'tests_failed'|null
     */
    private static function outcome(AiChat $chat, Collection $messages): ?string
    {
        $reply = self::reply($messages);
        $body = $reply?->body;

        if ($reply !== null && $chat->kind === 'code') {
            // chỉ tin dấu ở đầu comment do workflow ghi, không tin chữ trong bài trả lời của agent hay trong log test
            if ($reply->author === self::ACTIONS_BOT && preg_match('/^\s*<!--\s*tm-checks:(running|pass|fail)\s*-->/', $reply->body, $m)) {
                return ['running' => null, 'pass' => 'done', 'fail' => 'tests_failed'][$m[1]];
            }

            // agent vừa xong: chờ một nhịp xem workflow có bắt đầu chạy test không
            if (preg_match('/^\W*Claude finished\b/iu', $reply->body) && ($reply->edited_at ?? $reply->posted_at)->gt(now()->subSeconds(self::CHECKS_GRACE))) {
                return null;
            }
        }

        return match (true) {
            $body === null => null,
            // dòng đầu do claude-code-action viết là chắc nhất: bài trả lời có thể nhắc "2 tests failed", "login is working"
            (bool) preg_match('/^\W*Claude finished\b/iu', $body) => 'done',
            (bool) preg_match('/^\W*Claude encountered an error\b/iu', $body) => 'failed',
            self::draft($reply) => null,
            (bool) preg_match('/\bis working\b|working…|working\.\.\./iu', $body) => null,
            (bool) preg_match('/encountered an error|\bfailed\b/iu', $body) => 'failed',
            default => 'done',
        };
    }

    /**
     * Đang làm, agent tự viết lại comment nhiều lần, có lần ghi "Hoàn thành" trước khi workflow ghi dòng "Claude finished" vài
     * giây. Tin bản đó thì chuông báo xong khi test còn chưa chạy (gặp thật 27-12-2026).
     */
    private static function draft(AiChatMessage $reply): bool
    {
        return ($reply->author === 'claude[bot]' || str_contains($reply->body, '[View job run]('))
            && ($reply->edited_at ?? $reply->posted_at)->gt(now()->subMinutes(self::DRAFT_MINUTES));
    }

    /**
     * Lệnh gần nhất. Người khác viết thẳng trên GitHub mà không gọi agent thì không phải lệnh, không có gì để chờ.
     *
     * @param  Collection<int, AiChatMessage>  $messages
     */
    private static function ask(Collection $messages): ?AiChatMessage
    {
        return $messages->filter(fn (AiChatMessage $m) => ! $m->is_bot && ($m->user_id !== null || str_contains($m->body, self::TRIGGER)))->last();
    }

    /**
     * Trả lời của agent cho lệnh gần nhất.
     *
     * @param  Collection<int, AiChatMessage>  $messages
     */
    private static function reply(Collection $messages): ?AiChatMessage
    {
        $ask = self::ask($messages);
        $reply = $messages->filter(fn (AiChatMessage $m) => $m->is_bot)->last();

        return $reply && (! $ask || $reply->posted_at->gte($ask->posted_at)) ? $reply : null;
    }

    /** Nội dung gửi lên GitHub: @claude, lời người dùng, rồi chân trang cho agent biết dự án, thư mục và người gửi */
    public function compose(string $prompt, Project $project, User $user, AiChatSetting $setting): string
    {
        $folder = 'docs/'.($project->namespace ? $project->namespace.'/' : '');
        $footer = __($setting->kind === 'code' ? 'ai_chat.footer_code' : 'ai_chat.footer', ['project' => "{$project->code} · {$project->name}", 'folder' => $folder, 'user' => $user->name]);
        $branch = $setting->branch ? "\n".__('ai_chat.footer_branch', ['branch' => $setting->branch]) : '';

        return self::TRIGGER.' '.trim($prompt)."\n\n---\n<sub>{$footer}{$branch}</sub>";
    }

    /** Cấu hình của repo mà hội thoại nằm trên đó. Repo skills đổi sang repo khác thì hội thoại cũ vẫn đọc bằng token mới. */
    private function settingOf(AiChat $chat): ?AiChatSetting
    {
        $all = AiChatSetting::query()->where('project_id', $chat->project_id)->get();

        return $all->firstWhere('repo', $chat->repo) ?? ($chat->kind === 'skills' ? $all->firstWhere('kind', 'skills') : null);
    }

    private function setting(AiChat $chat): AiChatSetting
    {
        return $this->settingOf($chat)
            ?? throw ValidationException::withMessages(['body' => __('ai_chat.error.not_connected')]);
    }

    /** Issue nằm trên GitHub, nhiều người đọc được: không cho gửi mật khẩu, token lên đó */
    private function guard(string $prompt): void
    {
        $found = SecretScanner::scan($prompt);

        if ($found !== []) {
            throw ValidationException::withMessages(['body' => __('ai_chat.error.secret', ['hint' => $found[0]['hint']])]);
        }
    }

    /**
     * @param  callable(): array<string, mixed>  $call
     * @return array<string, mixed>
     */
    private function call(callable $call, AiChat|Project $subject, User $user): array
    {
        try {
            return $call();
        } catch (GitHubError $e) {
            FailureLog::record('ai_chat', 'chat_failed', ['reason' => $e->reason], $subject, $user);

            throw ValidationException::withMessages(['body' => __('ai_chat.error.'.$e->reason)]);
        }
    }

    /**
     * Link nhánh / PR agent để lại trong comment; chỉ nhận link của đúng repo này.
     *
     * @param  array{pr_url: string|null, branch_url: string|null}  $links
     * @return array{pr_url: string|null, branch_url: string|null}
     */
    private function links(string $repo, string $body, array $links): array
    {
        $base = preg_quote(rtrim((string) config('services.github.web'), '/').'/'.$repo, '~');

        if (preg_match_all("~{$base}/(?:pull/\d+|compare/[^\s)\]\"'<>]+)~", $body, $m)) {
            $links['pr_url'] = $m[0][count($m[0]) - 1];
        }

        if (preg_match_all("~{$base}/tree/[^\s)\]\"'<>]+~", $body, $m)) {
            $links['branch_url'] = $m[0][count($m[0]) - 1];
        }

        return $links;
    }

    private function excerpt(string $prompt): string
    {
        return Str::limit(SecretScanner::redact($prompt), 2000);
    }

    /** @param  array<string, mixed>  $properties */
    private function log(AiChat|Project $subject, User $user, string $event, array $properties): void
    {
        activity('ai_chat')->causedBy($user)->performedOn($subject)->event($event)->withProperties($properties)->log($event);
    }
}
