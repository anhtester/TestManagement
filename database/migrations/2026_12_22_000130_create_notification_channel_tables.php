<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thông báo ra ngoài app: email, Telegram, Slack (giai đoạn 7).
 * - system_settings: cài đặt toàn hệ thống do Admin chỉnh (bật kênh, token Telegram bot đã mã hoá).
 * - user_channels: nơi nhận riêng của từng người (chat Telegram, Slack webhook đã mã hoá).
 * - users.channel_prefs: mỗi kênh bật / tắt và loại thông báo nào được gửi qua kênh đó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('user_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->text('address')->nullable();
            $table->string('label')->nullable();
            $table->string('link_code', 64)->nullable()->unique();
            $table->timestamp('link_expires_at')->nullable();
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'channel']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('channel_prefs')->nullable()->after('muted_notifications');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('channel_prefs'));
        Schema::dropIfExists('user_channels');
        Schema::dropIfExists('system_settings');
    }
};
