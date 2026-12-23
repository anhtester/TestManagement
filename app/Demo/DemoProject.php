<?php

namespace App\Demo;

use App\Automation\AutomationService;
use App\Automation\ReportFile;
use App\Changes\ChangeService;
use App\Cleanup\DataWiper;
use App\Enums\ProjectRole;
use App\Enums\TestOutcome;
use App\Ingest\ImportFiles;
use App\Ingest\IngestService;
use App\Models\ChangeRequest;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\RunEnvironment;
use App\Models\SystemSetting;
use App\Models\TestCase;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestSuite;
use App\Models\User;
use App\Models\WorkItem;
use App\Planning\ChecklistService;
use App\Planning\ExitCriteria;
use App\Services\MembershipService;
use App\TestRuns\TestRunService;
use App\WorkItems\WorkItemService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Dự án mẫu cho người mới xem thử (người dùng yêu cầu 23-12-2026): một cửa hàng trực tuyến nhỏ, đủ requirement, test case,
 * lần chạy, bug, ticket, mốc release, checklist, automation. Đi qua đúng các lớp nghiệp vụ như dữ liệu thật, không ghi thẳng bảng.
 * Không tạo tài khoản nào: mọi thứ đứng tên người bấm tạo. Bảng requirement, test case ở resources/templates/demo.
 */
class DemoProject
{
    /** Id dự án mẫu. Nhận theo id chứ không theo mã: dự án thật trùng mã DEMO không bao giờ bị xoá nhầm */
    public const SETTING = 'demo.project_id';

    private const CODE = 'DEMO';

    /** Các vòng chạy: tên, build, nền tảng, mấy ngày trước, kết quả khác Pass (mã rút gọn => [kết quả, ghi nhận thực tế]); null là chưa chạy */
    private const RUNS = [
        ['Vòng 1 · bản 0.9', '0.9.0', 'web', 18, [
            'LOGIN_005' => ['fail', 'Sai 5 lần vẫn đăng nhập được, không bị khoá'],
            'LOGIN_006' => ['blocked', 'Máy chủ mail của staging chưa hoạt động'],
            'LOGIN_007' => ['blocked', 'Chưa nhận được email nên chưa kiểm được'],
            'PRODUCT_002' => ['fail', 'Gõ không dấu thì không ra kết quả nào'],
            'CART_002' => ['fail', 'Thành tiền đổi nhưng tổng tiền vẫn như cũ'],
            'CART_007' => ['fail', 'Bấm nhanh hai lần tạo ra hai đơn giống nhau'],
        ]],
        ['API sản phẩm · bản 0.9', '0.9.0', 'api', 16, [
            'PRODUCT_009' => ['fail', 'Trả 500 thay vì 404'],
        ]],
        ['Vòng 2 · bản 1.0-rc1', '1.0.0-rc1', 'web', 8, [
            'LOGIN_005' => ['fail', 'Có khoá nhưng chỉ 10 phút, không phải 15 phút'],
            'CART_004' => ['fail', 'Nhập mã lần hai thì giảm thêm 10% nữa'],
        ]],
        ['Vòng 3 · bản 1.0-rc2', '1.0.0-rc2', 'web', 1, [
            'LOGIN_005' => null, 'LOGIN_006' => null, 'LOGIN_007' => null, 'CART_003' => null, 'CART_004' => null, 'CART_005' => null,
            'CART_006' => null, 'CART_007' => null, 'CART_008' => null, 'PRODUCT_006' => null,
        ]],
    ];

    private Project $project;

    private User $owner;

    public function __construct(
        private MembershipService $members, private IngestService $ingest, private TestRunService $runs, private WorkItemService $tickets,
        private ChecklistService $checklists, private AutomationService $automation, private ChangeService $changes, private DataWiper $wiper,
    ) {}

    public static function find(): ?Project
    {
        // đọc thẳng database, không qua bộ nhớ tạm của SystemSetting: nhầm id là xoá nhầm dự án
        $id = (int) SystemSetting::query()->where('key', self::SETTING)->value('value');

        return $id > 0 ? Project::query()->find($id) : null;
    }

