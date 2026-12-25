<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Token cá nhân (kind = personal) không thuộc dự án nào: dự án lấy theo từng lần gọi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_tokens', fn (Blueprint $table) => $table->unsignedBigInteger('project_id')->nullable()->change());
    }

    public function down(): void
    {
        DB::table('api_tokens')->whereNull('project_id')->delete();
        Schema::table('api_tokens', fn (Blueprint $table) => $table->unsignedBigInteger('project_id')->nullable(false)->change());
    }
};
