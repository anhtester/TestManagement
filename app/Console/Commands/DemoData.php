<?php

namespace App\Console\Commands;

use App\Enums\Platform;
use App\Enums\ProjectRole;
use App\Models\ApiToken;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\RunEnvironment;
use App\Models\TestCase;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Planning\ExitCriteria;
use App\Services\MembershipService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu thử ở máy local, đi đúng đường tích hợp với repo skills (người dùng chốt 22-12-2026: "phải integration được giữa
 * UI hệ thống và repo source skill AI ở máy local"):
 *
 * 1. `tm:demo-data setup <repo skills>`: tài khoản đủ năm vai trò, dự án CRM (gốc docs/) và BK (_book-api/), cấp token tin
 *    cậy cho từng dự án và ghi TM_URL, TM_TOKEN, TM_TOKEN_BOOK_API vào .env của repo skills (file này không commit).
 * 2. Ở repo skills: `node scripts/test-management/tm.mjs sync push` đẩy requirement, test case, change request, checklist,
 *    lần chạy, bug lên qua REST API như máy tester thật.
 * 3. `tm:demo-data plans`: phần chưa có API: mốc release (test plan) gắn các lần chạy đã đẩy, bộ test, nhãn ticket, môi trường.
 *
 * Không bao giờ chạy ở production.
 */
class DemoData extends Command
{
    protected $signature = 'tm:demo-data {step : setup hoặc plans} {skills? : Đường dẫn repo claude-testing-skills-new (bước setup)}';

    protected $description = 'Dữ liệu thử: dự án CRM và BK nối với repo skills ở máy này';

    /** Mã dự án => tên, namespace, mô tả */
    private const PROJECTS = [
        'CRM' => ['Perfex CRM', null, 'Hệ thống CRM mẫu của repo skills: đăng nhập, khách hàng, dự án.'],
        'BK' => ['AnhTester Book Management', '_book-api', 'Book API của AnhTester: REST API, app Android và web; module xác thực, người dùng, sách.'],
    ];

    /** Tài khoản thêm cho đủ vai trò; mật khẩu chung với tài khoản test của DatabaseSeeder */
    private const EXTRA_USERS = [
        ['email' => 'dev@example.com', 'name' => 'Dev', 'role' => ProjectRole::Developer],
        ['email' => 'ba@example.com', 'name' => 'BA', 'role' => ProjectRole::Ba],
    ];

    private const TOKEN_NAME = 'Repo skills (dữ liệu thử)';

    /** Nhãn ticket: API chỉ nhận nhãn đã có, nhãn tạo trên web */
    private const LABELS = ['frontend' => 'blue', 'backend' => 'purple', 'regression' => 'red', 'ux' => 'pink', 'tech-debt' => 'amber'];

    /** Môi trường, thiết bị chọn khi tạo lần chạy */
    private const ENVIRONMENTS = [
        'CRM' => ['environment' => ['Staging', 'Production'], 'device' => ['Chrome · Windows 11', 'Safari · macOS', 'Firefox · Ubuntu']],
        'BK' => ['environment' => ['Production'], 'device' => ['Android 14 · Pixel 8', 'Chrome · Windows 11', 'Postman / API']],
    ];

    public function handle(MembershipService $members): int
    {
        if (app()->environment('production')) {
            $this->error('Không tạo dữ liệu thử ở production.');

            return self::FAILURE;
        }

        return match ($this->argument('step')) {
            'setup' => $this->setup($members),
            'plans' => $this->plans(),
            default => $this->fail('Bước phải là setup hoặc plans.'),
        };
    }

    private function setup(MembershipService $members): int
    {
        $root = rtrim(str_replace('\\', '/', (string) $this->argument('skills')), '/');

        if ($root === '' || ! is_dir("{$root}/docs")) {
            $this->error('Cần đường dẫn repo skills có thư mục docs/, ví dụ: php artisan tm:demo-data setup D:/repo/claude-testing-skills-new');

            return self::FAILURE;
        }

        $admin = User::query()->where('is_admin', true)->orderBy('id')->firstOrFail();
        $users = $this->users();
        $owner = collect($users)->first(fn (array $u) => $u[1] === ProjectRole::ProjectManager)[0] ?? $admin;
        $env = ['TM_URL' => rtrim((string) config('app.url'), '/')];

        foreach (self::PROJECTS as $code => [$name, $namespace, $description]) {
            $project = Project::query()->firstOrNew(['code' => $code]);
            $project->fill(['name' => $name, 'namespace' => $namespace, 'description' => $description]);
            $project->forceFill(['created_by' => $project->created_by ?? $admin->id])->save();

            foreach ($users as [$user, $role]) {
                $members->setRoles($project, $user, [$role->value], $admin);
            }

            $env[$namespace === null ? 'TM_TOKEN' : 'TM_TOKEN_'.strtoupper((string) preg_replace('/[^a-z0-9]+/i', '_', ltrim($namespace, '_')))] = $this->token($project, $owner);
            $this->line("<info>{$code}</info> · {$name} · thư mục ".($namespace ?? 'gốc docs/'));
        }

        $this->writeEnv("{$root}/.env", $env);
        $this->info("Đã ghi TM_URL và token vào {$root}/.env (token của {$owner->email}, tin cậy, 90 ngày).");
        $this->line('Tiếp theo, ở repo skills: node scripts/test-management/tm.mjs sync push');

        return self::SUCCESS;
    }

    /** @return list<array{0: User, 1: ProjectRole}> */
    private function users(): array
    {
        $list = [];

        foreach ([...DatabaseSeeder::TEST_USERS, ...self::EXTRA_USERS] as $data) {
            $role = $data['role'] ?? ($data['roles'][0] ?? null);
            $user = User::query()->firstOrNew(['email' => $data['email']]);

            if (! $user->exists) {
                $user->forceFill(['name' => $data['name'], 'password' => DatabaseSeeder::TEST_PASSWORD, 'email_verified_at' => now(), 'is_admin' => false])->save();
            }

            if ($role !== null) {
                $list[] = [$user, $role];
            }
        }

        return $list;
    }

    /** Token đọc và ghi, tin cậy (đẩy cả trăm test case một lần không phải chờ duyệt). Chạy lại thì thu hồi token cũ. */
    private function token(Project $project, User $owner): string
    {
        return DB::transaction(function () use ($project, $owner): string {
            ApiToken::query()->where('project_id', $project->id)->where('name', self::TOKEN_NAME)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $plain = $owner->generateTokenString();
            $token = $owner->tokens()->create([
                'project_id' => $project->id, 'name' => self::TOKEN_NAME, 'agent' => 'claude-code',
                'token' => hash('sha256', $plain), 'abilities' => ApiToken::ABILITIES,
                'expires_at' => now()->addDays((int) config('ingest.token.trusted_max_days')),
            ]);
            $token->forceFill(['is_trusted' => true, 'trusted_by' => $owner->id, 'trusted_at' => now()])->save();

            return $token->id.'|'.$plain;
        });
    }

    /**
     * Thay đúng các biến TM_ đã có, thêm biến chưa có vào cuối; các dòng khác của .env giữ nguyên.
     *
     * @param  array<string, string>  $values
     */
    private function writeEnv(string $path, array $values): void
    {
        $lines = is_file($path) ? (preg_split('/\R/', (string) file_get_contents($path)) ?: []) : [];

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=/', $line, $m) && array_key_exists($m[1], $values)) {
                $lines[$i] = "{$m[1]}={$values[$m[1]]}";
                unset($values[$m[1]]);
            }
        }

        if ($values !== []) {
            while ($lines !== [] && trim((string) end($lines)) === '') {
                array_pop($lines);
            }

            array_push($lines, '', '# TestManagement — tm sync, tm-runner (tạo bởi php artisan tm:demo-data)');

            foreach ($values as $key => $value) {
                $lines[] = "{$key}={$value}";
            }
        }

        file_put_contents($path, implode("\n", $lines)."\n");
    }

    /** Mốc Release 1.0 cho mỗi dự án: phạm vi là mọi module, nền tảng đã có test case; các lần chạy đã đẩy lên gắn vào mốc. */
    private function plans(): int
    {
        $admin = User::query()->where('is_admin', true)->orderBy('id')->firstOrFail();

        foreach (array_keys(self::PROJECTS) as $code) {
            $project = Project::query()->where('code', $code)->first();

            if ($project === null) {
                continue;
            }

            $scope = DB::table('test_cases')->where('project_id', $project->id)->whereNull('deleted_at')->distinct()->orderBy('module_id')->get(['module_id', 'platform'])
                ->map(fn ($r) => ['module_id' => (int) $r->module_id, 'platform' => Platform::from($r->platform)->value])->values()->all();
            $runs = TestRun::query()->where('project_id', $project->id)->whereNull('milestone_id')->get();
            $first = $runs->min(fn (TestRun $r) => $r->started_at ?? $r->created_at);
            $milestone = Milestone::query()->firstOrNew(['project_id' => $project->id, 'slug' => 'release_1.0']);
            $milestone->fill([
                'name' => 'Release 1.0', 'version' => '1.0', 'status' => 'active',
                'starts_on' => ($first ?? now()->subMonth())->format('Y-m-d'), 'due_on' => now()->addWeeks(2)->format('Y-m-d'),
                'description' => "Đợt kiểm thử phát hành bản 1.0 của {$project->name}.",
                'objectives' => "Chạy đủ test case ưu tiên High của mọi module trong phạm vi.\nKhông còn bug Critical, Major đang mở.",
                'out_of_scope' => 'Kiểm thử hiệu năng, bảo mật chuyên sâu.',
                'scope' => $scope, 'criteria' => $milestone->criteria ?? ExitCriteria::defaults(),
            ]);
            $milestone->forceFill(['created_by' => $milestone->created_by ?? $admin->id, 'updated_by' => $admin->id])->save();
            TestRun::query()->whereIn('id', $runs->modelKeys())->update(['milestone_id' => $milestone->id]);

            foreach (self::LABELS as $name => $color) {
                Label::query()->firstOrCreate(['project_id' => $project->id, 'name' => $name], ['color' => $color]);
            }

            foreach (self::ENVIRONMENTS[$code] as $kind => $names) {
                foreach ($names as $i => $name) {
                    RunEnvironment::query()->firstOrCreate(['project_id' => $project->id, 'kind' => $kind, 'name' => $name], ['position' => $i]);
                }
            }

            // bộ test: Smoke và Regression High của từng module, nền tảng
            $suites = 0;

            foreach ($scope as $part) {
                $module = $project->modules()->findOrFail($part['module_id']);
                $cases = fn () => TestCase::query()->where('project_id', $project->id)->where('module_id', $module->id)->where('platform', $part['platform'])->where('is_deprecated', false);

                foreach (['Smoke' => $cases()->where('tags', 'like', '%@Smoke%'), 'Regression High' => $cases()->whereIn('priority', ['critical', 'high'])] as $kind => $query) {
                    $ids = $query->pluck('id')->all();

                    if ($ids === []) {
                        continue;
                    }

                    $suite = TestSuite::query()->firstOrNew(['project_id' => $project->id, 'name' => "{$kind} · {$module->name} · ".strtoupper($part['platform'])]);
                    $suite->fill(['platform' => $part['platform'], 'description' => "Bộ {$kind} của module {$module->name}, dùng khi tạo lần chạy cho Release 1.0."]);
                    $suite->forceFill(['created_by' => $suite->created_by ?? $admin->id, 'updated_by' => $admin->id])->save();
                    $suite->testCases()->sync($ids);
                    $suites++;
                }
            }

            $this->line("<info>{$code}</info> · Release 1.0: ".count($scope).' phần phạm vi, gắn '.$runs->count().' lần chạy; '.count(self::LABELS).' nhãn ticket; '.$suites.' bộ test');
        }

        return self::SUCCESS;
    }
}
