<?php

namespace App\Integrations;

use App\Enums\WorkItemType;
use App\Ingest\SecretScanner;
use App\Models\WorkItem;

/** Nội dung ticket gửi sang nơi khác, dạng Markdown, đã che giá trị trông như bí mật. */
final class IssueBody
{
    /** $priority: ghi cả mức ưu tiên, cho nơi issue không có trường này */
    public static function for(WorkItem $item, bool $priority = false): string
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

        // ticket chưa có mô tả thì không mở đầu bằng một đường kẻ trống
        $parts = array_values(array_filter($parts));
        $parts[] = $parts === [] ? '' : '---';
        $parts[] = __('integrations.body.from', ['link' => "[{$item->key()}](".url("/projects/{$item->project->code}/ticket/{$item->key()}").')']);

        return SecretScanner::redact(implode("\n\n", array_filter($parts)));
    }
}
