<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_first_admin_or_promotes_an_existing_user()
    {
        $this->artisan('tm:admin', ['email' => 'Boss@Example.com'])->expectsOutputToContain('Đã tạo Admin')->assertSuccessful();
        $admin = User::query()->where('email', 'boss@example.com')->sole();
        $this->assertSame([true, 'boss'], [$admin->is_admin, $admin->name]);
        $this->assertNotNull($admin->email_verified_at);

        $user = User::factory()->create(['is_admin' => false]);
        $hash = $user->password;
        $this->artisan('tm:admin', ['email' => $user->email])->assertSuccessful();
        $this->assertSame([true, $hash], [$user->refresh()->is_admin, $user->password]);
        $this->assertFalse(Hash::check('', $hash));

        $this->artisan('tm:admin', ['email' => 'khong-phai-email'])->assertFailed();
    }
}
