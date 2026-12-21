<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PendingUpload;
use App\TestRuns\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Nhận từng khúc của file đang tải lên: PUT <URL ký>&offset=<byte đầu>, thân là nội dung thô. URL ký có hạn thay cho đăng nhập,
 * nên trình duyệt và AI agent (curl -T) dùng chung một đường.
 */
class UploadController extends Controller
{
    public function append(Request $request, PendingUpload $upload, UploadService $uploads): JsonResponse
    {
        $offset = (int) ($request->validate(['offset' => ['nullable', 'integer', 'min:0']])['offset'] ?? 0);
        // người xin chỗ đã bị khoá hoặc rời dự án thì link không còn dùng được
        abort_if($upload->user->disabled_at !== null || ! ($upload->user->is_admin || $upload->user->isMemberOf($upload->project_id)), 403);
        $attachment = $uploads->append($upload, $offset, $request->getContent(true));

        return response()->json($attachment === null
            ? ['done' => false, 'received' => $upload->refresh()->received]
            : ['done' => true, 'received' => $upload->size, 'file' => $attachment->original_name]);
    }
}
