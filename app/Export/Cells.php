<?php

namespace App\Export;

use App\Enums\NoteStatus;
use App\Models\ModuleNote;
use App\Models\Requirement;
use App\Models\TestCase;
use BackedEnum;

/** Nội dung từng ô theo đúng thứ tự cột của file repo skills (TableDocument::*_COLUMNS), dùng chung cho Markdown, Excel, CSV. */
class Cells
{
    /** Ký hiệu trong file Markdown của repo skills */
    public const LEVEL = ['high' => '🔴', 'elevated' => '🟠', 'medium' => '🟡', 'low' => '🟢'];

    public const NOTE_STATUS = ['open' => '❓', 'answered' => '✅', 'skipped' => '⏭️'];

    /** @return list<string> */
    public static function testCase(TestCase $t): array
    {
        return [
            $t->tc_id, implode(', ', $t->req_ids ?? []), $t->module->prefix, self::label($t->risk_level), (string) $t->scenario,
            (string) $t->pre_condition, (string) $t->steps, (string) $t->test_data, (string) $t->expected_result,
            self::label($t->priority), self::label($t->automation), (string) $t->auto_type, implode(', ', $t->tags ?? []),
        ];
    }

    /**
     * text: Excel, CSV ghi trạng thái bằng chữ (Active, Changed…) vì Excel vẽ 🟢 🟡 🔴 thành chấm tròn xám, không đọc được
     * (người dùng báo 22-12-2026). Markdown giữ ký hiệu đúng quy ước repo skills. Nhập lại hiểu cả hai dạng.
     *
     * @return list<string>
     */
    public static function requirement(Requirement $r, bool $text = false): array
    {
        return [
            $r->req_id, (string) $r->title, (string) $r->description, (string) $r->acceptance_criteria,
            $text ? ucfirst($r->status->value) : $r->status->emoji(), $r->status_note ?? '—', (string) $r->source,
        ];
    }

    /**
     * Một dòng AMB theo cột TableDocument::AMBIGUITY_ALL_COLUMNS. text: Excel, CSV ghi mức độ, trạng thái bằng chữ.
     *
     * @return list<string>
     */
    public static function ambiguity(ModuleNote $n, bool $text = false): array
    {
        $dash = fn (?string $value): string => $value ?? '—';
        $level = $n->level === null ? '—' : ($text ? ucfirst($n->level->value) : self::LEVEL[$n->level->value]);
        $status = $text ? ucfirst(($n->status ?? NoteStatus::Open)->value) : self::NOTE_STATUS[($n->status ?? NoteStatus::Open)->value];

        return [$n->code, $dash($n->title), $dash($n->impact), $level, $dash($n->assumption), trim($status.' '.$n->status_note), $dash($n->conclusion)];
    }

    /**
     * Một dòng RISK theo cột TableDocument::RISK_COLUMNS
     *
     * @return list<string>
     */
    public static function risk(ModuleNote $n): array
    {
        $dash = fn (?string $value): string => $value ?? '—';

        return [$n->code, $dash($n->title), $dash($n->description), $dash($n->mitigation)];
    }

    /**
     * Cột thêm của các dòng xuất ra, gộp mọi dòng: xuất xong nhập lại không mất cột nào.
     *
     * @param  iterable<Requirement|TestCase>  $rows
     * @return list<string>
     */
    public static function extraColumns(iterable $rows): array
    {
        $names = [];

        foreach ($rows as $row) {
            $names += array_fill_keys(array_keys($row->extra ?? []), true);
        }

        return array_map(strval(...), array_keys($names));
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function extra(Requirement|TestCase $row, array $columns): array
    {
        return array_map(fn (string $column) => (string) ($row->extra[$column] ?? ''), $columns);
    }

    /** high → High */
    private static function label(?BackedEnum $value): string
    {
        return $value === null ? '' : ucfirst((string) $value->value);
    }
}
