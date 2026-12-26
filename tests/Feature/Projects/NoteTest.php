<?php

namespace Tests\Feature\Projects;

use App\Export\MarkdownExport;
use App\Models\IngestBatch;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\RequirementChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** AMB, RISK, nhật ký thay đổi: đọc từ file index của module, xem trên web, hoàn tác theo lô. */
class NoteTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private Project $project;

    private User $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = $this->project();
        $this->pm = $this->member($this->project, ['project_manager']);
    }

    private function summary(string $status = '❓ Chờ trả lời', string $conclusion = '—', string $tcs = '—'): string
    {
        return implode("\n", [
            '# Đặc tả Yêu cầu — Module Đăng nhập (`LOGIN`)', '',
            '### 11.1. Ambiguities', '',
            '| Mã | Câu hỏi | Nguy cơ | Mức độ | Assumption tạm | Trạng thái | Kết luận |',
            '|---|---|---|---|---|---|---|',
            "| AMB-LOGIN-01 | Khoá sau mấy lần sai? | Không test được biên | 🔴 | 5 lần | {$status} | {$conclusion} |",
            '| AMB-LOGIN-02 | Có nhớ đăng nhập không? | — | 🟠 | Có | ⏭️ Bỏ qua 18-08-2026 | Ngoài phạm vi |',
            '| AMB-LOGIN | Sai mã | — | 🟡 | — | ❓ | — |', '',
            '### 11.2. Risks', '',
            '| Mã | Rủi ro | Mô tả | Mitigation |',
            '|---|---|---|---|',
            '| RISK-LOGIN-01 | Dùng chung dữ liệu | Hai người cùng sửa | Tách tài khoản |', '',
            // tài liệu thật có dòng trống lọt vào giữa bảng
            '| RISK-LOGIN-02 | Mạng chậm | Request về muộn | Chờ theo trạng thái |', '',
            '## 13. Nhật ký Thay đổi', '',
            '| Ngày | Nguồn | REQ ảnh hưởng | Loại | Tóm tắt thay đổi | TC cần xử lý |',
            '|---|---|---|---|---|---|',
            "| 18-08-2026 | PO | REQ-LOGIN-01 | 🟢 Thêm | Thêm khoá tài khoản | {$tcs} |",
            '| 19-09-2026 | PO | — | ✏️ Biên tập | Sửa chính tả | — |',
            '| 31-02-2026 | PO | — | ✏️ Biên tập | Ngày không có thật | — |',
        ]);
    }

    private function import(string $markdown, ?User $user = null): void
    {
        $this->actingAs($user ?? $this->pm)->post('/projects/CRM/imports', ['files' => [['path' => 'docs/requirements/login/REQUIREMENTS_LOGIN_SUMMARY.md', 'content' => $markdown]]])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_change_log_keeps_the_time_when_the_document_has_one()
    {
        $this->import($this->summary());
        $this->assertSame([null, null], RequirementChange::pluck('changed_time')->all());

        // thêm giờ vào dòng cũ: vẫn là dòng đó, không thành dòng mới
        $timed = str_replace('| 19-09-2026 | PO |', '| 19-09-2026 14:30:25 | PO |', $this->summary());
        $this->import($timed);
        $this->assertSame(2, RequirementChange::count());
        $this->assertSame('14:30:25', RequirementChange::where('changed_on', 'like', '2026-09-19%')->sole()->changed_time);

        $row = $this->actingAs($this->pm)->get('/projects/CRM/requirements/changes')->viewData('page')['props']['items']['data'][0];
        $this->assertSame(['2026-09-19', '14:30:25'], [$row['date'], $row['time']]);
        $this->assertNotNull($row['recorded_at']);
        $this->assertStringContainsString('| 19-09-2026 14:30:25 | PO |', (string) json_encode((new MarkdownExport($this->project->fresh()))->requirements(Requirement::all(), true), JSON_UNESCAPED_UNICODE));
    }

    public function test_reads_notes_and_change_log_from_the_module_index()
    {
        $this->import($this->summary());
        $batch = IngestBatch::sole();
        $this->assertSame([6, 2], [$batch->stats['created'], $batch->stats['blocked']]);

        $amb = ModuleNote::where('code', 'AMB-LOGIN-01')->sole();
        $this->assertSame(['ambiguity', 'high', 'open', 'Chờ trả lời', null, '5 lần'], [$amb->kind, $amb->level->value, $amb->status->value, $amb->status_note, $amb->conclusion, $amb->assumption]);
        $skipped = ModuleNote::where('code', 'AMB-LOGIN-02')->sole();
        $this->assertSame(['elevated', 'skipped', 'Bỏ qua 18-08-2026', null], [$skipped->level->value, $skipped->status->value, $skipped->status_note, $skipped->impact]);
        $this->assertSame(['Dùng chung dữ liệu', 'Mạng chậm'], ModuleNote::where('kind', 'risk')->orderBy('code')->pluck('title')->all());
        $this->assertSame(['2026-09-19', '2026-08-18'], RequirementChange::orderByDesc('changed_on')->get()->map(fn ($c) => $c->changed_on->format('Y-m-d'))->all());

        // nhập lại y nguyên: không có gì mới
        $this->import($this->summary());
        $this->assertSame([5 - 1, 2], [ModuleNote::count(), RequirementChange::count()]);
        $this->assertSame(1, $amb->refresh()->version);
    }

    public function test_reimport_updates_and_revert_restores()
    {
        $this->import($this->summary());
        $this->import($this->summary('✅ Đã trả lời 21-12-2026', 'Khoá sau 3 lần', 'CRM_LOGIN_TC_001'));
        $amb = ModuleNote::where('code', 'AMB-LOGIN-01')->sole();
        $this->assertSame(['answered', 'Khoá sau 3 lần', 2], [$amb->status->value, $amb->conclusion, $amb->version]);
        $this->assertSame(['CRM_LOGIN_TC_001', 2], [RequirementChange::whereDate('changed_on', '2026-08-18')->sole()->affected_test_cases, RequirementChange::count()]);

        [$first, $second] = IngestBatch::orderBy('id')->get()->all();
        $this->post("/projects/CRM/imports/{$second->code}/revert")->assertRedirect();
        $this->assertSame(['open', null, 3], [$amb->refresh()->status->value, $amb->conclusion, $amb->version]);
        $this->assertNull(RequirementChange::whereDate('changed_on', '2026-08-18')->sole()->affected_test_cases);

        // lô đầu: mục đã bị sửa tiếp thì giữ, mục còn nguyên thì gỡ
        $this->post("/projects/CRM/imports/{$first->code}/revert")->assertRedirect();
        $this->assertSame(['AMB-LOGIN-01'], ModuleNote::pluck('code')->all());
        $this->assertSame(['2026-08-18'], RequirementChange::get()->map(fn ($c) => $c->changed_on->format('Y-m-d'))->all());

        // mục vào thùng rác phục hồi được
        $risk = ModuleNote::onlyTrashed()->where('code', 'RISK-LOGIN-01')->sole();
        $this->get('/projects/CRM/trash')->assertInertia(fn ($p) => $p->has('items', 3)->where('items.0.type', 'module_note'));
        $this->post("/projects/CRM/trash/module_note/{$risk->id}/restore")->assertRedirect();
        $this->assertFalse($risk->refresh()->trashed());
    }

    public function test_screens_filter_and_respect_permission()
    {
        $this->import($this->summary());
        $url = '/projects/CRM/requirements';
        $this->get("{$url}/ambiguities?status=open&open=AMB-LOGIN-01")->assertOk()->assertInertia(fn ($p) => $p->component('projects/notes')
            ->where('items.total', 1)->where('waiting', 1)->where('item.key', 'AMB-LOGIN-01')->where('item.status', 'open')->where('tree.0.count', 2));
        $this->get("{$url}/risks?q=mang cham")->assertInertia(fn ($p) => $p->where('items.data.0.key', 'RISK-LOGIN-02')->where('items.total', 1));
        $this->get("{$url}/changes?q=khoa tai khoan&module=LOGIN")->assertInertia(fn ($p) => $p->component('projects/changes')->where('items.total', 1)->where('items.data.0.date', '2026-08-18')->has('modules', 1));

        $id = ModuleNote::where('code', 'AMB-LOGIN-01')->value('id');
        $this->getJson("/projects/CRM/versions/module_note/{$id}")->assertOk()->assertJsonPath('data.0.snapshot.level', 'high');
        $this->getJson("/projects/CRM/history/module_note/{$id}")->assertOk()->assertJsonPath('data.0.event', 'created');
        $this->get('/projects/CRM/audit?log=module_note&q=AMB-LOGIN-01')->assertInertia(fn ($p) => $p->where('logs.data.0.subject', 'AMB-LOGIN-01'));

        $this->actingAs(User::factory()->create())->get("{$url}/ambiguities")->assertForbidden();
        // Developer xem được nhưng không nhập được
        $dev = $this->member($this->project, ['developer']);
        $this->actingAs($dev)->get("{$url}/changes")->assertOk();
        $this->actingAs($dev)->post('/projects/CRM/imports', ['files' => [['path' => 'a.md', 'content' => 'x']]])->assertForbidden();
    }

    public function test_purge_keeps_only_the_code()
    {
        $this->import($this->summary());
        $note = ModuleNote::where('code', 'AMB-LOGIN-01')->sole();
        $note->moveToTrash($this->pm);
        DB::table('module_notes')->where('id', $note->id)->update(['deleted_at' => now()->subDays(31)]);
        $this->artisan('trash:purge')->assertSuccessful();

        $row = (array) DB::table('module_notes')->where('id', $note->id)->first();
        $this->assertSame(['AMB-LOGIN-01', null, null, null], [$row['code'], $row['title'], $row['assumption'], $row['status']]);
        $this->assertSame(0, $note->versions()->count());
        $this->import($this->summary());
        $this->assertSame(0, ModuleNote::where('code', 'AMB-LOGIN-01')->count()); // không cấp lại mã
    }
}
