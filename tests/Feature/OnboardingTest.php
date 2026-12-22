<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Tour hướng dẫn: đã xem lưu theo tài khoản, xem lại từ đầu (components/tour/tour.tsx) */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_seen_tours_are_saved_per_user_and_can_be_reset()
    {
        $user = User::factory()->create();

        // tài khoản mới: chưa xem tour nào, trang nhận trạng thái qua auth.user để tự bật tour
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->missing('auth.user.onboarding.seen'));

        $this->actingAs($user)->postJson('/onboarding', ['action' => 'seen', 'key' => 'dashboard'])->assertOk()->assertJson(['seen' => ['dashboard']]);
        $first = $user->refresh()->onboarding['seen']['dashboard'];
        $this->actingAs($user)->postJson('/onboarding', ['action' => 'seen', 'key' => 'dashboard'])->assertOk();
        $this->assertSame($first, $user->refresh()->onboarding['seen']['dashboard']); // giữ lần xem đầu tiên
        $this->actingAs($user)->postJson('/onboarding', ['action' => 'seen', 'key' => 'project'])->assertJson(['seen' => ['dashboard', 'project']]);
        // tour của từng trang: khoá là tên trang
        $this->actingAs($user)->postJson('/onboarding', ['action' => 'seen', 'key' => 'projects/test-cases'])->assertJson(['seen' => ['dashboard', 'project', 'projects/test-cases']]);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('auth.user.onboarding.seen.dashboard'));

        // khoá lạ bị từ chối; không ghi nhật ký hoạt động
        $this->actingAs($user)->postJson('/onboarding', ['action' => 'seen', 'key' => '../Khác!'])->assertStatus(422);
        $this->assertSame(0, Activity::query()->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)->where('event', 'updated')->count());

        // Xem lại hướng dẫn: về Tổng quan, tour hiện lại
        $this->actingAs($user)->post('/onboarding', ['action' => 'reset'])->assertRedirect('/dashboard');
        $this->assertNull($user->refresh()->onboarding);
        $this->assertSame('success', session('inertia.flash_data.toast.type'));
    }

    public function test_guests_cannot_save_tour_state()
    {
        $this->postJson('/onboarding', ['action' => 'seen', 'key' => 'dashboard'])->assertUnauthorized();
    }
}
