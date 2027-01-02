<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tên nhãn, môi trường không trùng do PHP kiểm (Label::named): ràng buộc của MySQL coi "Bán hàng" và "Bàn hàng" là một.
 * Thêm chỉ mục mới trước rồi mới bỏ cái cũ, vì khoá ngoại project_id đang dựa vào nó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labels', fn (Blueprint $table) => $table->index(['project_id', 'deleted_at']));
        Schema::table('labels', fn (Blueprint $table) => $table->dropUnique(['project_id', 'name']));
        Schema::table('run_environments', fn (Blueprint $table) => $table->index(['project_id', 'kind', 'position']));
        Schema::table('run_environments', fn (Blueprint $table) => $table->dropUnique(['project_id', 'kind', 'name']));
    }

    public function down(): void
    {
        Schema::table('labels', fn (Blueprint $table) => $table->unique(['project_id', 'name']));
        Schema::table('labels', fn (Blueprint $table) => $table->dropIndex(['project_id', 'deleted_at']));
        Schema::table('run_environments', fn (Blueprint $table) => $table->unique(['project_id', 'kind', 'name']));
        Schema::table('run_environments', fn (Blueprint $table) => $table->dropIndex(['project_id', 'kind', 'position']));
    }
};
