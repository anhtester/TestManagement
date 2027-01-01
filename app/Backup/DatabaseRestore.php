<?php

namespace App\Backup;

use App\Auth\Sso;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\FailureLog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Đưa cả cơ sở dữ liệu về một bản sao lưu. MySQL không hoàn tác được lệnh tạo, xoá bảng, nên:
 * - Luôn có sẵn một bản sao lưu an toàn vừa tạo; nạp hỏng thì nạp lại bản đó.
 * - Đang nạp thì có file đánh dấu, EnsureDatabaseReady giữ mọi yêu cầu khác ở trang chờ.
 * - Hosting cắt ngang lần gọi quá lâu: file đánh dấu còn đó nhưng không ai giữ khoá, yêu cầu kế tiếp làm tiếp từ bảng đang dở.
 *
 * @phpstan-type State array{file: string, safety: string, offset: int, rollback: bool, by: int|null, email: string|null, done: bool, failed: string|null}
 */
class DatabaseRestore
{
    private const MARKER = 'restore.json';

    /** @var resource|null */
    private $handle = null;

    public function __construct(private readonly BackupStore $backups) {}

    public static function running(): bool
    {
        return is_file(self::marker());
    }

    /** Bản sao lưu phải nhập tay khi cả bản an toàn cũng nạp hỏng; null: chưa đến mức đó */
    public static function stuck(): ?string
    {
        $state = json_decode((string) @file_get_contents(self::marker()), true);

        return is_array($state) && $state['failed'] !== null ? $state['safety'] : null;
    }

    /** Nơi có dữ liệu mã hoá bằng APP_KEY, ngoài system_settings */
    private const ENCRYPTED = ['users' => 'two_factor_secret', 'user_channels' => 'address', 'issue_trackers' => 'token', 'automation_sources' => 'token', 'ai_chat_settings' => 'token'];

    /** Dữ liệu vừa nạp được mã hoá bằng APP_KEY khác, tức là bản sao lưu của máy chủ khác: khoá đã lưu không dùng lại được */
    public static function otherKey(): bool
    {
        $values = array_map(fn (string $table, string $column): mixed => rescue(fn () => DB::table($table)->whereNotNull($column)->value($column), report: false), array_keys(self::ENCRYPTED), self::ENCRYPTED);
        $values = [...$values, ...rescue(fn () => DB::table('system_settings')->whereIn('key', ['mail.password', 'telegram.token', 'recaptcha.secret', ...array_map(fn (string $p): string => "sso.{$p}.secret", Sso::PROVIDERS)])->pluck('value')->all(), [], report: false)];

        foreach (array_filter($values, is_string(...)) as $value) {
            try {
                Crypt::decryptString($value);
            } catch (DecryptException) {
                return true;
            }
        }

        return false;
    }

    /** @return 'foreign'|'incomplete'|'newer'|null */
    public function problem(string $name): ?string
    {
        return $this->file($name)->problem();
    }

    /**
     * @param  string  $safety  bản sao lưu của dữ liệu hiện tại
     * @param  bool  $rollback  hoàn lại sau khi nâng cấp hỏng: không ghi nhật ký khôi phục, không đăng xuất ai
     *
     * @throws RestoreFailed
     */
    public function run(string $name, string $safety, ?User $by = null, bool $rollback = false): void
    {
        $this->lock('c+') || throw new RestoreFailed(new RuntimeException('Đang có một lần khôi phục khác.'), true);
        $this->work(['file' => $name, 'safety' => $safety, 'offset' => 0, 'rollback' => $rollback, 'by' => $by?->id, 'email' => $by?->email, 'done' => false, 'failed' => null]);
    }

    /** Làm tiếp lần khôi phục bị cắt ngang. false: người khác đang làm, hoặc đã hỏng hẳn */
    public function resume(): bool
    {
        if (! $this->lock('r+')) {
            return false;
        }

        $state = json_decode((string) stream_get_contents($this->handle, offset: 0), true);

        if (! is_array($state)) { // bị cắt ngay lúc tạo file đánh dấu: chưa đụng vào dữ liệu
            $this->release();

            return true;
        }

        if ($state['failed'] !== null) {
            $this->unlock();

            return false;
        }

        try {
            /** @var State $state */
            $state['done'] ? $this->release() : $this->work($state);
        } catch (RestoreFailed $e) {
            report($e);

            return $e->rolledBack;
        }

        return true;
    }

    /** @param  State  $state */
    private function work(array $state): void
    {
        ignore_user_abort(true);
        set_time_limit(0);

        try {
            $this->load($state);
        } catch (Throwable $e) {
            $this->fallBack($state, $e);
        }

        $this->finish($state);
        $this->release();
    }

