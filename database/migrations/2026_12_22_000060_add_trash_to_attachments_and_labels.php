<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đính kèm, evidence, nhãn xoá vào thùng rác 30 ngày như mọi thứ khác (người dùng yêu cầu 22-12-2026: phục hồi sau khi xoá).
 * File thật chỉ bị xoá khi quá hạn (trash:purge).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['attachments', 'labels'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (['attachments', 'labels'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('deleted_by');
                $table->dropSoftDeletes();
            });
        }
    }
};
