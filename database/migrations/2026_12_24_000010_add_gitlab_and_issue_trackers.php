<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kết nối GitLab, Jira (docs/PLAN.md mục 6.6): nguồn kết quả CI từ GitLab; đồng bộ ticket với issue của Jira, GitLab, GitHub. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automation_sources', function (Blueprint $table) {
            $table->string('provider', 10)->default('github')->after('project_id');   // github | gitlab
            $table->string('base_url', 200)->nullable()->after('provider');           // GitLab tự dựng; null = địa chỉ mặc định
        });
        // GitLab cho nhóm lồng nhau: nhóm/nhóm-con/dự-án
        Schema::table('automation_sources', fn (Blueprint $table) => $table->string('repo', 255)->change());

        Schema::create('issue_trackers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 10);                   // jira | gitlab | github
            $table->string('base_url', 200)->nullable();      // Jira luôn có; GitLab tự dựng; null = địa chỉ mặc định
            $table->string('target', 255);                    // Jira: mã project; GitLab, GitHub: đường dẫn repo
            $table->string('account')->nullable();            // email của token Jira Cloud
            $table->text('token');                            // mã hoá bằng APP_KEY, không trả ra trình duyệt
            $table->string('token_hint', 12);
            $table->string('login', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('push_bugs')->default(false);     // bug mới tự sang bên kia
            $table->boolean('import_issues')->default(false); // issue mới bên kia tự thành ticket
            $table->string('import_filter', 500)->nullable(); // Jira: JQL; GitLab, GitHub: nhãn, cách nhau dấu phẩy
            $table->string('bug_type', 60)->nullable();       // Jira: tên loại issue cho bug; null = Bug
            $table->timestamp('push_from')->nullable();       // chỉ tự đẩy bug tạo từ lúc bật
            $table->timestamp('since');                       // đã xem thay đổi bên kia tới lúc này
            $table->timestamp('imported_at')->nullable();     // null: chưa lấy lượt đầu
            $table->timestamp('checked_at')->nullable();
            $table->string('error', 40)->nullable();          // đuôi khoá integrations.error.*
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'provider']);
        });

        Schema::create('issue_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_tracker_id')->constrained()->cascadeOnDelete();
            // null: đã gỡ khỏi ticket, giữ dòng để issue này không tự nhập vào lần nữa
            $table->foreignId('work_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('external_id', 64);                // id không đổi bên kia, kể cả khi issue chuyển project
            $table->string('external_key', 100);              // CRM-12, #34
            $table->string('url', 500);
            $table->string('origin', 10);                     // pushed | imported | linked
            $table->string('remote_status', 100)->nullable();
            // nhóm trạng thái (todo | doing | done) hai bên ở lần đồng bộ gần nhất: biết bên nào vừa đổi
            $table->string('remote_group', 5);
            $table->string('local_group', 5);
            $table->string('error', 40)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['issue_tracker_id', 'external_id']);
            $table->unique(['issue_tracker_id', 'work_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_links');
        Schema::dropIfExists('issue_trackers');
        DB::table('automation_sources')->where('provider', '!=', 'github')->delete();
        Schema::table('automation_sources', fn (Blueprint $table) => $table->dropColumn(['provider', 'base_url']));
    }
};
