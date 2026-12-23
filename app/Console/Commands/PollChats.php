<?php

namespace App\Console\Commands;

use App\AiChat\ChatService;
use App\Models\AiChat;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Chạy nền mỗi phút, chỉ hỏi GitHub về hội thoại đang chờ agent. Dự án đã lưu trữ thì không hỏi. */
#[Signature('chat:poll')]
#[Description('Đọc trả lời của agent trong Chat AI và báo cho người đã gửi lệnh')]
class PollChats extends Command
{
    /** Hết chừng này giây thì để phần còn lại cho phút sau: việc nền khác còn phải chạy */
    private const MAX_SECONDS = 40;

    public function handle(ChatService $chats): int
    {
        $stop = now()->addSeconds(self::MAX_SECONDS);
        // hội thoại lâu chưa đọc nhất đi trước, để không hội thoại nào bị bỏ quên
        $waiting = AiChat::query()->whereNotNull('waiting_since')->whereHas('project')->with('project')->orderBy('synced_at')->orderBy('id')->get();

        foreach ($waiting as $chat) {
            if (now()->gte($stop)) {
                break;
            }

            // một hội thoại hỏng không được chặn hội thoại khác
            $error = rescue(fn () => $chats->sync($chat), 'failed');
            $this->info("{$chat->project->code} #{$chat->issue_number}: ".($error ?? 'đã đọc'));
        }

        return self::SUCCESS;
    }
}
