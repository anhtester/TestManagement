<?php

namespace App\Ingest;

use App\Models\Module;
use App\Models\ModuleNote;
use App\Models\Project;
use App\Models\ProjectDocument;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tạo, sửa, xoá requirement, test case, AMB, RISK ngay trên web (người dùng yêu cầu 22-12-2026).
 * Đi qua đúng cổng nhập của file và API (JsonDocument → IngestService): cùng luật kiểm, quét bí mật, phiên bản nguồn web,
 * ghi thành một lô nên hoàn tác được, và file xuất ra vẫn nhập lại được mà không đổi gì.
 */
final class AssetEditor
{
    /** Danh sách trong lô JSON theo loại */
    private const LISTS = ['requirement' => 'requirements', 'test_case' => 'test_cases', 'ambiguity' => 'ambiguities', 'risk' => 'risks'];

    /** Cột mã theo loại */
    private const KEYS = ['requirement' => 'req_id', 'test_case' => 'tc_id', 'ambiguity' => 'amb_id', 'risk' => 'risk_id'];

    public function __construct(private readonly IngestService $ingest, private readonly TrashService $trash) {}

    /**
     * Tạo mục mới, mã do server cấp (IdAllocator). Hai người tạo cùng lúc thì người sau lấy số kế tiếp.
     *
     * @param  array<string, mixed>  $row  các trường như lô JSON, không có mã
     */
    public function create(Project $project, User $user, Module $module, string $kind, array $row, bool $acceptSuspects = false): string
    {
        // hai người tạo cùng lúc trong một module: lần lượt từng người, người sau lấy số kế tiếp chứ không ghi đè mục vừa tạo
        return DB::transaction(function () use ($project, $user, $module, $kind, $row, $acceptSuspects): string {
            Module::query()->whereKey($module->id)->lockForUpdate()->value('id');
            $key = IdAllocator::next($module->setRelation('project', $project), $kind);
            $this->write($project, $user, $kind, [self::KEYS[$kind] => $key, ...$row], $acceptSuspects);

            return $key;
        });
    }

    /**
     * Sửa mục đã có. Trường không gửi giữ nguyên, gửi null thì xoá trống.
     *
     * @param  array<string, mixed>  $row
     * @param  int|null  $since  phiên bản người dùng thấy lúc mở form; có thì không ghi đè trường người khác đổi sau đó
     */
    public function update(Project $project, User $user, string $kind, string $key, array $row, bool $acceptSuspects = false, ?int $since = null): string
    {
        $document = new JsonDocument([self::LISTS[$kind] => [[self::KEYS[$kind] => $key, ...$row]]]);
        $attributes = [...$document->requirements, ...$document->testCases, ...$document->notes][0]['attributes'] ?? [];
        $query = match ($kind) {
            'requirement' => Requirement::query()->where('req_id', $key),
            'test_case' => TestCase::query()->where('tc_id', $key),
            default => ModuleNote::query()->where('kind', $kind)->where('code', $key),
        };

        return $this->writeDocument($project, $user, $document, $acceptSuspects, $since === null ? null
            : fn () => $this->refuseStale($query->where('project_id', $project->id)->lockForUpdate()->first(), $key, $attributes, $since));
    }

