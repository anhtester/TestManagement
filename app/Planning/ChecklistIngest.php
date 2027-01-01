<?php

namespace App\Planning;

use App\Ingest\Document;
use App\Ingest\MarkdownTables;
use App\Ingest\Message;
use App\Ingest\SecretScanner;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistRun;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Module;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Nhập checklist_*.md và execution_report.md của checklist, gọi từ IngestService. Checklist là ảnh chụp: đã có lần rà thì
 * nội dung khác không ghi đè được, phải sinh checklist mới.
 *
 * @phpstan-import-type PlannedRow from \App\Ingest\IngestService
 */
class ChecklistIngest
{
    public function __construct(private ChecklistService $service) {}

    /** @return list<array{0: PlannedRow, 1: array<string, mixed>|null}> */
    public function checklist(Project $project, User $user, Document $d, bool $write, bool $acceptSuspects, ?IngestBatch $batch): array
    {
        $c = $d->checklist;

        if ($c === null) {
            return [];
        }

        $row = $this->row('checklist', $c['code'], $c['line'], $c['title']);
        $items = array_map(fn (array $i) => ['no' => $i['no'], ...$i['attributes']], $c['items']);
        $module = $this->module($project, $items);
        // file xuất từ checklist cả hệ thống nằm ở _system, kể cả khi mọi mục của nó cùng một module
        $module = str_contains($d->path, '/_system/') ? null : $module;
        $old = $this->find($project, $c['code'], $d->platform?->value, $module?->id, $items);
        $sameItems = $old !== null && $this->comparable($this->content($old)) == $this->comparable($items);
        $bad = array_values(array_filter(array_column($c['items'], 'error')));
        [$secret, $suspect] = $this->secret(implode("\n", [$c['title'], (string) $c['scope'], ...array_map(fn (array $i) => implode("\n", [$i['group_name'], $i['title'], $i['expected']]), $items)]), $acceptSuspects);
        $problem = match (true) {
            $c['error'] !== null => $c['error'],
            $bad !== [] => $bad[0],
            count($items) !== count(array_unique(array_column($items, 'no'))) => Message::get('checklist_numbers'),
            $old?->purged_at !== null => Message::get('purged'),
            $old?->deleted_at !== null && ! IngestBatchItem::wasReverted('checklist', $old->id, $old->deleted_at) => Message::get('in_trash'),
            default => $secret,
        };

        if ($problem !== null) {
            return [[[...$row, 'message' => $problem, 'suspect' => $suspect && $problem === $secret], null]];
        }

        $same = $sameItems && $old->deleted_at === null && self::flat($old->title) === self::flat($c['title']) && self::flat($old->scope) === self::flat($c['scope']);

        if ($old !== null && $same) {
            return [[[...$row, 'result' => 'unchanged'], ['id' => $old->id, 'module' => $module?->id]]];
        }

        if ($old !== null && $old->runs()->exists() && ! $sameItems) {
            return [[[...$row, 'message' => Message::get('checklist_used')], null]];
        }

        $before = $old === null ? null : ['items' => $this->content($old), 'title' => $old->title, 'scope' => $old->scope, 'trashed' => $old->deleted_at !== null];

        if ($write) {
            $checklist = $old ?? new Checklist(['project_id' => $project->id, 'module_id' => $module?->id, 'code' => $c['code'], 'platform' => $d->platform, 'type' => $c['type'], 'source' => 'import', 'ingest_batch_id' => $batch?->id]);
            $old?->deleted_at !== null && $old->restoreFromTrash();
            $checklist->fill(['title' => $c['title'], 'scope' => $c['scope'], 'source_file' => mb_substr($d->path, -255)]);
            $checklist->forceFill(['updated_by' => $user->id, 'created_by' => $checklist->created_by ?? $user->id])->save();
            // ghi lại mục là xoá luôn kết quả rà của chúng: chỉ đổi tiêu đề, phạm vi thì để yên
            $sameItems || $this->service->saveItems($checklist, $items);
            $old = $checklist;
        }

        return [[[...$row, 'result' => $before === null ? 'created' : 'updated'], ['id' => $old?->id, 'module' => $module?->id, 'fields' => ['old' => $before]]]];
    }

