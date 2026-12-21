<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Token của REST API / MCP, và chỗ giữ nội dung lô đang chờ duyệt (docs/PLAN.md mục 5.4, 6.2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');                     // người sở hữu; quyền của token không vượt quyền người này
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('token', 64)->unique();           // chỉ lưu bản băm SHA-256
            $table->text('abilities')->nullable();           // ["read"] hoặc ["read","write"]
            $table->string('agent', 50)->nullable();         // claude-code, codex, antigravity: nhãn, không dùng để phân quyền
            $table->boolean('is_trusted')->default(false);   // ghi thẳng cả thao tác nguy hiểm
            $table->foreignId('trusted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('trusted_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('revoked_at')->nullable();     // thu hồi thay cho xoá: lô cũ vẫn trỏ được tới token
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('ingest_batches', function (Blueprint $table) {
            // nội dung lô đang pending_review; duyệt hoặc từ chối xong thì bỏ
            $table->longText('payload')->nullable()->after('messages');
            $table->foreign('token_id')->references('id')->on('api_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ingest_batches', function (Blueprint $table) {
            $table->dropForeign(['token_id']);
            $table->dropColumn('payload');
        });
        Schema::dropIfExists('api_tokens');
    }
};
