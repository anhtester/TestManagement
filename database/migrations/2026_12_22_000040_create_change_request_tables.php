<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Change request: ticket thay đổi, requirement bị đổi, test case phải xử lý (docs/PLAN.md mục 4, hạng mục 2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('work_item_id')->nullable()->constrained()->nullOnDelete(); // ticket nguồn trong hệ thống
            $table->string('code', 100);                      // mã ticket: PO-2026-08-18, CRM-812; mỗi module một impact report
            $table->string('title', 500);
            $table->date('changed_on')->nullable();
            $table->mediumText('description')->nullable();
            $table->string('source', 10)->default('web');     // web | import
            $table->string('source_file')->nullable();
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('deleted_via_token_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->index(['project_id', 'code']);
        });

        Schema::create('change_request_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_request_id')->constrained()->cascadeOnDelete();
            $table->string('req_key', 60);
            $table->string('kind', 10);                       // added | changed | removed | unverified
            $table->unique(['change_request_id', 'req_key']);
        });

        Schema::create('change_request_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_request_id')->constrained()->cascadeOnDelete();
            $table->string('tc_key', 60)->nullable();         // trống khi việc là viết test case mới
            $table->string('action', 10);                     // review | deprecate | create
            $table->text('requirements')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedInteger('case_version')->nullable(); // phiên bản lúc bị đánh dấu: có bản mới hơn là đã sửa
            $table->string('status', 10)->default('open');    // open | done | skipped
            $table->string('note', 1000)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->index(['tc_key', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('change_request_cases');
        Schema::dropIfExists('change_request_requirements');
        Schema::dropIfExists('change_requests');
    }
};
