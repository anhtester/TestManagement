<?php

use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\Projects\ImportController;
use App\Http\Controllers\Projects\MemberController;
use App\Http\Controllers\Projects\ModuleController;
use App\Http\Controllers\Projects\NoteController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\RequirementController;
use App\Http\Controllers\Projects\TestCaseController;
use App\Http\Controllers\Projects\TokenController;
use App\Http\Controllers\Projects\TrashController;
use App\Http\Controllers\Projects\VersionController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

// Ứng dụng nội bộ: trang gốc vào thẳng Tổng quan (chưa đăng nhập thì middleware auth đưa sang trang đăng nhập)
Route::redirect('/', '/dashboard')->name('home');

// Nhận lời mời: Admin tạo tài khoản, người được mời tự đặt mật khẩu (không có đăng ký công khai)
Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'store'])->name('invitation.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Ctrl+K
    Route::get('search', SearchController::class)->middleware('throttle:120,1')->name('search');

    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::patch('projects/{project}/review-limits', [ProjectController::class, 'reviewLimits'])->name('projects.review-limits');

    Route::post('projects/{project}/modules', [ModuleController::class, 'store'])->name('projects.modules.store');
    Route::patch('projects/{project}/modules/{module}', [ModuleController::class, 'update'])->name('projects.modules.update');

    Route::get('projects/{project}/members', [MemberController::class, 'index'])->name('projects.members.index');
    Route::post('projects/{project}/members', [MemberController::class, 'store'])->name('projects.members.store');
    Route::patch('projects/{project}/members/{member}', [MemberController::class, 'update'])->name('projects.members.update');
    Route::delete('projects/{project}/members/{member}', [MemberController::class, 'destroy'])->name('projects.members.destroy');
    Route::post('projects/{project}/members/{member}/permission', [MemberController::class, 'permission'])->name('projects.members.permission');
    Route::post('projects/{project}/members/{member}/reset', [MemberController::class, 'resetPermissions'])->name('projects.members.reset');

    // Xem requirement, test case; ?open=<mã> mở chi tiết bên phải
    Route::get('projects/{project}/requirements', [RequirementController::class, 'index'])->name('projects.requirements.index');
    Route::get('projects/{project}/requirements/export', [RequirementController::class, 'export'])->middleware('throttle:20,1')->name('projects.requirements.export');
    Route::get('projects/{project}/test-cases/export', [TestCaseController::class, 'export'])->middleware('throttle:20,1')->name('projects.test-cases.export');
    Route::get('projects/{project}/requirements/ambiguities', [NoteController::class, 'ambiguities'])->name('projects.ambiguities.index');
    Route::get('projects/{project}/requirements/risks', [NoteController::class, 'risks'])->name('projects.risks.index');
    Route::get('projects/{project}/requirements/changes', [NoteController::class, 'changes'])->name('projects.changes.index');
    Route::get('projects/{project}/test-cases', [TestCaseController::class, 'index'])->name('projects.test-cases.index');
    Route::patch('projects/{project}/requirements/{reqId}/story', [RequirementController::class, 'story'])->name('projects.requirements.story');
    Route::patch('projects/{project}/test-cases/{tcId}/review', [TestCaseController::class, 'review'])->name('projects.test-cases.review');
    Route::get('projects/{project}/versions/{type}/{id}', [VersionController::class, 'index'])->whereIn('type', ['requirement', 'test_case', 'module_note'])->whereNumber('id')->name('projects.versions');

    Route::get('projects/{project}/audit', [AuditLogController::class, 'project'])->name('projects.audit');
    Route::get('projects/{project}/audit/export', [AuditLogController::class, 'exportProject'])->middleware('throttle:10,1')->name('projects.audit.export');
    Route::get('projects/{project}/history/{type}/{id}', [AuditLogController::class, 'history'])->whereNumber('id')->name('projects.history');

    // Nhập Markdown của repo skills; mỗi file là một lô, hoàn tác được
    Route::get('projects/{project}/imports', [ImportController::class, 'index'])->name('projects.imports.index');
    Route::get('projects/{project}/imports/new', [ImportController::class, 'create'])->name('projects.imports.create');
    Route::get('projects/{project}/imports/templates/{kind}', [ImportController::class, 'template'])->whereIn('kind', ['requirements', 'test_cases'])->name('projects.imports.template');
    Route::post('projects/{project}/imports/preview', [ImportController::class, 'preview'])->middleware('throttle:60,1')->name('projects.imports.preview');
    Route::post('projects/{project}/imports', [ImportController::class, 'store'])->middleware('throttle:30,1')->name('projects.imports.store');
    Route::get('projects/{project}/imports/{batch:code}', [ImportController::class, 'show'])->withoutScopedBindings()->name('projects.imports.show');
    Route::post('projects/{project}/imports/{batch:code}/revert', [ImportController::class, 'revert'])->withoutScopedBindings()->name('projects.imports.revert');

    // Token API / MCP; duyệt, từ chối lô đang chờ
    Route::get('projects/{project}/tokens', [TokenController::class, 'index'])->name('projects.tokens.index');
    Route::post('projects/{project}/tokens', [TokenController::class, 'store'])->middleware('throttle:20,1')->name('projects.tokens.store');
    Route::patch('projects/{project}/tokens/{token}/trust', [TokenController::class, 'trust'])->withoutScopedBindings()->name('projects.tokens.trust');
    Route::post('projects/{project}/tokens/{token}/revoke', [TokenController::class, 'revoke'])->withoutScopedBindings()->name('projects.tokens.revoke');
    Route::post('projects/{project}/imports/{batch:code}/approve', [ImportController::class, 'approve'])->withoutScopedBindings()->name('projects.imports.approve');
    Route::post('projects/{project}/imports/{batch:code}/reject', [ImportController::class, 'reject'])->withoutScopedBindings()->name('projects.imports.reject');

    Route::get('projects/{project}/trash', [TrashController::class, 'index'])->name('projects.trash.index');
    Route::post('projects/{project}/trash/{type}/{id}/restore', [TrashController::class, 'restore'])->whereNumber('id')->name('projects.trash.restore');

    // Quản trị hệ thống: chỉ Admin (UserPolicy, RoleController, AuditLogController::index)
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::post('users/{user}/resend', [UserController::class, 'resendInvitation'])->name('users.resend');
        Route::post('users/{user}/toggle-disabled', [UserController::class, 'toggleDisabled'])->name('users.toggle-disabled');
        Route::post('users/{user}/toggle-admin', [UserController::class, 'toggleAdmin'])->name('users.toggle-admin');
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::patch('roles', [RoleController::class, 'update'])->name('roles.update');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
        Route::patch('roles/{role}', [RoleController::class, 'rename'])->name('roles.rename');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('audit/export', [AuditLogController::class, 'export'])->middleware('throttle:10,1')->name('audit.export');
    });
});

require __DIR__.'/settings.php';
