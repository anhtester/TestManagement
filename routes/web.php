<?php

use App\Auth\Sso;
use App\Http\Controllers\Admin\BackgroundController as AdminBackgroundController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\CleanupController;
use App\Http\Controllers\Admin\DataController;
use App\Http\Controllers\Admin\GeneralSettingsController;
use App\Http\Controllers\Admin\NotificationChannelController;
use App\Http\Controllers\Admin\RecaptchaController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SsoSettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\BackgroundController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardWidgetController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\Projects\AiChatController;
use App\Http\Controllers\Projects\AttachmentController;
use App\Http\Controllers\Projects\AutomationController;
use App\Http\Controllers\Projects\AutomationReportController;
use App\Http\Controllers\Projects\AutomationSourceController;
use App\Http\Controllers\Projects\ChangeRequestController;
use App\Http\Controllers\Projects\ChecklistController;
use App\Http\Controllers\Projects\DocumentController;
use App\Http\Controllers\Projects\ImportController;
use App\Http\Controllers\Projects\IntegrationController;
use App\Http\Controllers\Projects\JobController;
use App\Http\Controllers\Projects\LabelController;
use App\Http\Controllers\Projects\MemberController;
use App\Http\Controllers\Projects\MilestoneController;
use App\Http\Controllers\Projects\ModuleController;
use App\Http\Controllers\Projects\NoteController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\QuickRunController;
use App\Http\Controllers\Projects\ReportController;
use App\Http\Controllers\Projects\RequirementController;
use App\Http\Controllers\Projects\RequirementEditController;
use App\Http\Controllers\Projects\RunController;
use App\Http\Controllers\Projects\RunEnvironmentController;
use App\Http\Controllers\Projects\RunnerController;
use App\Http\Controllers\Projects\SavedFilterController;
use App\Http\Controllers\Projects\SuiteController;
use App\Http\Controllers\Projects\TestCaseController;
use App\Http\Controllers\Projects\TicketCommentController;
use App\Http\Controllers\Projects\TicketController;
use App\Http\Controllers\Projects\TicketIssueController;
use App\Http\Controllers\Projects\TicketStatusController;
use App\Http\Controllers\Projects\TicketTypeController;
use App\Http\Controllers\Projects\TokenController;
use App\Http\Controllers\Projects\TrashController;
use App\Http\Controllers\Projects\VersionController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TraceViewerController;
use App\Http\Controllers\UpgradeController;
use App\Models\IssueTracker;
use App\Settings\GeneralSettings;
use App\Support\Guide;
use App\Support\ItemKey;
use Illuminate\Support\Facades\Route;

// Ứng dụng nội bộ: trang gốc vào thẳng Tổng quan (chưa đăng nhập thì middleware auth đưa sang trang đăng nhập)
// logo Admin tải lên, hiện cả ở trang đăng nhập
Route::get('brand/{file}', [GeneralSettingsController::class, 'show'])->where('file', '[A-Za-z0-9]+\.webp')->name('brand.logo');

Route::redirect('/', '/dashboard')->name('home');

// Trình cài đặt web cho cPanel (docs/INSTALL.md): chỉ mở khi .env có APP_INSTALLER=true (RedirectToInstaller)
Route::get('install', [InstallController::class, 'show'])->name('install.show');
Route::post('install', [InstallController::class, 'store'])->name('install.store');

// Nâng cấp cơ sở dữ liệu sau khi chép bản mới lên (EnsureDatabaseReady đưa mọi trang về đây). Không đặt sau auth: người chưa
// đăng nhập phải thấy vì sao hệ thống dừng
Route::get('upgrade', [UpgradeController::class, 'show'])->name('upgrade.show');
Route::post('upgrade', [UpgradeController::class, 'store'])->name('upgrade.store');

// Việc chạy nền khi máy chủ không có cron: trình duyệt gọi ngầm mỗi phút. Không phiên, không đăng nhập (BackgroundController)
Route::post('background/run', BackgroundController::class)->withoutMiddleware('web')->name('background.ping');

// Nhận lời mời: Admin tạo tài khoản, người được mời tự đặt mật khẩu (không có đăng ký công khai)
Route::middleware('guest')->group(function () {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'store'])->name('invitation.store');
});