    /** Tạo dự án mẫu; đang có rồi thì trả về dự án đó. Lỗi giữa chừng thì không để lại gì. */
    public function create(User $owner): Project
    {
        $project = Cache::lock('demo-project', 300)->block(30, fn (): Project => self::find() ?? DB::transaction(function () use ($owner): Project {
            $project = activity()->withoutLogging(fn (): Project => $this->build($owner));
            SystemSetting::put(self::SETTING, (string) $project->id);
            activity('project')->causedBy($owner)->performedOn($project)->event('demo_created')->withProperties(['project' => $project->code])->log('demo_created');

            return $project;
        }));
        SystemSetting::forget();

        return $project;
    }

    /** Xoá hẳn dự án mẫu cùng mọi thứ bên trong; false khi không có */
    public function remove(User $by): bool
    {
        $project = self::find();

        if ($project === null) {
            return false;
        }

        $this->wiper->project($project);
        activity('cleanup')->causedBy($by)->event('demo_removed')->withProperties(['project' => $project->code])->log('demo_removed');

        return true;
    }

    private function build(User $owner): Project
    {
        $this->owner = $owner;
        $code = $this->freeCode();

        return $this->project = $this->ago(20, function () use ($owner, $code): Project {
            $this->project = Project::create([
                'code' => $code, 'name' => 'Cửa hàng mẫu', 'namespace' => '_'.strtolower($code), 'created_by' => $owner->id,
                'description' => 'Dữ liệu mẫu để xem thử hệ thống: một cửa hàng trực tuyến nhỏ. Xoá lúc nào cũng được ở Quản trị → Dọn dẹp dữ liệu.',
            ]);
            $this->members->setRoles($this->project, $owner, [ProjectRole::ProjectManager->value], $owner);
            $this->documents();
            $milestone = $this->plan();
            $results = $this->testRuns($milestone);
            $this->workItems($milestone, $results);
            $this->automationRuns($milestone);
            $this->changeRequest();

            return $this->project->refresh();
        });
    }

    /** DEMO, đã có người dùng thì DEMO2, DEMO3… */
    private function freeCode(): string
    {
        for ($code = self::CODE, $n = 2; Project::withTrashed()->where('code', $code)->exists(); $n++) {
            $code = self::CODE.$n;
        }

        return $code;
    }

    private function documents(): void
    {
        $files = array_map(fn (string $path): array => [
            'path' => basename($path), 'content' => str_replace('{{CODE}}', $this->project->code, (string) file_get_contents($path)),
        ], glob(resource_path('templates/demo/*.md')) ?: []);

        foreach ($this->ingest->apply($this->project, $this->owner, ImportFiles::read($files)) as $report) {
            if ($report['errors'] !== [] || ($report['stats']['blocked'] ?? 0) > 0) {
                throw new RuntimeException("Dữ liệu mẫu bị chặn ở {$report['path']}");
            }
        }
    }

    private function plan(): Milestone
    {
        $modules = $this->project->modules()->pluck('id', 'prefix');

        foreach (['environment' => ['Staging', 'Production'], 'device' => ['Chrome · Windows 11', 'Safari · macOS']] as $kind => $names) {
            foreach ($names as $i => $name) {
                RunEnvironment::create(['project_id' => $this->project->id, 'kind' => $kind, 'name' => $name, 'position' => $i]);
            }
        }

        foreach (['frontend' => 'blue', 'backend' => 'purple', 'ux' => 'pink'] as $name => $color) {
            Label::create(['project_id' => $this->project->id, 'name' => $name, 'color' => $color]);
        }

        $milestone = new Milestone([
            'project_id' => $this->project->id, 'slug' => 'release_1.0', 'name' => 'Release 1.0', 'version' => '1.0', 'status' => 'active',
            'starts_on' => now((string) config('app.local_timezone'))->toDateString(), 'due_on' => now()->addDays(30)->toDateString(),
            'description' => 'Bản phát hành đầu tiên của cửa hàng.',
            'objectives' => "Khách hàng đăng nhập, tìm sản phẩm và đặt hàng được từ đầu đến cuối.\nKhông còn bug Critical, Major đang mở.",
            'out_of_scope' => 'Kiểm thử hiệu năng, thanh toán bằng thẻ.',
            'scope' => [
                ...$modules->map(fn ($id): array => ['module_id' => (int) $id, 'platform' => 'web'])->values()->all(),
                ['module_id' => (int) $modules['PRODUCT'], 'platform' => 'api'],
            ],
            'criteria' => ExitCriteria::defaults(),
        ]);
        $milestone->forceFill(['created_by' => $this->owner->id])->save();

        foreach (['Smoke' => '@Smoke', 'Regression' => '@Regression'] as $name => $tag) {
            $suite = new TestSuite(['project_id' => $this->project->id, 'name' => "{$name} · Web", 'platform' => 'web', 'description' => "Các test case web gắn {$tag}."]);
            $suite->forceFill(['created_by' => $this->owner->id])->save();
            $suite->testCases()->sync($this->cases('web', $tag));
        }

        $this->ago(2, function () use ($milestone): void {
            $list = $this->checklists->create($this->project, $this->owner, ['type' => 'smoke', 'platform' => 'web', 'title' => 'Smoke trước khi phát hành', 'scope' => 'Các luồng chính của cửa hàng'],
                $this->cases('web', '@Smoke'), ['Mở trang chủ trên điện thoại | Trang hiện đủ, không tràn ngang', 'Xem trang chính sách đổi trả | Mở được từ cuối trang']);
            $run = $this->checklists->start($list, $this->owner, ['environment' => 'Staging', 'build' => '1.0.0-rc2', 'milestone_id' => $milestone->id]);

            foreach ($list->items()->orderBy('no')->limit(4)->get() as $item) {
                $this->checklists->record($run, $item, $this->owner, TestOutcome::Pass, null);
            }
        });

        return $milestone;
    }

