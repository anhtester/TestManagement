<?php

namespace App\Ingest;

use App\Enums\Automation;
use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\RequirementStatus;
use App\Enums\RiskLevel;

/**
 * File có bảng của repo skills (Markdown hoặc Excel) → story, requirement, test case, AMB, RISK, nhật ký thay đổi
 * (docs/PLAN.md mục 2.2). Nhận theo CỘT của bảng, không theo tên file.
 *
 * @phpstan-import-type Table from MarkdownTables
 * @phpstan-import-type Entry from Document
 */
abstract class TableDocument extends Document
{
    public const TEST_CASE_COLUMNS = [
        'TC ID', 'REQ ID', 'Module', 'Risk Level', 'Test Scenario', 'Pre-Condition', 'Test Steps', 'Test Data',
        'Expected Result', 'Priority', 'Automation', 'Auto Type', 'Tags',
    ];

    public const REQUIREMENT_COLUMNS = [
        'REQ ID', 'Tên yêu cầu', 'Mô tả', 'Acceptance Criteria', 'Trạng thái', 'Cập nhật lần cuối', 'Nguồn',
    ];

    /** Trạng thái, Kết luận chỉ có ở file index của module; báo cáo phân tích ticket không có hai cột này */
    public const AMBIGUITY_COLUMNS = ['Mã', 'Câu hỏi', 'Nguy cơ', 'Mức độ', 'Assumption tạm'];

    public const AMBIGUITY_ALL_COLUMNS = [...self::AMBIGUITY_COLUMNS, 'Trạng thái', 'Kết luận'];

    public const RISK_COLUMNS = ['Mã', 'Rủi ro', 'Mô tả', 'Mitigation'];

    public const CHANGE_COLUMNS = ['Ngày', 'Nguồn', 'REQ ảnh hưởng', 'Loại', 'Tóm tắt thay đổi', 'TC cần xử lý'];

    private const STORY = '/\bSTORY(?:-[A-Z0-9]+)+-\d+\b/';

    /** @var array{prefix: string, name: string}|null Module ghi ở tiêu đề file */
    public ?array $module = null;

    /** File có tiêu đề mục để nói nhóm, vòng và Story hay không. Excel thì không */
    protected bool $hasSections = true;

    /** @param  Table  $table */
    protected function readTable(array $table): void
    {
        $headers = $table['headers'];

        match (true) {
            in_array('TC ID', $headers, true) && in_array('Test Steps', $headers, true) => $this->readTestCases($table),
            in_array('REQ ID', $headers, true) && in_array('Acceptance Criteria', $headers, true) => $this->readRequirements($table),
            in_array('Story ID', $headers, true) && in_array('Tên Story', $headers, true) => $this->readStories($table),
            in_array('Câu hỏi', $headers, true) && in_array('Assumption tạm', $headers, true) => $this->readNotes($table, 'ambiguity', self::AMBIGUITY_COLUMNS),
            in_array('Rủi ro', $headers, true) && in_array('Mitigation', $headers, true) => $this->readNotes($table, 'risk', self::RISK_COLUMNS),
            in_array('Ngày', $headers, true) && in_array('Tóm tắt thay đổi', $headers, true) => $this->readChanges($table),
            // Excel: sheet đã có cột mã mà thiếu cột nhận dạng thì báo, vì người dùng chủ ý nhập sheet này
            ! $this->hasSections && in_array('TC ID', $headers, true) => $this->readTestCases($table),
            ! $this->hasSections && in_array('REQ ID', $headers, true) => $this->readRequirements($table),
            default => null,
        };
    }

    /** Thư mục namespace trong đường dẫn: docs/requirements/_book-api/user/… → _book-api. Bỏ qua thư mục hệ thống. */
    public function namespace(): ?string
    {
        return preg_match('~(?:^|/)(?:requirements|testcases|executions|bugs|checklists)/(_[a-z0-9-]+)/~', $this->path, $m)
            && ! in_array($m[1], ['_discovery', '_release'], true) ? $m[1] : null;
    }

    /** Có biết chắc file nằm ở nhánh nào của docs/ không (chọn cả thư mục), để so với namespace của project */
    public function hasDocsPath(): bool
    {
        return (bool) preg_match('~(?:^|/)(?:requirements|testcases|executions|bugs|checklists)/~', $this->path);
    }

