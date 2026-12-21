<?php

namespace App\Ingest;

use App\Enums\Automation;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\RequirementStatus;
use App\Enums\RiskLevel;
use Illuminate\Support\Facades\Validator;

/**
 * Lô JSON của REST API / MCP (docs/PLAN.md mục 6.2; mô tả cho người gọi: docs/API.md).
 * - Một dòng sai chỉ chặn dòng đó. Tên trường lạ là lỗi, không âm thầm bỏ qua.
 * - Bản ghi đã có: trường không gửi thì giữ nguyên, gửi null thì xoá trống.
 * - Nội dung lưu đúng như một ô của bảng Markdown: xuống dòng là <br>, để nhập file và gọi API không đánh nhau.
 *
 * @phpstan-import-type Entry from Document
 */
class JsonDocument extends Document
{
    public const LISTS = ['stories', 'requirements', 'test_cases'];

    private const TC_ID = 'regex:/^[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+$/';

    private const REQ_ID = 'regex:/^REQ(-[A-Z0-9]+)+-\d+$/';

    private const STORY_ID = 'regex:/^STORY(-[A-Z0-9]+)+-\d+$/';

    private const TEXT = ['nullable', 'string', 'max:20000'];

    /** @var array<string, array{name: string|null, folder: string|null}> */
    private array $modules = [];

    /** @param  array<string, mixed>  $payload  đã kiểm tra khung ở PushRequest */
    public function __construct(private readonly array $payload)
    {
        foreach ($this->list('modules') as $m) {
            if (is_array($m) && is_string($m['prefix'] ?? null)) {
                $this->modules[$m['prefix']] = ['name' => $m['name'] ?? null, 'folder' => $m['folder'] ?? null];
            }
        }

        foreach ($this->list('stories') as $i => $row) {
            $this->readStory($row, $i + 1);
        }

        foreach ($this->list('requirements') as $i => $row) {
            $this->requirements[] = $this->readRequirement($row, $i + 1);
        }

        foreach ($this->list('test_cases') as $i => $row) {
            $this->testCases[] = $this->readTestCase($row, $i + 1);
        }
    }

    public function moduleInfo(string $prefix): array
    {
        return $this->modules[$prefix] ?? ['name' => null, 'folder' => null];
    }

    /**
     * Nội dung để cất khi lô chờ duyệt: bỏ các dòng bị chặn, vì có thể chứa mật khẩu, token.
     *
     * @param  list<array{type: string, line: int, result: string}>  $rows  kết quả xem trước
     * @return array<string, mixed>
     */
    public function payloadWithoutBlocked(array $rows): array
    {
        $payload = $this->payload;

        foreach ($rows as $row) {
            if ($row['result'] === 'blocked') {
                $list = ['work_item' => 'stories', 'requirement' => 'requirements', 'test_case' => 'test_cases'][$row['type']];
                unset($payload[$list][$row['line'] - 1]);
            }
        }

        foreach (self::LISTS as $list) {
            $payload[$list] = array_values($payload[$list] ?? []);
        }

        return $payload;
    }

    /** @return list<mixed> */
    private function list(string $name): array
    {
        return array_values((array) ($this->payload[$name] ?? []));
    }

    private function readStory(mixed $row, int $line): void
    {
        $error = $this->problem($row, [
            'code' => ['required', 'string', 'max:120', self::STORY_ID],
            'title' => ['required', 'string', 'max:500'],
        ]);

        if ($error !== null || ! is_array($row)) {
            $this->errors[] = "stories[{$line}]: {$error}";

            return;
        }

        $this->stories[$row['code']] = ['code' => $row['code'], 'title' => trim($row['title']), 'line' => $line, 'canonical' => true];
    }

    /** @return Entry */
    private function readRequirement(mixed $row, int $line): array
    {
        $error = $this->problem($row, [
            'req_id' => ['required', 'string', 'max:60', self::REQ_ID],
            'title' => ['string', 'max:500'],
            'description' => self::TEXT,
            'acceptance_criteria' => self::TEXT,
            'status' => ['string'],
            'status_note' => ['nullable', 'string', 'max:255'],
            'source' => self::TEXT,
            'platforms' => ['nullable', 'array', 'max:3'],
            'platforms.*' => ['string'],
            'story' => ['nullable', 'string', 'max:120', self::STORY_ID],
        ]);
        $row = is_array($row) ? $row : [];
        $attributes = [];

        if ($error === null) {
            $attributes = ['req_id' => $row['req_id'], ...$this->texts($row, ['title', 'description', 'acceptance_criteria', 'source', 'status_note'])];

            if (isset($row['status'])) {
                $attributes['status'] = $this->choice(RequirementStatus::tryFrom(strtolower($row['status'])), 'status', $row['status'], $error);
            }

            if (array_key_exists('platforms', $row)) {
                $platforms = array_map(fn ($p) => $this->choice(Platform::tryFrom(strtolower($p)), 'platforms', $p, $error), array_values($row['platforms'] ?? []));
                $platforms = array_values(array_unique(array_filter($platforms)));
                sort($platforms);
                $attributes['platforms'] = $platforms ?: null;
            }
        }

        return $this->entry('requirement', $row['req_id'] ?? null, $line, $row['title'] ?? null, $row['story'] ?? null, $attributes, $error, ['title']);
    }