// Đăng nhập bằng Google / GitHub (Admin bật ở Quản trị → Đăng nhập Google / GitHub). Người đã đăng nhập đi cùng đường
// này để nối thêm tài khoản (Cài đặt → Bảo mật)
Route::whereIn('provider', Sso::PROVIDERS)->group(function () {
    Route::get('auth/{provider}/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('auth/{provider}/callback', [SsoController::class, 'callback'])->name('sso.callback');
});
Route::delete('settings/sso/{provider}', [SsoController::class, 'unlink'])->middleware('auth')->whereIn('provider', Sso::PROVIDERS)->name('sso.unlink');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('trace-viewer/{file}', TraceViewerController::class)->whereIn('file', ['index.html', 'snapshot.html', 'sw.bundle.js'])->name('trace-viewer');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    // widget chỉ tải số liệu khi người dùng bật nó lên
    Route::get('dashboard/runs', [DashboardWidgetController::class, 'runs'])->name('dashboard.runs');
    Route::get('dashboard/calendar', [DashboardWidgetController::class, 'calendar'])->name('dashboard.calendar');

    // tour hướng dẫn: đã xem / xem lại từ đầu
    Route::post('onboarding', [OnboardingController::class, 'update'])->name('onboarding.update');

    // Ctrl+K
    Route::get('search', SearchController::class)->name('search');
    Route::get('search/projects', [SearchController::class, 'projects'])->name('search.projects');

    // Hướng dẫn REST API, MCP, Runner: đọc từ docs/*.md
    Route::get('guides/{guide}', GuideController::class)->whereIn('guide', array_keys(Guide::FILES))->name('guides.show');

    // tra cứu và gọi thử từng lệnh REST API (Scalar), đọc file OpenAPI bên dưới
    Route::inertia('guides/reference', 'guide-reference')->name('guides.reference');
    // bản OpenAPI của docs/API.md, để nhập vào Postman hay sinh mã
    Route::get('guides/openapi.json', [GuideController::class, 'openapi'])->name('guides.openapi');

    // Chuông thông báo
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/all', [NotificationController::class, 'page'])->name('notifications.page');
    Route::post('notifications/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('projects/{project}/export.zip', [ProjectController::class, 'export'])->name('projects.export');
    Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::patch('projects/{project}/review-limits', [ProjectController::class, 'reviewLimits'])->name('projects.review-limits');
    Route::patch('projects/{project}/bug-defaults', [ProjectController::class, 'saveBugDefaults'])->name('projects.bug-defaults');

    Route::post('projects/{project}/modules', [ModuleController::class, 'store'])->name('projects.modules.store');
    Route::patch('projects/{project}/modules/{module}', [ModuleController::class, 'update'])->name('projects.modules.update');

    Route::get('projects/{project}/members', [MemberController::class, 'index'])->name('projects.members.index');
    Route::post('projects/{project}/members', [MemberController::class, 'store'])->name('projects.members.store');
    Route::post('projects/{project}/members/invite', [MemberController::class, 'invite'])->name('projects.members.invite');
    Route::post('projects/{project}/members/{member}/invite', [MemberController::class, 'resend'])->whereNumber('member')->name('projects.members.resend');
    Route::patch('projects/{project}/members/{member}', [MemberController::class, 'update'])->name('projects.members.update');
    Route::delete('projects/{project}/members/{member}', [MemberController::class, 'destroy'])->name('projects.members.destroy');
    Route::post('projects/{project}/members/{member}/permission', [MemberController::class, 'permission'])->name('projects.members.permission');
    Route::post('projects/{project}/members/{member}/reset', [MemberController::class, 'resetPermissions'])->name('projects.members.reset');

    // Ticket: Kanban, backlog, danh sách, chi tiết. {number} là số trong mã CRM-12
    Route::prefix('projects/{project}')->name('projects.')->group(function () {
        Route::get('tickets', [TicketController::class, 'board'])->name('tickets.board');
        Route::get('tickets/backlog', [TicketController::class, 'backlog'])->name('tickets.backlog');
        Route::get('tickets/list', [TicketController::class, 'list'])->name('tickets.list');
        Route::get('tickets/export', [TicketController::class, 'export'])->name('tickets.export');
        Route::get('tickets/candidates', [TicketController::class, 'candidates'])->name('tickets.candidates');

        Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::post('tickets/bulk', [TicketController::class, 'bulk'])->name('tickets.bulk');
        Route::patch('ticket/{number}', [TicketController::class, 'update'])->where('number', ItemKey::PATTERN)->name('tickets.update');
        Route::post('ticket/{number}/move', [TicketController::class, 'move'])->where('number', ItemKey::PATTERN)->name('tickets.move');
        Route::delete('ticket/{number}', [TicketController::class, 'destroy'])->where('number', ItemKey::PATTERN)->name('tickets.destroy');
        Route::post('ticket/{number}/watch', [TicketController::class, 'watch'])->where('number', ItemKey::PATTERN)->name('tickets.watch');
        Route::post('ticket/{number}/links', [TicketController::class, 'link'])->where('number', ItemKey::PATTERN)->name('tickets.link');
        Route::delete('ticket/{number}/links/{link}', [TicketController::class, 'unlink'])->where('number', ItemKey::PATTERN)->withoutScopedBindings()->name('tickets.unlink');
        Route::post('ticket/{number}/issues', [TicketIssueController::class, 'store'])->where('number', ItemKey::PATTERN)->name('tickets.issues.store');
        Route::post('ticket/{number}/issues/{link}/sync', [TicketIssueController::class, 'sync'])->where('number', ItemKey::PATTERN)->withoutScopedBindings()->name('tickets.issues.sync');
        Route::delete('ticket/{number}/issues/{link}', [TicketIssueController::class, 'destroy'])->where('number', ItemKey::PATTERN)->withoutScopedBindings()->name('tickets.issues.destroy');
        Route::post('ticket/{number}/reject', [TicketController::class, 'reject'])->where('number', ItemKey::PATTERN)->name('tickets.reject');
        Route::post('ticket/{number}/confirm', [TicketController::class, 'confirm'])->where('number', ItemKey::PATTERN)->name('tickets.confirm');
        Route::post('ticket/{number}/retests', [TicketController::class, 'retest'])->where('number', ItemKey::PATTERN)->name('tickets.retests');
        Route::post('ticket/{number}/test-cases', [TicketController::class, 'testCase'])->where('number', ItemKey::PATTERN)->name('tickets.test-cases');

        Route::post('ticket/{number}/comments', [TicketCommentController::class, 'store'])->where('number', ItemKey::PATTERN)->name('tickets.comments.store');
        Route::patch('comments/{comment}', [TicketCommentController::class, 'update'])->withoutScopedBindings()->name('comments.update');
        Route::delete('comments/{comment}', [TicketCommentController::class, 'destroy'])->withoutScopedBindings()->name('comments.destroy');
        Route::post('ticket/{number}/attachments', [AttachmentController::class, 'store'])->where('number', ItemKey::PATTERN)->name('tickets.attachments.store');
        Route::post('ticket/{number}/uploads', [AttachmentController::class, 'start'])->where('number', ItemKey::PATTERN)->name('tickets.uploads');
        Route::post('uploads', [AttachmentController::class, 'start'])->name('uploads.start');
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->withoutScopedBindings()->name('attachments.destroy');

        Route::get('automation/traces/{attachment}', [AttachmentController::class, 'trace'])->withoutScopedBindings()->name('automation.trace');
        Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->middleware('signed:relative,download')->withoutScopedBindings()->name('attachments.show');
        Route::get('ticket/{number}', [TicketController::class, 'show'])->where('number', ItemKey::PATTERN)->name('tickets.show');
        Route::get('tickets/{number}', [TicketController::class, 'show'])->where('number', ItemKey::PATTERN)->name('tickets.legacy'); // địa chỉ cũ: CanonicalItemKey chuyển sang /ticket/…

        // Lần chạy test: {number} là số trong mã CRM-R12
        Route::get('runs', [RunController::class, 'index'])->name('runs.index');
        Route::get('runs/new', [RunController::class, 'create'])->name('runs.create');
        Route::get('runs/cases', [RunController::class, 'cases'])->name('runs.cases');
        Route::get('runs/quick', [QuickRunController::class, 'options'])->name('runs.quick-options');
        Route::post('runs/quick', [QuickRunController::class, 'store'])->name('runs.quick');
        Route::get('run/{number}/report.md', [RunController::class, 'export'])->where('number', ItemKey::PATTERN)->name('runs.export');
        Route::get('run/{number}', [RunController::class, 'show'])->where('number', ItemKey::PATTERN)->name('runs.show');
        Route::get('runs/{number}', [RunController::class, 'show'])->where('number', ItemKey::PATTERN)->name('runs.legacy'); // địa chỉ cũ: CanonicalItemKey chuyển sang /run/…
        Route::post('runs', [RunController::class, 'store'])->name('runs.store');
        Route::post('run-environments', [RunEnvironmentController::class, 'store'])->name('run-environments.store');
        Route::delete('run-environments/{environment}', [RunEnvironmentController::class, 'destroy'])->withoutScopedBindings()->name('run-environments.destroy');
        Route::patch('run/{number}', [RunController::class, 'update'])->where('number', ItemKey::PATTERN)->name('runs.update');
        Route::delete('run/{number}', [RunController::class, 'destroy'])->where('number', ItemKey::PATTERN)->name('runs.destroy');
        Route::post('run/{number}/status', [RunController::class, 'status'])->where('number', ItemKey::PATTERN)->name('runs.status');
        Route::post('run/{number}/retest', [RunController::class, 'retest'])->where('number', ItemKey::PATTERN)->name('runs.retest');
        Route::post('run/{number}/duplicate', [RunController::class, 'duplicate'])->where('number', ItemKey::PATTERN)->name('runs.duplicate');
        Route::post('run/{number}/cases', [RunController::class, 'addCases'])->where('number', ItemKey::PATTERN)->name('runs.add-cases');
        Route::post('run/{number}/assign', [RunController::class, 'assign'])->where('number', ItemKey::PATTERN)->name('runs.assign');
        Route::patch('run/{number}/results/{result}', [RunController::class, 'record'])->whereNumber('result')->where('number', ItemKey::PATTERN)->name('runs.record');
        Route::delete('run/{number}/results/{result}', [RunController::class, 'removeCase'])->whereNumber('result')->where('number', ItemKey::PATTERN)->name('runs.remove-case');
        Route::post('run/{number}/results/{result}/evidence', [RunController::class, 'evidence'])->whereNumber('result')->where('number', ItemKey::PATTERN)->name('runs.evidence');

        // Kế hoạch: bộ test, checklist, rồi mốc release ({slug} là mã mốc, đứng sau cùng vì nhận mọi chữ)
        Route::prefix('plans')->name('plans.')->group(function () {
            Route::get('suites', [SuiteController::class, 'index'])->name('suites.index');
            Route::get('suites/new', [SuiteController::class, 'create'])->name('suites.create');
            Route::post('suites', [SuiteController::class, 'store'])->name('suites.store');
            Route::get('suites/{suite}/edit', [SuiteController::class, 'edit'])->whereNumber('suite')->name('suites.edit');
            Route::patch('suites/{suite}', [SuiteController::class, 'update'])->whereNumber('suite')->name('suites.update');
            Route::delete('suites/{suite}', [SuiteController::class, 'destroy'])->whereNumber('suite')->name('suites.destroy');

            Route::get('checklists', [ChecklistController::class, 'index'])->name('checklists.index');
            Route::get('checklists/new', [ChecklistController::class, 'create'])->name('checklists.create');
            Route::post('checklists', [ChecklistController::class, 'store'])->name('checklists.store');
            Route::get('checklists/{checklist}', [ChecklistController::class, 'show'])->whereNumber('checklist')->name('checklists.show');
            Route::get('checklists/{checklist}/export.md', [ChecklistController::class, 'export'])->whereNumber('checklist')->name('checklists.export');
            Route::delete('checklists/{checklist}', [ChecklistController::class, 'destroy'])->whereNumber('checklist')->name('checklists.destroy');
            Route::post('checklists/{checklist}/runs', [ChecklistController::class, 'start'])->whereNumber('checklist')->name('checklists.start');
            Route::patch('checklists/{checklist}/runs/{run}', [ChecklistController::class, 'record'])->whereNumber(['checklist', 'run'])->name('checklists.record');
            Route::post('checklists/{checklist}/runs/{run}/finish', [ChecklistController::class, 'finish'])->whereNumber(['checklist', 'run'])->name('checklists.finish');

            Route::get('', [MilestoneController::class, 'index'])->name('index');
            Route::get('new', [MilestoneController::class, 'create'])->name('create');
            Route::post('', [MilestoneController::class, 'store'])->name('store');
            Route::get('{slug}/report.md', [MilestoneController::class, 'export'])->name('export');
            Route::get('{slug}', [MilestoneController::class, 'show'])->name('show');
            Route::get('{slug}/edit', [MilestoneController::class, 'edit'])->name('edit');
            Route::patch('{slug}', [MilestoneController::class, 'update'])->name('update');
            Route::delete('{slug}', [MilestoneController::class, 'destroy'])->name('destroy');
            Route::post('{slug}/criteria', [MilestoneController::class, 'verdict'])->name('verdict');
            Route::post('{slug}/decision', [MilestoneController::class, 'decide'])->name('decide');
        });

        // Báo cáo: truy vết, rủi ro release, xu hướng lỗi. Go / no-go nằm ở từng mốc release
        Route::get('reports', [ReportController::class, 'traceability'])->name('reports.traceability');
        Route::get('reports/traceability.csv', [ReportController::class, 'export'])->name('reports.export');
        Route::get('reports/risk', [ReportController::class, 'risk'])->name('reports.risk');
        Route::get('reports/trends', [ReportController::class, 'trends'])->name('reports.trends');
        Route::get('reports/select', [ReportController::class, 'select'])->name('reports.select');
        Route::get('reports/compare', [ReportController::class, 'compare'])->name('reports.compare');
        Route::get('reports/bugs', [ReportController::class, 'bugs'])->name('reports.bugs');

        // Automation: kết quả CI, trạng thái automate từng test case. {number} là số trong mã CRM-A12
        Route::get('automation', [AutomationController::class, 'index'])->name('automation.index');
        Route::get('automation/history', [AutomationController::class, 'history'])->name('automation.history');
        Route::get('automation/cases', [AutomationController::class, 'cases'])->name('automation.cases');
        // tự lấy kết quả từ GitHub Actions
        Route::get('integrations', [IntegrationController::class, 'show'])->name('integrations');
        Route::put('integrations/{provider}', [IntegrationController::class, 'update'])->whereIn('provider', IssueTracker::PROVIDERS)->name('integrations.update');
        Route::patch('integrations/{provider}', [IntegrationController::class, 'toggle'])->whereIn('provider', IssueTracker::PROVIDERS)->name('integrations.toggle');
        Route::post('integrations/{provider}/sync', [IntegrationController::class, 'sync'])->whereIn('provider', IssueTracker::PROVIDERS)->name('integrations.sync');
        Route::delete('integrations/{provider}', [IntegrationController::class, 'destroy'])->whereIn('provider', IssueTracker::PROVIDERS)->name('integrations.destroy');
        Route::get('automation/github', [AutomationSourceController::class, 'show'])->name('automation.github');
        Route::put('automation/github', [AutomationSourceController::class, 'update'])->name('automation.github.update');
        Route::patch('automation/github', [AutomationSourceController::class, 'toggle'])->name('automation.github.toggle');
        Route::post('automation/github/fetch', [AutomationSourceController::class, 'fetch'])->name('automation.github.fetch');
        Route::delete('automation/github', [AutomationSourceController::class, 'destroy'])->name('automation.github.destroy');
        Route::get('automation/{number}', [AutomationController::class, 'show'])->where('number', ItemKey::PATTERN)->name('automation.show');
        Route::post('automation', [AutomationController::class, 'store'])->name('automation.store');
        Route::patch('automation/{number}', [AutomationController::class, 'update'])->where('number', ItemKey::PATTERN)->name('automation.update');
        Route::delete('automation/{number}', [AutomationController::class, 'destroy'])->where('number', ItemKey::PATTERN)->name('automation.destroy');
        // report Allure: trang xem nhúng file HTML trong khung cách ly (AutomationReportController)
        Route::get('automation/{number}/report', [AutomationReportController::class, 'show'])->where('number', ItemKey::PATTERN)->name('automation.report');
        Route::get('automation/{number}/report/file', [AutomationReportController::class, 'file'])->where('number', ItemKey::PATTERN)->name('automation.report.file');
        Route::post('automation/{number}/report', [AutomationReportController::class, 'store'])->where('number', ItemKey::PATTERN)->name('automation.report.store');
        Route::delete('automation/{number}/report', [AutomationReportController::class, 'destroy'])->where('number', ItemKey::PATTERN)->name('automation.report.destroy');

        // Chat AI: ra lệnh cho Claude Code trên GitHub Actions của repo skills (docs/AI-CHAT.md). {chat} là id hội thoại
        Route::get('chat', [AiChatController::class, 'index'])->name('chat.index');
        Route::get('chat/{chat}', [AiChatController::class, 'show'])->whereNumber('chat')->name('chat.show');
        Route::get('chat/{chat}/feed', [AiChatController::class, 'feed'])->whereNumber('chat')->name('chat.feed');
        Route::post('chat', [AiChatController::class, 'store'])->name('chat.store');
        Route::post('chat/{chat}/messages', [AiChatController::class, 'message'])->whereNumber('chat')->name('chat.message');
        Route::post('chat/{chat}/close', [AiChatController::class, 'close'])->whereNumber('chat')->name('chat.close');
        Route::put('chat/settings', [AiChatController::class, 'settings'])->name('chat.settings');
        Route::delete('chat/settings/{repo}', [AiChatController::class, 'disconnect'])->whereNumber('repo')->name('chat.disconnect');
        Route::post('chat/settings/{repo}/sync', [AiChatController::class, 'syncWeb'])->whereNumber('repo')->name('chat.sync-web');

        // Agent: job giao từ web, runner trên máy tester, nhật ký hoạt động. {number} là số trong mã CRM-J5
        Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
        Route::get('jobs/options', [JobController::class, 'options'])->name('jobs.options');
        Route::get('jobs/activity', [JobController::class, 'activity'])->name('jobs.activity');
        Route::get('jobs/runners', [RunnerController::class, 'index'])->name('runners.index');
        Route::get('job/{number}', [JobController::class, 'show'])->where('number', ItemKey::PATTERN)->name('jobs.show');
        Route::get('jobs/{number}', [JobController::class, 'show'])->where('number', ItemKey::PATTERN)->name('jobs.legacy'); // địa chỉ cũ: CanonicalItemKey chuyển sang /job/…
        Route::get('job/{number}/feed', [JobController::class, 'feed'])->where('number', ItemKey::PATTERN)->name('jobs.feed');
        Route::post('jobs', [JobController::class, 'store'])->name('jobs.store');
        Route::post('job/{number}/cancel', [JobController::class, 'cancel'])->where('number', ItemKey::PATTERN)->name('jobs.cancel');
        Route::post('job/{number}/again', [JobController::class, 'again'])->where('number', ItemKey::PATTERN)->name('jobs.again');
        Route::post('jobs/runners', [RunnerController::class, 'store'])->name('runners.store');
        Route::put('jobs/runner-mode', [RunnerController::class, 'mode'])->name('runners.mode');
        Route::patch('jobs/runners/{runner}', [RunnerController::class, 'update'])->withoutScopedBindings()->name('runners.update');
        Route::post('jobs/runners/{runner}/token', [RunnerController::class, 'token'])->withoutScopedBindings()->name('runners.token');
        Route::delete('jobs/runners/{runner}', [RunnerController::class, 'destroy'])->withoutScopedBindings()->name('runners.destroy');

        Route::post('saved-filters', [SavedFilterController::class, 'store'])->name('saved-filters.store');
        Route::delete('saved-filters/{filter}', [SavedFilterController::class, 'destroy'])->whereNumber('filter')->name('saved-filters.destroy');
        Route::post('labels', [LabelController::class, 'store'])->name('labels.store');
        Route::patch('labels/{label}', [LabelController::class, 'update'])->withoutScopedBindings()->name('labels.update');
        Route::delete('labels/{label}', [LabelController::class, 'destroy'])->withoutScopedBindings()->name('labels.destroy');
        Route::post('ticket-types', [TicketTypeController::class, 'store'])->name('ticket-types.store');
        Route::patch('ticket-types/{type}', [TicketTypeController::class, 'update'])->withoutScopedBindings()->name('ticket-types.update');
        Route::delete('ticket-types/{type}', [TicketTypeController::class, 'destroy'])->withoutScopedBindings()->name('ticket-types.destroy');
        Route::post('ticket-statuses', [TicketStatusController::class, 'store'])->name('ticket-statuses.store');
        Route::put('ticket-statuses/order', [TicketStatusController::class, 'order'])->name('ticket-statuses.order');
        Route::patch('ticket-statuses/{status}', [TicketStatusController::class, 'update'])->withoutScopedBindings()->name('ticket-statuses.update');
        Route::delete('ticket-statuses/{status}', [TicketStatusController::class, 'destroy'])->withoutScopedBindings()->name('ticket-statuses.destroy');
    });

    // Xem requirement, test case; ?open=<mã> mở chi tiết bên phải
    Route::get('projects/{project}/requirements', [RequirementController::class, 'index'])->name('projects.requirements.index');
    Route::get('projects/{project}/requirements/options', [RequirementController::class, 'options'])->name('projects.requirements.options');
    Route::get('projects/{project}/requirements/export', [RequirementController::class, 'export'])->name('projects.requirements.export');
    Route::get('projects/{project}/test-cases/export', [TestCaseController::class, 'export'])->name('projects.test-cases.export');
    Route::get('projects/{project}/requirements/ambiguities', [NoteController::class, 'ambiguities'])->name('projects.ambiguities.index');
    Route::patch('projects/{project}/requirements/ambiguities/{code}/assignee', [NoteController::class, 'assign'])->name('projects.ambiguities.assign');
    Route::get('projects/{project}/requirements/ambiguities/export', [NoteController::class, 'export'])->defaults('kind', 'ambiguity')->name('projects.ambiguities.export');
    Route::get('projects/{project}/requirements/risks/export', [NoteController::class, 'export'])->defaults('kind', 'risk')->name('projects.risks.export');
    Route::get('projects/{project}/requirements/risks', [NoteController::class, 'risks'])->name('projects.risks.index');
    Route::prefix('projects/{project}/requirements/documents')->name('projects.documents.')->group(function () {
        Route::get('', [DocumentController::class, 'index'])->name('index');
        Route::post('', [DocumentController::class, 'store'])->name('store');
        Route::patch('{document}', [DocumentController::class, 'update'])->whereNumber('document')->name('update');
        Route::delete('{document}', [DocumentController::class, 'destroy'])->whereNumber('document')->name('destroy');
        Route::get('{document}/download', [DocumentController::class, 'download'])->whereNumber('document')->name('download');
    });
    Route::get('projects/{project}/requirements/changes', [NoteController::class, 'changes'])->name('projects.changes.index');
    Route::prefix('projects/{project}/requirements/change-requests')->name('projects.change-requests.')->group(function () {
        Route::get('', [ChangeRequestController::class, 'index'])->name('index');
        Route::get('new', [ChangeRequestController::class, 'create'])->name('create');
        Route::post('', [ChangeRequestController::class, 'store'])->name('store');
        Route::post('preview', [ChangeRequestController::class, 'preview'])->name('preview');
        Route::get('{change}', [ChangeRequestController::class, 'show'])->whereNumber('change')->name('show');
        Route::get('{change}/edit', [ChangeRequestController::class, 'edit'])->whereNumber('change')->name('edit');
        Route::patch('{change}', [ChangeRequestController::class, 'update'])->whereNumber('change')->name('update');
        Route::delete('{change}', [ChangeRequestController::class, 'destroy'])->whereNumber('change')->name('destroy');
        Route::post('{change}/resolve', [ChangeRequestController::class, 'resolve'])->whereNumber('change')->name('resolve');
    });
    Route::get('projects/{project}/test-cases', [TestCaseController::class, 'index'])->name('projects.test-cases.index');
    Route::patch('projects/{project}/requirements/{reqId}/story', [RequirementController::class, 'story'])->name('projects.requirements.story');
    Route::post('projects/{project}/requirements/bulk', [RequirementController::class, 'bulk'])->name('projects.requirements.bulk');
    Route::post('projects/{project}/assets/{kind}', [RequirementEditController::class, 'store'])->whereIn('kind', ['requirement', 'ambiguity', 'risk'])->name('projects.assets.store');
    Route::patch('projects/{project}/assets/{kind}/{key}', [RequirementEditController::class, 'update'])->whereIn('kind', ['requirement', 'ambiguity', 'risk'])->name('projects.assets.update');
    Route::delete('projects/{project}/assets/{kind}/{key}', [RequirementEditController::class, 'destroy'])->whereIn('kind', ['requirement', 'ambiguity', 'risk'])->name('projects.assets.destroy');
    Route::patch('projects/{project}/test-cases/{tcId}/review', [TestCaseController::class, 'review'])->name('projects.test-cases.review');
    Route::post('projects/{project}/test-cases', [TestCaseController::class, 'store'])->name('projects.test-cases.store');
    Route::post('projects/{project}/test-cases/bulk', [TestCaseController::class, 'bulk'])->name('projects.test-cases.bulk');
    Route::patch('projects/{project}/test-cases/{tcId}', [TestCaseController::class, 'update'])->name('projects.test-cases.update');
    Route::patch('projects/{project}/test-cases/{tcId}/deprecate', [TestCaseController::class, 'deprecate'])->name('projects.test-cases.deprecate');
    Route::delete('projects/{project}/test-cases/{tcId}', [TestCaseController::class, 'destroy'])->name('projects.test-cases.destroy');
    Route::get('projects/{project}/versions/{type}/{id}', [VersionController::class, 'index'])->whereIn('type', ['requirement', 'test_case', 'module_note', 'project_document'])->whereNumber('id')->name('projects.versions');

    Route::get('projects/{project}/audit', [AuditLogController::class, 'project'])->name('projects.audit');
    Route::get('projects/{project}/audit/export', [AuditLogController::class, 'exportProject'])->name('projects.audit.export');
    Route::get('projects/{project}/history/{type}/{id}', [AuditLogController::class, 'history'])->whereNumber('id')->name('projects.history');

    // Nhập Markdown của repo skills; mỗi file là một lô, hoàn tác được
    Route::get('projects/{project}/imports', [ImportController::class, 'index'])->name('projects.imports.index');
    Route::get('projects/{project}/imports/new', [ImportController::class, 'create'])->name('projects.imports.create');
    Route::get('projects/{project}/imports/templates/{kind}', [ImportController::class, 'template'])->whereIn('kind', ['requirements', 'test_cases'])->name('projects.imports.template');
    Route::post('projects/{project}/imports/preview', [ImportController::class, 'preview'])->name('projects.imports.preview');
    Route::post('projects/{project}/imports', [ImportController::class, 'store'])->name('projects.imports.store');
    Route::get('projects/{project}/imports/{batch:code}', [ImportController::class, 'show'])->withoutScopedBindings()->name('projects.imports.show');
    Route::post('projects/{project}/imports/{batch:code}/revert', [ImportController::class, 'revert'])->withoutScopedBindings()->name('projects.imports.revert');

    // Token API / MCP; duyệt, từ chối lô đang chờ
    Route::get('projects/{project}/tokens', [TokenController::class, 'index'])->name('projects.tokens.index');
    Route::post('projects/{project}/tokens', [TokenController::class, 'store'])->name('projects.tokens.store');
    Route::patch('projects/{project}/tokens/{token}/trust', [TokenController::class, 'trust'])->withoutScopedBindings()->name('projects.tokens.trust');
    Route::post('projects/{project}/tokens/{token}/revoke', [TokenController::class, 'revoke'])->withoutScopedBindings()->name('projects.tokens.revoke');
    Route::post('projects/{project}/imports/{batch:code}/approve', [ImportController::class, 'approve'])->withoutScopedBindings()->name('projects.imports.approve');
    Route::post('projects/{project}/imports/{batch:code}/reject', [ImportController::class, 'reject'])->withoutScopedBindings()->name('projects.imports.reject');

    Route::get('projects/{project}/trash', [TrashController::class, 'index'])->name('projects.trash.index');
    Route::post('projects/{project}/trash/{type}/{id}/restore', [TrashController::class, 'restore'])->whereNumber('id')->name('projects.trash.restore');
    Route::post('projects/{project}/trash/restore', [TrashController::class, 'restoreMany'])->name('projects.trash.restore-many');
    Route::post('projects/{project}/trash/purge', [TrashController::class, 'purge'])->name('projects.trash.purge');
    Route::delete('projects/{project}/trash', [TrashController::class, 'clear'])->name('projects.trash.clear');

    // Quản trị hệ thống: chỉ Admin (UserPolicy, RoleController, AuditLogController::index)
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::put('users/{user}/projects', [UserController::class, 'updateProjects'])->name('users.projects');
        Route::post('users/{user}/resend', [UserController::class, 'resendInvitation'])->name('users.resend');
        Route::post('users/{user}/toggle-disabled', [UserController::class, 'toggleDisabled'])->name('users.toggle-disabled');
        Route::put('users/{user}/view-all', [UserController::class, 'viewAll'])->name('users.view-all');
        Route::post('users/{user}/toggle-admin', [UserController::class, 'toggleAdmin'])->name('users.toggle-admin');
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::patch('roles', [RoleController::class, 'update'])->name('roles.update');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
        Route::patch('roles/{role}', [RoleController::class, 'rename'])->name('roles.rename');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('backups/{name}', [BackupController::class, 'download'])->name('backups.download');
        Route::post('backups/{name}/restore', [BackupController::class, 'restore'])->name('backups.restore');
        Route::delete('backups/{name}', [BackupController::class, 'destroy'])->name('backups.destroy');
        Route::get('cleanup', [CleanupController::class, 'index'])->name('cleanup.index');
        Route::delete('cleanup', [CleanupController::class, 'destroy'])->name('cleanup.destroy');
        Route::put('cleanup/settings', [CleanupController::class, 'settings'])->name('cleanup.settings');
        Route::post('demo', [DataController::class, 'demo'])->name('demo.store');
        Route::delete('demo', [DataController::class, 'removeDemo'])->name('demo.destroy');
        Route::delete('data', [DataController::class, 'wipe'])->name('data.wipe');
        Route::get('background', [AdminBackgroundController::class, 'index'])->name('background.index');
        Route::post('background', [AdminBackgroundController::class, 'run'])->name('background.run');
        Route::get('general', [GeneralSettingsController::class, 'index'])->name('general.index');
        Route::patch('general', [GeneralSettingsController::class, 'update'])->name('general.update');
        Route::post('general/{kind}', [GeneralSettingsController::class, 'image'])->whereIn('kind', GeneralSettings::IMAGES)->name('general.image');
        Route::delete('general/{kind}', [GeneralSettingsController::class, 'removeImage'])->whereIn('kind', GeneralSettings::IMAGES)->name('general.image.remove');
        Route::get('sso', [SsoSettingsController::class, 'index'])->name('sso.index');
        Route::put('sso', [SsoSettingsController::class, 'update'])->name('sso.update');
        Route::put('sso/recaptcha', [RecaptchaController::class, 'update'])->name('recaptcha.update');
        Route::delete('sso/recaptcha', [RecaptchaController::class, 'destroy'])->name('recaptcha.destroy');
        Route::delete('sso/{provider}', [SsoSettingsController::class, 'forget'])->whereIn('provider', Sso::PROVIDERS)->name('sso.forget');
        Route::get('notifications', [NotificationChannelController::class, 'index'])->name('notifications.index');
        Route::put('notifications', [NotificationChannelController::class, 'update'])->name('notifications.update');
        Route::delete('notifications/telegram', [NotificationChannelController::class, 'removeTelegram'])->name('notifications.telegram.remove');
        Route::delete('notifications/mail', [NotificationChannelController::class, 'removeMail'])->name('notifications.mail.remove');
        Route::post('notifications/test-email', [NotificationChannelController::class, 'testEmail'])->name('notifications.test-email');
        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('audit/export', [AuditLogController::class, 'export'])->name('audit.export');
        Route::get('audit/clearable', [AuditLogController::class, 'clearable'])->name('audit.clearable');
        Route::delete('audit', [AuditLogController::class, 'clear'])->name('audit.clear');
    });
});

require __DIR__.'/settings.php';
