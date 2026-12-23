<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notify\NoticePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Thông báo trong app (chuông trên thanh đầu trang): được giao, bị nhắc tên, ticket đang theo dõi có thay đổi. */
class NotificationController extends Controller
{
    private const LIMIT = 50;

    /** Trang xem tất cả lấy tối đa chừng này thông báo mới nhất */
    private const PAGE_LIMIT = 2000;

    private const PER_PAGE = 30;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'unread' => NoticePresenter::unreadCount($user),
            'items' => NoticePresenter::rows($user, $user->notifications()->limit(self::LIMIT)->get()),
        ]]);
    }

    /** Trang xem tất cả thông báo (người dùng yêu cầu 22-12-2026): lọc chưa đọc, phân trang */
    public function page(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filter = $request->validate(['filter' => ['nullable', Rule::in(['unread'])]])['filter'] ?? '';
        // lọc mục đã xoá hay dự án đã rời trước rồi mới chia trang: không có trang trống khi trang sau còn thông báo
        $rows = collect(NoticePresenter::rows($user, ($filter === 'unread' ? $user->unreadNotifications() : $user->notifications())->limit(self::PAGE_LIMIT)->get()));
        $current = max(1, min($request->integer('page', 1), max(1, (int) ceil($rows->count() / self::PER_PAGE))));
        $page = (new LengthAwarePaginator($rows->forPage($current, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $current, ['path' => $request->url()]))
            ->appends($request->except('page'));

        return Inertia::render('notifications', [
            'filter' => $filter,
            'unreadCount' => NoticePresenter::unreadCount($user),
            'notices' => $page->toArray(),
        ]);
    }

    /** Đánh dấu đã đọc: một thông báo, hoặc tất cả khi không gửi id */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => ['nullable', 'uuid']]);
        $request->user()->unreadNotifications()->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id))->update(['read_at' => now()]);

        return response()->json(['data' => ['unread' => NoticePresenter::unreadCount($request->user())]]);
    }
}
