<?php

namespace App\Background;

use App\Backup\DatabaseUpgrade;
use App\Support\Installer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Việc chạy nền (docs/PLAN.md mục 8), khai một chỗ cho cả hai cách chạy:
 * - Cron của máy chủ gọi `schedule:run` mỗi phút (routes/console.php).
 * - Không có cron: trình duyệt của người đang mở hệ thống gọi ngầm `POST /background/run` mỗi phút, việc nào tới hạn thì chạy
 *   ngay trong lần gọi đó. Nhờ vậy cài trên cPanel xong là chạy, không phải gõ lệnh. Có cron thì cách này tự đứng yên.
 */
class BackgroundTasks
{
    /**
     * Tên việc => lệnh, giờ cron xét tới việc đó, số phút giữa hai lần chạy. Việc mỗi ngày không hẹn một giờ cố định: máy tắt đúng
     * giờ đó (Docker trên máy cá nhân) thì ngày nào cũng lỡ. Cron xét 5 phút một lần, đủ một ngày từ lần trước mới chạy.
     */
    public const TASKS = [
        // ảnh đại diện mồ côi
        'avatars' => ['command' => 'avatars:prune', 'cron' => '*/5 * * * *', 'minutes' => 1440],
        // xoá vĩnh viễn mục trong thùng rác quá 30 ngày (chỉ giữ ID)
        'trash' => ['command' => 'trash:purge', 'cron' => '*/5 * * * *', 'minutes' => 1440],
        // báo chủ token API, runner khi token sắp hết hạn hoặc vừa hết hạn
        'tokens' => ['command' => 'tokens:remind', 'cron' => '*/5 * * * *', 'minutes' => 1440],
        // kết thúc job của agent đã mất kết nối hoặc quá hạn, xoá nhật ký chạy cũ
        'jobs' => ['command' => 'jobs:sweep', 'cron' => '*/5 * * * *', 'minutes' => 5],
        // bản sửa trên web → repo skills: có mục đang chờ thì gọi workflow của repo kéo về
        'web_sync' => ['command' => 'repo:sync-web', 'cron' => '*/5 * * * *', 'minutes' => 5],
        // Chat AI: đọc trả lời của agent trên GitHub, xong thì báo người gửi lệnh. Đặt trước hàng đợi để tin đi luôn trong phút đó
        'chat' => ['command' => 'chat:poll', 'cron' => '* * * * *', 'minutes' => 1],
        // thông báo ra email / Telegram / Slack nằm trong hàng đợi database: xử lý hết rồi thoát (shared hosting không có
        // worker; VPS chạy queue:work riêng thì việc này chỉ thấy hàng đợi trống). sleep=0: hàng đợi trống thì thoát ngay, không chờ 3 giây
        'queue' => ['command' => 'queue:work --stop-when-empty --max-time=50 --tries=1 --sleep=0 --memory=512', 'cron' => '* * * * *', 'minutes' => 1],
        // nối Telegram: đọc lệnh /start <mã> của người vừa bấm Start trong bot, chỉ khi có người đang chờ nối
        'telegram' => ['command' => 'telegram:link', 'cron' => '* * * * *', 'minutes' => 1],
        // issue của Jira, GitLab, GitHub ↔ ticket
        'issues' => ['command' => 'issues:sync', 'cron' => '*/5 * * * *', 'minutes' => 5],
        // kết quả automation từ GitHub Actions, GitLab CI. Đặt cuối: tải artifact có thể lâu, việc khác chạy trước
        'github' => ['command' => 'automation:fetch', 'cron' => '*/5 * * * *', 'minutes' => 5],
    ];

    private const BEAT = 'background:web-beat';

    private const FORCE = 'background:force';

    private static bool $running = false;

    /** Đang chạy việc nền trong một lần gọi web: nhật ký ghi là hệ thống làm, không phải người đang mở trang */
    public static function running(): bool
    {
        return self::$running;
    }