    public function moduleInfo(string $prefix): array
    {
        return [
            'name' => $this->module !== null && $this->module['prefix'] === $prefix ? $this->module['name'] : null,
            'folder' => $this->folder(),
        ];
    }

    /** Tên thư mục module trong repo skills: …/customers/web/x.md → customers */
    private function folder(): ?string
    {
        if (preg_match('~(?:requirements|testcases)/(?:_[a-z0-9-]+/)?([a-z0-9-]+)/~', $this->path, $m)) {
            return $m[1];
        }

        return preg_match('~requirements_([a-z0-9-]+)_(?:web|mobile|api)\.md$|REQUIREMENTS_([A-Z0-9_]+)_SUMMARY\.md$~', $this->path, $m)
            ? str_replace('_', '-', strtolower($m[2] ?? $m[1]))
            : null;
    }

    /** Nền tảng theo tên file rồi tới thư mục: test_cases_login_web.md, …/web/… */
    protected function platformFromPath(): ?Platform
    {
        foreach (['/(?:^|_)(web|mobile|api)(?:_|\.(?:md|xlsx)$)/' => basename($this->path), '~/(web|mobile|api)/~' => $this->path] as $pattern => $text) {
            if (preg_match($pattern, $text, $m) && $found = self::platform($m[1])) {
                return $found;
            }
        }

        return null;
    }

    /** Android, iOS đều là mobile (hợp đồng repo skills: chỉ có web · mobile · api) */
    protected static function platform(string $label): ?Platform
    {
        return match (strtolower(trim($label))) {
            'web' => Platform::Web,
            'mobile', 'android', 'ios' => Platform::Mobile,
            'api' => Platform::Api,
            default => null,
        };
    }

