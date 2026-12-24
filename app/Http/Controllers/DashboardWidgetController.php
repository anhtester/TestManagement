<?php

namespace App\Http\Controllers;

use App\Queries\OverviewQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Số liệu của các widget Tổng quan mặc định ẩn: trình duyệt chỉ gọi khi widget đang hiện, để trang không chậm thêm vì chúng. */
class DashboardWidgetController extends Controller
{
    /** Biểu đồ các lần chạy: 12 lần gần nhất của từng dự án */
    public function runs(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => OverviewQuery::history($user, $user->accessibleProjects()->orderBy('code')->get())]);
    }

    /** Lịch một tháng, kèm phần đầu và cuối của tháng liền kề cho đủ 6 tuần, tuần bắt đầu thứ Hai */
    public function calendar(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'mine' => ['nullable', 'boolean']]);
        $user = $request->user();
        $from = CarbonImmutable::parse("{$data['month']}-01")->startOfWeek(CarbonImmutable::MONDAY);

        return response()->json(['data' => OverviewQuery::calendar(
            $user, $user->accessibleProjects()->get(), $from->format('Y-m-d'), $from->addDays(41)->format('Y-m-d'), $request->boolean('mine'),
        )]);
    }
}
