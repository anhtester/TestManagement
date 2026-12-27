<?php

namespace App\Services;

use App\Ingest\PushService;
use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Tạo và thu hồi token API / MCP: token của một dự án (tab API) và token cá nhân (Cài đặt → API token). */
class ApiTokenService
{
    public function __construct(private PushService $push) {}

    /**
     * Kiểm tra form tạo token, dùng chung cho token dự án và token cá nhân.
     * Hạn dùng là một ngày (expires_on) hoặc số ngày có sẵn (days). Nới một ngày ở hai đầu: trình duyệt tính ngày theo múi giờ của nó.
     *
     * @return array<string, mixed>
     */
    public function validate(Request $request): array
    {
        $days = config('ingest.token.days');
        $today = CarbonImmutable::today((string) config('app.local_timezone'));
        $range = __('tokens.expires_range', ['days' => max($days)]);

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'agent' => ['nullable', 'string', 'max:50'],
            'write' => ['required', 'boolean'],
            'days' => ['required_without:expires_on', 'integer', Rule::in($days)],
            'expires_on' => [
                'required_without:days', 'date_format:Y-m-d',
                'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays(max($days) + 1)->toDateString(),
            ],
        ], ['expires_on.after_or_equal' => $range, 'expires_on.before_or_equal' => $range]);
    }

    /**
     * Trả chuỗi token đúng một lần; hệ thống chỉ giữ bản băm.
     *
     * @param  array<string, mixed>  $data  kết quả của validate()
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
                // chọn ngày thì dùng được đến hết ngày đó, theo giờ của đội
                'expires_at' => isset($data['expires_on'])
                    ? CarbonImmutable::parse($data['expires_on'], (string) config('app.local_timezone'))->endOfDay()->utc()
                    : now()->addDays((int) $data['days']),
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

    /** Vì sao API từ chối token này. Chỉ nói rõ khi người gọi cầm đúng token; sai phần bí mật thì mọi trường hợp trả lời như nhau. */
    public static function refusal(?string $bearer): string
    {
        $token = $bearer === null || $bearer === '' ? null : ApiToken::findToken($bearer);

        if (! $token instanceof ApiToken || $token->kind === 'job') {
            return __($bearer === null || $bearer === '' ? 'api.token_missing' : 'api.token_wrong');
        }

        app()->setLocale($token->owner->preferences['lang'] ?? (string) config('app.locale'));

        return match ($token->state()) {
            'revoked' => __('api.token_revoked'),
            'expired' => __('api.token_expired', ['date' => $token->expires_at?->setTimezone((string) config('app.local_timezone'))->format('d-m-Y') ?? '-']),
            default => __('api.token_wrong'),
        };
    }

    /** @param  array<string, mixed>  $extra */
    public function log(ApiToken $token, User $by, string $event, array $extra = []): void
    {
        activity('token')->causedBy($by)->performedOn($token)->event($event)
            ->withProperties(['name' => $token->name, ...$extra])->log($event);
    }
}
