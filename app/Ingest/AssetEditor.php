<?php

namespace App\Ingest;

use App\Models\Module;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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
     */
    public function update(Project $project, User $user, string $kind, string $key, array $row, bool $acceptSuspects = false): string
    {
        return $this->write($project, $user, $kind, [self::KEYS[$kind] => $key, ...$row], $acceptSuspects);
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
        $report = $this->ingest->apply($project, $user, [new JsonDocument([self::LISTS[$kind] => [$row]])], $acceptSuspects, new Origin('web'));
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
