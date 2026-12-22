<?php

use App\Enums\ProjectRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Chat AI (docs/AI-CHAT.md): người dùng ra lệnh trên web, hệ thống mở issue / comment @claude trên repo skills ở GitHub,
 * GitHub Actions chạy Claude Code rồi đẩy kết quả về bằng tm sync push. Server không giữ khoá AI nào.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'ai.chat' => [ProjectRole::ProjectManager, ProjectRole::Qa, ProjectRole::Ba],
    ];

    public function up(): void
    {
        // tách khỏi bảng projects: project ghi activity log, không để token GitHub (dù đã mã hoá) lọt vào nhật ký
        Schema::create('ai_chat_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('repo', 140);                      // owner/name
            $table->string('branch', 100)->nullable();        // nhánh gốc; null = nhánh mặc định của repo
            $table->text('token');                            // fine-grained PAT, mã hoá bằng APP_KEY
            $table->string('token_hint', 12);                 // vài ký tự cuối để nhận ra token, không bao giờ trả token
            $table->string('github_login', 100)->nullable();  // tài khoản sở hữu token: issue hiện dưới tên này
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('repo', 140);                      // giữ repo lúc mở: đổi cấu hình không làm hỏng hội thoại cũ
            $table->unsignedInteger('issue_number');
            $table->string('state', 10)->default('open');     // open | closed (theo issue)
            $table->string('pr_url')->nullable();
            $table->string('branch_url')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'last_message_at']);
        });

        Schema::create('ai_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_chat_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('github_id')->nullable();   // id comment; null = thân issue
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // người gửi từ web
            $table->string('author', 100);                          // login GitHub
            $table->boolean('is_bot')->default(false);
            $table->mediumText('body');
            $table->timestamp('posted_at');
            $table->timestamp('edited_at')->nullable();
            $table->unique(['ai_chat_id', 'github_id']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name => $roles) {
            $permission = Permission::findOrCreate($name, 'web');

            foreach ($roles as $role) {
                Role::findOrCreate($role->value, 'web')->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_messages');
        Schema::dropIfExists('ai_chats');
        Schema::dropIfExists('ai_chat_settings');
        Permission::query()->whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