    /**
     * Trường đang sửa mà người khác hoặc AI đã đổi sau phiên bản $since thì không ghi, nói rõ trường nào, của ai. Hai bên sửa hai
     * trường khác nhau thì giữ được cả hai.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function refuseStale(Requirement|TestCase|ModuleNote|ProjectDocument|null $item, string $label, array $attributes, int $since): void
    {
        if ($item === null || $item->version === $since) {
            return;
        }

        unset($attributes['is_deprecated']); // đi theo tag
        $seen = $item->versions()->where('version', $since)->first();
        $mine = $item->changedBy($attributes);
        // không còn phiên bản đã xem để so thì coi như trường nào cũng đã đổi
        $clash = $seen === null ? $mine : array_values(array_intersect($mine, $item->changedBy($seen->snapshot)));

        if ($clash === []) {
            return;
        }

        $theirs = $item->versions()->where('version', '>', $since)->with('author')->get()->first(fn ($v) => array_intersect($clash, $v->changed_fields ?? []) !== []);

        throw ValidationException::withMessages(['form' => __('assets.changed_since', [
            'key' => $label,
            'name' => $theirs?->author->name ?? __('audit.system'),
            'fields' => implode(', ', array_map(fn (string $f) => __("audit.field.{$f}"), $clash)),
        ])]);
    }

    /**
     * Sửa hàng loạt (đợt 4, tham khảo TestRail, Xray): mọi dòng vào **một lô** để hoàn tác được cả lô.
     * Dòng bị chặn (nghi bí mật, không đủ quyền…) không làm hỏng các dòng khác; báo lại số lượng.
     *
     * @param  list<array<string, mixed>>  $rows  mỗi dòng có mã và các trường cần đổi
     * @return array{stats: array<string, int>, batch: string|null, message: string|null}
     */
    public function updateMany(Project $project, User $user, string $kind, array $rows, bool $acceptSuspects = false): array
    {
        $file = $this->ingest->apply($project, $user, [new JsonDocument([self::LISTS[$kind] => $rows])], $acceptSuspects, new Origin('web'))[0];

        if ($file['errors'] !== []) {
            throw ValidationException::withMessages(['form' => implode(' ', $file['errors'])]);
        }

        $blocked = array_values(array_filter($file['rows'], fn (array $r) => $r['result'] === 'blocked'));

        return ['stats' => $file['stats'], 'batch' => $file['batch'], 'message' => $blocked === [] ? null : "{$blocked[0]['key']}: {$blocked[0]['message']}"];
    }

    /**
     * Nhân bản nhiều test case trong một lô: nội dung y nguyên, TC ID mới, không mang lịch sử chạy hay @Deprecated.
     *
     * @param  iterable<TestCase>  $cases
     * @return array{stats: array<string, int>, batch: string|null, message: string|null}
     */
    public function duplicateMany(Project $project, User $user, iterable $cases): array
    {
        return DB::transaction(function () use ($project, $user, $cases): array {
            $rows = $next = [];

            foreach ($cases as $case) {
                $module = $case->module;

                // giữ module tới khi ghi xong: người khác tạo test case cùng lúc không lấy trùng số
                if (! isset($next[$module->id])) {
                    Module::query()->whereKey($module->id)->lockForUpdate()->value('id');
                    $next[$module->id] = IdAllocator::next($module->setRelation('project', $project), 'test_case');
                }

                $rows[] = [
                    'tc_id' => $next[$module->id],
                    ...$case->only(['pre_condition', 'steps', 'test_data', 'expected_result', 'auto_type', 'round', 'group_code', 'group_name', 'req_ids', 'extra']),
                    'scenario' => __('runs.copy_name', ['name' => $case->scenario]),
                    'platform' => $case->platform->value,
                    'risk_level' => $case->risk_level?->value,
                    'priority' => $case->priority?->value,
                    'automation' => $case->automation?->value,
                    'tags' => array_values(array_filter($case->tags ?? [], fn (string $tag) => ! TestCase::isDeprecatedTag($tag))),
                ];
                // CRM_LOGIN_TC_009 → CRM_LOGIN_TC_010, giữ số chữ số
                $next[$module->id] = (string) preg_replace_callback('/\d+$/', fn (array $m) => str_pad((string) ((int) $m[0] + 1), strlen($m[0]), '0', STR_PAD_LEFT), $next[$module->id]);
            }

            return $this->updateMany($project, $user, 'test_case', $rows, acceptSuspects: true); // chữ đã có sẵn trong hệ thống
        });
    }

    /**
     * Đưa nhiều mục vào thùng rác trong một lô. Mục bị chặn (test case đã chạy…) giữ nguyên, báo lại lý do đầu tiên.
     *
     * @param  list<string>  $keys
     * @return array{stats: array<string, int>, batch: string|null, message: string|null}
     */
    public function trashMany(Project $project, User $user, array $keys): array
    {
        $report = $this->trash->apply($project, $user, $keys, new Origin('web'));
        $blocked = array_values(array_filter($report['rows'], fn (array $r) => $r['result'] !== 'deleted'));

        return ['stats' => $report['stats'], 'batch' => $report['batch'], 'message' => $blocked === [] ? null : "{$blocked[0]['key']}: {$blocked[0]['message']}"];
    }