    /** @return Entry */
    private function readTestCase(mixed $row, int $line): array
    {
        $error = $this->problem($row, [
            'tc_id' => ['required', 'string', 'max:60', self::TC_ID],
            'platform' => ['string'],
            'req_ids' => ['nullable', 'array', 'max:50'],
            'req_ids.*' => ['string', 'max:60', self::REQ_ID],
            'scenario' => ['string', 'max:20000'],
            'pre_condition' => self::TEXT,
            'steps' => self::TEXT,
            'test_data' => self::TEXT,
            'expected_result' => self::TEXT,
            'risk_level' => ['nullable', 'string'],
            'priority' => ['nullable', 'string'],
            'automation' => ['nullable', 'string'],
            'auto_type' => ['nullable', 'string', 'max:10'],
            'tags' => ['nullable', 'array', 'max:50'],
            'tags.*' => ['string', 'max:100', 'regex:/^@[\p{L}\d_-]+$/u'],
            'group_code' => ['nullable', 'string', 'max:10'],
            'group_name' => ['nullable', 'string', 'max:255'],
            'round' => ['nullable', 'in:V1,V2,V3,V4'],
        ]);
        $row = is_array($row) ? $row : [];
        $attributes = [];

        if ($error === null) {
            $attributes = [
                'tc_id' => $row['tc_id'],
                ...$this->texts($row, ['scenario', 'pre_condition', 'steps', 'test_data', 'expected_result', 'auto_type', 'group_code', 'group_name', 'round']),
            ];

            foreach (['platform' => Platform::class, 'risk_level' => RiskLevel::class, 'priority' => Priority::class, 'automation' => Automation::class] as $field => $enum) {
                if (array_key_exists($field, $row)) {
                    $attributes[$field] = $row[$field] === null ? null : $this->choice($enum::tryFrom(strtolower(trim($row[$field]))), $field, $row[$field], $error);
                }
            }

            if (array_key_exists('req_ids', $row)) {
                $attributes['req_ids'] = array_values(array_unique($row['req_ids'] ?? []));
            }

            // @Deprecated là hợp đồng của repo skills: test case ngừng dùng thì gắn tag, không xoá
            if (array_key_exists('tags', $row)) {
                $attributes['tags'] = array_values(array_unique($row['tags'] ?? []));
                $attributes['is_deprecated'] = in_array('@Deprecated', $attributes['tags'], true);
            }
        }

        return $this->entry('test_case', $row['tc_id'] ?? null, $line, $row['scenario'] ?? null, null, $attributes, $error, ['scenario', 'platform']);
    }

    /**
     * Lỗi đầu tiên của một dòng, null nếu hợp lệ.
     *
     * @param  array<string, list<string>>  $rules
     */
    private function problem(mixed $row, array $rules): ?string
    {
        if (! is_array($row) || array_is_list($row)) {
            return Message::get('not_object');
        }

        $unknown = array_diff(array_map(strval(...), array_keys($row)), array_filter(array_keys($rules), fn ($k) => ! str_contains($k, '.')));

        if ($unknown !== []) {
            return Message::get('unknown_field', ['fields' => mb_substr(implode(', ', $unknown), 0, 100)]);
        }

        // tên trường giữ nguyên như trong JSON để bên gọi tìm đúng chỗ
        $names = array_combine(array_keys($rules), array_keys($rules));
        $error = Validator::make($row, $rules, [], $names)->errors()->first();

        return $error === '' ? null : $error;
    }

    /**
     * Các trường chữ có trong dòng, đổi về dạng một ô bảng Markdown.
     *
     * @param  array<string, mixed>  $row
     * @param  list<string>  $fields
     * @return array<string, string|null>
     */
    private function texts(array $row, array $fields): array
    {
        $out = [];

        foreach ($fields as $field) {
            if (array_key_exists($field, $row)) {
                $value = trim((string) $row[$field]);
                $out[$field] = $value === '' ? null : (string) preg_replace('/\R/u', '<br>', $value);
            }
        }

        return $out;
    }

    private function choice(Platform|RiskLevel|Priority|Automation|RequirementStatus|null $value, string $field, string $given, ?string &$error): ?string
    {
        if ($value === null) {
            $error ??= Message::get('bad_value', ['column' => $field, 'value' => mb_substr($given, 0, 30)]);
        }

        return $value?->value;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $required
     * @return Entry
     */
    private function entry(string $type, mixed $key, int $line, mixed $title, ?string $story, array $attributes, ?string $error, array $required): array
    {
        return [
            'type' => $type,
            'key' => is_string($key) ? mb_substr($key, 0, 60) : '',
            'line' => $line,
            'title' => is_string($title) ? mb_substr(MarkdownTables::plain($title), 0, 200) : '',
            'story' => $story,
            'attributes' => $attributes,
            'error' => $error,
            'warnings' => [],
            'required' => array_values(array_filter($required, fn ($field) => ($attributes[$field] ?? null) === null)),
        ];
    }
}