    /** @return list<int> */
    private function cases(string $platform, ?string $tag = null): array
    {
        return array_values(TestCase::query()->where('project_id', $this->project->id)->where('platform', $platform)->orderBy('tc_id')->get()
            ->filter(fn (TestCase $c) => $tag === null || in_array($tag, $c->tags ?? [], true))->map(fn (TestCase $c): int => $c->id)->all());
    }

    /** @return array<string, TestResult> "vòng:mã rút gọn" => kết quả hỏng, để nối bug */
    private function testRuns(Milestone $milestone): array
    {
        $failed = [];

        foreach (self::RUNS as $i => [$name, $build, $platform, $days, $special]) {
            $this->ago($days, function () use ($i, $name, $build, $platform, $special, $milestone, &$failed): void {
                $run = $this->runs->create($this->project, $this->owner, [
                    'name' => $name, 'platform' => $platform, 'environment' => 'Staging', 'build' => $build,
                    'device' => $platform === 'web' ? 'Chrome · Windows 11' : null, 'milestone_id' => $milestone->id, 'assignee_id' => $this->owner->id,
                ], $this->cases($platform));
                $open = false;

                foreach ($run->results()->with('testCase')->get()->sortBy(fn (TestResult $r) => $r->testCase?->tc_id)->values() as $n => $result) {
                    $key = $this->short((string) $result->testCase?->tc_id);

                    if (array_key_exists($key, $special) && $special[$key] === null) {
                        $open = true;

                        continue;
                    }

                    [$outcome, $actual] = $special[$key] ?? ['pass', null];
                    $this->runs->record($result, $this->owner, [
                        'result' => $outcome, 'actual' => $actual, 'failed_step' => $outcome === 'fail' ? '2' : null, 'duration' => 60 + $n * 17 % 120,
                    ], ['source' => 'web', 'executed_at' => now()->addMinutes($n * 3)], log: false);

                    if ($outcome === 'fail') {
                        $failed["{$i}:{$key}"] = $result->refresh();
                    }
                }

                if (! $open) {
                    $this->runs->setStatus($run->refresh(), $this->owner, 'done');
                    TestRun::query()->whereKey($run->id)->update(['finished_at' => now()->addHours(2)]);
                }
            });
        }

        return $failed;
    }

    /** DEMO_LOGIN_TC_005 → LOGIN_005 */
    private function short(string $tcId): string
    {
        return str_replace([$this->project->code.'_', '_TC_'], ['', '_'], $tcId);
    }

