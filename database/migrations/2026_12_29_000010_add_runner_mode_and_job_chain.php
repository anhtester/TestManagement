<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project Manager chọn AI chạy bằng tài khoản nào: của từng người, tài khoản chung, hay cả hai; hết hạn mức thì job tự chuyển
 * sang tài khoản kế tiếp (người dùng yêu cầu 29-12-2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('runner_mode', 10)->default('any')->after('bug_auto_assign'); // any | own | shared (Runner::MODES)
        });
        Schema::table('agent_jobs', function (Blueprint $table) {
            $table->string('on_limit', 10)->default('stop')->after('timeout_minutes'); // next | stop: job cũ giữ cách cũ
            $table->foreignId('previous_id')->nullable()->after('on_limit')->constrained('agent_jobs')->nullOnDelete(); // job hết hạn mức mà job này làm tiếp
        });
    }

    public function down(): void
    {
        Schema::table('agent_jobs', fn (Blueprint $table) => $table->dropConstrainedForeignId('previous_id'));
        Schema::table('agent_jobs', fn (Blueprint $table) => $table->dropColumn('on_limit'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('runner_mode'));
    }
};
