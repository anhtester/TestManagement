<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trả lời comment (người dùng yêu cầu 22-12-2026): chỉ hai cấp, comment cha và các trả lời thụt vào bên dưới.
 * Trả lời một trả lời thì gắn vào comment cha của nó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_item_comments', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('work_item_id')->constrained('work_item_comments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_item_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
