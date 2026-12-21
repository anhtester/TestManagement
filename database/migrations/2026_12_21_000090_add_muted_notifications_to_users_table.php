<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Loại thông báo người dùng đã tắt. Lưu loại tắt chứ không lưu loại bật: thêm loại mới thì mặc định vẫn nhận. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->json('muted_notifications')->nullable()->after('preferences'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('muted_notifications'));
    }
};
