<?php

namespace App\Ingest;

use App\Export\Cells;
use App\Export\MarkdownExport;
use App\Models\IngestBatchItem;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;

/**
 * `tm sync pull`: đưa bản sửa trên web (requirement, test case, AMB, RISK) về đúng dòng trong file Markdown của repo skills.
 *
 * 1. pending(): mục có phiên bản sửa trên web mà file chưa biết, mục tạo trên web, mục xoá trên web.
 * 2. plan(): nhận nội dung file ở máy tester, so từng dòng với "bản gốc" (phiên bản file đang mang): dòng chưa sửa ở máy
 *    thì thay bằng bản web, đã sửa ở cả hai bên thì báo xung đột, không đụng. Trả lại nội dung file mới; server không ghi gì.
 * 3. ack(): tester đã ghi file thì đánh dấu phiên bản đó đã về file, lần đẩy sau không còn là xung đột.
 *
 * Mọi việc đọc, viết bảng Markdown nằm ở đây (cùng bộ đọc với màn Nhập), lệnh tm chỉ chuyển file.
 *
 * @phpstan-type Item array{type: string, key: string, version: int, file: string, deleted: bool, created: bool, title: string}
 */
class PullService
{
    /** Loại mục => model, cột mã, cột tiêu đề, cột bảng nhận ra loại đó */
    private const TYPES = [
        'requirement' => [Requirement::class, 'req_id', 'title', 'REQ ID'],
        'test_case' => [TestCase::class, 'tc_id', 'scenario', 'TC ID'],
        'ambiguity' => [ModuleNote::class, 'code', 'title', 'Câu hỏi'],
        'risk' => [ModuleNote::class, 'code', 'title', 'Rủi ro'],
    ];

    /** Mỗi lần kéo tối đa chừng này mục, để bản sửa hàng loạt không làm một lần gọi quá nặng */
    public const MAX_ITEMS = 2000;

    /** @return list<Item> */
    public function pending(Project $project, User $user): array
    {
        $items = [];

        foreach ($this->types($project, $user) as $type) {
            $found = 0;

            // giới hạn tính trên mục phải kéo: ứng viên gồm cả mục chỉ đổi từ file, cắt sớm là bỏ sót bản sửa trên web
            foreach ($this->candidates($project, $type)->lazyById(500) as $model) {
                if (($item = $this->item($project, $type, $model)) !== null) {
                    $items[] = $item;

                    if (++$found === self::MAX_ITEMS) {
                        break;
                    }
                }
            }
        }

        return $items;
    }

    /**
     * @param  list<array{path: string, content: string|null}>  $files  nội dung file ở máy tester; null: chưa có file
     * @return array{files: list<array{path: string, content: string}>, items: list<array<string, mixed>>}
     */
    public function plan(Project $project, User $user, array $files, bool $theirs): array
    {
        $local = [];

        foreach ($files as $file) {
            $local[$file['path']] = $file['content'];
        }

        $byFile = [];

        foreach ($this->pending($project, $user) as $item) {
            if (array_key_exists($item['file'], $local)) {
                $byFile[$item['file']][] = $item;
            }
        }

        $out = ['files' => [], 'items' => []];

        foreach ($byFile as $path => $items) {
            [$content, $results] = $this->planFile($project, $path, $local[$path], $items, $theirs);
            array_push($out['items'], ...$results);

            // file chưa có ở máy mà không ghi được gì: đừng bảo máy tester tạo một file trống
            if ($content !== ($local[$path] ?? '')) {
                $out['files'][] = ['path' => $path, 'content' => $content];
            }
        }

        return $out;
    }

