<?php

namespace Tests\Feature\Projects;

use App\Models\Attachment;
use App\Models\AutomationRun;
use App\Models\PendingUpload;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Models\WorkItemComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** File lớn gửi từng khúc rồi form chỉ kèm mã; file .html đính kèm chỉ mở trong khung cách ly. */
class LargeUploadTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const HTML = '<!DOCTYPE html><html><head><title>Bug</title></head><body><script>document.title="x"</script><img src="data:image/png;base64,AAAA"></body></html>';

    private Project $project;

    private User $qa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['uploads.chunk_kb' => 1]);
        $this->project = $this->project();
        $this->qa = $this->member($this->project, ['qa']);
        $this->actingAs($this->qa)->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'Việc'])->assertSessionHasNoErrors();
    }

    /** @param  array<string, string>  $extra */
    private function send(string $url, string $name, string $content, array $extra = []): string
    {
        $start = $this->postJson($url, ['name' => $name, 'size' => strlen($content), ...$extra])->assertOk()->json();

        foreach (str_split($content, $start['chunk']) as $i => $part) {
            $this->call('PUT', $start['url'].'&offset='.($i * $start['chunk']), content: $part)->assertOk();
        }

        return $start['id'];
    }

    private function open(Attachment $file, string $query = ''): TestResponse
    {
        return $this->get($file->url($this->project).$query)->assertOk();
    }

    public function test_limits_are_100_mb()
    {
        $this->postJson('/projects/CRM/uploads', ['name' => 'a.mp4', 'size' => 100 * 1024 * 1024])->assertOk();
        $this->postJson('/projects/CRM/uploads', ['name' => 'a.mp4', 'size' => 100 * 1024 * 1024 + 1])->assertJsonValidationErrors(['size' => '100 MB']);
        $this->postJson('/projects/CRM/uploads', ['name' => 'a.zip', 'size' => 100 * 1024 * 1024, 'for' => 'automation'])->assertOk();
    }

    public function test_ticket_attachments_arrive_in_parts()
    {
        $this->send('/projects/CRM/ticket/CRM-1/uploads', 'log.txt', $text = str_repeat("dòng log\n", 400));
        $file = WorkItem::sole()->attachments()->sole();
        $this->assertSame(['log.txt', strlen($text)], [$file->original_name, $file->size]);
        $this->assertSame($text, Storage::disk('local')->get($file->path));
        $this->assertSame(0, PendingUpload::count());
    }

    public function test_comment_takes_files_sent_before_it_and_only_from_the_same_person()
    {
        $id = $this->send('/projects/CRM/uploads', 'log.txt', str_repeat('a', 3000));
        $other = $this->member($this->project, ['developer']);
        $this->actingAs($other)->post('/projects/CRM/ticket/CRM-1/comments', ['body' => 'x', 'uploads' => [$id]])->assertSessionHasErrors('files');

        $this->actingAs($this->qa)->post('/projects/CRM/ticket/CRM-1/comments', ['uploads' => [$id]])->assertSessionHasNoErrors();
        $this->assertSame(3000, WorkItemComment::sole()->attachments()->sole()->size);
        // dùng một lần, không để lại file chờ
        $this->assertSame([0, []], [PendingUpload::count(), Storage::disk('local')->allFiles('incoming')]);
        $this->post('/projects/CRM/ticket/CRM-1/comments', ['body' => 'x', 'uploads' => [$id]])->assertSessionHasErrors('files');

        // chưa gửi xong thì chưa dùng được
        $half = $this->postJson('/projects/CRM/uploads', ['name' => 'b.txt', 'size' => 10])->json('id');
        $this->post('/projects/CRM/ticket/CRM-1/comments', ['body' => 'x', 'uploads' => [$half]])->assertSessionHasErrors('files');
    }

    public function test_automation_results_arrive_in_parts_on_web_and_api()
    {
        $junit = fn (string $id): string => '<?xml version="1.0"?><testsuites><testsuite name="s"><testcase name="'.$id.' '.str_repeat('x', 2000).'" time="1"/></testsuite></testsuites>';
        $id = $this->send('/projects/CRM/uploads', 'junit.xml', $junit('CRM_LOGIN_TC_001'), ['for' => 'automation']);
        $this->post('/projects/CRM/automation', ['upload' => $id, 'name' => 'Web'])->assertSessionHasNoErrors()->assertRedirect('/projects/CRM/automation/CRM-A1');

        $this->assertSame(['Web', 1], [AutomationRun::sole()->name, AutomationRun::sole()->results()->count()]);
        $this->assertSame(0, PendingUpload::count());

        // CI: xin link bằng token, gửi từng khúc, rồi gửi lệnh nhận kết quả kèm mã
        $token = (string) $this->postJson('/projects/CRM/tokens', ['name' => 'CI', 'write' => true, 'days' => 30])->json('token');
        $this->app['auth']->forgetGuards();
        $content = $junit('CRM_LOGIN_TC_002');
        $link = $this->withToken($token)->postJson('/api/v1/projects/CRM/automation/uploads', ['name' => 'junit.xml', 'size' => strlen($content)])->assertOk()->json('data');

        foreach (str_split($content, $link['chunk']) as $i => $part) {
            $this->call('PUT', $link['url'].'&offset='.($i * $link['chunk']), content: $part)->assertOk();
        }

        $this->withToken($token)->postJson('/api/v1/projects/CRM/automation', ['upload' => $link['upload']])->assertOk()->assertJsonPath('data.run', 'CRM-A2');
        $this->withToken($token)->postJson('/api/v1/projects/CRM/automation', ['upload' => $link['upload']])->assertJsonValidationErrors('file');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        // người không quản lý lần chạy thì không xin được chỗ
        $this->actingAs($this->member($this->project, ['developer']))->postJson('/projects/CRM/uploads', ['name' => 'a.xml', 'size' => 5, 'for' => 'automation'])->assertForbidden();
    }

    public function test_html_file_is_attached_and_opened_only_in_isolation()
    {
        $this->send('/projects/CRM/ticket/CRM-1/uploads', 'bug.html', self::HTML);
        $file = WorkItem::sole()->attachments()->sole();
        $this->assertSame([true, false], [$file->present($this->project, $this->qa, false)['html'], $file->present($this->project, $this->qa, false)['text']]);

        $response = $this->open($file);
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringStartsWith('text/html', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('sandbox allow-scripts', $csp);
        $this->assertStringNotContainsString('allow-same-origin', $csp);
        $this->assertStringContainsString("default-src 'none'", $csp);

        $download = $this->open($file, '&download=1');
        $this->assertSame('application/octet-stream', $download->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_only_plain_html_names_are_allowed()
    {
        foreach (['a.php.html', 'a.html.exe', 'a.svg', 'a.xhtml', 'a.hta'] as $name) {
            $this->postJson('/projects/CRM/uploads', ['name' => $name, 'size' => 10])->assertJsonValidationErrors('name');
        }

        // nội dung HTML mang tên khác, hoặc .html có mã PHP, vẫn bị chặn
        foreach (['note.txt' => self::HTML, 'x.html' => '<html><?php system("id"); ?></html>'] as $name => $content) {
            $this->post('/projects/CRM/ticket/CRM-1/attachments', ['files' => [UploadedFile::fake()->createWithContent($name, $content)]])->assertSessionHasErrors();
        }

        $this->assertSame(0, Attachment::count());
    }

    public function test_pdf_is_shown_without_the_sandbox_that_breaks_the_viewer()
    {
        $this->send('/projects/CRM/ticket/CRM-1/uploads', 'a.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
        $file = WorkItem::sole()->attachments()->sole();
        $this->assertTrue($file->present($this->project, $this->qa, false)['pdf']);
        $response = $this->open($file);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringNotContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
    }
}
