<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Thông báo lỗi phải nói rõ nhập thế nào mới đúng, bằng tên trường người dùng thấy trên màn hình */
class ValidationMessageTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_format_errors_say_what_a_correct_value_looks_like()
    {
        $project = $this->project('CRM');
        $this->actingAs($this->admin());

        $errors = $this->patchJson('/projects/CRM', ['name' => 'CRM', 'namespace' => 'Sổ sách'])->json('errors');
        $this->assertStringContainsString('`book-api`', $errors['namespace'][0]);

        $errors = $this->postJson('/projects', ['code' => 'a b', 'name' => 'X', 'manager_ids' => []])->json('errors');
        $this->assertStringContainsString('`BK`', $errors['code'][0]);
        $this->assertSame('Vui lòng chọn ít nhất một Project Manager.', $errors['manager_ids'][0]);

        $errors = $this->postJson('/projects', ['code' => $project->code, 'name' => 'X'])->json('errors');
        $this->assertSame('Mã dự án này đã được sử dụng.', $errors['code'][0]);

        $errors = $this->postJson('/projects/CRM/modules', ['prefix' => 'ĐN', 'name' => 'Đăng nhập', 'folder' => 'Đăng nhập'])->json('errors');
        $this->assertStringContainsString('`LOGIN`', $errors['prefix'][0]);
        $this->assertStringContainsString('`login`', $errors['folder'][0]);

        $errors = $this->patchJson('/settings/profile', ['name' => 'A', 'email' => 'a@example.com', 'phone' => 'abc'])->json('errors');
        $this->assertStringContainsString('`0901 234 567`', $errors['phone'][0]);
    }

    public function test_code_and_prefix_typed_in_lowercase_are_accepted()
    {
        $manager = User::factory()->create();
        $this->actingAs($this->admin())->post('/projects', ['code' => ' bk ', 'name' => 'Book', 'manager_ids' => [$manager->id]])->assertRedirect('/projects/BK');
        $this->post('/projects/BK/modules', ['prefix' => 'login', 'name' => 'Đăng nhập'])->assertSessionHasNoErrors();

        $this->assertTrue(Project::where('code', 'BK')->exists());
        $this->assertSame(['LOGIN'], Module::pluck('prefix')->all());
    }

    public function test_skills_folder_gets_its_leading_underscore()
    {
        $project = $this->project('CRM');
        $this->actingAs($this->admin());

        foreach (['book-api' => '_book-api', '_book-api' => '_book-api', ' Book-API/ ' => '_book-api', '' => null] as $typed => $saved) {
            $this->patch('/projects/CRM', ['name' => 'CRM', 'namespace' => $typed])->assertSessionHasNoErrors();
            $this->assertSame($saved, $project->fresh()?->namespace);
        }
    }

    /** Mọi quy tắc regex người dùng nhập vào đều có câu giải thích riêng, ở cả hai ngôn ngữ */
    public function test_every_regex_rule_has_its_own_message()
    {
        // màn lọc và ID trong JSON: giá trị do app tự gửi, hoặc thông báo đưa thẳng trong mã
        $handled = ['causer', 'assignee', 'epic', 'code'];
        $fields = [];

        foreach ([app_path('Http'), app_path('Ingest'), app_path('Support')] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                preg_match_all("/'([a-z_.*]+)' => \\[[^\\n]*(?:regex:|self::[A-Z]+_ID)/", (string) file_get_contents($file->getPathname()), $m);
                $fields = [...$fields, ...$m[1]];
            }
        }

        $this->assertContains('namespace', $fields);

        foreach (['vi', 'en'] as $lang) {
            $custom = (require lang_path("{$lang}/validation.php"))['custom'];

            foreach (array_diff(array_unique($fields), $handled) as $field) {
                $this->assertArrayHasKey('regex', $custom[$field] ?? [], "{$lang}: trường {$field} thiếu câu giải thích định dạng");
            }
        }
    }

    public function test_both_languages_explain_the_same_fields()
    {
        [$vi, $en] = array_map(fn ($lang) => require lang_path("{$lang}/validation.php"), ['vi', 'en']);

        $this->assertSame(array_keys($vi['attributes']), array_keys($en['attributes']));
        $this->assertSame(array_keys(Arr::dot($vi['custom'])), array_keys(Arr::dot($en['custom'])));
    }
}