    /** @return list<array{0: PlannedRow, 1: array<string, mixed>|null}> */
    public function run(Project $project, User $user, Document $d, bool $write, bool $acceptSuspects, ?IngestBatch $batch): array
    {
        $info = $d->run;

        if ($info === null) {
            return [];
        }

        $row = $this->row('checklist_run', $info['code'], $info['line'], $info['name']);
        $found = Checklist::query()->where('project_id', $project->id)->where('code', $info['checklist'] ?? '')->where('platform', $d->platform)->with(['module', 'items'])->get();
        // hai module có thể có checklist trùng mã: chọn theo thư mục module của file
        $own = $found->count() > 1 ? $found->filter(fn (Checklist $c) => $c->module?->folder !== null && str_contains($d->path, "/{$c->module->folder}/")) : $found;
        [$secret, $suspect] = $this->secret(implode("\n", array_filter([$info['name'], ...array_values($info['attributes']), ...array_column(array_column($d->results, 'attributes'), 'note')])), $acceptSuspects);
        $checklist = $own->first();
        $problem = $info['error'] ?? ($checklist === null ? Message::get('checklist_missing', ['code' => $info['checklist'] ?? '']) : $secret);

        if ($problem !== null || $checklist === null) {
            return [[[...$row, 'message' => $problem, 'suspect' => $suspect && $problem === $secret], null]];
        }

        $run = $checklist->runs()->where('external_code', $info['code'])->first();
        $isNew = $run === null;
        $items = $checklist->items->keyBy('no');
        $have = $run === null ? collect() : $run->results()->get()->keyBy('checklist_item_id');
        $out = [];
        $changed = false;

        if ($write && $run === null) {
            $run = $checklist->runs()->create([
                ...array_intersect_key($info['attributes'], array_flip(['environment', 'build', 'started_at', 'finished_at'])),
                'external_code' => $info['code'], 'status' => 'done', 'source' => 'import', 'ingest_batch_id' => $batch?->id, 'created_by' => $user->id,
            ]);
        }

        foreach ($d->results as $entry) {
            $line = $this->row('checklist_result', $entry['key'], $entry['line'], $entry['title']);
            $item = preg_match('/-(\d{2,3})$/', $entry['key'], $m) ? $items->get((int) $m[1]) : null;
            $value = $entry['attributes']['result'];

            if ($entry['error'] !== null || $item === null || $value === null) {
                $out[] = [[...$line, 'message' => $entry['error'] ?? Message::get('checklist_item_missing')], null];

                continue;
            }

            $was = $have->get($item->id);
            $same = $was !== null && $was->result->value === $value && $was->note === ($entry['attributes']['note'] ?? null);
            $changed = $changed || ! $same;

            if ($write && ! $same) {
                $run->results()->updateOrCreate(['checklist_item_id' => $item->id], [
                    'result' => $value, 'note' => $entry['attributes']['note'] ?? null, 'executed_by' => $user->id, 'executed_at' => $run->finished_at ?? $run->started_at ?? now(),
                ]);
            }

            $out[] = [[...$line, 'result' => $was === null ? 'created' : ($same ? 'unchanged' : 'updated')], ['id' => $item->id, 'module' => $checklist->module_id]];
        }

        return [[[...$row, 'result' => $isNew ? 'created' : ($changed ? 'updated' : 'unchanged')], ['id' => $run?->id, 'module' => $checklist->module_id]], ...$out];
    }

    public function revert(IngestBatchItem $item, User $user): ?string
    {
        if ($item->entity_type === 'checklist_result') {
            return null; // đi theo lần rà
        }

        if ($item->entity_type === 'checklist_run') {
            $run = ChecklistRun::query()->find($item->entity_id);

            if ($run === null || $item->result !== 'created') {
                return Message::get($run === null ? 'revert.deleted' : 'revert.changed');
            }

            DB::transaction(fn () => $run->results()->delete() + (int) $run->delete());

            return null;
        }

        $checklist = Checklist::query()->find($item->entity_id);

        if ($checklist === null) {
            return Message::get('revert.deleted');
        }

        // đã rà, hoặc lô sau đã ghi nội dung khác
        $later = IngestBatchItem::query()->where('entity_type', 'checklist')->where('entity_id', $checklist->id)->where('id', '>', $item->id)->where('result', 'updated')
            ->whereIn('ingest_batch_id', IngestBatch::query()->where('status', 'applied')->select('id'))->exists();

        if ($later || $checklist->runs()->exists()) {
            return Message::get('revert.changed');
        }

        $old = $item->before['old'] ?? null;

        if ($old === null || ($old['trashed'] ?? false)) {
            $checklist->moveToTrash($user);
        } else {
            // hoàn tác cả tiêu đề, phạm vi; lô ghi trước bản này chưa lưu hai trường đó
            $checklist->fill(array_intersect_key((array) $old, ['title' => 1, 'scope' => 1]))->forceFill(['updated_by' => $user->id])->save();
            $this->service->saveItems($checklist, array_values((array) $old['items']));
        }

        return null;
    }

