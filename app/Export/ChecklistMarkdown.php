<?php

namespace App\Export;

use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Project;

/**
 * Checklist ra checklist_*.md đúng mẫu skills-rbt-manual-testing (mode checklist); nhập lại không đổi gì (ChecklistDocument).
 * Cột Trạng thái, Execution ID chỉ để đọc, bộ đọc bỏ qua.
 */
final class ChecklistMarkdown
{
    public static function path(Project $project, Checklist $checklist): string
    {
        $folder = $checklist->module?->folder ?: ($checklist->module ? strtolower($checklist->module->prefix) : '_system');
        $name = 'checklist_'.preg_replace('/^CL-/', '', $checklist->code);

        return MarkdownExport::branch($project, 'checklists')."{$folder}/{$checklist->platform->value}/{$name}.md";
    }

    public static function render(Checklist $checklist): string
    {
        $L = ['## '.self::line($checklist->title), ''];

        if ($checklist->scope !== null && trim($checklist->scope) !== '') {
            $L[] = '**Scope:** '.self::line($checklist->scope);
        }

        $L = [...$L, "**Mã checklist:** `{$checklist->code}` - mã mục khi chạy = `{$checklist->code}-<số mục 2 chữ số>`"];
        $head = ['| # | Trạng thái | Hạng mục kiểm tra | Kết quả kỳ vọng | Priority | REQ ID | TC ID liên quan | Execution ID |', '|---|---|---|---|---|---|---|---|'];
        $group = false;

        foreach ($checklist->items->sortBy('no') as $item) {
            // nhóm mới thì bảng mới, như file của repo skills; mục chưa có nhóm nằm dưới "Nhóm:" trống
            if ($group === false || $item->group_name !== $group) {
                $group = $item->group_name;
                $L = [...$L, '', '### Nhóm:'.($group === null ? '' : ' '.self::line($group)), '', ...$head];
            }

            $L[] = self::row($item);
        }

        return implode("\n", $L)."\n";
    }

    private static function row(ChecklistItem $item): string
    {
        $cell = fn (?string $v, string $break = ' ') => str_replace(['|', "\r\n", "\n"], ['\\|', $break, $break], trim((string) $v));

        return '| '.$item->no.' | ☐ | '.$cell($item->title).' | '.$cell($item->expected, '<br>').' | '.$cell($item->priority).' | '
            .implode(', ', $item->req_ids ?? []).' | '.implode(', ', $item->tc_ids ?? []).' | - |';
    }

    private static function line(string $value): string
    {
        return trim((string) preg_replace('/\s*\R\s*/u', ' ', $value));
    }
}
