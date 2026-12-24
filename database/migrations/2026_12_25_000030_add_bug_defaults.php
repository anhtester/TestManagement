<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bug mới tự có người nhận và priority, kể cả bug do AI mở (người dùng yêu cầu 25-12-2026) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('bug_priority', 20)->nullable()->after('review_limits');   // null = theo test case
            $table->boolean('bug_auto_assign')->default(false)->after('bug_priority');
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->foreignId('bug_assignee_id')->nullable()->after('description')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('modules', fn (Blueprint $table) => $table->dropConstrainedForeignId('bug_assignee_id'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['bug_priority', 'bug_auto_assign']));
    }
};
