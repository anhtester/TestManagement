<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kho Tài liệu (docs/PLAN.md mục 2.2): file Markdown không phải bảng dữ liệu, giữ nguyên văn, có phiên bản và thùng rác. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
            // docs/user-guides/login/user_guide_login.md. Phân biệt hoa thường như tên file trên máy chạy CI
            $path = $table->string('path', 255);
            in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && $path->collation('utf8mb4_bin');
            $table->string('title')->nullable();
            $table->longText('content')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('pulled_version')->nullable();
            $table->string('source_file')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('deleted_via_token_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->unique(['project_id', 'path']);
            $table->index(['project_id', 'module_id']);
        });

        Schema::create('project_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->json('changed_fields')->nullable();
            $table->string('change_source', 20);
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['project_document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_document_versions');
        Schema::dropIfExists('project_documents');
    }
};