    /**
     * Module đoán từ các mục, có thể khác module chọn lúc tạo trên web: checklist đang dùng cùng mã, cùng nền tảng mà mục y hệt thì
     * chính là nó. Mục khác thì phải đúng module, vì hai module có thể có checklist trùng mã.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function find(Project $project, string $code, ?string $platform, ?int $moduleId, array $items): ?Checklist
    {
        $found = Checklist::withTrashed()->where('project_id', $project->id)->where('code', $code)->where('platform', $platform)->orderBy('id')->get();
        $exact = $found->first(fn (Checklist $c): bool => $c->module_id === $moduleId);

        return collect([$exact, ...$found])->first(fn (?Checklist $c): bool => $c !== null && $c->deleted_at === null && $this->comparable($this->content($c)) == $this->comparable($items)) ?? $exact;
    }

    /**
     * Mục để so sánh: xuống dòng trong ô là <br>, bản xuất cũ ghi thành dấu cách, nên coi như nhau.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function comparable(array $items): array
    {
        return array_map(fn (array $i): array => [...$i, 'group_name' => self::flat($i['group_name']), 'title' => self::flat($i['title'], false), 'expected' => self::flat($i['expected'], false)], $items);
    }

    /** @param  bool  $plain  tiêu đề, tên nhóm đọc từ file đã bỏ dấu đậm, dấu code */
    private static function flat(?string $text, bool $plain = true): string
    {
        $text = (string) preg_replace('~(?:\s|<br\s*/?>)+~iu', ' ', (string) $text);

        return trim($plain ? MarkdownTables::plain($text) : $text);
    }

    /** @return list<array<string, mixed>> */
    private function content(Checklist $checklist): array
    {
        return array_values($checklist->items()->get()->map(fn (ChecklistItem $i) => $i->only(['no', 'group_name', 'title', 'expected', 'priority', 'module_prefix', 'req_ids', 'tc_ids']))->all());
    }

    /**
     * Module của checklist: mọi mục cùng một prefix (trong TC ID hoặc REQ ID). Nhiều module là checklist cả hệ thống.
     *
     * @param  list<array<string, mixed>>  $items  module_prefix được điền tại chỗ
     */
    private function module(Project $project, array &$items): ?Module
    {
        $found = [];

        foreach ($items as &$item) {
            $prefix = match (true) {
                $item['tc_ids'] !== [] => explode('_', $item['tc_ids'][0])[1],
                $item['req_ids'] !== [] => array_slice(explode('-', $item['req_ids'][0]), -2, 1)[0],
                default => null,
            };
            $item['module_prefix'] = $prefix;
            $prefix !== null && $found[$prefix] = true;
        }

        unset($item);

        return count($found) === 1 ? $project->modules()->where('prefix', array_key_first($found))->first() : null;
    }

    /** @return array{0: string|null, 1: bool} */
    private function secret(string $text, bool $acceptSuspects): array
    {
        foreach (SecretScanner::scan($text) as $secret) {
            if ($secret['certain'] || ! $acceptSuspects) {
                return [Message::get('secret.'.$secret['kind'], ['hint' => $secret['hint']]), ! $secret['certain']];
            }
        }

        return [null, false];
    }

    /** @return PlannedRow */
    private function row(string $type, string $key, int $line, string $title): array
    {
        return ['type' => $type, 'key' => mb_substr($key, 0, 120), 'line' => $line, 'title' => $title, 'result' => 'blocked', 'message' => null, 'changed' => [], 'suspect' => false, 'warnings' => []];
    }
}
