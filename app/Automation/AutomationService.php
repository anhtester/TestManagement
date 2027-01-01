<?php

namespace App\Automation;

use App\Enums\Platform;
use App\Ingest\BatchWriter;
use App\Ingest\Message;
use App\Ingest\SecretScanner;
use App\Models\ApiToken;
use App\Models\Attachment;
use App\Models\AutomationResult;
use App\Models\AutomationRun;
use App\Models\IngestBatch;
use App\Models\IngestBatchItem;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\TestCase;
use App\Models\User;
use App\Notifications\AutomationFailedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Ghi kết quả automation từ CI hoặc file người dùng tải lên (docs/PLAN.md mục 4, hạng mục 9). Mỗi file là một lô, hoàn tác được.
 * Cùng run_id thì các file gộp vào một lần chạy (CI chia shard); test đã có trong đó thì kết quả sau thay kết quả trước.
 *
 * @phpstan-import-type Test from ReportFile
 */
class AutomationService extends BatchWriter
{
    public function __construct(private EvidenceStore $evidence, private ReportStore $reports) {}

    public const FIELDS = ['name', 'platform', 'branch', 'commit', 'build', 'environment', 'device', 'ci_url', 'report_url'];

    /** Cột của một kết quả được thay khi có file sau, và trả lại khi hoàn tác */
    private const REPLACED = ['ingest_batch_id', 'result', 'retries', 'is_flaky', 'duration_ms', 'error', 'failure_type', 'step', 'trace'];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xml,json,zip,html,htm', 'max:'.config('ingest.automation_max_kb')],
            'run_id' => ['nullable', 'string', 'max:120'],
            'name' => ['nullable', 'string', 'max:255'],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'branch' => ['nullable', 'string', 'max:255'],
            'commit' => ['nullable', 'string', 'max:64'],
            'build' => ['nullable', 'string', 'max:255'],
            'environment' => ['nullable', 'string', 'max:500'],
            'device' => ['nullable', 'string', 'max:500'],   // trình duyệt hoặc thiết bị, kể cả device cloud: Pixel 10 · Android 17 · Real Device · BrowserStack
            'ci_url' => ['nullable', 'url:http,https', 'max:500'],
            'report_url' => ['nullable', 'url:http,https', 'max:500'],
            'milestone' => ['nullable', 'string', 'max:120'],   // mã mốc release (slug)
        ];
    }

    /**
     * @param  array<string, mixed>  $data  FIELDS và run_id, đã kiểm
     * @param  'api'|'github'|'gitlab'|'web'|null  $source  null: có token là api, không thì web
     * @return array{batch: IngestBatch|null, replayed: bool, run: AutomationRun|null}
     */
    public function store(Project $project, User $user, ReportFile $report, array $data, ?ApiToken $token = null, ?string $key = null, ?string $source = null): array
    {
        $source ??= $token === null ? 'web' : 'api';
        $done = $this->batch($project, $token, $user, 'automation', ['data' => $data, 'tests' => $report->tests], $source === 'web' ? 'upload_ci' : $source, null, $key,
            fn (IngestBatch $batch): array => [$this->row('automation_run', $data['run_id'] ?? $data['name'] ?? '', 'record', fn (): array => $this->write($project, $user, $report, $data, $batch, $source))]);
        $run = AutomationRun::query()->whereKey($done['batch']?->items()->value('entity_id') ?? 0)->first();

        $run?->setRelation('project', $project);

        // sau khi kết quả đã ghi xong: evidence hỏng không làm mất kết quả
        if ($run !== null && ! $done['replayed']) {
            $this->evidence->save($run, $done['batch'], $report, $user);

            // file gửi lên chính là report HTML; CiFetcher tự gắn bản đủ của nó
            if ($report->isHtmlReport && $run->report_path === null && in_array($source, ['web', 'api'], true)) {
                $this->reports->attach($run, $report->path, $user);
            }
        }

        // người tải file lên bằng tay đang nhìn kết quả rồi; máy gửi thì báo khi có test fail
        if ($run !== null && $source !== 'web' && ! $done['replayed']) {
            AutomationFailedNotification::send($run);
        }

        return [...$done, 'run' => $run];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function write(Project $project, User $user, ReportFile $report, array $data, IngestBatch $batch, string $source): array
    {
        $this->allow($user->canInProject($project, 'test_run.manage'), 'test_run.manage');
        $this->clean(array_intersect_key($data, array_flip(self::FIELDS)));
        $external = ($data['run_id'] ?? '') === '' ? null : $data['run_id'];
        $milestone = $this->milestone($project, $data['milestone'] ?? null);

        // khoá project trước khi tìm: hai shard gửi cùng lúc không tạo hai lần chạy
        $number = (int) DB::table('projects')->where('id', $project->id)->lockForUpdate()->value('next_automation_number');
        $run = $external === null ? null : AutomationRun::withTrashed()->where('project_id', $project->id)->where('external_code', $external)->first();

        if ($run?->deleted_at !== null) {
            if ($run->purged_at !== null || ! IngestBatchItem::wasReverted('automation_run', $run->id, $run->deleted_at)) {
                $this->fail($run->purged_at !== null ? 'ingest.purged' : 'ingest.in_trash');
            }

            $run->restoreFromTrash();
        }

        $startedAt = $report->startedAt === null ? CarbonImmutable::now() : CarbonImmutable::createFromTimestampMsUTC($report->startedAt);
        $isNew = $run === null;

        if ($run === null) {
            DB::table('projects')->where('id', $project->id)->update(['next_automation_number' => $number + 1]);
            $local = $startedAt->setTimezone((string) config('app.local_timezone'))->format('d-m-Y H:i');
            $run = new AutomationRun([
                'device' => $report->device, ...array_filter(array_intersect_key($data, array_flip(self::FIELDS)), fn ($value) => $value !== null), 'name' => $data['name'] ?? $external ?? ucfirst($report->format).' · '.$local,
                'platform' => $data['platform'] ?? $this->platform($project, $report),
                'project_id' => $project->id, 'milestone_id' => $milestone, 'number' => $number, 'external_code' => $external, 'format' => $report->format,
                // đồng hồ máy CI chạy sai: không để lần chạy nằm ở tương lai
                'started_at' => $startedAt->isAfter(now()->addDay()) ? now() : $startedAt, 'duration_ms' => $report->durationMs, 'source' => $source,
            ]);
            $run->forceFill(['created_by' => $user->id])->save();
        } else {
            // shard chạy song song: thời lượng là của shard lâu nhất
            $run->fill([
                'duration_ms' => max($run->duration_ms, $report->durationMs), 'started_at' => $startedAt->min($run->started_at),
                'milestone_id' => $run->milestone_id ?? $milestone, 'report_url' => $run->report_url ?? $data['report_url'] ?? null,
            ])->saveQuietly();
        }

        $run->setRelation('project', $project);
        $replaced = $this->save($run, $report->tests, $batch);

        return ['key' => $run->key(), 'result' => $isNew ? 'created' : 'updated', 'id' => $run->id, 'before' => ['created' => $isNew, 'replaced' => $replaced]];
    }

    /**
     * @param  list<Test>  $tests
     * @return array<int, array<string, mixed>> kết quả cũ bị thay, theo id
     */
    private function save(AutomationRun $run, array $tests, IngestBatch $batch): array
    {
        $rows = [];

        foreach ($tests as $test) {
            $hash = self::hash($test);
            $row = [
                'automation_run_id' => $run->id, 'ingest_batch_id' => $batch->id, 'test_hash' => $hash,
                ...array_intersect_key($test, array_flip(['tc_key', 'title', 'file', 'variant', 'result', 'retries', 'is_flaky', 'failure_type'])),
                'duration_ms' => min($test['duration_ms'], 4294967295),
                ...array_map(fn (?string $text) => $text === null ? null : SecretScanner::redact($text), array_intersect_key($test, array_flip(['error', 'params', 'step', 'trace']))),
            ];
            $rows[$hash] = isset($rows[$hash]) ? $this->merge($rows[$hash], $row) : $row;
        }

        $replaced = [];

        foreach (array_chunk($rows, 300, true) as $chunk) {
            $have = AutomationResult::query()->where('automation_run_id', $run->id)->whereIn('test_hash', array_keys($chunk))->get()->keyBy('test_hash');

            foreach ($have as $hash => $old) {
                $replaced[$old->id] = $old->only(self::REPLACED);
                $old->update($this->merge($old->only(array_diff(self::REPLACED, ['ingest_batch_id'])), $chunk[$hash]));
            }

            AutomationResult::query()->insert(array_values(array_diff_key($chunk, $have->all())));
        }

        return $replaced;
    }

    /**
     * Mỗi bộ dữ liệu một dòng: gộp lại thì lần Pass sau che mất lần Fail trước
     *
     * @param  Test  $test
     */
    public static function hash(array $test): string
    {
        return sha1(implode('|', [$test['file'], $test['title'], $test['variant'], $test['tc_key'], ...($test['dataset'] === null ? [] : [$test['dataset']])]));
    }

    /**
     * Cùng một test chạy hai lần trong một lần chạy: lấy lần sau; lần sau khác lần trước là không ổn định.
     *
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $next
     * @return array<string, mixed>
     */
    private function merge(array $first, array $next): array
    {
        $flipped = $first['result'] !== $next['result'] && ! in_array('skipped', [$first['result'], $next['result']], true);

        // lần cuối đạt: giữ lại lỗi của lần hỏng, để biết test chập chờn vì đâu
        $why = $next['error'] === null && $next['result'] === 'pass' ? array_intersect_key($first, array_flip(['error', 'failure_type', 'step', 'trace'])) : [];

        return [...$next, ...$why, 'retries' => $first['retries'] + $next['retries'] + 1, 'is_flaky' => $first['is_flaky'] || $next['is_flaky'] || $flipped];
    }

    /**
     * Kết quả để trả lại khi hoàn tác: lô đã ghi nó mà cũng hoàn tác rồi thì lùi tiếp về kết quả trước nữa; null nếu không còn.
     *
     * @param  array<string, mixed>  $previous
     * @return array<string, mixed>|null
     */
    private function stillApplied(array $previous, AutomationRun $run, int $resultId): ?array
    {
        while ($previous !== [] && IngestBatch::query()->whereKey($previous['ingest_batch_id'] ?? 0)->where('status', 'reverted')->exists()) {
            $before = IngestBatchItem::query()->where('ingest_batch_id', $previous['ingest_batch_id'])->where('entity_type', 'automation_run')->where('entity_id', $run->id)->first()?->before;
            $previous = (array) ($before['replaced'][$resultId] ?? []);
        }

        return $previous === [] ? null : $previous;
    }

    private function milestone(Project $project, mixed $slug): ?int
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        $id = Milestone::query()->where('project_id', $project->id)->where('slug', $slug)->value('id');

        return $id === null ? $this->fail('automation.error.milestone', ['slug' => (string) $slug]) : (int) $id;
    }

    /** CI không nói nền tảng: lấy theo test case, chỉ khi mọi test cùng một nền tảng */
    private function platform(Project $project, ReportFile $report): ?string
    {
        $keys = array_slice(array_values(array_unique(array_filter(array_column($report->tests, 'tc_key')))), 0, 500);
        $platforms = TestCase::query()->where('project_id', $project->id)->whereIn('tc_id', $keys)->toBase()->distinct()->pluck('platform');

        return $platforms->count() === 1 ? (string) $platforms->first() : null;
    }

    /** Hoàn tác một file: bỏ kết quả file đó đưa vào, trả lại kết quả bị nó thay. Không còn kết quả nào thì bỏ cả lần chạy. */
    public function revert(IngestBatchItem $item, User $user): ?string
    {
        $run = AutomationRun::query()->find($item->entity_id);

        if ($run === null) {
            return Message::get('revert.deleted');
        }

        $replaced = (array) ($item->before['replaced'] ?? []);
        $own = AutomationResult::query()->where('automation_run_id', $run->id)->where('ingest_batch_id', $item->ingest_batch_id);
        // evidence đến cùng lô này; kết quả bị thay thì trả lại kết quả cũ, bỏ phần evidence mới thêm
        EvidenceStore::delete(Attachment::withTrashed()->where('attachable_type', AutomationResult::class)->whereIn('attachable_id', (clone $own)->select('id'))
            ->where(fn ($q) => $q->whereNotIn('attachable_id', array_keys($replaced))->orWhere('created_at', '>=', $item->batch->created_at ?? now())));
        (clone $own)->whereNotIn('id', array_keys($replaced))->delete();

        foreach ((clone $own)->get() as $result) {
            $previous = $this->stillApplied((array) ($replaced[$result->id] ?? []), $run, $result->id);

            if ($previous === null) {
                EvidenceStore::delete(Attachment::withTrashed()->where('attachable_type', AutomationResult::class)->where('attachable_id', $result->id));
                $result->delete();
            } else {
                $result->update(array_intersect_key($previous, array_flip(self::REPLACED)));
            }
        }

        if (! $run->results()->exists()) {
            $run->moveToTrash($user);
        }

        return null;
    }
}
