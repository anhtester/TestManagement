<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notify\NoticePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Thông báo trong app (chuông trên thanh đầu trang): được giao, bị nhắc tên, ticket đang theo dõi có thay đổi. */
class NotificationController extends Controller
{
    private const LIMIT = 50;

    private const PER_PAGE = 30;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'unread' => $user->unreadNotifications()->count(),
            'items' => NoticePresenter::rows($user, $user->notifications()->limit(self::LIMIT)->get()),
        ]]);
    }

    /** Trang xem tất cả thông báo (người dùng yêu cầu 22-12-2026): lọc chưa đọc, phân trang */
    public function page(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $request->validate(['filter' => ['nullable', Rule::in(['unread'])]])['filter'] ?? '';
        $page = ($filter === 'unread' ? $user->unreadNotifications() : $user->notifications())->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('notifications', [
            'filter' => $filter,
            'unreadCount' => $user->unreadNotifications()->count(),
            'notices' => [...$page->toArray(), 'data' => NoticePresenter::rows($user, collect($page->items()))],
        ]);
    }

    /** Đánh dấu đã đọc: một thông báo, hoặc tất cả khi không gửi id */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => ['nullable', 'uuid']]);
        $request->user()->unreadNotifications()->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id))->update(['read_at' => now()]);

        return response()->json(['data' => ['unread' => $request->user()->unreadNotifications()->count()]]);
    }
}