    /**
     * Đánh dấu đã về file. Bỏ qua mục đã có bản sửa mới hơn sau lúc kéo (lần kéo sau sẽ mang về).
     *
     * @param  list<array{type: string, key: string, version: int}>  $items
     */
    public function ack(Project $project, User $user, array $items): int
    {
        // đánh dấu là ghi: chỉ người nhập được loại đó, người chỉ xem mà đánh dấu thì bản sửa trên web không về repo nữa
        $allowed = array_filter($this->types($project, $user), fn (string $type): bool => $user->canInProject($project, $type === 'test_case' ? 'test_case.import' : 'requirement.import'));
        $count = 0;

        DB::transaction(function () use ($project, $items, $allowed, &$count) {
            foreach ($items as $item) {
                if (! in_array($item['type'], $allowed, true)) {
                    continue;
                }

                $model = $this->query($project, $item['type'])->where(self::TYPES[$item['type']][1], $item['key'])->first();

                if ($model === null || (int) $model->getAttribute('version') !== (int) $item['version']) {
                    continue;
                }

                $model->forceFill([
                    'pulled_version' => $model->getAttribute('version'),
                    'pulled_trash_at' => $model->getAttribute('deleted_at'),
                ])->saveQuietly();
                $count++;
            }
        });

        return $count;
    }

    /** @return list<string> */
    private function types(Project $project, User $user): array
    {
        return array_values(array_filter(array_keys(self::TYPES), fn (string $type) => $type === 'test_case'
            ? $user->can('viewTestCases', $project) : $user->can('viewRequirements', $project)));
    }

    /** @return Builder<Model> */
    private function query(Project $project, string $type): Builder
    {
        /** @var class-string<Model> $class */
        $class = self::TYPES[$type][0];
        $query = $class::query()->withoutGlobalScope(SoftDeletingScope::class)->where('project_id', $project->id)->whereNull('purged_at')->with('module');

        return $class === ModuleNote::class ? $query->where('kind', $type) : $query;
    }

    /**
     * Mục có thể cần kéo: phiên bản mới hơn lần kéo trước, xoá sau lần kéo trước, hoặc phục hồi sau khi đã gỡ khỏi file.
     *
     * @return Builder<Model>
     */
    private function candidates(Project $project, string $type): Builder
    {
        return $this->query($project, $type)->where(fn (Builder $q) => $q
            ->whereRaw('version > coalesce(pulled_version, 0)')
            ->orWhere(fn (Builder $q) => $q->whereNotNull('deleted_at')->where(fn (Builder $q) => $q->whereNull('pulled_trash_at')->orWhereColumn('pulled_trash_at', '!=', 'deleted_at')))
            ->orWhere(fn (Builder $q) => $q->whereNull('deleted_at')->whereNotNull('pulled_trash_at')))
            ->orderBy('id');
    }

    /** @return Item|null */
    private function item(Project $project, string $type, Model $model): ?array
    {
        /** @var TestCase|Requirement|ModuleNote $model */
        $deleted = $model->deleted_at !== null;
        $restored = ! $deleted && $model->getAttribute('pulled_trash_at') !== null;
        $base = $model->fileBase();

        if ($deleted) {
            // chưa từng nằm trong file, hoặc vào thùng rác vì hoàn tác lô nhập: file không cần gỡ gì
            if ($base === null || IngestBatchItem::wasReverted($type, $model->id, $model->deleted_at)) {
                return null;
            }
        } elseif (! $restored && ! $model->hasUnpulledWebEdit()) {
            return null;
        }

        return [
            'type' => $type, 'key' => (string) $model->getAttribute(self::TYPES[$type][1]), 'version' => (int) $model->getAttribute('version'),
            'file' => $this->fileOf($project, $type, $model), 'deleted' => $deleted, 'created' => $restored || ($base === null),
            'title' => mb_substr(MarkdownTables::plain((string) $model->getAttribute(self::TYPES[$type][2])), 0, 200),
        ];
    }