    /** Tạo tài liệu trên web: đường dẫn tự đặt theo tên, trùng thì thêm số. Trả về đường dẫn. */
    public function createDocument(Project $project, User $user, ?Module $module, string $title, string $content, bool $acceptSuspects = false): string
    {
        $folder = implode('/', array_filter(['docs/documents', $project->namespace, $module === null ? null : ($module->folder ?: strtolower($module->prefix))]));
        $slug = Str::limit(Str::slug($title, '_') ?: 'tai_lieu', 80, '');

        for ($n = 1, $path = "{$folder}/{$slug}.md"; ProjectDocument::withTrashed()->where('project_id', $project->id)->where('path', $path)->exists(); $path = "{$folder}/{$slug}_{$n}.md") {
            $n++;
        }

        // tên người dùng gõ là tiêu đề của file, để tải về hay đẩy lại vẫn ra đúng tên đó
        $text = preg_match('/^#\s+/', ltrim($content)) ? $content : "# {$title}\n\n{$content}";
        $document = new TextDocument($path, $text);
        $document->pickedModule = $module?->prefix;
        $this->writeDocument($project, $user, $document, $acceptSuspects);

        return $path;
    }

    /** $since: phiên bản người dùng thấy lúc mở form, như update() */
    public function saveDocument(Project $project, User $user, string $path, string $content, bool $acceptSuspects = false, ?int $since = null): string
    {
        $document = new TextDocument($path, $content);
        $query = ProjectDocument::query()->where('project_id', $project->id)->where('path', $path);

        return $this->writeDocument($project, $user, $document, $acceptSuspects, $since === null ? null
            : fn () => $this->refuseStale($item = $query->lockForUpdate()->first(), (string) $item?->title, ['content' => $document->documents[0]['attributes']['content']], $since));
    }

    /** Đưa vào thùng rác 30 ngày, ghi thành lô để hoàn tác được. Lý do bị chặn (test case đã chạy…) báo lại cho người dùng. */
    public function trash(Project $project, User $user, string $key): void
    {
        $report = $this->trash->apply($project, $user, [$key], new Origin('web'));
        $row = $report['rows'][0] ?? null;

        if ($row === null || $row['result'] !== 'deleted') {
            throw ValidationException::withMessages(['form' => (string) ($row['message'] ?? __('assets.not_found'))]);
        }
    }

    /**
     * Ghi một dòng; trả về kết quả: created, updated, unchanged.
     *
     * @param  array<string, mixed>  $row
     */
    private function write(Project $project, User $user, string $kind, array $row, bool $acceptSuspects): string
    {
        return $this->writeDocument($project, $user, new JsonDocument([self::LISTS[$kind] => [$row]]), $acceptSuspects);
    }

    /** @param  (Closure(): void)|null  $check  kiểm ngay trước khi ghi, trong cùng giao dịch để không ai chen vào giữa */
    private function writeDocument(Project $project, User $user, Document $document, bool $acceptSuspects, ?Closure $check = null): string
    {
        $apply = fn () => $this->ingest->apply($project, $user, [$document], $acceptSuspects, new Origin('web'));
        $report = $check === null ? $apply() : DB::transaction(function () use ($check, $apply): array {
            $check();

            return $apply();
        });
        $file = $report[0];
        $line = $file['rows'][0] ?? null;

        if ($line === null || $file['errors'] !== [] || $line['result'] === 'blocked') {
            throw ValidationException::withMessages([
                'form' => (string) ($line['message'] ?? $file['message'] ?? implode(' ', $file['errors'])),
                // nghi là mật khẩu, token nhưng chưa chắc: người dùng xác nhận thì gửi lại kèm accept_suspects
                ...(($line['suspect'] ?? false) ? ['suspect' => '1'] : []),
            ]);
        }

        return $line['result'];
    }
}
