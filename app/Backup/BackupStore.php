<?php

namespace App\Backup;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Các bản sao lưu ở storage/app/private/backups: ngoài webroot, không vào git, chỉ Admin tải được. */
class BackupStore
{
    private const DIR = 'backups';

    /** Tên file do hệ thống đặt; mọi tên khác đều bị từ chối, nên không trỏ ra ngoài thư mục được */
    private const NAME = '/^backup_[A-Za-z0-9_-]+_\d{4}-\d{2}-\d{2}_\d{6}\.sql$/D';

    /**
     * Mới nhất trước.
     *
     * @return list<array{name: string, size: int, created_at: string}>
     */
    public function all(): array
    {
        $rows = [];

        foreach ($this->disk()->files(self::DIR) as $path) {
            if (preg_match(self::NAME, basename($path)) === 1) {
                $rows[] = [
                    'name' => basename($path), 'size' => $this->disk()->size($path),
                    'created_at' => now()->setTimestamp($this->disk()->lastModified($path))->toIso8601String(),
                ];
            }
        }

        usort($rows, fn ($a, $b) => [$b['created_at'], $b['name']] <=> [$a['created_at'], $a['name']]);

        return $rows;
    }

    /** Tạo bản sao lưu, trả về tên file; null khi đang có người khác tạo */
    public function create(): ?string
    {
        $name = Cache::lock('database-backup', 900)->get(function (): string {
            $database = preg_replace('/[^A-Za-z0-9_-]+/', '', basename(DB::connection()->getDatabaseName(), '.sqlite')) ?: 'database';
            $at = now()->setTimezone((string) config('app.local_timezone'));

            do { // hai bản trong cùng một giây: bản sau lấy giây kế tiếp
                $name = "backup_{$database}_".$at->format('Y-m-d_His').'.sql';
                $at = $at->addSecond();
            } while ($this->path($name) !== null);

            $partial = self::DIR."/{$name}.partial";
            $this->disk()->makeDirectory(self::DIR);

            try {
                (new DatabaseDump)->write($this->disk()->path($partial));
                $this->disk()->move($partial, self::DIR."/{$name}");
            } finally {
                $this->disk()->delete($partial); // lỗi giữa chừng: không để lại file dở trông như bản dùng được
            }

            return $name;
        });

        return is_string($name) ? $name : null;
    }

    public function path(string $name): ?string
    {
        $path = self::DIR."/{$name}";

        return preg_match(self::NAME, $name) === 1 && $this->disk()->exists($path) ? $path : null;
    }

    public function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
