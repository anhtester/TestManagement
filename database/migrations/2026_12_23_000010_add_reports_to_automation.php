<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kết quả automation chi tiết hơn (bộ dữ liệu, bước hỏng) và report Allure một file HTML của lần chạy (docs/PLAN.md mục 4.2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automation_results', function (Blueprint $table) {
            $table->string('params', 500)->nullable()->after('variant');         // bộ dữ liệu: "Vai trò: admin"
            $table->string('failure_type', 10)->nullable()->after('result');     // failed: assert sai | broken: script gãy
            $table->string('step', 500)->nullable()->after('error');             // bước hỏng: "Đăng nhập › Bấm Login"
            $table->text('trace')->nullable()->after('step');                    // đầu stack trace
        });

        Schema::table('automation_runs', function (Blueprint $table) {
            $table->foreignId('milestone_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->string('report_url', 500)->nullable()->after('ci_url');      // report nằm ở nơi khác, ví dụ GitHub Pages
            $table->string('report_path')->nullable()->after('report_url');      // bản lưu trong hệ thống
            $table->unsignedBigInteger('report_size')->nullable()->after('report_path');
            $table->timestamp('report_at')->nullable()->after('report_size');
            $table->timestamp('report_pruned_at')->nullable()->after('report_at'); // đã có, nhưng quá hạn giữ nên file bị xoá
        });
    }

    public function down(): void
    {
        Schema::table('automation_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('milestone_id');
            $table->dropColumn(['report_url', 'report_path', 'report_size', 'report_at', 'report_pruned_at']);
        });
        Schema::table('automation_results', fn (Blueprint $table) => $table->dropColumn(['params', 'failure_type', 'step', 'trace']));
    }
};
