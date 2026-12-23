<?php

namespace App\Console\Commands;

use App\AiChat\WebSync;
use App\Models\AiChatSetting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Chạy nền mỗi 5 phút, chỉ xem dự án đã bật tự đưa bản sửa trên web về repo. */
#[Signature('repo:sync-web')]
#[Description('Gọi workflow của repo skills kéo bản sửa trên web về, khi có mục đang chờ')]
class SyncWebEdits extends Command
{
    public function handle(WebSync $sync): int
    {
        $settings = AiChatSetting::query()->where('kind', 'skills')->where('sync_web', true)->whereHas('project')->with(['project', 'editor'])->get();

        foreach ($settings as $setting) {
            // một dự án hỏng không được chặn dự án khác
            rescue(fn () => $sync->check($setting));
            $this->info("{$setting->project->code}: {$setting->web_pending} mục chờ".($setting->web_error === null ? '' : ", lỗi {$setting->web_error}"));
        }

        return self::SUCCESS;
    }
}
