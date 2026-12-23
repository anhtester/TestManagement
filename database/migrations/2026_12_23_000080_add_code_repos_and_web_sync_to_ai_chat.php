<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat AI nối thêm repo code (nhiều repo một dự án), và tự đưa bản sửa trên web về repo skills
 * (docs/PLAN.md mục 6.5, 6.6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_chat_settings', function (Blueprint $table) {
            $table->string('kind', 10)->default('skills')->after('project_id'); // skills | code
            $table->boolean('sync_web')->default(false);            // tự đưa bản sửa trên web về repo skills
            $table->unsignedInteger('web_pending')->default(0);     // số mục đang chờ về repo ở lần xem gần nhất
            $table->string('web_seen', 40)->nullable();             // dấu của bộ mục đang chờ, để biết người dùng đã sửa xong chưa
            $table->string('web_sent', 40)->nullable();             // dấu của bộ mục đã gọi workflow
            $table->unsignedTinyInteger('web_attempts')->default(0);
            $table->timestamp('web_checked_at')->nullable();
            $table->timestamp('web_sent_at')->nullable();
            $table->string('web_error', 40)->nullable();            // đuôi khoá ai_chat.web.error.*
        });

        // tạo khoá mới trước: MySQL cần một index cho khoá ngoại project_id thì mới cho bỏ khoá cũ
        Schema::table('ai_chat_settings', fn (Blueprint $table) => $table->unique(['project_id', 'repo']));
        Schema::table('ai_chat_settings', fn (Blueprint $table) => $table->dropUnique(['project_id']));

        Schema::table('ai_chats', fn (Blueprint $table) => $table->string('kind', 10)->default('skills')->after('repo'));
    }

    public function down(): void
    {
        Schema::table('ai_chats', fn (Blueprint $table) => $table->dropColumn('kind'));
        DB::table('ai_chat_settings')->where('kind', 'code')->delete();
        Schema::table('ai_chat_settings', fn (Blueprint $table) => $table->unique('project_id'));
        Schema::table('ai_chat_settings', fn (Blueprint $table) => $table->dropUnique(['project_id', 'repo']));
        Schema::table('ai_chat_settings', fn (Blueprint $table) => $table->dropColumn([
            'kind', 'sync_web', 'web_pending', 'web_seen', 'web_sent', 'web_attempts', 'web_checked_at', 'web_sent_at', 'web_error',
        ]));
    }
};
