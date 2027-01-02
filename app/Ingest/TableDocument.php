<?php

namespace App\Ingest;

use App\Enums\Automation;
use App\Enums\NoteLevel;
use App\Enums\NoteStatus;
use App\Enums\Platform;
use App\Enums\Priority;
use App\Enums\RequirementStatus;
use App\Enums\RiskLevel;
use App\Models\TestCase;

/**
 * File có bảng của repo skills (Markdown hoặc Excel) → story, requirement, test case, AMB, RISK, nhật ký thay đổi
 * (docs/PLAN.md mục 2.2). Nhận theo CỘT của bảng, không theo tên file.
 *
 * @phpstan-import-type Table from MarkdownTables
 * @phpstan-import-type Row from MarkdownTables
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

    /** Cột thêm giữ chữ ở ô REQ ID khi ô đó không có REQ ID nào (mã dòng checklist, AC của ticket) */
    private const REFERENCE = 'Mã tham chiếu';

    private const STORY = '/\bSTORY(?:-[A-Z0-9]+)+-\d+\b/';

    /** @var array{prefix: string, name: string}|null Module ghi ở tiêu đề file */
    public ?array $module = null;

    /** @var array{absent: array<string, true>, extra: array<string, true>} Cột thiếu, cột lạ của mọi bảng: nhắc một lần cho cả file */
    private array $columns = ['absent' => [], 'extra' => []];

    /** File có tiêu đề mục để nói nhóm, vòng và Story hay không. Excel thì không */
    protected bool $hasSections = true;

    /** @param  Table  $table */
    protected function readTable(array $table): void
    {
        $type = Columns::type($table['headers']);

        // Excel: sheet đã có cột mã mà thiếu cột nhận dạng thì báo, vì người dùng chủ ý nhập sheet này
        if ($type === null && ! $this->hasSections) {
            $type = match (true) {
                in_array('TC ID', Columns::map('test_case', $table['headers']), true) => 'test_case',
                in_array('REQ ID', Columns::map('requirement', $table['headers']), true) => 'requirement',
                default => null,
            };
        }

        if ($type === null) {
            if (($near = Columns::nearMiss($table['headers'])) !== null) {
                $this->notices[] = Message::get('near_miss', ['line' => $table['line'], 'type' => __("ingest.kind.{$near}"), 'columns' => mb_substr(implode(', ', $table['headers']), 0, 200)]);
            }

            return;
        }

        $map = Columns::map($type, $table['headers']);
        [$core, $other] = Columns::missing($type, array_values($map));

        // bảng câu hỏi, rủi ro không có cột mã: ghi chú của người viết, không phải lỗi
        if ($core === ['Mã'] && in_array($type, ['ambiguity', 'risk'], true)) {
            $this->notices[] = Message::get('notes_without_code', ['line' => $table['line'], 'count' => count($table['rows']), 'example' => $type === 'risk' ? 'RISK-LOGIN-01' : 'AMB-LOGIN-01']);

            return;
        }

        if ($core !== []) {
            // sai tên cột thì báo, không đoán (docs/PLAN.md mục 2.2); tên khác cùng nghĩa khai ở config/formats.php
            $this->errors[] = Message::get('missing_columns', ['line' => $table['line'], 'columns' => implode(', ', $core)]);

            return;
        }

        if ($other !== []) {
            $this->columns['absent'] += array_fill_keys($other, true);
        }

        $extra = array_values(array_filter(array_diff($table['headers'], array_keys($map)), fn (string $h) => $h !== '' && ! preg_match('/^(?:#\d*|stt|no\.?|số thứ tự)$/iu', $h)));

        if (in_array($type, ['test_case', 'requirement'], true)) {
            // cột cả bảng không có chữ nào thì không có gì để nhắc
            $this->columns['extra'] += array_fill_keys(array_filter($extra, fn (string $h) => array_filter($table['rows'], fn (array $row) => trim($row['cells'][$h] ?? '') !== '') !== []), true);
        }

        foreach ($table['rows'] as $i => $row) {
            $cells = [];

            foreach ($row['cells'] as $header => $cell) {
                $cells[$map[$header] ?? $header] = (string) preg_replace('/<br\s*\/>/i', '<br>', $cell); // <br/> và <br> là một: Excel chỉ giữ được xuống dòng
            }

            $table['rows'][$i]['cells'] = $cells;
        }

        // "- | Không có | Không có": người viết báo là không có gì, không phải một mục
        $table['rows'] = array_values(array_filter($table['rows'], fn (array $row) => $row['error'] !== null || array_filter($row['cells'], fn (string $cell) => ! self::isNone($cell)) !== []));

        if (in_array($type, ['test_case', 'requirement'], true)) {
            $table['rows'] = self::tidyRows($table['rows'], $type, joins: ! $this->hasSections);
        }

        match ($type) {
            'test_case' => $this->readTestCases($table, $extra),
            'requirement' => $this->readRequirements($table, $extra),
            'story' => $this->readStories($table),
            'change' => $this->readChanges($table),
            default => $this->readNotes($table, $type),
        };
    }

    /**
     * Dòng không phải một mục: dòng tổng; dòng tên nhóm chen giữa bảng (thành nhóm của các dòng sau); dòng để trống mã vì ô mã
     * được gộp trong Excel, chỉ ghi tiếp bước hay kết quả (nối vào dòng trên). File Markdown thì không nối: tm sync pull sửa từng dòng,
     * nối ở đây sẽ ghi lặp các bước.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private static function tidyRows(array $rows, string $type, bool $joins): array
    {
        $key = $type === 'test_case' ? 'TC ID' : 'REQ ID';
        $text = $type === 'test_case' ? ['Pre-Condition', 'Test Steps', 'Test Data', 'Expected Result'] : ['Mô tả', 'Acceptance Criteria'];
        $out = [];
        $group = null;

        foreach ($rows as $row) {
            $id = MarkdownTables::plain($row['cells'][$key] ?? '');
            $filled = array_filter($row['cells'], fn (string $cell, string $name) => $name !== $key && ! self::isNone($cell), ARRAY_FILTER_USE_BOTH);
            $last = array_key_last($out);

            // cột STT đứng trước cột mã: tên nhóm, chữ Tổng nằm ở cột đầu
            if ($id === '' && array_keys($filled) === [array_key_first($row['cells'])] && preg_match('/\p{L}{2}/u', (string) reset($filled))) {
                [$id, $filled] = [MarkdownTables::plain((string) reset($filled)), []];
            }

            if ($row['error'] === null && preg_match('/^(?:tổng|total|sum)\b/iu', $id)) {
                continue;
            }

            if ($row['error'] === null && $filled === [] && $id !== '' && ! preg_match('/(?:TC|REQ)[\s_-]*\d|_\d/i', $id)) {
                $group = $id;

                continue;
            }

            if ($joins && $row['error'] === null && $id === '' && $last !== null && $out[$last]['error'] === null && array_diff(array_keys($filled), $text) === []) {
                foreach ($filled as $name => $cell) {
                    $out[$last]['cells'][$name] = self::isNone($out[$last]['cells'][$name]) ? $cell : $out[$last]['cells'][$name].'<br>'.$cell;
                }

                continue;
            }

            $out[] = $group === null ? $row : [...$row, 'group' => $group];
        }

        return $out;
    }

    /** Mã viết lệch nhưng chắc chắn là mã đó: chữ thường, gạch ngang, có link hay icon kèm theo. Không chắc thì trả nguyên. */
    private static function looseId(string $cell, string $pattern, string $separator): string
    {
        $id = MarkdownTables::plain($cell);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $id);

        return preg_match('/^[^\p{L}\p{N}]*('.$pattern.')[^\p{L}\p{N}]*$/iu', $text, $m) ? strtoupper((string) preg_replace('/[-_]/', $separator, $m[1])) : $id;
    }

    /** Gọi sau khi đọc hết các bảng: gộp lời nhắc về cột, rồi tìm module cho nhật ký thay đổi */
    protected function finish(): void
    {
        foreach ($this->columns as $kind => $names) {
            if ($names !== []) {
                $this->notices[] = Message::get($kind.'_columns', ['columns' => mb_substr(implode(', ', array_keys($names)), 0, 200)]);
            }
        }

        // tiêu đề file không ghi "Module … (`PREFIX`)" nhưng mọi mã trong file cùng một module thì đã rõ là module nào
        if ($this->module === null && $this->changes !== []) {
            $prefixes = [];

            foreach ([...$this->testCases, ...$this->requirements] as $entry) {
                if ($entry['error'] === null) {
                    $parts = explode($entry['type'] === 'test_case' ? '_' : '-', $entry['key']);
                    $prefixes[$entry['type'] === 'test_case' ? $parts[1] : $parts[count($parts) - 2]] = true;
                }
            }

            if (count($prefixes) === 1) {
                foreach (array_keys($this->changes) as $i) {
                    $this->changes[$i]['module'] = (string) array_key_first($prefixes);
                }
            }
        }
    }

    private static function isNone(string $cell): bool
    {
        return self::text($cell) === null || preg_match('/^(?:không(?: có(?: gì)?)?|chưa có|none|nothing|n\/?a|nil)\.?$/iu', MarkdownTables::plain($cell)) === 1;
    }

    /**
     * Trường của các cột có trong bảng; cột không có thì không nói gì để giữ giá trị cũ.
     *
     * @param  array<string, string>  $cells
     * @param  array<string, array{0: string, 1: callable(string): mixed}>  $fields  trường => [cột, cách đọc]
     * @return array<string, mixed>
     */
    private static function pick(array $cells, array $fields): array
    {
        $out = [];

        foreach ($fields as $field => [$column, $read]) {
            if (isset($cells[$column])) {
                $out[$field] = $read($cells[$column]);
            }
        }

        return $out;
    }

    /**
     * Cột hệ thống chưa biết: giữ nguyên văn theo tên cột.
     *
     * @param  array<string, string>  $cells
     * @param  list<string>  $columns
     * @return array{extra?: array<string, string>|null}
     */
    private static function extra(array $cells, array $columns): array
    {
        if ($columns === []) {
            return [];
        }

        $out = [];

        foreach ($columns as $column) {
            if (self::text($cells[$column] ?? '') !== null) {
                $out[mb_substr($column, 0, 100)] = $cells[$column];
            }

            // giới hạn tính trên từng mục: file xuất gộp cột của mọi mục nên có thể nhiều cột hơn
            if (count($out) === (int) config('formats.max_extra')) {
                break;
            }
        }

        return ['extra' => $out ?: null];
    }

    /** Thư mục namespace trong đường dẫn: docs/requirements/_book-api/user/… → _book-api. Bỏ qua thư mục hệ thống. */
    public function namespace(): ?string
    {
        return preg_match('~(?:^|/)(?:'.self::folders().')/(_[a-z0-9-]+)/~', $this->path, $m)
            && ! in_array($m[1], ['_discovery', '_release', '_system'], true) ? $m[1] : null;
    }

    /** Có biết chắc file nằm ở nhánh nào của docs/ không (chọn cả thư mục), để so với namespace của project */
    public function hasDocsPath(): bool
    {
        return (bool) preg_match('~(?:^|/)(?:'.self::folders().')/~', $this->path);
    }

    /** Các nhánh của docs/ có thư mục riêng cho từng hệ thống */
    private static function folders(): string
    {
        return implode('|', ['requirements', 'testcases', 'executions', 'bugs', 'checklists', ...config('formats.document_folders')]);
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
        // tên file có hai chữ như vậy (test_cases_web_mobile.xlsx, hệ thống tên WEB) thì nền tảng là chữ đứng sau
        foreach (['/(?<=^|_)(web|mobile|api)(?=_|\.(?:md|xlsx)$)/' => basename($this->path), '~/(web|mobile|api)(?=/)~' => $this->path] as $pattern => $text) {
            if (preg_match_all($pattern, $text, $m) > 0 && $found = self::platform((string) end($m[1]))) {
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

    /**
     * @param  Table  $table
     * @param  list<string>  $extra
     */
    private function readTestCases(array $table, array $extra): void
    {
        [$groupCode, $groupName, $round] = $this->group($table['headings']);

        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $id = self::looseId($c['TC ID'] ?? '', '[A-Z][A-Z0-9]*[-_][A-Z][A-Z0-9]*[-_]TC[-_]\d+', '_');
            $error = $row['error'];
            $attributes = $warnings = [];
            [$code, $name, $loop] = isset($row['group']) ? $this->group([2 => $row['group']]) : [$groupCode, $groupName, $round];

            if ($error === null) {
                $error = $this->platform === null && $this->hasSections ? Message::get('no_platform') : null;
                $keep = fn (string $cell): string => $cell;
                $attributes = [
                    'tc_id' => $id,
                    'platform' => $this->platform?->value,
                    'group_code' => $code,
                    'group_name' => $name,
                    'round' => $loop ?? $round,
                    ...self::pick($c, [
                        'req_ids' => ['REQ ID', self::requirementIds(...)],
                        'scenario' => ['Test Scenario', $keep],
                        'pre_condition' => ['Pre-Condition', $keep],
                        'steps' => ['Test Steps', $keep],
                        'test_data' => ['Test Data', $keep],
                        'expected_result' => ['Expected Result', $keep],
                        'auto_type' => ['Auto Type', fn (string $cell) => mb_substr(MarkdownTables::plain($cell), 0, 10)],
                        'tags' => ['Tags', self::tags(...)],
                        'is_deprecated' => ['Tags', fn (string $cell) => array_any(self::tags($cell), TestCase::isDeprecatedTag(...))],
                    ]),
                    ...$this->choice('risk_level', 'Risk Level', RiskLevel::fromLabel(...), $c, $warnings),
                    ...$this->choice('priority', 'Priority', Priority::fromLabel(...), $c, $warnings),
                    ...$this->choice('automation', 'Automation', Automation::fromLabel(...), $c, $warnings),
                    ...self::extra($c, $extra),
                ];

                // ô REQ ID ghi mã khác (CL-01): giữ lại thay vì âm thầm bỏ
                if (($attributes['req_ids'] ?? null) === [] && ! self::isNone($c['REQ ID'])) {
                    $attributes['extra'] = [...($attributes['extra'] ?? []), self::REFERENCE => $c['REQ ID']];
                }

                if (! preg_match('/^[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+$/', $id)) {
                    $error = Message::get('bad_tc_id');
                } elseif ($c['Test Scenario'] === '') {
                    $error = Message::get('empty_cell', ['column' => 'Test Scenario']);
                }
            }

            if (! $this->hasSections && ! isset($row['group'])) {
                unset($attributes['group_code'], $attributes['group_name'], $attributes['round']);
            }

            // Excel chưa rõ nền tảng: test case đã có thì giữ nền tảng cũ, test case mới thì phải chọn
            if ($this->platform === null) {
                unset($attributes['platform']);
            }

            $this->testCases[] = [
                ...$this->entry('test_case', $id, $row, $c['Test Scenario'] ?? '', null, $attributes, $error, $warnings),
                'required' => $this->platform === null ? ['platform'] : [],
            ];
        }
    }

    /**
     * @param  Table  $table
     * @param  list<string>  $extra
     */
    private function readRequirements(array $table, array $extra): void
    {
        $story = $this->storyInHeadings($table['headings'], $table['line']);

        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $id = self::looseId($c['REQ ID'] ?? '', 'REQ(?:[-_][A-Z0-9]+)+[-_]\d+', '-');
            $error = $row['error'];
            $attributes = [];

            if ($error === null) {
                $attributes = [
                    'req_id' => $id,
                    'title' => mb_substr($c['Tên yêu cầu'], 0, 500),
                    ...self::pick($c, [
                        'description' => ['Mô tả', fn (string $cell) => $cell],
                        'acceptance_criteria' => ['Acceptance Criteria', fn (string $cell) => $cell],
                        'status' => ['Trạng thái', fn (string $cell) => RequirementStatus::fromCell($cell)->value],
                        'status_note' => ['Cập nhật lần cuối', fn (string $cell) => self::text($cell) === null ? null : mb_substr(trim($cell), 0, 255)],
                        'source' => ['Nguồn', fn (string $cell) => $cell],
                    ]),
                    ...self::extra($c, $extra),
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

            foreach (self::covered($row['cells']['REQ bao phủ'] ?? '', $base) as $id) {
                $this->storyOfRequirement[$id] = $code;
            }
        }
    }

    /** @param  Table  $table */
    private function readNotes(array $table, string $kind): void
    {
        $name = $kind === 'risk' ? 'Rủi ro' : 'Câu hỏi';
        $prefix = $kind === 'risk' ? 'RISK' : 'AMB';
        $uncoded = 0;

        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $id = MarkdownTables::plain($c['Mã'] ?? '');

            // A1, ASM-01: mã riêng của người viết, không phải AMB / RISK viết sai
            if ($row['error'] === null && ! preg_match('/^'.$prefix.'/i', $id)) {
                $uncoded++;

                continue;
            }

            $error = $row['error'];
            $attributes = $warnings = [];

            if ($error === null) {
                $attributes = ['kind' => $kind, 'code' => $id, 'title' => self::text($c[$name])];
                $attributes += $kind === 'risk'
                    ? self::pick($c, ['description' => ['Mô tả', self::text(...)], 'mitigation' => ['Mitigation', self::text(...)]])
                    : $this->ambiguity($c, $warnings);

                if (! preg_match($kind === 'risk' ? '/^RISK(-[A-Z0-9]+)+-\d+$/' : '/^AMB(-[A-Z0-9]+)+-\d+$/', $id)) {
                    $error = Message::get('bad_note_id', ['example' => $kind === 'risk' ? 'RISK-LOGIN-01' : 'AMB-LOGIN-01']);
                } elseif ($attributes['title'] === null) {
                    $error = Message::get('empty_cell', ['column' => $name]);
                }
            }

            $this->notes[] = $this->entry($kind, $id, $row, $c[$name] ?? '', null, $attributes, $error, $warnings);
        }

        if ($uncoded > 0) {
            $this->notices[] = Message::get('notes_without_code', ['line' => $table['line'], 'count' => $uncoded, 'example' => $prefix.'-LOGIN-01']);
        }
    }

    /**
     * @param  array<string, string>  $c
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    private function ambiguity(array $c, array &$warnings): array
    {
        // ô Trạng thái = ký hiệu (Markdown) hoặc chữ (Excel) + ghi chú; ghi chú là phần còn lại. Đã có ký hiệu thì chữ đứng đầu thường là
        // ghi chú ("❓ answered by email"), chỉ bỏ khi nó đứng riêng ("✅ Answered", "✅ Answered: …")
        $status = trim(MarkdownTables::plain($c['Trạng thái'] ?? ''));
        $word = preg_match('/[❓✅⏭]/u', $status) === 1 ? '/^\s*(open|answered|skipped)\b(?=\s*(?:$|[-:,·(–]))/iu' : '/^\s*(open|answered|skipped)\b/iu';
        $status = trim((string) preg_replace(['/[❓✅⏭]\x{FE0F}?/u', $word], '', $status));

        return [
            ...self::pick($c, ['impact' => ['Nguy cơ', self::text(...)], 'assumption' => ['Assumption tạm', self::text(...)]]),
            ...$this->choice('level', 'Mức độ', NoteLevel::fromCell(...), $c, $warnings),
            // bảng không có hai cột này thì giữ câu trả lời đang có
            ...(isset($c['Trạng thái']) ? ['status' => NoteStatus::fromCell($c['Trạng thái'])->value, 'status_note' => self::text(mb_substr($status, 0, 255))] : []),
            ...(isset($c['Kết luận']) ? ['conclusion' => self::text($c['Kết luận'])] : []),
        ];
    }

    /** @param  Table  $table */
    private function readChanges(array $table): void
    {
        foreach ($table['rows'] as $row) {
            $c = $row['cells'];
            $error = $row['error'];
            $attributes = [];

            if ($error === null) {
                // 30/12/2026, 30.12.2026, 2026-12-30 đều về dd-mm-yyyy
                $day = (string) preg_replace(['~^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})~', '~^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})~'], ['$3-$2-$1', '$1-$2-$3'], MarkdownTables::plain($c['Ngày']));
                $valid = preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})(?:[ ,]+((?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?))?$/', $day, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3]);
                $attributes = [
                    'changed_on' => $valid ? sprintf('%s-%02d-%02d', $m[3], $m[2], $m[1]) : null,
                    'changed_time' => $m[4] ?? null,
                    'type' => self::text(mb_substr(MarkdownTables::plain($c['Loại'] ?? ''), 0, 100)),
                    'source' => self::text($c['Nguồn'] ?? ''),
                    'affected_requirements' => self::text($c['REQ ảnh hưởng'] ?? ''),
                    'affected_test_cases' => self::text($c['TC cần xử lý'] ?? ''),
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
     * "REQ-LOGIN-01 → 05 · **36** · **37**" → REQ-LOGIN-01 … 05, 36, 37 (giữ số chữ số như trong tài liệu). Chỉ ghi số thì theo prefix của
     * Story; ghi đủ mã thì đúng mã đó, vì Story có thể bao phủ requirement của module khác.
     *
     * @return list<string>
     */
    private static function covered(string $cell, string $base): array
    {
        $cell = (string) preg_replace('/\([^)]*\)/u', '', MarkdownTables::plain($cell));
        $ids = [];
        preg_match_all('/(REQ(?:-[A-Z0-9]*[A-Z][A-Z0-9]*)+-)?(\d+)(?:\s*(?:→|->|–)\s*(?:REQ(?:-[A-Z0-9]*[A-Z][A-Z0-9]*)+-)?(\d+))?/u', $cell, $matches, PREG_SET_ORDER);

        foreach ($matches as $m) {
            $to = (int) ($m[3] ?? $m[2]);

            for ($n = (int) $m[2]; $n <= min($to, (int) $m[2] + 999); $n++) {
                $ids[] = ($m[1] === '' ? $base : $m[1]).str_pad((string) $n, strlen($m[2]), '0', STR_PAD_LEFT);
            }
        }

        return $ids;
    }

    /**
     * Mã User Story ghi ở tiêu đề gần bảng nhất: bảng requirement nằm dưới tiêu đề nào thì thuộc Story đó.
     *
     * @param  array<int, string>  $headings
     */
    public static function storyOf(array $headings): ?string
    {
        krsort($headings);

        foreach ($headings as $heading) {
            if (preg_match(self::STORY, $heading, $m)) {
                return $m[0];
            }
        }

        return null;
    }

    /** @param  array<int, string>  $headings */
    private function storyInHeadings(array $headings, int $line): ?string
    {
        krsort($headings);

        foreach ($headings as $heading) {
            if (preg_match(self::STORY, $heading, $m)) {
                $title = preg_replace(['/\(?`?'.preg_quote($m[0], '/').'`?\)?/', '/^\s*[\d.]+\s+/', '/^\s*[—–-]\s*/u'], '', $heading);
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

        $raw = (string) reset($headings);

        // file do TestManagement xuất, nhóm có mã hay tên mà cách viết thường không đọc lại được: mã nằm trong dấu `…`, "-" là không có mã
        if (preg_match('/^Nhóm\s+`([^`]{1,10})`(?:\s+-\s+(.+))?$/u', $raw, $m)) {
            return [$m[1] === '-' ? null : $m[1], isset($m[2]) ? mb_substr($m[2], 0, 255) : null, $round];
        }

        $heading = MarkdownTables::plain($raw);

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

        // không có mã nào đúng dạng: REQ_LOGIN_01, req-login-01 vẫn là mã đó
        if ($m[0] === [] && preg_match_all('/\bREQ(?:[-_][A-Z0-9]+)+[-_]\d+\b/i', $cell, $m)) {
            $m[0] = array_map(fn (string $id) => strtoupper(str_replace('_', '-', $id)), $m[0]);
        }

        return array_values(array_unique($m[0]));
    }

    /** @return list<string> */
    private static function tags(string $cell): array
    {
        // quên @, hoặc viết #Smoke: vẫn là tag, bỏ đi thì mất mà không ai biết
        if (! str_contains($cell, '@') && ! self::isNone($cell)) {
            $words = preg_split(preg_match('/[,;·]|<br/iu', $cell) ? '/[,;·]|<br\s*\/?>/iu' : '/\s+/u', MarkdownTables::plain($cell)) ?: [];
            $cell = implode(' ', array_map(fn (string $word) => '@'.preg_replace(['/^[#\s]+|\s+$/u', '/\s+/u'], ['', '-'], $word), array_filter($words, fn (string $word) => preg_match('/[\p{L}\d]/u', $word) === 1)));
        }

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
     * Giá trị ngoài danh sách: dòng vẫn nhập, trường này không đụng tới và dòng có nhắc nhở, không âm thầm bỏ trống.
     * Ô để trống thì xoá trống; bảng không có cột thì giữ nguyên.
     *
     * @param  callable(string): (RiskLevel|Priority|Automation|NoteLevel|null)  $read
     * @param  array<string, string>  $cells
     * @param  list<string>  $warnings
     * @return array<string, string|null>
     */
    private function choice(string $field, string $column, callable $read, array $cells, array &$warnings): array
    {
        if (! isset($cells[$column])) {
            return [];
        }

        $plain = MarkdownTables::plain($cells[$column]);
        // "🔴 High", "High (P1)": chữ kèm icon hay chú thích
        $bare = trim((string) preg_replace(['/\([^)]*\)/u', '/[^\p{L}\p{M}\p{N}\s]+/u', '/\s+/u'], ['', '', ' '], $plain));
        $value = $read(Columns::value($column, $plain)) ?? $read(Columns::value($column, $bare));

        if ($value === null && self::text($cells[$column]) !== null) {
            $warnings[] = Message::get('unknown_value', ['column' => $column, 'value' => mb_substr($cells[$column], 0, 30)]);

            return [];
        }

        return [$field => $value?->value];
    }

    /**
     * @param  array{line: int, repaired: bool}  $row
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $warnings
     * @return Entry
     */
    private function entry(string $type, string $key, array $row, string $title, ?string $story, array $attributes, ?string $error, array $warnings = []): array
    {
        return [
            'type' => $type,
            'key' => mb_substr($key, 0, 60),
            'line' => $row['line'],
            'title' => mb_substr(MarkdownTables::plain($title), 0, 200),
            'story' => $story,
            'attributes' => $attributes,
            'error' => $error,
            'warnings' => [...($row['repaired'] ? [Message::get('repaired_pipe')] : []), ...$warnings],
            'required' => [], // thiếu cột bắt buộc thì đã báo lỗi cả bảng
        ];
    }
}
