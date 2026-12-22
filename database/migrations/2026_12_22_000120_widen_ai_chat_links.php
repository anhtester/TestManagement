<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link "Create PR" của claude-code-action mang sẵn tiêu đề và nội dung PR trong query (?title=…&body=…),
 * dài hơn 255 ký tự.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_chats', function (Blueprint $table) {
            $table->text('pr_url')->nullable()->change();
            $table->text('branch_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('ai_chats', function (Blueprint $table) {
            $table->string('pr_url')->nullable()->change();
            $table->string('branch_url')->nullable()->change();
        });
    }
};
