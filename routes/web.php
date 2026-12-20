<?php

use Illuminate\Support\Facades\Route;

// Ứng dụng nội bộ: trang gốc vào thẳng Tổng quan (chưa đăng nhập thì middleware auth đưa sang trang đăng nhập)
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