    /**
     * File chứa mục: file nhập gần nhất; mục tạo trên web thì nằm cùng file với mục cùng module, cùng nền tảng có mã lớn
     * nhất (repo skills hay chia test case thành nhiều file parts/), không có thì đúng chỗ của Xuất Markdown.
     */
    private function fileOf(Project $project, string $type, TestCase|Requirement|ModuleNote $model): string
    {
        $source = (string) $model->getAttribute('source_file');

        if (str_starts_with($source, 'docs/')) {
            return $source;
        }

        $code = self::TYPES[$type][1];
        $platform = $model instanceof TestCase ? $model->platform->value : null;
        $sibling = $this->query($project, $type)->whereNull('deleted_at')->where('module_id', $model->module_id)->where('source_file', 'like', 'docs/%')
            ->when($platform !== null, fn ($q) => $q->where('platform', $platform))
            ->orderByRaw("length({$code}) desc")->orderByDesc($code)
            // cột JSON của MySQL không so bằng được với chuỗi: lọc nền tảng của requirement bằng PHP
            ->get($model instanceof Requirement ? ['id', 'source_file', 'platforms'] : ['id', 'source_file'])
            ->first(fn (Model $m) => ! $model instanceof Requirement || ($m->getAttribute('platforms') ?? []) === ($model->platforms ?? []))
            ?->getAttribute('source_file');

        if (is_string($sibling)) {
            return $sibling;
        }

        $files = new MarkdownExport($project);

        return match (true) {
            $model instanceof TestCase => $files->testCasePath($model->module, $model->platform->value),
            $model instanceof Requirement && count($model->platforms ?? []) === 1 => $files->requirementPath($model->module, $model->platforms[0]),
            default => $files->requirementPath($model->module),
        };
    }

