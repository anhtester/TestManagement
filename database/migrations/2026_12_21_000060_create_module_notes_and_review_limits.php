<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AMB, RISK và nhật ký thay đổi của module (docs/PLAN.md mục 2.2, 4); ngưỡng chờ duyệt theo từng project (mục 6.2). */
return new class extends Migration
{
    public function up(): void
    {
        // null = dùng mức chung ở config/ingest.php
        Schema::table('projects', fn (Blueprint $table) => $table->json('review_limits')->nullable()->after('description'));

        Schema::create('module_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                      // ambiguity | risk
            $table->string('code', 60);                      // AMB-LOGIN-01, RISK-LOGIN-01
            $table->text('title')->nullable();               // câu hỏi của AMB, tên của RISK
            // chỉ AMB
            $table->text('impact')->nullable();              // nguy cơ nếu không được trả lời
            $table->string('level', 10)->nullable();         // high 🔴 · elevated 🟠 · medium 🟡 · low 🟢
            $table->text('assumption')->nullable();          // giả định tạm để test tiếp
            $table->string('status', 10)->nullable();        // open ❓ · answered ✅ · skipped ⏭️
            $table->string('status_note')->nullable();       // "Đã trả lời 19-09-2026"
            $table->mediumText('conclusion')->nullable();
            // chỉ RISK
            $table->mediumText('description')->nullable();
            $table->mediumText('mitigation')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('source_file')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('deleted_via_token_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->unique(['project_id', 'code']);
            $table->index(['project_id', 'kind', 'status']);
        });

        Schema::create('module_note_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('module_note_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->json('changed_fields')->nullable();
            $table->string('change_source', 20);
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['module_note_id', 'version']);
        });

        // bảng "Nhật ký Thay đổi" của tài liệu requirement. Dòng không có mã: nhận ra bằng vân tay của các cột cố định
        Schema::create('requirement_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->date('changed_on');
            $table->string('type', 100)->nullable();         // "🟢 Thêm", "🟡 Sửa", "✏️ Biên tập"
            $table->text('source')->nullable();
            $table->text('affected_requirements')->nullable();
            $table->text('affected_test_cases')->nullable();
            $table->mediumText('summary');
            $table->string('fingerprint', 64);
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete(); // lô ghi gần nhất
            $table->timestamps();
            $table->unique(['module_id', 'fingerprint']);
            $table->index(['project_id', 'changed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_changes');
        Schema::dropIfExists('module_note_versions');
        Schema::dropIfExists('module_notes');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('review_limits'));
    }
};
