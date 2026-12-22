<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đợt 3 (chạy test, tham khảo TestRail, Xray):
 * - thời gian chạy từng test case, đo trên web hoặc agent gửi qua API;
 * - danh sách môi trường / trình duyệt / thiết bị của dự án, để tạo một lượt nhiều lần chạy theo cấu hình.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_results', function (Blueprint $table) {
            $table->unsignedInteger('duration_seconds')->nullable()->after('executed_at');
        });

        Schema::create('run_environments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);                       // environment | browser | device
            $table->string('name', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'kind', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('run_environments');
        Schema::table('test_results', fn (Blueprint $table) => $table->dropColumn('duration_seconds'));
    }
};
