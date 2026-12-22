<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Tour hướng dẫn (components/tour): đánh dấu đã xem ngay khi tour hiện, để tải lại trang không bật lại; "Xem lại hướng dẫn"
 * ở menu tài khoản xoá hết để tour hiện lại từ đầu ở từng trang.
 */
class OnboardingController extends Controller
{
    /** Khoá là tên trang Inertia (projects/test-cases), 'dashboard' hoặc 'project' (resources/js/lib/tours.ts) */
    private const KEY = '/^[a-z0-9_-]+(\/[a-z0-9_-]+){0,3}$/';

    /** Chặn phình cột onboarding nếu bị gọi bừa */
    private const MAX_KEYS = 120;

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['seen', 'reset'])],
            'key' => ['required_if:action,seen', 'nullable', 'string', 'max:60', 'regex:'.self::KEY],
        ]);
        $user = $request->user();
        $onboarding = $user->onboarding ?? [];

        if ($data['action'] === 'reset') {
            $onboarding = [];
        } else {
            if (count($onboarding['seen'] ?? []) < self::MAX_KEYS) {
                $onboarding['seen'][$data['key']] ??= now()->toIso8601String();
            }
        }

        // không ghi nhật ký hoạt động: đây là trạng thái giao diện, không phải dữ liệu
        $user->forceFill(['onboarding' => $onboarding === [] ? null : $onboarding])->saveQuietly();

        if ($request->expectsJson()) {
            return response()->json(['seen' => array_keys($onboarding['seen'] ?? [])]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('tour.reset_done')]);

        return redirect('/dashboard');
    }
}
