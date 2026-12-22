<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đăng nhập bằng Google, GitHub (giai đoạn 7, SSO). Mỗi dòng là một tài khoản Google / GitHub đã nối với một người
 * dùng. Cấu hình (bật / tắt, Client ID, Secret đã mã hoá) nằm ở system_settings, Admin chỉnh trên web.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('provider_id', 100);
            $table->string('email')->nullable();
            $table->string('nickname')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_id']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
