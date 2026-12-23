<?php

namespace App\Console\Commands;

use App\Notify\TelegramLink;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Trang Cài đặt → Thông báo tự hỏi lại khi đang mở; lệnh này để đóng trang rồi mới bấm Start vẫn nối được. */
#[Signature('telegram:link')]
#[Description('Nối Telegram cho người vừa bấm Start trong bot')]
class LinkTelegram extends Command
{
    public function handle(): int
    {
        // Telegram đang lỗi mạng thì phút sau hỏi lại, không tính là việc hỏng
        $linked = TelegramLink::pending() ? rescue(fn () => TelegramLink::poll(), 0) : 0;
        $this->info("Đã nối: {$linked}");

        return self::SUCCESS;
    }
}
