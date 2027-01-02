<?php

namespace App\Integrations;

use App\Enums\WorkItemType;
use App\Ingest\SecretScanner;
use App\Models\Project;
use App\Models\WorkItem;
use Illuminate\Support\Str;

/** Nội dung ticket gửi sang nơi khác, dạng Markdown, đã che giá trị trông như bí mật. */
final class IssueBody
{
    /**
     * $priority: ghi cả mức ưu tiên, cho nơi issue không có trường này.
     * $limit: số ký tự nơi nhận cho phép; dài hơn thì cắt phần nội dung, vẫn giữ link về ticket.
     */
    public static function for(WorkItem $item, bool $priority = false, ?int $limit = null): string
    {
        $parts = [trim((string) $item->description)];

        $facts = $priority ? ['audit.field.priority' => $item->priority === null ? null : ucfirst($item->priority->value)] : [];

        if ($item->type === WorkItemType::Bug) {
            $d = $item->bug;
            $facts += [
                'audit.field.severity' => $d?->severity === null ? null : ucfirst($d->severity->value),
                'audit.field.platform' => $d?->platform?->value,
                'bugs.environment' => $d?->environment,
                'bugs.build' => $d?->build,
                'audit.field.test_case' => $d?->testCase?->tc_id,
            ];
            $sections = [__('bugs.steps') => $d?->steps, __('bugs.expected') => $d?->expected, __('bugs.actual') => $d?->actual];

            foreach (array_filter($sections, fn (?string $text): bool => trim((string) $text) !== '') as $title => $text) {
                $parts[] = "## {$title}\n\n".trim((string) $text);
            }

        }

        $lines = [];

        foreach ($facts as $label => $value) {
            if ($value !== null && $value !== '') {
                $lines[] = '- **'.__($label).":** {$value}";
            }
        }

        $parts[] = implode("\n", $lines);

        if ($limit !== null && mb_strlen($text = implode("\n\n", array_filter($parts))) > $limit) {
            $text = mb_substr($text, 0, $limit);
            // cắt giữa một khối mã: đóng khối lại, không thì link bên dưới thành mã
            $parts = [$text.(preg_match_all('/^\s*```/m', $text) % 2 === 1 ? "\n```" : ''), __('integrations.body.cut')];
        }

        // ticket chưa có mô tả thì không mở đầu bằng một đường kẻ trống
        $parts = array_values(array_filter($parts));
        $parts[] = $parts === [] ? '' : '---';
        $parts[] = __('integrations.body.from', ['link' => "[{$item->key()}](".url("/projects/{$item->project->code}/ticket/{$item->key()}").')']);

        return SecretScanner::redact(implode("\n\n", array_filter($parts)));
    }

    /** Số ticket mà issue được tạo ra từ đó, đọc ở dòng cuối do for() ghi; issue chỉ nhắc tới ticket thì không tính */
    public static function source(Project $project, string $body): ?int
    {
        foreach (['vi', 'en'] as $locale) {
            $start = preg_quote(Str::before(__('integrations.body.from', [], $locale), ':link'), '~');

            if (preg_match("~{$start}.{0,10}?\\b".preg_quote($project->code, '~').'-(\d+)\b[^\n]*\s*$~u', $body, $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }
}
