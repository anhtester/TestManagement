<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Runner trên máy tester, hàng đợi job giao cho agent, nhật ký chạy của từng job (docs/PLAN.md mục 6.4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedInteger('next_job_number')->default(1)->after('next_run_number'); // CRM-J1, CRM-J2… chỉ tăng
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            // user: người tạo ở tab API | runner: chỉ nhận job | job: cấp cho một job, hết hạn khi job xong
            $table->string('kind', 10)->default('user')->after('project_id')->index();
        });

        Schema::create('runners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // chủ máy: agent chạy bằng tài khoản AI của người này
            $table->foreignId('token_id')->nullable()->constrained('api_tokens')->nullOnDelete();
            $table->string('name', 100);
            $table->boolean('is_shared')->default(false);    // người khác trong dự án giao job được không
            $table->json('agents')->nullable();              // [{"id":"claude-code","version":"2.1.339"}], runner tự báo
            $table->json('workflows')->nullable();           // workflow runner có trong repo skills của nó
            $table->string('version', 20)->nullable();
            $table->string('os', 100)->nullable();
            $table->string('host', 100)->nullable();
            $table->string('instance', 36)->nullable();      // tiến trình đang giữ runner; mở cái mới thì cái cũ tự dừng
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // "jobs" là bảng hàng đợi của Laravel
        Schema::create('agent_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('runner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_run_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('api_tokens')->nullOnDelete(); // token cấp riêng cho job
            $table->string('workflow', 50);
            $table->string('agent', 50);
            $table->string('model', 100)->nullable();
            $table->json('options')->nullable();             // chỉ các lựa chọn có sẵn, không có chữ tự do
            $table->unsignedSmallInteger('timeout_minutes');
            $table->string('status', 10)->default('queued'); // queued | running | done | failed | cancelled
            $table->string('error', 30)->nullable();         // mã lý do: AgentJob::ERRORS
            $table->text('message')->nullable();
            $table->mediumText('summary')->nullable();       // lời kết của agent
            $table->json('usage')->nullable();               // turns, input_tokens, output_tokens, cost_usd
            $table->unsignedInteger('event_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('cancel_requested_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
            $table->index(['runner_id', 'status']);
        });

        Schema::create('agent_job_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_job_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('seq');                  // runner đánh số: gửi lại không bị lặp
            $table->string('type', 10);                      // info | text | tool | error
            $table->text('text');
            $table->timestamp('at')->nullable();
            $table->unique(['agent_job_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_job_events');
        Schema::dropIfExists('agent_jobs');
        Schema::dropIfExists('runners');
        Schema::table('api_tokens', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('next_job_number'));
    }
};
