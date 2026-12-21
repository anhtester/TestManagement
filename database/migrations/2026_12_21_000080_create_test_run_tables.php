<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lần chạy test, kết quả từng test case, phần riêng của ticket Bug (docs/PLAN.md mục 5, 5.1), file đang tải lên dở. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedInteger('next_run_number')->default(1)->after('next_work_item_number'); // CRM-R1, CRM-R2… chỉ tăng
        });

        Schema::create('test_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('external_code', 120)->nullable(); // run_1787215085 của repo skills
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('retest_of_id')->nullable()->constrained('test_runs')->nullOnDelete(); // chạy lại từ lần nào
            $table->string('name')->nullable();
            $table->string('platform', 10);                   // mỗi lần chạy một nền tảng
            $table->string('status', 10)->default('open');    // open | done
            $table->string('environment', 500)->nullable();
            $table->string('build')->nullable();
            $table->string('device', 500)->nullable();        // trình duyệt hoặc thiết bị
            $table->string('executor')->nullable();           // "Người thực hiện" ghi trong báo cáo đã nhập
            $table->mediumText('note')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('source', 10)->default('web');     // web | import | ai
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('deleted_via_token_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->unique(['project_id', 'number']);
            $table->unique(['project_id', 'external_code']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('test_case_version')->nullable(); // nội dung test case lúc chấm
            $table->string('result', 10)->nullable();         // pass | fail | blocked | skipped; trống = chưa chạy
            $table->string('failed_step')->nullable();        // "5", "4 · biến thể b"
            $table->text('actual')->nullable();
            $table->text('note')->nullable();
            $table->json('step_results')->nullable();         // {"1": "pass", "2": "fail"}
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->string('source', 10)->default('web');
            $table->string('agent', 50)->nullable();
            $table->timestamps();
            $table->unique(['test_run_id', 'test_case_id']);
            $table->index(['test_case_id', 'executed_at']);
            $table->index(['assignee_id', 'result']);
        });

        Schema::create('bug_details', function (Blueprint $table) {
            $table->foreignId('work_item_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('severity', 10)->nullable();       // critical | major | minor | trivial
            $table->string('resolution', 20)->nullable();     // fixed | wont_fix | duplicate | cannot_reproduce
            $table->foreignId('test_case_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('test_run_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('test_result_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 10)->nullable();
            $table->string('environment', 500)->nullable();
            $table->string('build')->nullable();
            $table->text('steps')->nullable();
            $table->text('expected')->nullable();
            $table->text('actual')->nullable();
            $table->date('found_on')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete(); // bug do AI mở: ai đã xác nhận
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bug_retests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_result_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 15);                     // fixed | not_fixed | partial | cannot_verify
            $table->string('build')->nullable();
            $table->text('note')->nullable();
            $table->date('retested_on');
            $table->foreignId('retested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('agent', 50)->nullable();
            $table->string('fingerprint', 40)->nullable();    // dòng nhập từ BUG_*.md: nhận ra khi nhập lại
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['work_item_id', 'retested_on']);
        });

        // file đang tải lên từng khúc; xong hoặc quá hạn thì xoá
        Schema::create('pending_uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('attachable');
            $table->string('name');
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('received')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // ticket Bug đã có từ trước: thêm phần riêng của bug, coi như người đã xác nhận
        foreach (DB::table('work_items')->where('type', 'bug')->pluck('id')->chunk(500) as $ids) {
            DB::table('bug_details')->insert($ids->map(fn ($id) => ['work_item_id' => $id, 'created_at' => now(), 'updated_at' => now()])->values()->all());
        }
    }

    public function down(): void
    {
        foreach (['pending_uploads', 'bug_retests', 'bug_details', 'test_results', 'test_runs'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('next_run_number'));
    }
};