    /** @param  array<string, TestResult>  $failed */
    private function workItems(Milestone $milestone, array $failed): void
    {
        $labels = Label::query()->where('project_id', $this->project->id)->pluck('id', 'name')->map(fn ($id): int => (int) $id);
        $create = fn (int $days, array $data): WorkItem => $this->ago($days, fn (): WorkItem => $this->tickets->create($this->project, $this->owner,
            ['milestone_id' => $milestone->id, 'assignee_id' => $this->owner->id, ...$data]));
        $move = fn (int $days, WorkItem $item, array $data) => $this->ago($days, fn () => $this->tickets->update($item, $this->owner, $data));

        $epic = $create(19, ['type' => 'epic', 'title' => 'Ra mắt cửa hàng trực tuyến', 'priority' => 'high', 'status' => 'in_progress',
            'description' => 'Khách hàng tự tìm sản phẩm, đặt hàng và theo dõi đơn mà không cần gọi điện.']);
        $stories = WorkItem::query()->where('project_id', $this->project->id)->where('type', 'story')->get()->keyBy('external_code');

        foreach ([
            'STORY-LOGIN-01' => 'testing', 'STORY-LOGIN-02' => 'in_review', 'STORY-PRODUCT-01' => 'done',
            'STORY-PRODUCT-02' => 'done', 'STORY-CART-01' => 'testing', 'STORY-CART-02' => 'in_progress',
        ] as $code => $status) {
            $move(6, $stories[$code], ['parent_id' => $epic->id, 'status' => $status, 'milestone_id' => $milestone->id, 'priority' => 'high', 'assignee_id' => $this->owner->id]);
        }

        $mail = $create(15, ['type' => 'task', 'title' => 'Dựng hộp thư giả lập cho staging', 'priority' => 'high', 'status' => 'done', 'labels' => [$labels['backend']],
            'description' => 'Các test case đặt lại mật khẩu đang Blocked vì staging chưa gửi được email.']);
        $this->ago(14, fn () => $this->tickets->comment($mail, $this->owner, 'Đã dựng xong, vòng 2 kiểm lại được các test case bị Blocked.'));
        $create(5, ['type' => 'task', 'title' => 'Chuẩn bị dữ liệu sản phẩm cho ngày phát hành', 'priority' => 'medium', 'due_date' => now()->addDays(25)->toDateString()]);
        $create(4, ['type' => 'subtask', 'title' => 'Tính lại phí vận chuyển khi đổi địa chỉ', 'parent_id' => $stories['STORY-CART-02']->id, 'status' => 'in_progress', 'labels' => [$labels['backend']]]);
        $create(4, ['type' => 'subtask', 'title' => 'Màn xác nhận đơn trên điện thoại', 'parent_id' => $stories['STORY-CART-02']->id, 'labels' => [$labels['frontend'], $labels['ux']]]);

        // bug: đã sửa và retest đạt, đang sửa, chờ test, chưa xử lý
        $bug = function (int $days, string $key, string $title, string $severity, array $more = []) use ($create, $failed): WorkItem {
            $result = $failed[$key];
            $case = $result->testCase;

            return $create($days, [
                'type' => 'bug', 'title' => $title, 'severity' => $severity, 'test_result_id' => $result->id,
                'platform' => $result->run->platform->value, 'environment' => 'Staging', 'build' => $result->run->build,
                'steps' => str_replace('<br>', "\n", (string) $case?->getAttribute('steps')), 'expected' => str_replace('<br>', "\n", (string) $case?->getAttribute('expected_result')),
                'actual' => $result->actual, 'found_on' => CarbonImmutable::now((string) config('app.local_timezone'))->toDateString(), ...$more,
            ]);
        };
        $fixed = [
            $bug(18, '0:PRODUCT_002', 'Tìm sản phẩm không dấu không ra kết quả', 'major', ['priority' => 'high', 'labels' => [$labels['backend']]]),
            $bug(18, '0:CART_002', 'Đổi số lượng trong giỏ nhưng tổng tiền không đổi', 'critical', ['priority' => 'critical', 'labels' => [$labels['frontend']]]),
            $bug(17, '0:CART_007', 'Bấm Đặt hàng hai lần tạo hai đơn', 'critical', ['priority' => 'critical', 'labels' => [$labels['backend']]]),
        ];

        foreach ($fixed as $item) {
            $move(11, $item, ['status' => 'testing']);
            $this->ago(8, fn () => $this->tickets->retest($item, $this->owner, ['result' => 'fixed', 'build' => '1.0.0-rc1', 'note' => 'Đã kiểm lại theo đúng các bước, không còn lỗi.']));
        }

        $bug(16, '1:PRODUCT_009', 'API trả 500 khi sản phẩm không tồn tại', 'minor', ['priority' => 'medium', 'status' => 'testing', 'labels' => [$labels['backend']]]);
        $lock = $bug(8, '2:LOGIN_005', 'Chỉ khoá 10 phút sau 5 lần đăng nhập sai', 'minor', ['priority' => 'medium', 'status' => 'in_progress']);
        $discount = $bug(7, '2:CART_004', 'Nhập mã giảm giá hai lần được giảm hai lần', 'major', ['priority' => 'high', 'labels' => [$labels['backend']]]);
        $this->ago(6, fn () => $this->tickets->comment($lock, $this->owner, 'Thời gian khoá đọc từ cấu hình cũ, đang chuyển sang 15 phút theo yêu cầu mới.'));
        $this->tickets->link($discount, $stories['STORY-CART-01'], 'relates', $this->owner);
    }