    /** @param  Table  $table */
    private function readTestCases(array $table): void
    {
        if ($this->missingColumns($table, self::TEST_CASE_COLUMNS)) {
            return;
        }

        [$groupCode, $groupName, $round] = $this->group($table['headings']);

        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $id = MarkdownTables::plain($c['TC ID'] ?? '');
            $error = $row['error'];
            $attributes = [];

            if ($error === null) {
                $error = $this->platform === null && $this->hasSections ? Message::get('no_platform') : null;
                $tags = self::tags($c['Tags']);
                $attributes = [
                    'tc_id' => $id,
                    'platform' => $this->platform?->value,
                    'group_code' => $groupCode,
                    'group_name' => $groupName,
                    'req_ids' => self::requirementIds($c['REQ ID']),
                    'risk_level' => $this->choice(RiskLevel::fromLabel(MarkdownTables::plain($c['Risk Level'])), 'Risk Level', $c, $error),
                    'scenario' => $c['Test Scenario'],
                    'pre_condition' => $c['Pre-Condition'],
                    'steps' => $c['Test Steps'],
                    'test_data' => $c['Test Data'],
                    'expected_result' => $c['Expected Result'],
                    'priority' => $this->choice(Priority::fromLabel(MarkdownTables::plain($c['Priority'])), 'Priority', $c, $error),
                    'automation' => $this->choice(Automation::fromLabel(MarkdownTables::plain($c['Automation'])), 'Automation', $c, $error),
                    'auto_type' => mb_substr(MarkdownTables::plain($c['Auto Type']), 0, 10),
                    'tags' => $tags,
                    'round' => $round,
                    'is_deprecated' => in_array('@Deprecated', $tags, true),
                ];

                if (! preg_match('/^[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+$/', $id)) {
                    $error = Message::get('bad_tc_id');
                } elseif ($c['Test Scenario'] === '') {
                    $error = Message::get('empty_cell', ['column' => 'Test Scenario']);
                }
            }

            if (! $this->hasSections) {
                unset($attributes['group_code'], $attributes['group_name'], $attributes['round']);
            }

            // Excel chưa rõ nền tảng: test case đã có thì giữ nền tảng cũ, test case mới thì phải chọn
            if ($this->platform === null) {
                unset($attributes['platform']);
            }

            $this->testCases[] = [
                ...$this->entry('test_case', $id, $row, $c['Test Scenario'] ?? '', null, $attributes, $error),
                'required' => $this->platform === null ? ['platform'] : [],
            ];
        }
    }

    /** @param  Table  $table */
    private function readRequirements(array $table): void
    {
        if ($this->missingColumns($table, self::REQUIREMENT_COLUMNS)) {
            return;
        }

        $story = $this->storyInHeadings($table['headings'], $table['line']);

        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $id = MarkdownTables::plain($c['REQ ID'] ?? '');
            $error = $row['error'];
            $attributes = [];

            if ($error === null) {
                $updated = trim($c['Cập nhật lần cuối']);
                $attributes = [
                    'req_id' => $id,
                    'title' => mb_substr($c['Tên yêu cầu'], 0, 500),
                    'description' => $c['Mô tả'],
                    'acceptance_criteria' => $c['Acceptance Criteria'],
                    'status' => RequirementStatus::fromCell($c['Trạng thái'])->value,
                    'status_note' => in_array($updated, ['', '—', '-'], true) ? null : mb_substr($updated, 0, 255),
                    'source' => $c['Nguồn'],
                ];

                if ($platforms = $this->platforms($c['Nền tảng'] ?? null)) {
                    $attributes['platforms'] = $platforms;
                }

                if (! preg_match('/^REQ(-[A-Z0-9]+)+-\d+$/', $id)) {
                    $error = Message::get('bad_req_id');
                } elseif ($attributes['title'] === '') {
                    $error = Message::get('empty_cell', ['column' => 'Tên yêu cầu']);
                }
            }

            $this->requirements[] = $this->entry('requirement', $id, $row, $c['Tên yêu cầu'] ?? '', $story, $attributes, $error);
        }
    }

    /**
     * Bảng "Phân rã Epic / Story": tên ở đây là tên chuẩn. Tên ở tiêu đề mục (storyInHeadings) chỉ dùng khi chưa có
     * Story đó, vì mỗi nền tảng đặt tiêu đề một kiểu.
     *
     * @param  Table  $table
     */
    private function readStories(array $table): void
    {
        foreach ($table['rows'] as $row) {
            $code = MarkdownTables::plain($row['cells']['Story ID'] ?? '');

            if ($row['error'] !== null || ! preg_match(self::STORY, $code, $m) || $m[0] !== $code) {
                continue;
            }

            $this->stories[$code] = [
                'code' => $code, 'title' => mb_substr(MarkdownTables::plain($row['cells']['Tên Story']), 0, 500),
                'line' => $row['line'], 'canonical' => true,
            ];

            $base = 'REQ-'.substr($code, 6, (int) strrpos($code, '-') - 6).'-';

            foreach (self::numbers($row['cells']['REQ bao phủ'] ?? '') as $number) {
                $this->storyOfRequirement[$base.$number] = $code;
            }
        }
    }

    /**
     * @param  Table  $table
     * @param  list<string>  $columns
     */
    private function readNotes(array $table, string $kind, array $columns): void
    {
        if ($this->missingColumns($table, $columns)) {
            return;
        }

        $name = $kind === 'risk' ? 'Rủi ro' : 'Câu hỏi';

        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $id = MarkdownTables::plain($c['Mã'] ?? '');
            $error = $row['error'];
            $attributes = [];

            if ($error === null) {
                $attributes = ['kind' => $kind, 'code' => $id, 'title' => self::text($c[$name])];
                $attributes += $kind === 'risk'
                    ? ['description' => self::text($c['Mô tả']), 'mitigation' => self::text($c['Mitigation'])]
                    : $this->ambiguity($c, $error);

                if (! preg_match($kind === 'risk' ? '/^RISK(-[A-Z0-9]+)+-\d+$/' : '/^AMB(-[A-Z0-9]+)+-\d+$/', $id)) {
                    $error = Message::get('bad_note_id', ['example' => $kind === 'risk' ? 'RISK-LOGIN-01' : 'AMB-LOGIN-01']);
                } elseif ($attributes['title'] === null) {
                    $error = Message::get('empty_cell', ['column' => $name]);
                }
            }

            $this->notes[] = $this->entry($kind, $id, $row, $c[$name] ?? '', null, $attributes, $error);
        }
    }

    /**
     * @param  array<string, string>  $c
     * @return array<string, string|null>
     */
    private function ambiguity(array $c, ?string &$error): array
    {
        $level = self::text($c['Mức độ']);
        // ô Trạng thái = ký hiệu (Markdown) hoặc chữ (Excel) + ghi chú; ghi chú là phần còn lại
        $status = trim((string) preg_replace(['/[❓✅⏭]\x{FE0F}?/u', '/^\s*(open|answered|skipped)\b/iu'], '', MarkdownTables::plain($c['Trạng thái'] ?? '')));

        return [
            'impact' => self::text($c['Nguy cơ']),
            'level' => $level === null ? null : $this->choice(NoteLevel::fromCell(MarkdownTables::plain($level)), 'Mức độ', $c, $error),
            'assumption' => self::text($c['Assumption tạm']),
            // bảng không có hai cột này thì giữ câu trả lời đang có
            ...(isset($c['Trạng thái']) ? ['status' => NoteStatus::fromCell($c['Trạng thái'])->value, 'status_note' => self::text(mb_substr($status, 0, 255))] : []),
            ...(isset($c['Kết luận']) ? ['conclusion' => self::text($c['Kết luận'])] : []),
        ];
    }

    /** @param  Table  $table */
    private function readChanges(array $table): void
    {
        if ($this->missingColumns($table, self::CHANGE_COLUMNS)) {
            return;
        }

        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $error = $row['error'];
            $attributes = [];

            if ($error === null) {
                $valid = preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', MarkdownTables::plain($c['Ngày']), $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3]);
                $attributes = [
                    'changed_on' => $valid ? "{$m[3]}-{$m[2]}-{$m[1]}" : null,
                    'type' => self::text(mb_substr(MarkdownTables::plain($c['Loại']), 0, 100)),
                    'source' => self::text($c['Nguồn']),
                    'affected_requirements' => self::text($c['REQ ảnh hưởng']),
                    'affected_test_cases' => self::text($c['TC cần xử lý']),
                    'summary' => self::text($c['Tóm tắt thay đổi']),
                ];
                $error = match (true) {
                    ! $valid => Message::get('bad_date', ['value' => mb_substr($c['Ngày'], 0, 30)]),
                    $attributes['summary'] === null => Message::get('empty_cell', ['column' => 'Tóm tắt thay đổi']),
                    default => null,
                };
            }

            $this->changes[] = [
                'line' => $row['line'], 'module' => $this->module['prefix'] ?? null,
                'title' => mb_substr(MarkdownTables::plain($c['Tóm tắt thay đổi'] ?? ''), 0, 200),
                'attributes' => $attributes, 'error' => $error,
            ];
        }
    }

    /** Ô ghi "—" là ô trống */
    private static function text(string $cell): ?string
    {
        return in_array(trim($cell), ['', '—', '-', '–'], true) ? null : $cell;
    }

    /**
     * "REQ-LOGIN-01 → 05 · **36** · **37**" → 01, 02, 03, 04, 05, 36, 37 (giữ số chữ số như trong tài liệu).
     *
     * @return list<string>
     */
    private static function numbers(string $cell): array
    {
        $cell = (string) preg_replace('/\([^)]*\)/u', '', MarkdownTables::plain($cell));
        $numbers = [];
        preg_match_all('/(?:REQ(?:-[A-Z0-9]*[A-Z][A-Z0-9]*)+-)?(\d+)(?:\s*(?:→|->|–)\s*(?:REQ(?:-[A-Z0-9]*[A-Z][A-Z0-9]*)+-)?(\d+))?/u', $cell, $matches, PREG_SET_ORDER);

        foreach ($matches as $m) {
            $to = (int) ($m[2] ?? $m[1]);

            for ($n = (int) $m[1]; $n <= min($to, (int) $m[1] + 999); $n++) {
                $numbers[] = str_pad((string) $n, strlen($m[1]), '0', STR_PAD_LEFT);
            }
        }

        return $numbers;
    }

    /** @param  array<int, string>  $headings */
    private function storyInHeadings(array $headings, int $line): ?string
    {
        krsort($headings);

        foreach ($headings as $heading) {
            if (preg_match(self::STORY, $heading, $m)) {
                $title = preg_replace(['/\(?`?'.preg_quote($m[0], '/').'`?\)?/', '/^\s*[\d.]+\s+/', '/^\s*—\s*/u'], '', $heading);
                $this->stories[$m[0]] ??= [
                    'code' => $m[0], 'title' => mb_substr(MarkdownTables::plain((string) $title), 0, 500), 'line' => $line, 'canonical' => false,
                ];

                return $m[0];
            }
        }

        return null;
    }

    /**
     * Nhóm và vòng của test case: "Nhóm H — Hành vi ô nhập (Vòng 2 · UI Behavior)", "Vòng 1 — Smoke", "3. `POST /api/login`".
     *
     * @param  array<int, string>  $headings
     * @return array{0: string|null, 1: string|null, 2: string|null}
     */
    private function group(array $headings): array
    {
        $title = $headings[1] ?? '';
        unset($headings[1]);
        krsort($headings);
        $round = null;

        foreach ($headings as $heading) {
            if ($round === null && preg_match('/Vòng\s*([1-4])/u', $heading, $m)) {
                $round = 'V'.$m[1];
            }
        }

        // cả file là một vòng: "… Part 01 — Vòng 1 Smoke"
        if ($round === null && preg_match_all('/Vòng\s*([1-4])/u', $title, $m) && count(array_unique($m[1])) === 1) {
            $round = 'V'.$m[1][0];
        }

        $heading = MarkdownTables::plain((string) reset($headings));

        if (preg_match('/^Nhóm\s+([A-Z]{1,3}\d?)\s*[—–-]\s*(.+)$/u', $heading, $m)) {
            return [$m[1], mb_substr($m[2], 0, 255), $round];
        }

        $name = trim((string) preg_replace('/^(?:Vòng\s*[1-4]\s*(?:[—–-]\s*|$)|[\d.]+\s+)/u', '', $heading));

        return [null, $name === '' ? null : mb_substr($name, 0, 255), $round];
    }

    /** @return list<string> */
    private static function requirementIds(string $cell): array
    {
        preg_match_all('/\bREQ(?:-[A-Z0-9]+)+-\d+\b/', $cell, $m);

        return array_values(array_unique($m[0]));
    }

    /** @return list<string> */
    private static function tags(string $cell): array
    {
        preg_match_all('/@[\p{L}\d_-]+/u', $cell, $m);

        return array_values(array_unique($m[0]));
    }

    /** @return list<string>|null */
    private function platforms(?string $cell): ?array
    {
        if ($cell === null) {
            return $this->platform ? [$this->platform->value] : null;
        }

        $found = array_filter(array_map(self::platform(...), preg_split('/[·,\/]+/u', MarkdownTables::plain($cell)) ?: []));
        $values = array_values(array_unique(array_map(fn (Platform $p) => $p->value, $found)));
        sort($values);

        return $values ?: null;
    }

    /**
     * Giá trị ngoài danh sách thì báo lỗi dòng, không âm thầm bỏ trống. Ô để trống thì được.
     *
     * @param  array<string, string>  $cells
     */
    private function choice(RiskLevel|Priority|Automation|NoteLevel|null $value, string $column, array $cells, ?string &$error): ?string
    {
        if ($value === null && self::text($cells[$column]) !== null) {
            $error ??= Message::get('bad_value', ['column' => $column, 'value' => mb_substr($cells[$column], 0, 30)]);
        }

        return $value?->value;
    }

    /**
     * @param  Table  $table
     * @param  list<string>  $columns
     */
    private function missingColumns(array $table, array $columns): bool
    {
        $missing = array_diff($columns, $table['headers']);

        if ($missing !== []) {
            // sai tên cột thì báo, không đoán (docs/PLAN.md mục 2.2)
            $this->errors[] = Message::get('missing_columns', ['line' => $table['line'], 'columns' => implode(', ', $missing)]);
        }

        return $missing !== [];
    }

    /**
     * @param  array{line: int, repaired: bool}  $row
     * @param  array<string, mixed>  $attributes
     * @return Entry
     */
    private function entry(string $type, string $key, array $row, string $title, ?string $story, array $attributes, ?string $error): array
    {
        return [
            'type' => $type,
            'key' => mb_substr($key, 0, 60),
            'line' => $row['line'],
            'title' => mb_substr(MarkdownTables::plain($title), 0, 200),
            'story' => $story,
            'attributes' => $attributes,
            'error' => $error,
            'warnings' => $row['repaired'] ? [Message::get('repaired_pipe')] : [],
            'required' => [], // bảng Markdown luôn đủ cột, thiếu thì đã báo lỗi ở trên
        ];
    }
}
