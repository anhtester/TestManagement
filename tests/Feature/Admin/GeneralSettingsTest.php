<?php

namespace Tests\Feature\Admin;

use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Quản trị → Cài đặt chung (người dùng yêu cầu 25-12-2026): đè lên .env, áp dụng cho web, API và lệnh chạy nền. */
class GeneralSettingsTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private const LOOK = ['lang' => 'en', 'theme' => 'dark', 'primary' => 'teal', 'accent' => 'green', 'sidebar' => '#14532D', 'density' => 'compact', 'text_size' => 17, 'text_weight' => 'medium'];

    private const DATA = ['name' => 'QA Hub', 'show_name' => true, 'timezone' => 'Asia/Tokyo', 'upload_mb' => 1, ...self::LOOK];

    public function test_only_admins_open_and_change_them()
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin/general')->assertForbidden();
        $this->patch('/admin/general', self::DATA)->assertForbidden();
        $this->post('/admin/general/logo', ['logo' => UploadedFile::fake()->image('a.png', 64, 64)])->assertForbidden();
        $this->delete('/admin/general/logo')->assertForbidden();
        $this->assertSame(0, SystemSetting::query()->count());
    }

    public function test_saved_values_replace_env_for_pages_guests_and_commands()
    {
        $this->actingAs($this->admin())->patch('/admin/general', self::DATA)->assertSessionHasNoErrors();
        $this->get('/admin/general')->assertInertia(fn ($p) => $p->where('name', 'QA Hub')->where('settings.timezone', 'Asia/Tokyo')
            ->where('settings.upload_mb', 1)->where('settings.look', self::LOOK));
        $log = Activity::query()->where('event', 'general_settings_updated')->sole();
        $this->assertSame('QA Hub', $log->getProperty('name'));

        // lưu lại y nguyên thì không ghi nhật ký; đổi một mục chỉ ghi mục đó
        $this->patch('/admin/general', self::DATA);
        $this->patch('/admin/general', ['theme' => 'light'] + self::DATA);
        $last = Activity::query()->where('event', 'general_settings_updated')->latest('id')->first()?->properties?->except(['method', 'path', 'ip', 'user_agent'])->all();
        $this->assertSame(['theme' => 'light'], $last);
        $this->assertSame(2, Activity::query()->where('event', 'general_settings_updated')->count());

        // trang đăng nhập: người chưa chọn gì theo mặc định mới, người đã chọn giữ của mình
        $this->post('/logout');
        $this->get('/login')->assertSee('<html lang="en"', false)->assertInertia(fn ($p) => $p->where('preferences.primary', 'teal')->where('preferences.text_size', 17)->where('preferences.per_page', 50));
        $own = User::factory()->create(['preferences' => ['lang' => 'vi', 'primary' => 'red']]);
        $this->actingAs($own)->get('/settings/appearance')->assertInertia(fn ($p) => $p->where('locale', 'vi')->where('preferences.primary', 'red')->where('preferences.accent', 'green'));

        config(['app.local_timezone' => 'Asia/Ho_Chi_Minh', 'app.name' => 'Env']);
        // Laravel không phát sự kiện này khi gọi Artisan trong test
        event(new CommandStarting('jobs:sweep', new ArrayInput([]), new NullOutput));
        $this->assertSame(['Asia/Tokyo', 'QA Hub'], [config('app.local_timezone'), config('app.name')]);
    }

    public function test_an_admin_using_english_does_not_change_the_default_language_by_saving()
    {
        $admin = $this->admin();
        $admin->forceFill(['preferences' => ['lang' => 'en']])->save();
        $this->actingAs($admin)->get('/admin/general')->assertInertia(fn ($p) => $p->where('locale', 'en')->where('settings.look.lang', 'vi'));
    }

    public function test_bad_values_are_refused()
    {
        $this->actingAs($this->admin());
        $this->patch('/admin/general', ['name' => '', 'timezone' => 'Sao/Hoa', 'upload_mb' => 101, 'text_size' => 99] + self::DATA)
            ->assertSessionHasErrors(['name', 'timezone', 'upload_mb', 'text_size']);
        $this->patch('/admin/general', array_diff_key(self::DATA, ['theme' => 1]))->assertSessionHasErrors('theme');
        $this->assertSame(0, SystemSetting::query()->count());
    }

    public function test_file_size_applies_to_uploads()
    {
        Storage::fake('local');
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $this->actingAs($pm)->post('/projects/CRM/tickets', ['type' => 'task', 'title' => 'A']);
        $file = fn () => ['files' => [UploadedFile::fake()->create('a.pdf', 1500, 'application/pdf')]];
        SystemSetting::put('general.upload_mb', '1');
        $this->post('/projects/CRM/ticket/1/attachments', $file())->assertSessionHasErrors();
        SystemSetting::put('general.upload_mb', '2');
        $this->post('/projects/CRM/ticket/1/attachments', $file())->assertSessionHasNoErrors();
    }

    public function test_logo_is_redrawn_shown_to_guests_and_replaced()
    {
        Storage::fake('local');
        $this->actingAs($this->admin());
        $this->post('/admin/general/logo', ['logo' => UploadedFile::fake()->create('a.svg', 2, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->post('/admin/general/logo', ['logo' => UploadedFile::fake()->image('a.png', 1200, 300)])->assertSessionHasNoErrors();
        $first = (string) GeneralSettings::imageUrl();
        $this->post('/logout');
        $this->get('/login')->assertInertia(fn ($p) => $p->where('logo', $first))->assertSee('/favicon.svg', false);
        $res = $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertSame([640, 160], array_slice(getimagesizefromstring($res->streamedContent()) ?: [], 0, 2));

        $this->actingAs($this->admin())->post('/admin/general/logo', ['logo' => UploadedFile::fake()->image('b.jpg', 64, 64)]);
        $this->assertCount(1, Storage::disk('local')->allFiles(GeneralSettings::LOGO_DIR));
        $this->get($first)->assertNotFound();
        $this->get('/admin/general')->assertSee('type="image/webp"', false); // logo vuông thì làm luôn icon thẻ trình duyệt
        $this->delete('/admin/general/logo')->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('local')->allFiles(GeneralSettings::LOGO_DIR));
        $this->get('/login');
        $this->assertNull(GeneralSettings::imageUrl());
    }

    public function test_wide_logo_can_stand_alone_with_a_separate_square_icon()
    {
        Storage::fake('local');
        $this->actingAs($this->admin());
        $this->get('/admin/general')->assertInertia(fn ($p) => $p->where('logo', null)->where('logoSquare', null)->where('logoName', true));
        $this->post('/admin/general/logo', ['logo' => UploadedFile::fake()->image('a.png', 512, 138)])->assertSessionHasNoErrors();
        $this->patch('/admin/general', ['show_name' => false] + self::DATA)->assertSessionHasNoErrors();
        // logo ngang không ép vào ô vuông: dùng ô dấu tick cho tới khi có icon riêng
        $this->get('/admin/general')->assertInertia(fn ($p) => $p->whereNot('logo', null)->where('logoSquare', null)->where('logoName', false)->where('settings.show_name', false));

        $this->post('/admin/general/icon', ['logo' => UploadedFile::fake()->image('i.png', 128, 128)])->assertSessionHasNoErrors();
        $icon = (string) GeneralSettings::imageUrl('icon');
        $this->get('/login');
        $this->get('/admin/general')->assertInertia(fn ($p) => $p->where('logoSquare', $icon)->where('icon', $icon));
        $this->get($icon)->assertOk();
        $this->post('/admin/general/khac', ['logo' => UploadedFile::fake()->image('i.png', 128, 128)])->assertNotFound();

        // gỡ logo thì tên hiện lại, dù trước đó đã tắt
        $this->delete('/admin/general/logo');
        $this->get('/admin/general')->assertInertia(fn ($p) => $p->where('logo', null)->where('logoName', true)->where('logoSquare', $icon));
    }

    public function test_pages_open_with_env_values_when_the_settings_table_is_missing()
    {
        Schema::drop('system_settings');
        $this->get('/forgot-password')->assertOk()->assertInertia(fn ($p) => $p->where('name', config('app.name'))->where('logo', null));
    }

    public function test_page_size_and_page_choice_follow_the_user()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        Project::query()->whereKey($project->id)->update(['next_work_item_number' => 1]);

        foreach (range(1, 30) as $n) {
            $this->actingAs($pm)->post('/projects/CRM/tickets', ['type' => 'task', 'title' => "T{$n}"]);
        }

        $this->patch('/preferences', ['per_page' => 30])->assertSessionHasErrors('per_page');
        $this->patch('/preferences', ['per_page' => 25, 'ticket_view' => 'list'])->assertSessionHasNoErrors();
        $this->get('/projects/CRM/tickets/list')->assertInertia(fn ($p) => $p->where('items.per_page', 25)->where('items.total', 30)->count('items.data', 25)->where('preferences.ticket_view', 'list'));
        $this->get('/projects/CRM/tickets/list?page=2')->assertInertia(fn ($p) => $p->count('items.data', 5));
    }
}
