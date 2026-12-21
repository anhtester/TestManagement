<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Mỗi người tự chọn loại thông báo trong app muốn nhận. Email, Telegram để giai đoạn 7. */
class NotificationSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/notifications', [
            'kinds' => User::NOTIFICATION_KINDS,
            'enabled' => array_values(array_diff(User::NOTIFICATION_KINDS, $request->user()->muted_notifications ?? [])),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['present', 'array'], 'enabled.*' => ['string', Rule::in(User::NOTIFICATION_KINDS)]]);
        $muted = array_values(array_diff(User::NOTIFICATION_KINDS, $data['enabled']));
        $request->user()->forceFill(['muted_notifications' => $muted === [] ? null : $muted])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.notifications.saved')]);

        return back();
    }
}
