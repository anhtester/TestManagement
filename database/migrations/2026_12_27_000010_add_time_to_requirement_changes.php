<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Giờ của dòng Nhật ký Thay đổi, khi tài liệu có ghi sau ngày ("21-09-2026 14:30"). Không nằm trong vân tay của dòng. */
    public function up(): void
    {
        Schema::table('requirement_changes', function (Blueprint $table) {
            $table->string('changed_time', 8)->nullable()->after('changed_on');
        });
    }

    public function down(): void
    {
        Schema::table('requirement_changes', function (Blueprint $table) {
            $table->dropColumn('changed_time');
        });
    }
};
