<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kết quả automation do CI gửi về: JUnit, Playwright JSON, Allure (docs/PLAN.md mục 4, hạng mục 9). Tách khỏi lần chạy tay. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedInteger('next_automation_number')->default(1)->after('next_job_number'); // CRM-A1, CRM-A2… chỉ tăng
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('external_code', 120)->nullable();  // mã lần chạy trên CI: nhiều file cùng mã gộp vào một lần chạy
            $table->string('name');
            $table->string('platform', 10)->nullable();
            $table->string('format', 20);                      // junit | playwright | allure
            $table->string('branch')->nullable();
            $table->string('commit', 64)->nullable();
            $table->string('build')->nullable();
            $table->string('environment', 500)->nullable();
            $table->string('ci_url', 500)->nullable();
            $table->timestamp('started_at');
            $table->unsignedBigInteger('duration_ms')->default(0);
            $table->string('source', 10)->default('web');      // web | api
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('deleted_via_token_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->unique(['project_id', 'number']);
            $table->unique(['project_id', 'external_code']);
            $table->index(['project_id', 'started_at']);
        });

        Schema::create('automation_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            // nối về test case theo mã (testId = TC ID), không theo id: test case nhập sau vẫn khớp với kết quả đã có
            $table->string('tc_key', 60)->nullable();
            $table->char('test_hash', 40);                     // file + tên test + trình duyệt + TC ID
            $table->string('title', 500);
            $table->string('file', 500)->nullable();
            $table->string('variant', 100)->nullable();        // chromium, Android…
            $table->string('result', 10);                      // pass | fail | skipped
            $table->unsignedSmallInteger('retries')->default(0);
            $table->boolean('is_flaky')->default(false);       // fail rồi pass ngay trong lần chạy này
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error')->nullable();
            $table->unique(['automation_run_id', 'test_hash']);
            $table->index('tc_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_results');
        Schema::dropIfExists('automation_runs');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('next_automation_number'));
    }
};
