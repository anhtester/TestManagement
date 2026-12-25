<?php

namespace App\Services;

use App\Ingest\PushService;
use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Tạo và thu hồi token API / MCP: token của một dự án (tab API) và token cá nhân (Cài đặt → API token). */
class ApiTokenService
{
    public function __construct(private PushService $push) {}

    /**
     * Trả chuỗi token đúng một lần; hệ thống chỉ giữ bản băm.
     *
     * @param  array<string, mixed>  $data  name, agent, write, days (đã kiểm tra ở controller)
     * @param  Project|null  $project  null: token cá nhân, dùng cho mọi dự án người này tham gia
     */
    public function create(User $user, ?Project $project, array $data): string
    {
        return DB::transaction(function () use ($data, $project, $user): string {
            $plain = $user->generateTokenString();
            $token = $user->tokens()->create([
                'project_id' => $project?->id,
                'kind' => $project === null ? ApiToken::PERSONAL : 'user',
                'name' => $data['name'],
                'agent' => $data['agent'] ?? null,
                'token' => hash('sha256', $plain),
                'abilities' => $data['write'] ? ApiToken::ABILITIES : ['read'],
                'expires_at' => now()->addDays((int) $data['days']),
            ]);
            $this->log($token, $user, 'token_created', ['abilities' => $token->abilities, 'expires_at' => $token->expires_at?->toIso8601String()]);

            return $token->id.'|'.$plain;
        });
    }

    /** Thu hồi: token hết tác dụng ngay, lô đang chờ duyệt của nó bị từ chối. */
    public function revoke(ApiToken $token, User $by): void
    {
        DB::transaction(function () use ($token, $by): void {
            $token->update(['revoked_at' => now(), 'revoked_by' => $by->id]);
            $this->log($token, $by, 'token_revoked');

            foreach (IngestBatch::query()->where('token_id', $token->id)->where('status', 'pending_review')->get() as $batch) {
                $this->push->reject($batch, $by);
            }
        });
    }

    /** @param  array<string, mixed>  $extra */
    public function log(ApiToken $token, User $by, string $event, array $extra = []): void
    {
        activity('token')->causedBy($by)->performedOn($token)->event($event)
            ->withProperties(['name' => $token->name, ...$extra])->log($event);
    }
}
