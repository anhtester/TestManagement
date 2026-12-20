<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_redirects_to_dashboard()
    {
        $this->get(route('home'))->assertRedirect('/dashboard');
    }

    public function test_guests_land_on_login()
    {
        $this->followingRedirects()->get(route('home'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('auth/login'));
    }

    public function test_users_land_on_dashboard()
    {
        $this->actingAs(User::factory()->create())
            ->followingRedirects()->get(route('home'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('dashboard'));
    }
}
