<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Đồng bộ issue: nhớ ticket người dùng đã gỡ, và id của project bên kia để nhận ra khi project chỉ đổi tên */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issue_links', function (Blueprint $table) {
            // ticket từng nối với issue này rồi bị gỡ: bug đó không tự gửi đi lần nữa. null: chưa gỡ, hoặc gỡ trước khi có cột này
            $table->foreignId('unlinked_work_item_id')->nullable()->after('work_item_id')->constrained('work_items')->nullOnDelete();
        });
        Schema::table('issue_trackers', function (Blueprint $table) {
            // id không đổi khi project, repo bên kia đổi tên hay đổi mã; null: lần đồng bộ tới sẽ tự điền
            $table->string('remote_id', 64)->nullable()->after('target');
        });
    }

    public function down(): void
    {
        Schema::table('issue_trackers', fn (Blueprint $table) => $table->dropColumn('remote_id'));
        Schema::table('issue_links', fn (Blueprint $table) => $table->dropConstrainedForeignId('unlinked_work_item_id'));
    }
};
