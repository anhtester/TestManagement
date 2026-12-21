<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phần còn lại của mảng quản lý công việc (docs/PLAN.md mục 4.1, 5.1): comment, nhãn, liên kết, người theo dõi, đính kèm, thông báo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_items', function (Blueprint $table) {
            $table->unsignedBigInteger('deleted_via_token_id')->nullable()->after('deleted_by'); // xoá qua MCP: token nào
            // Subtask vào thùng rác cùng ticket cha thì phục hồi cùng lúc
            $table->foreignId('deleted_with_id')->nullable()->after('deleted_via_token_id')->constrained('work_items')->nullOnDelete();
        });

        Schema::create('work_item_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->mediumText('body')->nullable();          // Markdown; trống khi chỉ có đính kèm
            $table->string('source', 10)->default('web');    // web | api | ai
            $table->string('agent', 50)->nullable();         // comment do AI viết: agent nào
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['work_item_id', 'created_at']);
        });

        Schema::create('work_item_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('work_items')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('work_items')->cascadeOnDelete();
            $table->string('type', 12);                      // blocks | relates | duplicates; chiều ngược suy ra khi hiển thị
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['source_id', 'target_id', 'type']);
        });

        Schema::create('work_item_watchers', function (Blueprint $table) {
            $table->foreignId('work_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['work_item_id', 'user_id']);
        });

        Schema::create('labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('color', 10)->default('blue');    // tên màu của .pill trong UI Kit
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });

        Schema::create('work_item_label', function (Blueprint $table) {
            $table->foreignId('work_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('label_id')->constrained()->cascadeOnDelete();
            $table->primary(['work_item_id', 'label_id']);
        });

        // test case gắn thẳng vào ticket (chưa có requirement)
        Schema::create('work_item_test_case', function (Blueprint $table) {
            $table->foreignId('work_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->primary(['work_item_id', 'test_case_id']);
        });

        // dùng chung cho ticket, comment; evidence của test run dùng lại ở giai đoạn 4
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->morphs('attachable');
            $table->string('path');                          // tên ngẫu nhiên, ngoài webroot
            $table->string('original_name');                 // chỉ để hiển thị và đặt tên khi tải về
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'attachments', 'work_item_test_case', 'work_item_label', 'labels', 'work_item_watchers', 'work_item_links', 'work_item_comments'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('work_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_with_id');
            $table->dropColumn('deleted_via_token_id');
        });
    }
};