    /**
     * @param  list<Item>  $items
     * @param  array<string, true>  $byHand  mục có phần sửa mà dòng bảng không ghi được (nền tảng nằm ở đường dẫn): để người dùng sửa tay
     * @return array{0: string, 1: list<array<string, mixed>>}
     */
    private function planFile(Project $project, string $path, ?string $content, array $items, bool $theirs, array $byHand = []): array
    {
        $original = $content ??= '';
        $content = MarkdownTables::repair($content, compact: true); // ghi lại đúng bảng mà bộ nhập đã hiểu
        $lines = $content === '' ? [] : (preg_split('/\R/u', $content) ?: []);
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $tables = MarkdownTables::read($content);
        $document = ImportFiles::document(['path' => $path, 'content' => $content]);
        $entries = [];

        foreach ([...$document->requirements, ...$document->testCases, ...$document->notes] as $entry) {
            $entries[$entry['type'].'|'.$entry['key']] ??= $entry;
        }

        // nhóm, vòng của test case nằm ở tiêu đề phía trên bảng
        $groups = [];

        foreach ($document->testCases as $entry) {
            $groups[$entry['line']] = self::groupOf($entry['attributes']);
        }

        $edits = $results = $inserts = $fresh = [];

        foreach ($items as $item) {
            $model = $this->query($project, $item['type'])->where(self::TYPES[$item['type']][1], $item['key'])->firstOrFail();
            $entry = $entries[$item['type'].'|'.$item['key']] ?? null;
            assert($model instanceof TestCase || $model instanceof Requirement || $model instanceof ModuleNote);
            $current = $this->cells($item['type'], $model, null);
            $story = $model instanceof Requirement ? $model->story?->external_code : null;
            $fileStory = $model instanceof Requirement ? self::fileStory($document, $entry) : null;
            [$result, $message] = $this->decide($model, $item, $entry, $theirs, $fileStory);
            $group = $model instanceof TestCase ? self::groupOf($model->getAttributes()) : null;

            if ($result === 'updated' && isset($byHand[$item['key']])) {
                [$result, $message] = ['conflict', Message::get('pull.by_hand')];
            }

            if ($result === 'removed') {
                $edits[] = ['line' => $entry['line'], 'remove' => true];
            } elseif ($result === 'updated') {
                $table = $this->tableAt($tables, $entry['line']);
                $row = $table['rows'][(int) array_search($entry['line'], array_column($table['rows'], 'line'), true)]; // tableAt() đã chắc là có dòng này
                $base = ($snapshot = $model->fileBase()) === null ? [] : $this->cells($item['type'], $model, $snapshot);
                $cells = [];
                $named = $current;

                // chỉ thay ô có nội dung đổi, ô khác giữ nguyên cách viết của người viết file
                $names = Columns::map($item['type'], $table['headers']);

                foreach ($table['headers'] as $header) {
                    $name = $names[$header] ?? $header; // file có thể dùng tên khác của cột
                    // dòng lệch cột không biết ô nào là ô nào: viết lại cả dòng theo bản web
                    $mine = $row['cells'][$header] ?? ($row['error'] === null ? '' : $current[$name] ?? '');
                    $changed = array_key_exists($name, $current) && ($base[$name] ?? null) !== $current[$name];
                    // biết bản cũ thì so đúng từng chữ: chỉ thêm in đậm trên web cũng là sửa
                    $other = isset($base[$name]) ? $mine !== $current[$name] : $this->plainCell($mine) !== $this->plainCell($current[$name]);
                    $cells[] = $named[$name] = $changed && $other ? $current[$name] : $mine;
                }

                if ($group !== null && $group !== ($groups[$entry['line']] ?? $group)) {
                    // đổi nhóm, vòng trên web: dòng chuyển sang bảng của nhóm đó
                    $edits[] = ['line' => $entry['line'], 'remove' => true];
                    $this->place($tables, $groups, $item['type'], $group, $named, $inserts, $fresh);
                } elseif ($fileStory !== null && $fileStory !== $story) {
                    // đổi User Story trên web: dòng chuyển sang mục của Story đó
                    $edits[] = ['line' => $entry['line'], 'remove' => true];
                    $this->placeRequirement($tables, $story, $named, $inserts, $fresh);
                } else {
                    $edits[] = ['line' => $entry['line'], 'replace' => $this->line($cells)];
                }
            } elseif ($result === 'added' && $model instanceof Requirement) {
                $this->placeRequirement($tables, $story, $current, $inserts, $fresh);
            } elseif ($result === 'added') {
                $this->place($tables, $groups, $item['type'], $group, $current, $inserts, $fresh);
            }

            $results[] = [...$item, 'result' => $result, 'message' => $message, 'line' => $entry['line'] ?? null];
        }

        // mục thêm cùng chỗ giữ đúng thứ tự; loại chưa có bảng nào trong file thì thêm một bảng mới ở cuối
        foreach ($inserts as $after => $rows) {
            $edits[] = ['line' => $after, 'insert' => $rows];
        }

        foreach ($fresh as ['type' => $type, 'group' => $group, 'rows' => $rows]) {
            $edits[] = ['line' => PHP_INT_MAX, 'append' => $this->newTable($project, $type, $rows, $group), 'type' => $type];
        }

        if ($edits === []) {
            return [$original, $results];
        }

        // sửa từ dưới lên để số dòng phía trên không lệch
        usort($edits, fn ($a, $b) => [-$a['line'], isset($a['insert']) ? 0 : 1] <=> [-$b['line'], isset($b['insert']) ? 0 : 1]); // cùng dòng: chèn trước, xoá sau

        foreach ($edits as $edit) {
            if (isset($edit['append'])) {
                while ($lines !== [] && trim((string) end($lines)) === '') {
                    array_pop($lines);
                }

                array_push($lines, ...[...($lines === [] ? $this->title($project, $edit['type'], $path) : ['']), ...$edit['append'], '']);
            } elseif (isset($edit['insert'])) {
                array_splice($lines, $edit['line'], 0, $edit['insert']);
            } elseif (isset($edit['replace'])) {
                $lines[$edit['line'] - 1] = $edit['replace'];
            } else {
                array_splice($lines, $edit['line'] - 1, 1);
            }
        }

        $new = implode($eol, $lines);

        // đọc lại file vừa ghép: phần nằm ngoài bảng (nền tảng theo đường dẫn) vẫn khác bản web thì không được báo là đã kéo về, không thì
        // lần đẩy sau ghi đè mất bản sửa trên web mà không ai biết
        if ($byHand === [] && ($left = $this->notWritten($project, $path, $new, $results)) !== []) {
            return $this->planFile($project, $path, $original, $items, $theirs, $left);
        }

        return [$content === '' && $new !== '' ? $new.$eol : $new, $results];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: string|null, 1: string|null, 2: string|null} vòng, mã nhóm, tên nhóm
     */
    private static function groupOf(array $attributes): array
    {
        $text = fn (string $field): ?string => ($value = trim((string) ($attributes[$field] ?? ''))) === '' ? null : $value;

        return [$text('round'), $text('group_code'), $text('group_name')];
    }

