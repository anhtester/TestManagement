<?php

use App\Enums\ProjectRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Mốc release kèm test plan và tiêu chí exit, bộ test chạy lại, checklist (docs/PLAN.md mục 4, hạng mục 5). */
return new class extends Migration
{
    private const PERMISSIONS = [
        'plan.manage' => [ProjectRole::ProjectManager, ProjectRole::Qa],
        'release.decide' => [ProjectRole::ProjectManager],
    ];

    public function up(): void
    {
        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 60);                      // release_2.0: mã mốc của repo skills, nối plan và báo cáo
            $table->string('name');
            $table->string('version', 100)->nullable();
            $table->string('status', 10)->default('planned'); // planned | active | done
            $table->date('starts_on')->nullable();           // kết quả trước ngày này không tính vào mốc
            $table->date('due_on')->nullable();
            $table->mediumText('description')->nullable();
            $table->mediumText('objectives')->nullable();
            $table->mediumText('out_of_scope')->nullable();
            $table->json('scope')->nullable();               // [{"module_id": 1, "platform": "web"}]; trống = mọi cặp đang có test case
            $table->json('criteria')->nullable();            // tiêu chí exit: App\Planning\ExitCriteria
            $table->timestamp('criteria_changed_at')->nullable(); // đổi tiêu chí khi mốc đang chạy: báo cáo phải nêu ra
            $table->json('verdicts')->nullable();            // ngoại lệ đã duyệt, kết quả tiêu chí chấm tay
            $table->string('decision', 15)->nullable();      // go | conditional | no_go
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->json('decision_snapshot')->nullable();   // số liệu lúc quyết định
            $this->trashable($table);
            $table->unique(['project_id', 'slug']);
        });

        Schema::table('test_runs', function (Blueprint $table) {
            $table->foreignId('milestone_id')->nullable()->after('module_id')->constrained()->nullOnDelete();
        });

        Schema::create('test_suites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('platform', 10);
            $table->text('description')->nullable();
            $this->trashable($table);
            $table->index(['project_id', 'platform']);
        });

        Schema::create('test_case_test_suite', function (Blueprint $table) {
            $table->foreignId('test_suite_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->primary(['test_suite_id', 'test_case_id']);
        });

        Schema::create('checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete(); // trống: checklist cả hệ thống
            $table->string('code', 120);                     // CL-smoke_20261014; hai module có thể trùng mã trong cùng ngày
            $table->string('platform', 10);
            $table->string('type', 20);                      // smoke | post_hotfix | regression | release
            $table->string('title', 500);
            $table->text('scope')->nullable();
            $table->string('source', 10)->default('web');    // web | import
            $table->string('source_file')->nullable();
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $this->trashable($table);
            $table->index(['project_id', 'code']);
        });

        // ảnh chụp: tạo xong không sửa mục nào
        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('no');              // mã mục: CL-smoke_20261014-03
            $table->string('group_name')->nullable();
            $table->text('title');
            $table->text('expected')->nullable();
            $table->string('priority', 2)->nullable();       // P1 | P2 | P3
            $table->string('module_prefix', 30)->nullable();
            $table->json('req_ids')->nullable();
            $table->json('tc_ids')->nullable();
            $table->unique(['checklist_id', 'no']);
        });

        Schema::create('checklist_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_code', 120)->nullable();
            $table->string('environment', 500)->nullable();
            $table->string('build')->nullable();
            $table->string('status', 10)->default('open');   // open | done
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('source', 10)->default('web');
            $table->foreignId('ingest_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('checklist_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('checklist_item_id')->constrained()->cascadeOnDelete();
            $table->string('result', 10);
            $table->text('note')->nullable();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->unique(['checklist_run_id', 'checklist_item_id']);
        });

        // chỉ cấp thêm quyền mới, không đồng bộ lại cả bộ: giữ phần Admin đã chỉnh
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name => $roles) {
            $permission = Permission::findOrCreate($name, 'web');

            foreach ($roles as $role) {
                Role::findOrCreate($role->value, 'web')->givePermissionTo($permission);
            }
        }
    }

    private function trashable(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        $table->unsignedBigInteger('deleted_via_token_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
        $table->timestamp('purged_at')->nullable();
    }

    public function down(): void
    {
        foreach (['checklist_results', 'checklist_runs', 'checklist_items', 'checklists', 'test_case_test_suite', 'test_suites'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('test_runs', fn (Blueprint $table) => $table->dropConstrainedForeignId('milestone_id'));
        Schema::dropIfExists('milestones');
        Permission::query()->whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
