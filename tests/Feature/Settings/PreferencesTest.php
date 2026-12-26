<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use App\Support\Preferences;
use App\Support\Translations;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_language_is_vietnamese()
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="vi"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'vi')
                ->where('preferences.lang', 'vi')
                ->where('preferences.primary', 'blue')
                ->where('preferences.accent', 'blue')
                ->where('preferences.theme', 'system'));
    }

    public function test_guest_can_switch_language_with_a_cookie()
    {
        $response = $this->from(route('login'))
            ->patch(route('preferences.update'), ['lang' => 'en']);

        $response->assertRedirect(route('login'));
        $response->assertCookie(Preferences::COOKIE);
        $this->assertSame('en', json_decode($response->getCookie(Preferences::COOKIE)->getValue() ?? '{}', true)['lang'] ?? null);

        $this->withCookie(Preferences::COOKIE, json_encode(['lang' => 'en']))
            ->get(route('login'))
            ->assertSee('<html lang="en"', false)
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }

    public function test_authenticated_user_preferences_are_saved_to_the_account()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('appearance.edit'))
            ->patch(route('preferences.update'), [
                'lang' => 'en',
                'theme' => 'dark',
                'primary' => 'orange',
                'accent' => 'teal',
                'sidebar' => '#1e3a8a',
                'density' => 'compact',
                'text_size' => 18,
                'text_weight' => 'light',
                'per_page' => 100,
                'ticket_view' => 'list',
            ])
            ->assertRedirect(route('appearance.edit'));

        // MySQL tự sắp lại thứ tự khoá của cột JSON
        $this->assertEquals([
            'lang' => 'en',
            'theme' => 'dark',
            'primary' => 'orange',
            'accent' => 'teal',
            'sidebar' => '#1E3A8A',
            'density' => 'compact',
            'text_size' => 18,
            'text_weight' => 'light',
            'per_page' => 100,
            'ticket_view' => 'list',
            'dashboard' => null,
            'columns' => [],
        ], $user->fresh()->preferences);

        $this->actingAs($user->fresh())
            ->get(route('appearance.edit'))
            ->assertSee('data-theme="dark"', false)
            ->assertSee('data-primary="orange"', false)
            ->assertSee('data-accent="teal"', false)
            ->assertSee('data-density="compact"', false)
            ->assertSee('data-weight="light"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/appearance')
                ->where('locale', 'en')
                ->where('preferences.sidebar', '#1E3A8A')
                ->where('preferences.text_size', 18));
    }

    public function test_partial_update_keeps_other_preferences()
    {
        $user = User::factory()->create(['preferences' => ['lang' => 'en', 'accent' => 'violet']]);

        $this->actingAs($user)->patch(route('preferences.update'), ['density' => 'comfortable']);

        $prefs = $user->fresh()->preferences;
        $this->assertSame('en', $prefs['lang']);
        $this->assertSame('violet', $prefs['accent']);
        $this->assertSame('comfortable', $prefs['density']);
    }

    public function test_invalid_values_are_rejected()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('preferences.update'), [
                'lang' => 'fr',
                'primary' => 'neon',
                'accent' => 'orange',
                'sidebar' => 'red; background: url(x)',
                'density' => 'huge',
                'theme' => 'neon',
                'text_size' => 40,
                'text_weight' => 'thin',
            ])
            ->assertSessionHasErrors(['lang', 'primary', 'accent', 'sidebar', 'density', 'theme', 'text_size', 'text_weight']);

        $this->assertNull($user->fresh()->preferences);
    }

    public function test_account_preferences_win_over_cookie()
    {
        $user = User::factory()->create(['preferences' => ['lang' => 'vi']]);

        $this->actingAs($user)
            ->withCookie(Preferences::COOKIE, json_encode(['lang' => 'en']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'vi'));
    }

    public function test_the_dashboard_layout_belongs_to_the_account_and_can_be_reset()
    {
        $user = User::factory()->create();
        $layout = [
            'rows' => [
                ['columns' => 'one', 'cells' => [['stats']]],
                ['columns' => 'four', 'cells' => [['my-work', 'my-work'], [], ['calendar'], ['modules']]],
            ],
            'hidden' => ['attention'], 'stats' => ['open_bugs', 'projects'], 'stats_hidden' => ['runs'],
        ];

        $response = $this->actingAs($user)->patch(route('preferences.update'), ['dashboard' => $layout])->assertSessionHasNoErrors();
        $layout['rows'][1]['cells'][0] = ['my-work'];
        $this->assertEquals($layout, $user->fresh()->preferences['dashboard']);
        // cookie dùng chung cho cả máy: người đăng nhập sau không được nhận bố cục của người trước
        $this->assertArrayNotHasKey('dashboard', json_decode($response->getCookie(Preferences::COOKIE)->getValue() ?? '{}', true));

        // đổi cài đặt khác thì bố cục giữ nguyên
        $this->actingAs($user->fresh())->patch(route('preferences.update'), ['theme' => 'dark'])->assertSessionHasNoErrors();
        $this->actingAs($user->fresh())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('preferences.dashboard.hidden', ['attention'])->where('preferences.theme', 'dark'));

        $this->actingAs($user->fresh())->patch(route('preferences.update'), ['dashboard' => null])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->preferences['dashboard']);
    }

    public function test_a_layout_saved_before_rows_existed_still_loads()
    {
        $user = User::factory()->create(['preferences' => ['dashboard' => ['top' => ['stats'], 'left' => ['my-work', '<b>'], 'right' => [], 'hidden' => ['attention'], 'gone' => ['x']]]]);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('preferences.dashboard', ['top' => ['stats'], 'left' => ['my-work'], 'right' => [], 'hidden' => ['attention']]));
    }

    public function test_a_malformed_dashboard_layout_is_rejected()
    {
        $user = User::factory()->create();

        $row = fn (mixed $cells, string $columns = 'half'): array => ['rows' => [['columns' => $columns, 'cells' => $cells]]];

        foreach ([
            'x', ['gone' => []], ['rows' => 'stats'], ['rows' => [['cells' => [['stats']]]]], $row([['stats']], 'five'), $row([['<script>']]), $row([array_fill(0, 41, 'stats')]),
            $row([[], [], [], [], []]), $row([[['a']]]), ['hidden' => ['<script>']], ['rows' => array_fill(0, 21, ['columns' => 'one', 'cells' => [['stats']]])],
        ] as $bad) {
            $this->actingAs($user)->patch(route('preferences.update'), ['dashboard' => $bad])->assertSessionHasErrors();
        }

        $this->assertNull($user->fresh()->preferences);
    }

    public function test_tampered_cookie_values_are_ignored()
    {
        $this->withCookie(Preferences::COOKIE, json_encode(['lang' => 'xx', 'sidebar' => '<script>', 'accent' => 'teal', 'text_size' => 200, 'text_weight' => ['x']]))
            ->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('preferences.lang', 'vi')
                ->where('preferences.sidebar', 'default')
                ->where('preferences.accent', 'teal')
                ->where('preferences.text_size', 15)
                ->where('preferences.text_weight', 'default'));
    }

    public function test_english_translations_fall_back_to_vietnamese()
    {
        $vi = json_decode(file_get_contents(lang_path('vi.json')), true);
        $en = json_decode(file_get_contents(lang_path('en.json')), true);

        $this->assertNotEmpty($vi);
        $this->assertSame([], array_values(array_diff(array_keys($vi), array_keys($en))), 'Khoá có trong vi.json nhưng thiếu trong en.json');
        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($vi))), 'Khoá có trong en.json nhưng thiếu trong vi.json');

        foreach (Translations::for('en') as $key => $value) {
            $this->assertNotSame('', trim($value), "Bản dịch rỗng: {$key}");
        }
    }

    /** Hai trang cùng hiện loại của mục trong lô ghi: thiếu một tên là người dùng thấy mã dịch (activity.type.checklist) */
    public function test_every_batch_item_type_is_named_on_both_pages()
    {
        $keys = array_keys(json_decode(file_get_contents(lang_path('vi.json')), true));
        $types = function (string $prefix) use ($keys): array {
            $found = array_map(fn (string $k) => substr($k, strlen($prefix)), array_filter($keys, fn (string $k) => str_starts_with($k, $prefix)));
            sort($found);

            return array_values(array_diff($found, ['unknown'])); // file không nhận ra thì không ghi gì
        };

        $this->assertSame($types('imports.type.'), $types('activity.type.'));
    }

    public function test_preload_headers_stay_small_enough_for_a_proxy()
    {
        $this->assertContains(AddLinkHeadersForPreloadedAssets::using(15), app(Kernel::class)->getMiddlewareGroups()['web']);
    }

    /** Chữ trắng trên nút chính phải dễ đọc ở mọi màu người dùng chọn được; ô mẫu ở trang Giao diện đúng màu thật */
    public function test_every_primary_color_is_readable_with_white_text()
    {
        $css = file_get_contents(base_path('design/ui-kit/tokens.css'));
        $swatches = strstr(file_get_contents(resource_path('js/lib/look.ts')), 'ACCENTS', true);
        $luminance = fn (string $hex): float => array_sum(array_map(function (string $part, float $weight): float {
            $v = hexdec($part) / 255;

            return $weight * ($v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4);
        }, str_split($hex, 2), [0.2126, 0.7152, 0.0722]));

        foreach (Preferences::PRIMARIES as $name) {
            $rule = $name === 'blue' ? $css : (string) strstr($css, "[data-primary=\"{$name}\"]");
            $this->assertSame(1, preg_match('/--primary-1: #(\w{6}); --primary-2: #(\w{6});\s.*?--primary-hover-1: #(\w{6})/s', $rule, $colors), $name);
            $this->assertStringContainsString("{ id: '{$name}', swatch: '#{$colors[1]}' }", $swatches);

            foreach (array_slice($colors, 1) as $hex) {
                $this->assertGreaterThanOrEqual(4.5, 1.05 / ($luminance($hex) + 0.05), "{$name} #{$hex}");
            }
        }
    }

    public function test_validation_messages_follow_the_language()
    {
        $this->post(route('login.store'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'Vui lòng nhập email.']);

        $this->withCookie(Preferences::COOKIE, json_encode(['lang' => 'en']))
            ->post(route('login.store'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'The email field is required.']);
    }

    public function test_table_columns_are_saved_to_the_account_one_table_at_a_time()
    {
        $user = User::factory()->create();
        $audit = ['order' => ['actor', 'action', 'module'], 'hidden' => ['module'], 'pins' => ['actor' => 'left']];
        $save = fn (array $columns) => $this->actingAs($user)->patchJson(route('preferences.update'), ['columns' => $columns]);

        // lưu ngầm: không chuyển trang; không vào cookie vì là của riêng tài khoản
        $response = $save(['audit' => $audit])->assertNoContent();
        $this->assertArrayNotHasKey('columns', json_decode($response->getCookie(Preferences::COOKIE)->getValue() ?? '{}', true));

        // bảng khác, cài đặt khác không đụng tới bảng đã lưu
        $save(['runs' => ['order' => ['a'], 'hidden' => [], 'pins' => []]])->assertNoContent();
        $this->patch(route('preferences.update'), ['theme' => 'dark']);
        $this->assertEquals($audit, $user->fresh()->preferences['columns']['audit']);
        $this->get(route('appearance.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('preferences.columns.audit.hidden', ['module'])->has('preferences.columns.runs')->where('preferences.theme', 'dark'));

        // người khác không thấy
        $this->actingAs(User::factory()->create())->get(route('appearance.edit'))->assertInertia(fn (Assert $page) => $page->where('preferences.columns', []));

        // Đặt lại: bỏ riêng bảng đó
        $save(['audit' => null])->assertNoContent();
        $this->assertSame(['runs'], array_keys($user->fresh()->preferences['columns']));

        $save(['audit' => ['order' => ['<script>']]])->assertJsonValidationErrors('columns.audit.order.0');
        $save(['audit' => ['pins' => ['actor' => 'top']]])->assertJsonValidationErrors('columns.audit.pins.actor');
        $save(['<b>' => $audit])->assertNoContent();
        $this->assertSame(['runs'], array_keys($user->fresh()->preferences['columns']));
    }
}