    /**
     * @param  State  $state
     *
     * @throws RestoreFailed
     */
    private function fallBack(array $state, Throwable $cause): never
    {
        $target = $state['file'];

        try {
            if ($target === $state['safety']) {
                throw $cause;
            }

            $state = [...$state, 'file' => $state['safety'], 'offset' => 0, 'rollback' => true];
            $this->load($state);
        } catch (Throwable $e) {
            $this->save([...$state, 'failed' => $e->getMessage()]);
            $this->unlock();

            throw new RestoreFailed($e, false);
        }

        $this->finish($state);
        $this->release();
        FailureLog::record('backup', 'backup_restore_failed', ['file' => $target, 'reason' => FailureLog::reason($cause)], by: $this->user($state));

        throw new RestoreFailed($cause, true);
    }

    /** @param  State  $state */
    private function load(array &$state): void
    {
        $file = $this->file($state['file']);
        $db = DB::connection();
        $mysql = self::mysql($db);
        $state['offset'] = $mysql ? $state['offset'] : 0; // SQLite ghi index ở cuối file, không làm tiếp theo từng bảng được
        $this->save($state);

        if ($mysql) {
            $db->reconnect(); // kết nối cũ có thể đã đứt, chính vì vậy mà lần nạp trước hỏng
        }

        $pdo = $db->getPdo();
        $before = $mysql
            // làm tiếp từ giữa file thì không chạy lại các câu đầu file: đặt sẵn ở đây, kể cả múi giờ của file cũ
            ? ['SET NAMES utf8mb4', 'SET FOREIGN_KEY_CHECKS = 0', "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'", ...$file->timeZone()]
            : ['PRAGMA foreign_keys = OFF'];
        array_map($pdo->exec(...), $before);

        try {
            if ($state['offset'] === 0) {
                // xoá hết trước: bảng của phiên bản mới hơn không có trong file thì phải mất, để nâng cấp tạo lại được
                foreach ($this->tables($pdo, $mysql) as $table) {
                    $pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', $table).'`');
                }
            }

            foreach ($file->statements($state['offset']) as $at => $sql) {
                // mỗi bảng mở đầu bằng DROP TABLE, làm lại từ đó lúc nào cũng được
                if (str_starts_with($sql, 'DROP TABLE')) {
                    $state['offset'] = $at;
                    $this->save($state);
                }

                $pdo->exec($sql);
            }
        } finally {
            $mysql ? $db->disconnect() : $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    /** @return list<string> */
    private function tables(PDO $pdo, bool $mysql): array
    {
        $sql = $mysql ? "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'" : "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'";

        return array_values(($pdo->query($sql) ?: throw new RuntimeException('Không đọc được danh sách bảng.'))->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Mọi thứ nhớ tạm đều là của dữ liệu cũ.
     *
     * @param  State  $state
     */
    private function finish(array $state): void
    {
        $this->save([...$state, 'done' => true]);
        rescue(fn () => Cache::flush());
        rescue(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
        SystemSetting::forget();

        if ($state['rollback']) {
            return;
        }

        // cùng một số id có thể là người khác ở bản sao lưu: ai cũng phải đăng nhập lại. Phiên nằm trong database thì đã mất theo bảng
        if (config('session.driver') === 'file') {
            array_map(unlink(...), array_filter(glob(config('session.files').'/*') ?: [], is_file(...)));
        }

        rescue(function () use ($state): void {
            $entry = activity('backup')->event('backup_restored')->withProperties(['file' => $state['file'], 'safety_backup' => $state['safety']]);
            ($by = $this->user($state)) && $entry->causedBy($by);
            $entry->log('backup_restored');
        });
    }

    /**
     * Người bấm, nếu trong dữ liệu vừa nạp vẫn là đúng người đó.
     *
     * @param  State  $state
     */
    private function user(array $state): ?User
    {
        return rescue(fn () => User::query()->where('id', $state['by'])->where('email', $state['email'])->first(), report: false);
    }

    private function file(string $name): SqlFile
    {
        $path = $this->backups->path($name) ?? throw new RuntimeException("Không còn file {$name}.");

        return new SqlFile($this->backups->disk()->path($path), self::mysql(DB::connection()));
    }

    private static function mysql(Connection $db): bool
    {
        return in_array($db->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private static function marker(): string
    {
        return Storage::disk('local')->path(self::MARKER);
    }

    /** Khoá theo tiến trình: tiến trình chết thì hệ điều hành tự nhả. Không khoá bằng Cache vì cache có thể nằm trong database đang nạp */
    private function lock(string $mode): bool
    {
        $handle = @fopen(self::marker(), $mode);

        if ($handle === false) {
            if ($mode === 'c+') {
                throw new RestoreFailed(new RuntimeException('Không ghi được vào '.dirname(self::marker())), true);
            }

            return false;
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        $this->handle = $handle;

        return true;
    }

    /** @param  State  $state */
    private function save(array $state): void
    {
        ftruncate($this->handle, 0);
        rewind($this->handle);
        fwrite($this->handle, (string) json_encode($state));
        fflush($this->handle);
    }

    private function unlock(): void
    {
        if ($this->handle !== null) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    private function release(): void
    {
        $this->unlock(); // Windows không xoá được file đang mở
        @unlink(self::marker());
    }
}
