<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Job không chỉ chạy test: retest một bug, review test case của một module (rà tính năng 23-12-2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_jobs', function (Blueprint $table) {
            $table->foreignId('work_item_id')->nullable()->after('test_run_id')->constrained()->nullOnDelete();
            $table->foreignId('module_id')->nullable()->after('work_item_id')->constrained()->nullOnDelete();
            $table->string('platform', 10)->nullable()->after('module_id'); // nền tảng của bug hoặc của phần test case được review
        });
    }

    public function down(): void
    {
        Schema::table('agent_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_item_id');
            $table->dropConstrainedForeignId('module_id');
            $table->dropColumn('platform');
        });
    }
};
