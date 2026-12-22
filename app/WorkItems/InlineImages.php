<?php

namespace App\WorkItems;

use App\Models\Attachment;
use App\Models\Project;
use Illuminate\Support\Collection;

/**
 * Ảnh dán thẳng vào nội dung comment (người dùng yêu cầu 22-12-2026: "Cho dán hình nằm trong khung comment luôn").
 * Ảnh vẫn là file đính kèm của comment (luật tải lên chung); Markdown chỉ lưu tham chiếu `attachment:<id>`,
 * khi hiện thì đổi sang URL ký có hạn, nên link không bao giờ hết hạn trong dữ liệu.
 */
final class InlineImages
{
    /**
     * Ảnh mới gửi cùng comment: `attachment-file:<thứ tự file>` → `attachment:<id>`
     *
     * @param  list<Attachment>  $stored
     */
    public static function link(string $body, array $stored): string
    {
        return (string) preg_replace_callback('/\]\(attachment-file:(\d+)\)/', function (array $m) use ($stored): string {
            $file = $stored[(int) $m[1]] ?? null;

            return $file instanceof Attachment ? "](attachment:{$file->id})" : '](attachment:0)';
        }, $body);
    }

    /** Sửa comment: URL ký đang hiện trong trình soạn thảo → tham chiếu gốc */
    public static function normalize(string $body, string $projectCode): string
    {
        return (string) preg_replace('#\]\(/projects/'.preg_quote($projectCode, '#').'/attachments/(\d+)\?[^)\s]*\)#', '](attachment:$1)', $body);
    }

    /**
     * Đổi tham chiếu sang URL xem được; chỉ nhận file của chính comment đó. Trả về nội dung và id các ảnh đã nằm trong nội dung
     * (danh sách đính kèm bên dưới không hiện lại những ảnh này).
     *
     * @param  Collection<int, Attachment>  $attachments
     * @return array{0: string, 1: list<int>}
     */
    public static function render(?string $body, Collection $attachments, Project $project): array
    {
        if ($body === null || ! str_contains($body, '](attachment:')) {
            return [$body ?? '', []];
        }

        $byId = $attachments->keyBy('id');
        $used = [];
        $body = (string) preg_replace_callback('/\]\(attachment:(\d+)\)/', function (array $m) use ($byId, $project, &$used): string {
            $file = $byId->get((int) $m[1]);

            if (! $file instanceof Attachment) {
                return '](#)';
            }

            $used[] = $file->id;

            return "]({$file->url($project)})";
        }, $body);

        return [$body, $used];
    }
}
