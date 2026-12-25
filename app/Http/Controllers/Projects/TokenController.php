<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Ingest\PushService;
use App\Ingest\ReviewLimits;
use App\Models\ApiToken;
use App\Models\IngestBatch;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Token API / MCP của dự án (docs/PLAN.md mục 6.2, 9.1): ai cũng tạo và thu hồi token của mình; Project Manager thấy
 * token của mọi người, đánh dấu tin cậy, thu hồi token của người khác.
 */
class TokenController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $user = $request->user();
        $all = $user->can('trustToken', $project);
        abort_unless($all || $user->can('createToken', $project), 403);

        // token của runner quản lý ở tab Agent; token của job tự hết hạn cùng job
        $tokens = ApiToken::query()->where('project_id', $project->id)->where('kind', 'user')
            ->when(! $all, fn ($q) => $q->where('tokenable_id', $user->id))
            ->with('owner')->orderByRaw('revoked_at is not null')->latest('id')->get();

        return Inertia::render('projects/tokens', [
            'project' => ProjectController::projectProps($project),
            'can' => ProjectController::abilities($user, $project),
            'seesAll' => $all,
            'canCreate' => $user->can('createToken', $project),
            'days' => config('ingest.token.days'),
            'trustedMaxDays' => config('ingest.token.trusted_max_days'),
            'apiUrl' => url('/api/v1'),
            'mcpUrl' => url('/mcp'),
            'limits' => ReviewLimits::for($project),
            'defaultLimits' => ReviewLimits::defaults(),
            'limitRanges' => ReviewLimits::RANGES,
            'tokens' => $tokens->map(fn (ApiToken $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'owner' => $t->owner?->name,
                'mine' => $t->tokenable_id === $user->id,
                'agent' => $t->agent,
                'abilities' => $t->abilities,
                'trusted' => $t->is_trusted,
                'state' => $t->state(),
                'created_at' => $t->created_at?->toIso8601String(),
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'expires_at' => $t->expires_at?->toIso8601String(),
            ]),
        ]);
    }

    /** Token chỉ trả về đúng một lần, trong phản hồi này; hệ thống chỉ giữ bản băm. */
    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorize('createToken', $project);
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'agent' => ['nullable', 'string', 'max:50'],
            'write' => ['required', 'boolean'],
            'days' => ['required', 'integer', Rule::in(config('ingest.token.days'))],
        ]);

        $plain = DB::transaction(function () use ($data, $project, $user): string {
            $plain = $user->generateTokenString();
            $token = $user->tokens()->create([
                'project_id' => $project->id,
                'name' => $data['name'],
                'agent' => $data['agent'] ?? null,
                'token' => hash('sha256', $plain),
                'abilities' => $data['write'] ? ApiToken::ABILITIES : ['read'],
                'expires_at' => now()->addDays((int) $data['days']),
            ]);
            $this->log($token, $user, 'token_created', ['abilities' => $token->abilities, 'expires_at' => $token->expires_at?->toIso8601String()]);

            return $token->id.'|'.$plain;
        });

        return response()->json(['token' => $plain], 201)->header('Cache-Control', 'no-store');
    }

    /** Tin cậy: token ghi thẳng cả thao tác nguy hiểm. Hạn dùng tối đa 90 ngày, dài hơn thì rút lại. */
    public function trust(Request $request, Project $project, ApiToken $token): RedirectResponse
    {
        $this->authorize('trustToken', $project);
        $this->ensureActive($project, $token);
        $trusted = $request->validate(['trusted' => ['required', 'boolean']])['trusted'];
        $limit = now()->addDays((int) config('ingest.token.trusted_max_days'));

        $token->update([
            'is_trusted' => $trusted,
            'trusted_by' => $trusted ? $request->user()->id : null,
            'trusted_at' => $trusted ? now() : null,
            ...($trusted && ($token->expires_at === null || $token->expires_at->greaterThan($limit)) ? ['expires_at' => $limit] : []),
        ]);
        $this->log($token, $request->user(), $trusted ? 'token_trusted' : 'token_untrusted', ['expires_at' => $token->expires_at?->toIso8601String()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($trusted ? 'tokens.trusted' : 'tokens.untrusted', ['name' => $token->name])]);

        return back();
    }

    /** Thu hồi: token hết tác dụng ngay, lô đang chờ duyệt của nó bị từ chối. */
    public function revoke(Request $request, Project $project, ApiToken $token, PushService $push): RedirectResponse
    {
        $user = $request->user();
        abort_unless($token->tokenable_id === $user->id || $user->can('trustToken', $project), 403);
        $this->authorize('view', $project);
        $this->ensureActive($project, $token);

        DB::transaction(function () use ($token, $user, $push): void {
            $token->update(['revoked_at' => now(), 'revoked_by' => $user->id]);
            $this->log($token, $user, 'token_revoked');

            foreach (IngestBatch::query()->where('token_id', $token->id)->where('status', 'pending_review')->get() as $batch) {
                $push->reject($batch, $user);
            }
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('tokens.revoked', ['name' => $token->name])]);

        return back();
    }

    private function ensureActive(Project $project, ApiToken $token): void
    {
        abort_unless($token->project_id === $project->id && $token->kind === 'user', 404);
        abort_if($token->revoked_at !== null, 422);
    }

    /** @param  array<string, mixed>  $extra */
    private function log(ApiToken $token, User $by, string $event, array $extra = []): void
    {
        activity('token')->causedBy($by)->performedOn($token)->event($event)
            ->withProperties(['name' => $token->name, ...$extra])->log($event);
    }
}
