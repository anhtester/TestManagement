<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Dọn ảnh đại diện mồ côi: file trong avatars/ không còn tài khoản nào dùng.
 * Bình thường đổi / xoá ảnh, xoá tài khoản đã xoá file ngay (AvatarController, User::booted);
 * lệnh này là lớp dự phòng khi một lần xoá file thất bại, để đĩa không đọng rác lâu dài.
 * Bỏ qua file mới hơn --min-age phút: ảnh vừa ghi lên đĩa có thể chưa kịp lưu vào database.
 */
#[Signature('avatars:prune {--min-age=60 : Chỉ xoá file cũ hơn số phút này} {--dry-run : Chỉ liệt kê, không xoá}')]
#[Description('Xoá ảnh đại diện không còn tài khoản nào dùng')]
class PruneOrphanAvatars extends Command
{
    public function handle(): int
    {
        $disk = Storage::disk(config('uploads.disk'));
        $inUse = User::query()->whereNotNull('avatar_path')->pluck('avatar_path')->flip();
        $cutoff = now()->subMinutes((int) $this->option('min-age'))->getTimestamp();
        $removed = 0;

        foreach ($disk->files('avatars') as $path) {
            if ($inUse->has($path) || $disk->lastModified($path) > $cutoff) {
                continue;
            }

            if (! $this->option('dry-run')) {
                $disk->delete($path);
            }

            $this->line(($this->option('dry-run') ? '[dry-run] ' : '').$path);
            $removed++;
        }

        $this->info("Ảnh mồ côi: {$removed}");

        return self::SUCCESS;
    }
}
