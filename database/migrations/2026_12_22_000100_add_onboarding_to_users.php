<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tour hướng dẫn đã xem, theo tài khoản (cùng cách LMS): {"seen": {"dashboard": "<iso>", "project": "<iso>"}} */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->json('onboarding')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('onboarding'));
    }
};
