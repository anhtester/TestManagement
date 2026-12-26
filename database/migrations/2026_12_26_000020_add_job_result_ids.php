<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Job chạy đúng những test case được chọn trong lần chạy: một mục, các mục Fail, hoặc cả bộ (người dùng yêu cầu 26-12-2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_jobs', function (Blueprint $table) {
            $table->json('result_ids')->nullable()->after('test_run_id'); // null: mọi mục chưa có kết quả
        });
    }

    public function down(): void
    {
        Schema::table('agent_jobs', fn (Blueprint $table) => $table->dropColumn('result_ids'));
    }
};
