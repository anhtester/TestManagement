<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vai trò Admin tự tạo có tên và mô tả riêng. 4 vai trò có sẵn để trống: tên lấy từ file ngôn ngữ (roles.*). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('label', 50)->nullable();
            $table->string('description')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['label', 'description']));
    }
};
