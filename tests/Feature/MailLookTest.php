<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AddedToProjectNotification;
use App\Notifications\ChannelMailNotification;
use App\Notifications\InvitationNotification;
use App\Notify\MailLook;
use App\Settings\GeneralSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;
use Tests\Concerns\ProjectFixtures;
use Tests\TestCase;

/** Mẫu email dùng chung: mọi loại thư cùng một giao diện, màu theo người nhận, logo nằm trong thư. */
class MailLookTest extends TestCase
{
    use ProjectFixtures, RefreshDatabase;

    private function sent(User $user, Notification $notification): Email
    {
        config(['mail.default' => 'array']);
        $box = app('mail.manager')->mailer('array')->getSymfonyTransport();
        $box->flush();
        $user->notifyNow($notification);
        $email = $box->messages()->first()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }

    public function test_colours_match_the_ui_kit()
    {
        $css = (string) file_get_contents(base_path('design/ui-kit/tokens.css'));

        foreach (MailLook::COLORS as $name => $colors) {
            // blue không có khối riêng: nằm ở :root
            $block = $name === 'blue' ? $css : substr($css, (int) strpos($css, "[data-accent=\"{$name}\"]"), 260);

            foreach ($colors as $key => $value) {
                $this->assertStringContainsString("--{$key}: {$value}", $block, "{$name} --{$key}");
            }
        }
    }

    public function test_every_email_uses_the_same_template()
    {
        app()->setLocale('vi');
        $user = User::factory()->create(['preferences' => ['lang' => 'vi', 'accent' => 'blue']]);
        $project = $this->project();

        foreach ([
            'Bạn được giao CRM-12' => new ChannelMailNotification('Bạn được giao CRM-12', 'Sửa lỗi [đăng nhập](http://xau.test) <b>đậm</b>', url('/projects/CRM/ticket/CRM-12')),
            'Lời mời tham gia '.config('app.name') => new InvitationNotification('fake-token', $user, $project),
            $project->name => new AddedToProjectNotification($project, $user),
            'Đặt lại mật khẩu' => new ResetPassword('fake-token'),
            'Xác minh địa chỉ email' => new VerifyEmail,
        ] as $headline => $notification) {
            $email = $this->sent($user, $notification);
            $html = (string) $email->getHtmlBody();

            $this->assertMatchesRegularExpression('~<h1 class="hero-title"[^>]*>[^<]*'.preg_quote($headline, '~').'~u', $html);
            $this->assertSame(1, substr_count($html, 'class="button '), $headline);
            $this->assertStringContainsString('#1A6FC9', $html);
            $this->assertStringContainsString('font-size: 18px', $html);
            $this->assertStringNotContainsString('var(--', $html);
            // dữ liệu người dùng nhập không thành thẻ HTML hay link
            $this->assertStringNotContainsString('<b>đậm</b>', $html);
            $this->assertStringNotContainsString('href="http://xau.test"', $html);
            // hộp thư chỉ đọc chữ vẫn có tiêu đề và link
            $this->assertStringContainsString($headline, (string) $email->getTextBody());
            $this->assertStringContainsString('http', (string) $email->getTextBody());
        }
    }

    public function test_the_colour_follows_the_reader_and_the_logo_travels_inside_the_email()
    {
        Storage::fake(config('uploads.disk'));
        $user = User::factory()->create(['preferences' => ['accent' => 'green']]);
        $plain = $this->sent($user, new ResetPassword('fake-token'));
        $this->assertStringContainsString(MailLook::COLORS['green']['sel-1'], (string) $plain->getHtmlBody());
        $this->assertStringNotContainsString('cid:', (string) $plain->getHtmlBody());
        $this->assertSame([], $plain->getAttachments());

        ob_start();
        imagewebp(imagecreatetruecolor(300, 100));
        GeneralSettings::putImage('logo', (string) ob_get_clean(), true);
        $email = $this->sent($user, new ResetPassword('fake-token'));

        $this->assertStringContainsString('width="120" height="40"', (string) $email->getHtmlBody());
        $this->assertCount(1, $email->getAttachments());
        $this->assertSame('image/png', $email->getAttachments()[0]->getContentType());
        $this->assertStringContainsString('Content-ID', $email->toString());
    }
}
