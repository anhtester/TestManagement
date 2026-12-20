<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local', ['serve' => true]);
    }

    public function test_profile_fields_are_saved()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'QA Lead',
                'email' => $user->email,
                'phone' => '+84 901 234 567',
                'job_title' => 'Test Lead',
                'department' => 'Nhóm QA CRM',
                'bio' => 'Phụ trách regression.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('+84 901 234 567', $user->phone);
        $this->assertSame('Test Lead', $user->job_title);
        $this->assertSame('Nhóm QA CRM', $user->department);
        $this->assertSame('Phụ trách regression.', $user->bio);
    }

    public function test_profile_fields_are_optional_and_validated()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'A', 'email' => $user->email, 'phone' => 'gọi tôi'])
            ->assertSessionHasErrors('phone');

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'A', 'email' => $user->email, 'bio' => str_repeat('x', 501)])
            ->assertSessionHasErrors('bio');

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'A', 'email' => $user->email])
            ->assertSessionHasNoErrors();
    }

    public function test_avatar_is_re_encoded_as_a_square_webp()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('me.jpg', 800, 500)])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertNotNull($user->avatar_path);
        $this->assertStringStartsWith('avatars/'.$user->id.'-', $user->avatar_path);
        Storage::disk('local')->assertExists($user->avatar_path);

        $info = getimagesizefromstring(Storage::disk('local')->get($user->avatar_path));
        $this->assertSame([256, 256, 'image/webp'], [$info[0], $info[1], $info['mime']]);
    }

    public function test_new_avatar_replaces_and_deletes_the_old_file()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)]);
        $old = $user->refresh()->avatar_path;

        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('b.png', 200, 200)]);
        $new = $user->refresh()->avatar_path;

        $this->assertNotSame($old, $new);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($new);
    }

    public function test_non_images_and_oversized_files_are_rejected()
    {
        $user = User::factory()->create();

        // đuôi .jpg nhưng nội dung không phải ảnh: loại theo nội dung thật
        $fake = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo "x";');
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => $fake])->assertSessionHasErrors('avatar');

        $svg = UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => $svg])->assertSessionHasErrors('avatar');

        $big = UploadedFile::fake()->image('big.jpg', 300, 300)->size(3000);
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => $big])->assertSessionHasErrors('avatar');

        $tiny = UploadedFile::fake()->image('tiny.png', 20, 20);
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => $tiny])->assertSessionHasErrors('avatar');

        $this->assertNull($user->refresh()->avatar_path);
    }

    public function test_avatar_can_be_removed()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)]);
        $path = $user->refresh()->avatar_path;

        $this->actingAs($user)->delete(route('avatar.destroy'))->assertSessionHasNoErrors();

        $this->assertNull($user->refresh()->avatar_path);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_avatar_file_is_deleted_with_the_account()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)]);
        $path = $user->refresh()->avatar_path;

        $user->delete();

        Storage::disk('local')->assertMissing($path);
    }

    public function test_avatar_is_served_only_through_a_signed_url()
    {
        // ổ "local" thật (serve => true) trỏ vào thư mục tạm, để có URL ký thật
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tm-avatar-'.uniqid();
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');

        try {
            $user = User::factory()->create();
            $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)]);

            $url = $user->refresh()->avatar;
            $this->assertStringContainsString('signature=', $url);
            $this->assertStringContainsString('expires=', $url);
            $this->assertArrayNotHasKey('avatar_path', $user->toArray());

            $this->actingAs($user)->get(route('profile.edit'))
                ->assertInertia(fn ($page) => $page->where('auth.user.avatar', $url));

            $this->get($url)->assertOk();
            $this->get(strtok($url, '?'))->assertForbidden();
        } finally {
            Storage::disk('local')->deleteDirectory('avatars');
            @rmdir($root);
        }
    }

    public function test_guests_cannot_upload()
    {
        $this->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)])
            ->assertRedirect(route('login'));
    }
}
