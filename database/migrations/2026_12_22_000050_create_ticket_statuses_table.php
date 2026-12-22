<?php

use App\Enums\WorkItemStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trạng thái ticket riêng từng dự án (người dùng yêu cầu 22-12-2026): đổi tên, màu, thứ tự, thêm, xoá cột Kanban.
 * Mỗi trạng thái thuộc một nhóm todo | doing | done; nhóm quyết định ticket còn mở hay đã xong.
 * work_items.status giữ khoá (key) của trạng thái; 6 khoá cũ là bộ mặc định nên API, MCP cũ chạy như trước.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('key', 20);                    // giá trị lưu ở work_items.status, không đổi sau khi tạo
            $table->string('name', 60)->nullable();       // null = tên mặc định theo ngôn ngữ (6 trạng thái gốc)
            $table->string('color', 7);                   // tên màu .pill hoặc #RRGGBB
            $table->string('category', 5);                // todo | doing | done
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['project_id', 'key']);
        });

        $now = now();
        DB::table('projects')->orderBy('id')->pluck('id')->each(fn ($id) => DB::table('ticket_statuses')->insert(
            array_map(fn (WorkItemStatus $s) => [
                'project_id' => $id, 'key' => $s->value, 'name' => null, 'color' => $s->color(), 'category' => $s->category(),
                'position' => $s->position(), 'created_at' => $now, 'updated_at' => $now,
            ], WorkItemStatus::cases()),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_statuses');
    }
};
