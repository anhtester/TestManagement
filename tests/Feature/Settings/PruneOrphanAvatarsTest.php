<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneOrphanAvatarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_old_unused_avatars_are_deleted()
    {
        Storage::fake('local');
        $disk = Storage::disk('local');

        $user = User::factory()->create();
        $disk->put('avatars/in-use.webp', 'x');
        $user->forceFill(['avatar_path' => 'avatars/in-use.webp'])->save();

        $disk->put('avatars/orphan-old.webp', 'x');
        touch($disk->path('avatars/orphan-old.webp'), now()->subHours(2)->getTimestamp());
        $disk->put('avatars/orphan-new.webp', 'x'); // vừa ghi, có thể chưa kịp lưu vào database

        $this->artisan('avatars:prune --dry-run')->assertSuccessful();
        $disk->assertExists('avatars/orphan-old.webp');

        $this->artisan('avatars:prune')->assertSuccessful();

        $disk->assertExists('avatars/in-use.webp');
        $disk->assertMissing('avatars/orphan-old.webp');
        $disk->assertExists('avatars/orphan-new.webp');
    }

    public function test_prune_is_scheduled_daily()
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains($e->command ?? '', 'avatars:prune'));

        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events->first()->expression);
    }
}
