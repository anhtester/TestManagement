<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tự lấy kết quả automation từ GitHub Actions (docs/PLAN.md mục 4.4): repo của dự án và các lượt chạy đã xét. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('repo', 140);                      // owner/name
            $table->string('branch', 100)->nullable();        // null = mọi nhánh
            $table->string('workflow', 150)->nullable();      // tên file, ví dụ playwright.yml; null = mọi workflow
            $table->string('artifact', 150)->nullable();      // tên artifact, nhận dấu *; null = tự tìm
            $table->boolean('with_report')->default(true);    // lấy cả report Allure một file HTML
            $table->text('token');                            // fine-grained PAT (Actions: đọc), mã hoá bằng APP_KEY
            $table->string('token_hint', 12);
            $table->string('github_login', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('since');                       // chỉ xét lượt chạy tạo từ lúc này
            $table->timestamp('checked_at')->nullable();
            $table->string('error', 40)->nullable();          // đuôi khoá automation.github.error.*; null = lần hỏi gần nhất ổn
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('automation_fetches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_source_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('run_id');             // mã lượt chạy trên GitHub
            $table->unsignedSmallInteger('attempt');          // chạy lại là một lượt mới
            $table->string('title');
            $table->string('branch')->nullable();
            $table->string('conclusion', 30)->nullable();
            $table->string('url', 500);
            $table->timestamp('ran_at');
            $table->string('status', 10);                     // imported | exists | skipped | failed
            $table->string('reason', 40)->nullable();         // đuôi khoá automation.github.reason.*
            $table->text('message')->nullable();
            $table->foreignId('automation_run_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('kept')->default(0);      // test của dự án này
            $table->unsignedInteger('dropped')->default(0);   // test của dự án khác trong cùng repo
            $table->timestamps();
            $table->unique(['automation_source_id', 'run_id', 'attempt']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_fetches');
        Schema::dropIfExists('automation_sources');
    }
};
