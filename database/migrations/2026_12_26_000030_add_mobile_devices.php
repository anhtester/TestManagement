<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Thiết bị mobile: máy runner khai trong capabilities.json, và thiết bị của kết quả CI (người dùng yêu cầu 26-12-2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('runners', fn (Blueprint $table) => $table->json('devices')->nullable()->after('agents'));
        Schema::table('automation_runs', fn (Blueprint $table) => $table->string('device', 500)->nullable()->after('environment'));
    }

    public function down(): void
    {
        Schema::table('runners', fn (Blueprint $table) => $table->dropColumn('devices'));
        Schema::table('automation_runs', fn (Blueprint $table) => $table->dropColumn('device'));
    }
};
