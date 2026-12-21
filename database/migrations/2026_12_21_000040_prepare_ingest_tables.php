<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Giai đoạn 2: nhập Markdown của repo skills. */
return new class extends Migration
{
    public function up(): void
    {
        // cột "Nguồn" trong tài liệu thật dài tới hơn 350 ký tự
        Schema::table('requirements', fn (Blueprint $table) => $table->text('source')->nullable()->change());

        // nội dung trước khi lô ghi, cho ticket (không có bảng phiên bản): căn cứ để hoàn tác
        Schema::table('ingest_batch_items', fn (Blueprint $table) => $table->json('before')->nullable());
    }

    public function down(): void
    {
        Schema::table('ingest_batch_items', fn (Blueprint $table) => $table->dropColumn('before'));
        Schema::table('requirements', fn (Blueprint $table) => $table->string('source')->nullable()->change());
    }
};
