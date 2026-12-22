<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cột repo skills thêm vào bảng mà hệ thống chưa biết: giữ nguyên văn, không bỏ mất (người dùng hỏi 23-12-2026). */
return new class extends Migration
{
    private const TABLES = ['requirements', 'test_cases'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('extra')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('extra'));
        }
    }
};
