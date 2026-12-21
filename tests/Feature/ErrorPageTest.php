<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_pages_follow_the_app_language_and_say_what_to_do(): void
    {
        // không khớp route nào: chưa có phiên đăng nhập, dùng tiếng mặc định
        $this->get('/khong-co-trang-nay')->assertNotFound()->assertSee('Không tìm thấy trang')->assertSee('Về trang chính');

        $user = User::factory()->create(['preferences' => ['lang' => 'en']]);
        $this->actingAs($user)->get('/projects/NOPE')->assertNotFound()->assertSee('Page not found');

        foreach ([403, 419, 429, 500, 503] as $code) {
            Route::middleware('web')->get("/loi-$code", fn () => abort($code));
            $this->get("/loi-$code")->assertStatus($code)->assertSee(__("errors.$code.title", locale: 'en'))->assertDontSee("errors.$code");
        }
    }

    public function test_api_errors_stay_json(): void
    {
        $this->get('/api/v1/khong-co')->assertNotFound()->assertHeader('content-type', 'application/json');
    }
}
