<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ai duyệt test case và duyệt phiên bản nào; ticket gắn mốc release; điểm chưa rõ có người trả lời (rà tính năng 23-12-2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->after('review_status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->unsignedInteger('approved_version')->nullable()->after('reviewed_at'); // phiên bản được duyệt gần nhất
            $table->string('review_note', 2000)->nullable()->after('approved_version');    // lý do trả về
        });
        Schema::table('work_items', fn (Blueprint $table) => $table->foreignId('milestone_id')->nullable()->after('module_id')->constrained()->nullOnDelete());
        Schema::table('module_notes', fn (Blueprint $table) => $table->foreignId('assignee_id')->nullable()->after('status_note')->constrained('users')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('module_notes', fn (Blueprint $table) => $table->dropConstrainedForeignId('assignee_id'));
        Schema::table('work_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('milestone_id'));
        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['reviewed_at', 'approved_version', 'review_note']);
        });
    }
};
