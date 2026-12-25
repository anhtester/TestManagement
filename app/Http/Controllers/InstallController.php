<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Demo\DemoProject;
use App\Support\Installer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Trình cài đặt web (docs/INSTALL.md). Middleware RedirectToInstaller chỉ mở trang này khi chưa cài. */
class InstallController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private readonly Installer $installer) {}

    public function show(Request $request): Response
    {
        return Inertia::render('auth/install', [
            'checks' => $this->installer->checks(),
            'phpIni' => $this->installer->phpIni(),
            'ready' => $this->installer->ready(),
            'local' => Installer::local(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'defaults' => ['app_url' => $request->root(), 'db_host' => 'localhost', 'db_port' => 3306, 'mail_port' => 587],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->installer->ready(), 422);

        // cài bằng install.bat: địa chỉ và cơ sở dữ liệu lấy từ .env, không nhận từ form
        $server = Installer::local() ? [] : [
            'app_url' => ['required', 'url:http,https', 'max:255'],
            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_database' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'db_username' => ['required', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'required_with:mail_host', 'integer', 'between:1,65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from' => ['nullable', 'email', 'max:255'],
        ];

        $data = $request->validate([
            ...$server,
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => $this->passwordRules(),
            'demo' => ['nullable', 'boolean'],
        ]);

        if (Installer::local()) {
            $data = [...$data, ...$this->installer->localSettings()];
        }

        $error = $this->installer->connect([
            'host' => $data['db_host'], 'port' => $data['db_port'], 'database' => $data['db_database'],
            'username' => $data['db_username'], 'password' => $data['db_password'] ?? null,
        ]);

        if ($error !== null) {
            throw ValidationException::withMessages(['db_host' => __(Installer::local() ? 'install.local_db_failed' : 'install.db_failed', ['error' => $error])]);
        }

        if ($this->installer->databaseInUse()) {
            throw ValidationException::withMessages(['db_database' => __('install.db_in_use')]);
        }

        $admin = $this->installer->install($data);
        $demo = null;

        if ($request->boolean('demo')) {
            // hệ thống đã cài xong: dữ liệu mẫu lỗi thì báo, không làm hỏng việc cài
            try {
                $demo = app(DemoProject::class)->create($admin);
            } catch (Throwable $e) {
                report($e);
                Inertia::flash('toast', ['type' => 'warning', 'message' => __('install.toast_demo_failed', ['email' => $admin->email])]);

                return redirect('/login');
            }
        }

        // về trang đăng nhập (người dùng chốt 22-12-2026); dòng cron hiện ở Tổng quan cho Admin tới khi cron chạy
        Inertia::flash('toast', ['type' => 'success', 'message' => __($demo === null ? 'install.toast_done' : 'install.toast_done_demo', ['email' => $admin->email])]);

        return redirect('/login');
    }
}
