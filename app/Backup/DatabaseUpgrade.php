<?php

namespace App\Backup;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Installer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Chép bản mới lên máy chủ xong, cơ sở dữ liệu có thể còn thiếu bảng, cột. Admin bấm một nút ở /upgrade thay cho lệnh migrate:
 * sao lưu, chạy migration, hỏng thì trả dữ liệu về như trước. Trong lúc còn thiếu, EnsureDatabaseReady giữ mọi trang và API lại.
 */
class DatabaseUpgrade
{
    public function __construct(private readonly BackupStore $backups, private readonly DatabaseRestore $restore) {}

    /**
     * Hỏi thẳng database mỗi lần, không nhớ tạm: khôi phục bản sao lưu cũ là lại thiếu ngay.
     *
     * @return list<string> migration chưa chạy
     */
    public static function pending(): array
    {
        if (Installer::active()) {
            return [];
        }

        try {
            $ran = DB::table((string) config('database.migrations.table', 'migrations'))->pluck('migration')->all();
        } catch (Throwable) {
            return []; // chưa có bảng nào, hoặc database đang tắt: không phải chuyện nâng cấp
        }

        return array_values(array_diff(SqlFile::known(), $ran));
    }

    /**
     * @return string|null tên bản sao lưu tạo trước khi nâng cấp; null: không có gì để làm, hoặc người khác đang làm
     *
     * @throws UpgradeFailed dữ liệu đã trở về như trước
     * @throws RestoreFailed nâng cấp hỏng và hoàn lại cũng hỏng
     */
    public function run(User $by): ?string
    {
        ignore_user_abort(true);
        set_time_limit(0);
        $lock = Cache::lock('database-upgrade', 900);

        if (! $lock->get()) {
            return null;
        }

        try {
            $pending = self::pending();

            return $pending === [] ? null : $this->migrate($by, count($pending));
        } finally {
            $lock->release();
        }
    }

    /**
     * @throws UpgradeFailed
     * @throws RestoreFailed
     */
    private function migrate(User $by, int $count): string
    {
        $backup = null;

        try {
            $backup = $this->backups->create() ?? throw new RuntimeException(__('admin.backups.busy'));
            $code = Artisan::call('migrate', ['--force' => true]);
            $code === 0 || throw new RuntimeException(trim(Artisan::output()));
        } catch (Throwable $e) {
            if ($backup !== null) {
                $this->restore->run($backup, $backup, $by, rollback: true);
            }

            throw new UpgradeFailed($e, $backup);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SystemSetting::forget();
        activity('backup')->causedBy($by)->event('backup_created')->withProperties(['file' => $backup])->log('backup_created');
        activity('backup')->causedBy($by)->event('database_upgraded')->withProperties(['count' => $count, 'file' => $backup])->log('database_upgraded');

        return $backup;
    }
}
