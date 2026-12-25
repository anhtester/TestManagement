<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Project;
use App\Services\ApiTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cài đặt → API token cá nhân: một token cho mọi dự án mình tham gia. Mỗi lần gọi token chỉ làm được đúng những gì chủ nó làm được ở
 * dự án đó lúc ấy; không bao giờ là token tin cậy, và dự án nào không cho người này tạo token thì token cá nhân cũng không vào được.
 */
class PersonalTokenController extends Controller
{
    public function __construct(private ApiTokenService $tokens) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/tokens', [
            'days' => config('ingest.token.days'),
            'apiUrl' => url('/api/v1'),
            'mcpUrl' => url('/mcp'),
            'projects' => Project::query()->orderBy('code')->get(['id', 'code', 'name'])
                ->filter(fn (Project $p): bool => $user->canInProject($p, 'token.create'))
                ->map(fn (Project $p): array => ['code' => $p->code, 'name' => $p->name])->values(),
            'tokens' => ApiToken::query()->where('kind', ApiToken::PERSONAL)->where('tokenable_id', $user->id)
                ->orderByRaw('revoked_at is not null')->latest('id')->get()->map(fn (ApiToken $t): array => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'agent' => $t->agent,
                    'abilities' => $t->abilities,
                    'state' => $t->state(),
                    'last_used_at' => $t->last_used_at?->toIso8601String(),
                    'expires_at' => $t->expires_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'agent' => ['nullable', 'string', 'max:50'],
            'write' => ['required', 'boolean'],
            'days' => ['required', 'integer', Rule::in(config('ingest.token.days'))],
        ]);

        return response()->json(['token' => $this->tokens->create($request->user(), null, $data)], 201)->header('Cache-Control', 'no-store');
    }

    public function revoke(Request $request, ApiToken $token): RedirectResponse
    {
        abort_unless($token->kind === ApiToken::PERSONAL && $token->tokenable_id === $request->user()->id, 404);
        abort_if($token->revoked_at !== null, 422);
        $this->tokens->revoke($token, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('tokens.revoked', ['name' => $token->name])]);

        return back();
    }
}
