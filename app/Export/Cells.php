<?php

namespace App\Export;

use App\Models\Requirement;
use App\Models\TestCase;
use BackedEnum;

/** Nội dung từng ô theo đúng thứ tự cột của file repo skills (TableDocument::*_COLUMNS), dùng chung cho Markdown, Excel, CSV. */
class Cells
{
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

    /** high → High */
    private static function label(?BackedEnum $value): string
    {
        return $value === null ? '' : ucfirst((string) $value->value);
    }
}
