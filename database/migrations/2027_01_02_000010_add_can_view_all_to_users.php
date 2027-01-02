<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quyền xem mọi dự án (chỉ xem) cho người không thuộc dự án nào, ví dụ CEO. Là cờ trên tài khoản như is_admin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('can_view_all')->default(false)->after('is_admin'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('can_view_all'));
    }
};
