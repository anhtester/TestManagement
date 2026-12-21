<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\WorkItems\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Mỗi người tự chọn loại thông báo trong app muốn nhận; người khác không bị ảnh hưởng. */
class NotificationSettingsTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    public function test_everything_is_on_by_default_and_choices_are_saved()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/settings/notifications')->assertOk()
            ->assertInertia(fn ($page) => $page->where('kinds', User::NOTIFICATION_KINDS)->where('enabled', User::NOTIFICATION_KINDS));

        $this->put('/settings/notifications', ['enabled' => ['mentioned']])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [$user->refresh()->wantsNotification('assigned'), $user->wantsNotification('mentioned')]);
        $this->put('/settings/notifications', ['enabled' => []])->assertSessionHasNoErrors();
        $this->assertFalse($user->refresh()->wantsNotification('mentioned'));
        $this->put('/settings/notifications', ['enabled' => User::NOTIFICATION_KINDS]);
        $this->assertNull($user->refresh()->muted_notifications);
        $this->put('/settings/notifications', ['enabled' => ['la']])->assertSessionHasErrors('enabled.0');
    }

    public function test_muted_kinds_are_not_sent_but_the_next_kind_still_is()
    {
        $project = $this->project();
        $pm = $this->member($project, ['project_manager']);
        $dev = $this->member($project, ['developer']);
        $tickets = app(WorkItemService::class);
        $dev->forceFill(['muted_notifications' => ['assigned', 'mentioned']])->save();

        $item = $tickets->create($project, $pm, ['type' => 'task', 'title' => 'x', 'assignee_id' => $dev->id]);
        $this->assertSame(0, $dev->notifications()->count());

        // tắt "nhắc tên" nhưng vẫn theo dõi ticket: được báo là có comment mới
        $tickets->comment($item, $pm, "@{$dev->name} xem giúp");
        $this->assertSame('commented', $dev->notifications()->sole()->data['kind']);
    }
}
