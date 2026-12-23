<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Chat AI tự báo khi agent xong (docs/PLAN.md mục 6.5): việc nền chỉ hỏi GitHub về hội thoại đang chờ trả lời. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_chats', function (Blueprint $table) {
            // lúc gửi lệnh đầu tiên chưa được trả lời; null = không chờ gì, hoặc đã báo xong
            $table->timestamp('waiting_since')->nullable()->index()->after('last_message_at');
        });

        // người đã tự chọn loại thông báo theo kênh: nhận "job xong" ở kênh nào thì nhận loại mới ở kênh đó
        $this->eachPrefs(fn (array $kinds): array => in_array('job_finished', $kinds, true) ? [...$kinds, 'chat_finished'] : $kinds);
    }

    public function down(): void
    {
        $this->eachPrefs(fn (array $kinds): array => array_values(array_diff($kinds, ['chat_finished'])));

        Schema::table('ai_chats', function (Blueprint $table) {
            $table->dropIndex(['waiting_since']);
            $table->dropColumn('waiting_since');
        });
    }

    /** @param  callable(list<string>): list<string>  $change */
    private function eachPrefs(callable $change): void
    {
        foreach (DB::table('users')->whereNotNull('channel_prefs')->get(['id', 'channel_prefs']) as $user) {
            $prefs = json_decode((string) $user->channel_prefs, true);

            if (! is_array($prefs)) {
                continue;
            }

            foreach ($prefs as $channel => $values) {
                if (is_array($values['kinds'] ?? null)) {
                    $prefs[$channel]['kinds'] = $change(array_values(array_filter($values['kinds'], is_string(...))));
                }
            }

            DB::table('users')->where('id', $user->id)->update(['channel_prefs' => json_encode($prefs)]);
        }
    }
};
