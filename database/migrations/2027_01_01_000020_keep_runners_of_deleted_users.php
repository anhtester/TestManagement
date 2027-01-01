<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Chủ máy xoá tài khoản thì runner còn lại (đã gỡ): xoá theo là mất lịch sử mọi job từng chạy trên máy đó, kể cả job người khác giao. */
return new class extends Migration
{
    public function up(): void
    {
        $this->owner(nullable: true);
    }

    public function down(): void
    {
        DB::table('runners')->whereNull('user_id')->delete();
        $this->owner(nullable: false);
    }

    /** MySQL không đổi được cột đang có khoá ngoại: gỡ khoá, đổi cột, gắn lại */
    private function owner(bool $nullable): void
    {
        Schema::table('runners', fn (Blueprint $table) => $table->dropForeign(['user_id']));
        Schema::table('runners', fn (Blueprint $table) => $table->unsignedBigInteger('user_id')->nullable($nullable)->change());
        Schema::table('runners', function (Blueprint $table) use ($nullable): void {
            $key = $table->foreign('user_id')->references('id')->on('users');
            $nullable ? $key->nullOnDelete() : $key->cascadeOnDelete();
        });
    }
};