    /**
     * Xếp một dòng mới vào bảng đúng nhóm, vòng; chưa có bảng của nhóm đó thì mở một mục mới ở cuối file. Mục không thuộc nhóm nào
     * thì vào bảng cuối như trước.
     *
     * @param  list<array{line: int, headers: list<string>, rows: list<array{line: int, cells: array<string, string>, error: string|null}>}>  $tables
     * @param  array<int, array{0: string|null, 1: string|null, 2: string|null}>  $groups
     * @param  array{0: string|null, 1: string|null, 2: string|null}|null  $group
     * @param  array<string, string>  $row
     * @param  array<int, list<string>>  $inserts
     * @param  array<string, array{type: string, group: array{0: string|null, 1: string|null, 2: string|null}|null, rows: list<array<string, string>>}>  $fresh
     */
    private function place(array $tables, array $groups, string $type, ?array $group, array $row, array &$inserts, array &$fresh): void
    {
        $own = array_values(array_filter($tables, fn (array $t): bool => array_any($t['rows'], fn (array $r): bool => $group !== null && ($groups[$r['line']] ?? null) === $group)));
        $table = $own !== [] ? end($own) : ($group === null || $group === [null, null, null] ? $this->lastTable($tables, $type) : null);

        if ($table === null) {
            $key = $type.'|'.json_encode($group);
            $fresh[$key] ??= ['type' => $type, 'group' => $group, 'rows' => []];
            $fresh[$key]['rows'][] = $row;

            return;
        }

        $this->insert($table, $type, $row, $inserts);
    }

    /**
     * Xếp requirement vào bảng nằm dưới tiêu đề của đúng User Story; chưa có thì mở mục mới. Để nhầm mục thì lần đẩy sau đổi Story của nó.
     *
     * @param  list<array{line: int, headers: list<string>, headings: array<int, string>, rows: list<array{line: int, cells: array<string, string>, error: string|null}>}>  $tables
     * @param  string|null  $story  null: chưa gắn Story, hoặc Story tạo trên web nên không có mã để ghi
     * @param  array<string, string>  $row
     * @param  array<int, list<string>>  $inserts
     * @param  array<string, array{type: string, group: array{0: string|null, 1: string|null, 2: string|null}|null, rows: list<array<string, string>>}>  $fresh
     */
    private function placeRequirement(array $tables, ?string $story, array $row, array &$inserts, array &$fresh): void
    {
        $own = array_values(array_filter($tables, fn (array $t): bool => in_array('REQ ID', Columns::map('requirement', $t['headers']), true)));
        $same = array_values(array_filter($own, fn (array $t): bool => TableDocument::storyOf($t['headings']) === $story));

        if ($same !== []) {
            $this->insert(end($same), 'requirement', $row, $inserts);

            return;
        }

        // file chia theo Story thì mục chưa gắn cũng cần tiêu đề riêng, không thì nằm dưới tiêu đề của Story cuối
        $split = $story !== null || $own !== [] || array_any($fresh, fn (array $f): bool => $f['type'] === 'requirement' && $f['group'] !== null);
        $key = 'requirement|'.($story ?? '');
        $fresh[$key] ??= ['type' => 'requirement', 'group' => $split ? [null, $story, null] : null, 'rows' => []];
        $fresh[$key]['rows'][] = $row;
    }

    /**
     * @param  array{line: int, headers: list<string>, rows: list<array{line: int, cells: array<string, string>, error: string|null}>}  $table
     * @param  array<string, string>  $row
     * @param  array<int, list<string>>  $inserts
     */
    private function insert(array $table, string $type, array $row, array &$inserts): void
    {
        $after = $table['rows'] === [] ? $table['line'] + 1 : (int) end($table['rows'])['line'];
        $names = Columns::map($type, $table['headers']);
        $inserts[$after][] = $this->line(array_map(fn (string $h) => $row[$names[$h] ?? $h] ?? '', $table['headers']));
    }

