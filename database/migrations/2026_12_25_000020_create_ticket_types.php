<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loại ticket dự án tự thêm (người dùng yêu cầu 25-12-2026): tên, mô tả, icon, màu. Chạy như Task: work_items.type vẫn là
 * task nên quyền và phân cấp giữ nguyên, custom_type giữ khoá của loại tự thêm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('key', 20);                    // giá trị lưu ở work_items.custom_type, không đổi sau khi tạo
            $table->string('name', 60);
            $table->string('description', 200)->nullable();
            $table->string('icon', 30);                   // TicketType::ICONS
            $table->string('color', 7);                   // tên màu .pill hoặc #RRGGBB
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['project_id', 'key']);
        });
        Schema::table('work_items', function (Blueprint $table) {
            $table->string('custom_type', 20)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('work_items', fn (Blueprint $table) => $table->dropColumn('custom_type'));
        Schema::dropIfExists('ticket_types');
    }
};
