<?php

use App\Http\Controllers\Settings\AvatarController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use App\Http\Controllers\Settings\PreferencesController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/avatar', [AvatarController::class, 'update'])->middleware('throttle:10,1')->name('avatar.update');
    Route::delete('settings/avatar', [AvatarController::class, 'destroy'])->name('avatar.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/notifications', [NotificationSettingsController::class, 'edit'])->name('notification-settings.edit');
    Route::put('settings/notifications', [NotificationSettingsController::class, 'update'])->middleware('throttle:60,1')->name('notification-settings.update');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('settings/notifications/telegram', [NotificationSettingsController::class, 'telegramLink'])->name('notification-settings.telegram.link');
        Route::delete('settings/notifications/telegram', [NotificationSettingsController::class, 'telegramUnlink'])->name('notification-settings.telegram.unlink');
        Route::put('settings/notifications/slack', [NotificationSettingsController::class, 'slackSave'])->name('notification-settings.slack.save');
        Route::delete('settings/notifications/slack', [NotificationSettingsController::class, 'slackUnlink'])->name('notification-settings.slack.unlink');
        Route::post('settings/notifications/test', [NotificationSettingsController::class, 'test'])->name('notification-settings.test');
    });
    // trang hỏi vài giây một lần trong lúc chờ người dùng bấm Start trong Telegram
    Route::post('settings/notifications/telegram/check', [NotificationSettingsController::class, 'telegramCheck'])->middleware('throttle:60,1')->name('notification-settings.telegram.check');

    Route::get('settings/appearance', [PreferencesController::class, 'edit'])->name('appearance.edit');
});

// Lưu cài đặt giao diện: cả khách (đổi ngôn ngữ ở trang đăng nhập) lẫn người đã đăng nhập.
Route::patch('preferences', [PreferencesController::class, 'update'])
    ->middleware('throttle:60,1')
    ->name('preferences.update');

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