    /**
     * Khai lịch cho cron. Bình thường mỗi việc một tiến trình riêng: việc này treo hay tốn bộ nhớ thì việc khác vẫn chạy.
     * Hosting khoá proc_open thì không mở được tiến trình con, mọi việc sẽ lặng lẽ không chạy: chạy ngay trong tiến trình cron.
     */
    public static function schedule(Schedule $schedule, bool $spawn): void
    {
        // vừa chép bản mới lên mà Admin chưa bấm Nâng cấp: mã mới không được chạy trên database cũ
        $held = fn (): bool => DatabaseUpgrade::pending() !== [];

        foreach (self::TASKS as $name => $task) {
            $ready = fn (): bool => $task['minutes'] < 1440 || self::due($name);

            if (! $spawn) {
                $schedule->call(fn () => self::attempt($name))->cron($task['cron'])->name("background:{$name}")->withoutOverlapping(30)->skip($held)->when($ready);

                continue;
            }

            $schedule->command($task['command'])->cron($task['cron'])->withoutOverlapping(30)->skip($held)->when($ready)
                ->onSuccess(fn () => self::record($name, true))
                ->onFailure(fn () => self::record($name, false));
        }
    }

    /** Admin bấm Chạy ngay: lần gọi kế tiếp chạy hết mọi việc, kể cả khi đã có cron */
    public static function force(): void
    {
        Cache::put(self::FORCE, true, 600);
    }

    /** @return list<string> việc vừa chạy */
    public static function run(): array
    {
        if (Installer::active() || (Installer::cronRunning() && ! Cache::has(self::FORCE))) {
            return [];
        }

        $lock = Cache::lock('background:run', 900);

        if (! $lock->get()) {
            return []; // người khác đang mở trang và lần gọi của họ đang chạy
        }

        // người dùng đóng tab giữa chừng thì việc đang làm vẫn phải xong
        ignore_user_abort(true);
        set_time_limit(600);
        self::$running = true;

        try {
            $force = (bool) Cache::pull(self::FORCE);
            Cache::forever(self::BEAT, now()->getTimestamp());
            $due = array_keys(array_filter(self::TASKS, fn (array $task, string $name) => $force || self::due($name), ARRAY_FILTER_USE_BOTH));

            foreach ($due as $name) {
                self::attempt($name);
            }

            return $due;
        } finally {
            self::$running = false;
            $lock->release();
        }
    }

    /** Ghi lần chạy gần nhất, cho trang Quản trị → Chạy nền */
    public static function record(string $name, bool $ok): void
    {
        Cache::forever("background:task:{$name}", ['at' => now()->getTimestamp(), 'ok' => $ok]);
    }

    /** @return array{at: int, ok: bool}|null */
    public static function last(string $name): ?array
    {
        return Cache::get("background:task:{$name}");
    }

    /** cron: máy chủ tự chạy cả ngày; browser: chạy khi có người mở hệ thống; off: chưa chạy lần nào gần đây */
    public static function mode(): string
    {
        $beat = Cache::get(self::BEAT);

        return match (true) {
            Installer::cronRunning() => 'cron',
            is_int($beat) && $beat >= now()->subMinutes(15)->getTimestamp() => 'browser',
            default => 'off',
        };
    }

    private static function due(string $name): bool
    {
        $last = self::last($name);

        // trừ vài giây: trình duyệt gọi mỗi 60 giây nhưng không đúng từng giây
        return $last === null || now()->getTimestamp() - $last['at'] >= self::TASKS[$name]['minutes'] * 60 - 5;
    }

    /** Một việc hỏng không được chặn việc sau */
    private static function attempt(string $name): void
    {
        // ghi trước khi chạy: hosting cắt ngang lần gọi quá lâu thì phút sau không lặp lại ngay việc đó
        self::record($name, false);

        try {
            $code = Artisan::call(self::TASKS[$name]['command']);
            $code === 0 || throw new RuntimeException("Việc nền {$name} kết thúc với mã {$code}");
            self::record($name, true);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
