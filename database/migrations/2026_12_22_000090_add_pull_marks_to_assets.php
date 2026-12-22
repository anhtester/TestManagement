<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tm sync pull: phiên bản sửa trên web đã được kéo về file Markdown của repo skills. Từ phiên bản này trở xuống, file đã
 * biết bản web, nên đẩy file lên lại không còn là xung đột (HasVersions::webConflict).
 * pulled_trash_at: lần xoá trên web đã được gỡ khỏi file (so với deleted_at để biết lần xoá nào).
 */
return new class extends Migration
{
    private const TABLES = ['requirements', 'test_cases', 'module_notes'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedInteger('pulled_version')->nullable();
                $t->timestamp('pulled_trash_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['pulled_version', 'pulled_trash_at']));
        }
    }
};