    /** Năm lần chạy CI: một test lúc Pass lúc Fail, một test mới hỏng ở lần cuối */
    private function automationRuns(Milestone $milestone): void
    {
        $cases = TestCase::query()->where('project_id', $this->project->id)->where('platform', 'web')->where('automation', 'yes')->orderBy('tc_id')->get();

        foreach ([10, 7, 5, 3, 1] as $i => $days) {
            $at = CarbonImmutable::now('UTC')->addDays(20 - $days); // đang đứng ở mốc 20 ngày trước
            $xml = '';

            foreach ($cases as $n => $case) {
                $key = $this->short($case->tc_id);
                $fail = match ($key) {
                    'PRODUCT_004' => $i % 2 === 1, 'CART_004' => $i === 4, default => false
                };
                $xml .= sprintf('<testcase name="%s" classname="%s" time="%.1f">%s</testcase>', htmlspecialchars("{$case->tc_id} - {$case->scenario}", ENT_XML1 | ENT_QUOTES),
                    explode('_', $key)[0], 2 + $n * 0.7, $fail ? '<failure message="Không thấy phần tử sau 10 giây">Timeout 10000ms exceeded</failure>' : '');
            }

            $path = (string) tempnam(sys_get_temp_dir(), 'tm-demo-');

            try {
                file_put_contents($path, "<?xml version=\"1.0\" encoding=\"UTF-8\"?><testsuites><testsuite name=\"Web\" timestamp=\"{$at->format('Y-m-d\TH:i:s')}\">{$xml}</testsuite></testsuites>");
                $this->ago($days, fn () => $this->automation->store($this->project, $this->owner, new ReportFile($path, 'results.xml', $this->project->code), [
                    'run_id' => 'demo-'.($i + 1), 'name' => 'Regression web #'.($i + 1), 'platform' => 'web', 'branch' => 'main', 'environment' => 'Staging',
                    'build' => $days > 7 ? '0.9.0' : ($days > 3 ? '1.0.0-rc1' : '1.0.0-rc2'), 'milestone' => $milestone->slug,
                ]));
            } finally {
                @unlink($path);
            }
        }
    }

    private function changeRequest(): void
    {
        $this->ago(3, function (): void {
            $requirements = ['REQ-LOGIN-03' => 'changed', 'REQ-CART-06' => 'added'];
            $change = new ChangeRequest([
                'project_id' => $this->project->id, 'code' => 'PO-01', 'title' => 'Đổi thời gian khoá đăng nhập, thêm miễn phí vận chuyển',
                'changed_on' => now((string) config('app.local_timezone'))->toDateString(), 'description' => 'Trao đổi với PO: khoá 15 phút thay vì 10 phút. Đơn từ 500.000đ được miễn phí vận chuyển.',
            ]);
            $change->forceFill(['created_by' => $this->owner->id])->save();
            $this->changes->save($change, $requirements, $this->changes->impact($this->project, $requirements));
        });
    }

    /**
     * Chạy với đồng hồ lùi về mấy ngày trước (đủ $days ngày so với hôm nay), để biểu đồ xu hướng có dữ liệu theo thời gian.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function ago(int $days, callable $callback): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow(CarbonImmutable::createFromTimestamp(time(), 'UTC')->subDays($days));

        try {
            return $callback();
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
