<?php

namespace App\Ingest;

use App\Models\Requirement;
use App\Models\TestCase;

/** Bản ghi → JSON trả cho API / MCP, cùng tên trường với JSON ghi vào (JsonDocument), kèm vài trường chỉ đọc. */
class Payload
{
    /** @return array<string, mixed> */
    public static function requirement(Requirement $r): array
    {
        return [
            'req_id' => $r->req_id,
            'module' => $r->module->prefix,
            'title' => $r->title,
            'description' => $r->description,
            'acceptance_criteria' => $r->acceptance_criteria,
            'status' => $r->status->value,
            'status_note' => $r->status_note,
            'source' => $r->source,
            'platforms' => $r->platforms ?? [],
            'story' => $r->story?->external_code,
            'version' => $r->version,
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function testCase(TestCase $t): array
    {
        return [
            'tc_id' => $t->tc_id,
            'module' => $t->module->prefix,
            'platform' => $t->platform->value,
            'req_ids' => $t->req_ids ?? [],
            'risk_level' => $t->risk_level?->value,
            'scenario' => $t->scenario,
            'pre_condition' => $t->pre_condition,
            'steps' => $t->steps,
            'test_data' => $t->test_data,
            'expected_result' => $t->expected_result,
            'priority' => $t->priority?->value,
            'automation' => $t->automation?->value,
            'auto_type' => $t->auto_type,
            'tags' => $t->tags ?? [],
            'group_code' => $t->group_code,
            'group_name' => $t->group_name,
            'round' => $t->round,
            'is_deprecated' => $t->is_deprecated,
            'review_status' => $t->review_status->value,
            'version' => $t->version,
            'updated_at' => $t->updated_at?->toIso8601String(),
        ];
    }
}
