<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Bộ lọc ticket đã lưu: riêng từng người trong từng dự án. */
class SavedFilterTest extends TestCase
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

    /** @param  array<string, mixed>  $filters */
    private function store(string $name, array $filters)
    {
        return $this->post('/projects/CRM/saved-filters', ['name' => $name, 'filters' => $filters]);
    }

    public function test_saves_replaces_and_deletes_own_filters()
    {
        $this->actingAs($this->pm);
        // ô trống và khoá lạ không được lưu
        $this->store('Gấp', ['type' => 'bug', 'assignee' => 'me', 'priority' => '', 'lạ' => 'x'])->assertSessionHasNoErrors();
        $this->store('Gap', ['q' => 'đăng nhập'])->assertSessionHasNoErrors();
        $this->get('/projects/CRM/tickets')->assertInertia(fn ($p) => $p->has('savedFilters', 2));
        $this->assertEquals(['type' => 'bug', 'assignee' => 'me'], SavedFilter::where('name', 'Gấp')->get()->firstWhere('name', 'Gấp')->filters);

        // cùng tên, khác hoa thường: thay bằng bộ lọc mới
        $this->store('GẤP', ['type' => 'task'])->assertSessionHasNoErrors();
        $this->assertSame(2, SavedFilter::count());
        $mine = SavedFilter::all()->firstWhere('name', 'GẤP');
        $this->assertSame(['type' => 'task'], $mine->filters);

        $this->delete("/projects/CRM/saved-filters/{$mine->id}")->assertRedirect();
        $this->assertModelMissing($mine);
    }

    public function test_rejects_empty_wrong_and_too_many_filters()
    {
        $this->actingAs($this->pm);
        $this->store('A', [])->assertSessionHasErrors('name');
        $this->store('', ['type' => 'bug'])->assertSessionHasErrors('name');
        $this->store('A', ['type' => 'lạ'])->assertSessionHasErrors('type');
        $this->store('A', ['q' => ['x']])->assertSessionHasErrors('q');

        foreach (range(1, 30) as $i) {
            $this->store("Lọc {$i}", ['type' => 'bug'])->assertSessionHasNoErrors();
        }

        $this->store('Lọc 31', ['type' => 'bug'])->assertSessionHasErrors('name');
        $this->store('Lọc 30', ['type' => 'task'])->assertSessionHasNoErrors();
        $this->assertSame(30, SavedFilter::count());
    }

    public function test_filters_are_private()
    {
        $this->actingAs($this->pm);
        $this->store('Của PM', ['type' => 'bug']);
        $id = SavedFilter::sole()->id;

        $this->actingAs($this->member($this->project, ['qa']))->get('/projects/CRM/tickets/list')->assertInertia(fn ($p) => $p->has('savedFilters', 0));
        $this->delete("/projects/CRM/saved-filters/{$id}")->assertNotFound();
        $this->actingAs(User::factory()->create());
        $this->store('Người ngoài', ['type' => 'bug'])->assertForbidden();
        $this->delete("/projects/CRM/saved-filters/{$id}")->assertForbidden();
        $this->assertDatabaseCount('saved_filters', 1);
    }
}
