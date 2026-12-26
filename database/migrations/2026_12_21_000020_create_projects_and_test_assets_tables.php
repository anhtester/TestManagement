<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lõi dữ liệu, bám hợp đồng với repo skills (docs/PLAN.md mục 2 và 5, rule hop-dong-du-lieu):
 * - project = hệ thống / namespace `_<hệ-thống>`; module có đúng một prefix, duy nhất trong project;
 * - REQ ID và TC ID duy nhất trong project và KHÔNG BAO GIỜ cấp lại: dòng đã xoá vĩnh viễn vẫn giữ ID;
 * - nhập lại cập nhật theo ID và tạo phiên bản mới (bảng *_versions), không tạo bản ghi mới;
 * - ticket (work_items) Epic / Story / Task / Subtask / Bug; Story là gốc của requirement (người dùng chốt 21-12-2026);
 * - xoá = vào thùng rác (deleted_at), 30 ngày sau xoá vĩnh viễn (purged_at): bỏ nội dung, giữ ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Admin: cao nhất toàn hệ thống (docs/PLAN.md mục 9.1) - cờ, không phải vai trò trong project
            $table->boolean('is_admin')->default(false)->after('avatar_path');
            // tài khoản do Admin tạo, giao bằng email mời (không có đăng ký công khai)
            $table->foreignId('created_by')->nullable()->after('is_admin')->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->nullable()->after('created_by');
            $table->timestamp('invitation_accepted_at')->nullable()->after('invited_at');
            // khoá thay cho xoá: không đăng nhập được, token hết tác dụng, lịch sử giữ nguyên
            $table->timestamp('disabled_at')->nullable()->after('invitation_accepted_at');
        });

        Schema::create('user_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();      // chỉ lưu bản băm SHA-256 của mã trong link
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();     // gửi lại lời mời thì link cũ bị thu hồi
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();            // CRM, BK - tiền tố hệ thống trong TC ID
            $table->string('name');
            $table->string('namespace', 100)->nullable();    // thư mục `_book-api` trong repo skills; null = gốc docs/
            $table->text('description')->nullable();
            $table->unsignedInteger('next_work_item_number')->default(1); // số ticket kế tiếp: CRM-1, CRM-2… chỉ tăng
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // PM tắt bớt quyền mặc định của vai trò cho từng thành viên (bật thêm dùng model_has_permissions có project_id)
        Schema::create('member_permission_denials', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['project_id', 'user_id', 'permission']);
        });

        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('prefix', 30);                    // LOGIN, USER - dùng trong REQ ID và TC ID
            $table->string('name');
            $table->string('folder', 100)->nullable();       // tên thư mục module trong repo skills
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['project_id', 'prefix']);
        });

        // Lô ghi (docs/PLAN.md mục 5.4): mỗi lần tải file / gọi API / MCP là một lô, hoàn tác được cả lô
        Schema::create('ingest_batches', function (Blueprint $table) {
            $table->id();
            $table->ulid('code')->unique();                  // mã lô trả cho bên gọi
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);                    // upload_md | upload_xlsx | api | mcp
            $table->string('kind', 30);                      // requirements | test_cases | stories | work_items | bugs | results
            $table->unsignedBigInteger('token_id')->nullable(); // FK tới api_tokens khi có (giai đoạn 2)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // người tải / người sở hữu token
            $table->string('agent', 50)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->string('payload_hash', 64)->nullable();
            $table->string('file_name')->nullable();
            $table->string('platform', 10)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->json('stats')->nullable();
            $table->json('messages')->nullable();
            $table->string('status', 20);                    // applied | pending_review | rejected | reverted | blocked | failed
            $table->string('review_reason', 30)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reverted_at')->nullable();
            $table->timestamps();
            $table->unique(['token_id', 'idempotency_key']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('ingest_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingest_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_no');
            $table->string('entity_type', 20);               // test_case | requirement | work_item
            $table->string('entity_key', 120);               // CRM_LOGIN_TC_001, REQ-LOGIN-01, STORY-LOGIN-01
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('action', 20);                    // upsert | deprecate | delete
            $table->string('result', 20);                    // created | updated | unchanged | blocked | skipped
            $table->unsignedInteger('version_before')->nullable();
            $table->unsignedInteger('version_after')->nullable();
            $table->string('message')->nullable();
            $table->index(['entity_type', 'entity_id']);
        });

        // Ticket: Epic, Story, Task, Subtask, Bug (docs/PLAN.md mục 5.1). Story là gốc của requirement.
        Schema::create('work_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');               // mã hiển thị = projects.code-number (CRM-12)
            $table->string('type', 10);                      // epic | story | task | subtask | bug
            $table->foreignId('parent_id')->nullable()->constrained('work_items')->nullOnDelete();
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_code', 120)->nullable(); // STORY-LOGIN-01 của repo skills
            $table->string('title', 500)->nullable();
            $table->mediumText('description')->nullable();
            $table->string('status', 20)->default('todo');   // todo | in_progress | in_review | testing | done | blocked
            $table->string('priority', 10)->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('source', 10)->default('web');    // web | import | api | ai
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->unique(['project_id', 'number']);
            $table->unique(['project_id', 'external_code']);
            $table->index(['project_id', 'status', 'sort_order']);
            $table->index(['project_id', 'type']);
            $table->index(['assignee_id', 'status']);
        });

        Schema::create('requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->foreignId('story_id')->nullable()->constrained('work_items')->nullOnDelete(); // Story là gốc
            $table->string('req_id', 60);                    // REQ-LOGIN-01
            $table->string('title', 500)->nullable();
            $table->text('description')->nullable();
            $table->mediumText('acceptance_criteria')->nullable();
            $table->string('status', 20)->default('active'); // active 🟢 · changed 🟡 · deprecated 🔴 · unverified ⚪
            $table->string('status_note')->nullable();       // "18-08-2026 · rà soát"
            $table->string('source')->nullable();            // DOM, UI thực tế, AC#3…
            $table->json('platforms')->nullable();           // ["web","mobile"]
            $table->unsignedInteger('version')->default(1);
            $table->string('source_file')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('deleted_via_token_id')->nullable(); // xoá qua API / MCP: token nào
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->unique(['project_id', 'req_id']);
            $table->index(['module_id', 'status']);
        });

        Schema::create('test_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('tc_id', 60);                     // CRM_LOGIN_TC_001 - = testId của script automation
            $table->string('platform', 10);                  // web | mobile | api (Android / iOS là tag)
            $table->string('group_code', 10)->nullable();    // A, B, C… ("Nhóm A - …")
            $table->string('group_name')->nullable();
            // 13 cột của bảng test case trong repo skills
            $table->json('req_ids')->nullable();             // REQ ID ghi trong cột REQ ID, kể cả REQ chưa nhập
            $table->string('risk_level', 10)->nullable();    // high | medium | low
            $table->text('scenario')->nullable();
            $table->text('pre_condition')->nullable();
            $table->mediumText('steps')->nullable();
            $table->mediumText('test_data')->nullable();
            $table->mediumText('expected_result')->nullable();
            $table->string('priority', 10)->nullable();      // critical | high | medium | low
            $table->string('automation', 10)->nullable();    // yes | partial | no
            $table->string('auto_type', 10)->nullable();     // UI | API | N/A
            $table->json('tags')->nullable();                // ["@Smoke","@Regression"]
            // quản lý
            $table->string('round', 5)->nullable();          // V1 … V4
            $table->string('review_status', 20)->default('draft'); // draft | in_review | approved
            $table->boolean('is_deprecated')->default(false); // tag @Deprecated
            $table->unsignedInteger('version')->default(1);
            $table->string('source_file')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('deleted_via_token_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->unique(['project_id', 'tc_id']);
            $table->index(['module_id', 'platform']);
            $table->index(['project_id', 'priority']);
        });

        Schema::create('requirement_test_case', function (Blueprint $table) {
            $table->foreignId('requirement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->primary(['requirement_id', 'test_case_id']);
        });

        foreach (['requirement', 'test_case'] as $name) {
            Schema::create("{$name}_versions", function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId("{$name}_id")->constrained()->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->json('snapshot');                    // toàn bộ nội dung ở phiên bản này
                $table->json('changed_fields')->nullable();  // các cột đổi so với phiên bản trước
                $table->string('change_source', 20);         // upload | api | mcp | web | revert
                $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->nullable();
                $table->unique(["{$name}_id", 'version']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('test_case_versions');
        Schema::dropIfExists('requirement_versions');
        Schema::dropIfExists('requirement_test_case');
        Schema::dropIfExists('test_cases');
        Schema::dropIfExists('requirements');
        Schema::dropIfExists('work_items');
        Schema::dropIfExists('ingest_batch_items');
        Schema::dropIfExists('ingest_batches');
        Schema::dropIfExists('modules');
        Schema::dropIfExists('member_permission_denials');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('user_invitations');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['is_admin', 'invited_at', 'invitation_accepted_at', 'disabled_at']);
        });
    }
};