    /**
     * User Story của requirement theo file: tiêu đề phía trên bảng, không có thì bảng Phân rã Story. null: file không nói.
     *
     * @param  array<string, mixed>|null  $entry
     */
    private static function fileStory(Document $document, ?array $entry): ?string
    {
        return $entry === null ? null : ($entry['story'] ?? $document->storyOfRequirement[$entry['key']] ?? null);
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @return array<string, true> mã của mục đã ghi mà nhóm, vòng, nền tảng trong file vẫn khác bản web
     */
    private function notWritten(Project $project, string $path, string $content, array $results): array
    {
        $document = ImportFiles::document(['path' => $path, 'content' => $content]);
        $left = [];

        foreach ([...$document->requirements, ...$document->testCases] as $entry) {
            $written = array_any($results, fn (array $r): bool => $r['result'] === 'updated' && $r['type'] === $entry['type'] && $r['key'] === $entry['key']);
            $model = ! $written || $entry['attributes'] === [] ? null : $this->query($project, $entry['type'])->where(self::TYPES[$entry['type']][1], $entry['key'])->first();
            $outside = array_intersect_key($entry['attributes'], array_flip(['platform', 'platforms', 'round', 'group_code', 'group_name']));
            $story = $model instanceof Requirement ? self::fileStory($document, $entry) : null;

            if (($model instanceof TestCase || $model instanceof Requirement) && (! $model->matchesSnapshot($outside, $model->versionSnapshot())
                || ($model instanceof Requirement && $story !== null && $story !== $model->story?->external_code))) {
                $left[$entry['key']] = true;
            }
        }

        return $left;
    }

    /**
     * @param  Item  $item
     * @param  array<string, mixed>|null  $entry
     * @return array{0: string, 1: string|null} kết quả: updated | added | removed | unchanged | conflict
     */
    private function decide(Model $model, array $item, ?array $entry, bool $theirs, ?string $fileStory = null): array
    {
        /** @var TestCase|Requirement|ModuleNote $model */
        $base = $model->fileBase();
        // dòng lệch cột không đọc được ô nào: là đã bị sửa ở máy, không phải "không có gì khác"
        $mine = $entry === null || ($entry['error'] !== null && $entry['attributes'] === []) ? null : $entry['attributes'];
        $sameAsWeb = $mine !== null && $model->matchesSnapshot($mine, $model->versionSnapshot());
        $sameAsBase = $mine !== null && $base !== null && $model->matchesSnapshot($mine, $base);

        // User Story nằm ở tiêu đề phía trên bảng chứ không ở dòng: phải so riêng
        if ($model instanceof Requirement && $fileStory !== null) {
            $sameAsWeb = $sameAsWeb && $fileStory === $model->story?->external_code;
            $sameAsBase = $sameAsBase && $fileStory === WorkItem::withTrashed()->whereKey($base['story_id'] ?? 0)->value('external_code');
        }

        if ($item['deleted']) {
            return match (true) {
                $entry === null => ['unchanged', null],
                $sameAsWeb, $sameAsBase, $theirs => ['removed', null],
                default => ['conflict', Message::get('pull.conflict_deleted')],
            };
        }

        if ($entry === null) {
            return $item['created'] || $theirs ? ['added', null] : ['conflict', Message::get('pull.missing_row')];
        }

        if ($entry['error'] !== null && ! $theirs) {
            return ['conflict', $entry['error']];
        }

        return match (true) {
            $sameAsWeb => ['unchanged', null],
            $sameAsBase, $theirs => ['updated', null],
            $item['created'] => ['conflict', Message::get('pull.conflict_created')],
            default => ['conflict', Message::get('pull.conflict')],
        };
    }

    /**
     * Ô của một dòng theo tên cột; snapshot null: nội dung hiện tại.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, string>
     */
    private function cells(string $type, TestCase|Requirement|ModuleNote $model, ?array $snapshot): array
    {
        $m = $snapshot === null ? $model : (clone $model)->fill(array_intersect_key($snapshot, array_flip($model::VERSIONED_FIELDS)));
        $cells = match (true) {
            $m instanceof TestCase => array_combine(TableDocument::TEST_CASE_COLUMNS, Cells::testCase($m)),
            $m instanceof Requirement => array_combine(TableDocument::REQUIREMENT_COLUMNS, Cells::requirement($m)) + [
                'Nền tảng' => implode(' · ', array_map(fn ($p) => ['web' => 'Web', 'mobile' => 'Mobile', 'api' => 'API'][$p] ?? $p, $m->platforms ?? [])),
            ],
            $type === 'ambiguity' => array_combine(TableDocument::AMBIGUITY_ALL_COLUMNS, Cells::ambiguity($m)),
            default => array_combine(TableDocument::RISK_COLUMNS, Cells::risk($m)),
        };

        $cells += $m instanceof ModuleNote ? [] : ($m->extra ?? []);

        return array_map(fn (string $c) => trim((string) preg_replace('/\R/u', '<br>', $c)), $cells);
    }

    /** So hai ô bỏ qua cách viết: `mã`, **đậm**, khoảng trắng */
    private function plainCell(string $cell): string
    {
        return (string) preg_replace('/\s+/u', ' ', MarkdownTables::plain(str_replace('\\|', '|', $cell)));
    }

    /** @param  list<string>  $cells */
    private function line(array $cells): string
    {
        return '| '.implode(' | ', array_map(fn (string $c) => str_replace('|', '\\|', $c), $cells)).' |';
    }

    /**
     * @param  list<array{line: int, headers: list<string>, rows: list<array{line: int, cells: array<string, string>, error: string|null}>}>  $tables
     * @return array{line: int, headers: list<string>, rows: list<array{line: int, cells: array<string, string>, error: string|null}>}
     */
    private function tableAt(array $tables, int $line): array
    {
        foreach ($tables as $table) {
            if (in_array($line, array_column($table['rows'], 'line'), true)) {
                return $table;
            }
        }

        throw new \RuntimeException("Không thấy bảng chứa dòng {$line}");
    }

    /**
     * Bảng cuối cùng của file có cột nhận ra loại mục này.
     *
     * @param  list<array{line: int, headers: list<string>, rows: list<array{line: int, cells: array<string, string>, error: string|null}>}>  $tables
     * @return array{line: int, headers: list<string>, rows: list<array{line: int, cells: array<string, string>, error: string|null}>}|null
     */
    private function lastTable(array $tables, string $type): ?array
    {
        $found = null;

        foreach ($tables as $table) {
            if (in_array(self::TYPES[$type][3], Columns::map($type, $table['headers']), true)) {
                $found = $table;
            }
        }

        return $found;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  array{0: string|null, 1: string|null, 2: string|null}|null  $group  requirement: [null, mã User Story, null]
     * @return list<string>
     */
    private function newTable(Project $project, string $type, array $rows, ?array $group = null): array
    {
        $columns = match ($type) {
            'test_case' => TableDocument::TEST_CASE_COLUMNS,
            'requirement' => TableDocument::REQUIREMENT_COLUMNS,
            'ambiguity' => TableDocument::AMBIGUITY_ALL_COLUMNS,
            default => TableDocument::RISK_COLUMNS,
        };
        $heading = ['ambiguity' => '## Ambiguities', 'risk' => '## Risks'][$type] ?? null;

        if ($type === 'requirement' && $group !== null) {
            $title = $group[1] === null ? null : WorkItem::withTrashed()->where('project_id', $project->id)->where('external_code', $group[1])->value('title');
            $heading = $group[1] === null ? '## Chưa gắn User Story' : "## {$title} ({$group[1]})";
        } elseif ($group !== null && $group !== [null, null, null]) {
            $name = MarkdownExport::groupHeading($group[1], $group[2]);
            $round = $group[0] === null || str_contains($name, 'Vòng '.substr($group[0], 1)) ? null : '## Vòng '.substr($group[0], 1);
            $heading = implode("\n\n", array_filter([$round, $name === '' ? null : ($round === null ? '## ' : '### ').$name]));
        }

        return [...($heading === null ? [] : [...explode("\n", $heading), '']), $this->line($columns), '|'.str_repeat('---|', count($columns)),
            ...array_map(fn (array $row) => $this->line(array_map(fn (string $c) => $row[$c] ?? '', $columns)), $rows)];
    }

    /** @return list<string> tiêu đề cho file mới */
    private function title(Project $project, string $type, string $path): array
    {
        return ['# '.($type === 'test_case' ? 'Test Cases' : 'Đặc tả Yêu cầu').' - '.$project->code.' · '.basename($path, '.md'), ''];
    }
}
