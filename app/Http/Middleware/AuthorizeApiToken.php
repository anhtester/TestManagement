<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sau auth:sanctum: token phải có quyền read / write / runner và đúng dự án của nó; người sở hữu phải còn là thành viên.
 * Dự án khác trả 404, không để lộ dự án nào đang có. Token cá nhân lấy dự án theo địa chỉ, hoặc tham số ?project=CRM (MCP).
 */
class AuthorizeApiToken
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $token = $user->currentAccessToken();
        app()->setLocale($user->preferences['lang'] ?? (string) config('app.locale'));

        abort_unless($token->can($ability), 403, __('api.missing_ability', ['ability' => $ability]));
        $project = $request->route('project');

        if ($token->kind === ApiToken::PERSONAL) {
            $this->chooseProject($request, $user, $token, $project instanceof Project ? $project : null);
        } else {
            abort_if($project instanceof Project && $project->id !== $token->project_id, 404);
            abort_unless($user->is_admin || $user->isMemberOf((int) $token->project_id), 403, __('api.not_member'));
        }

        // token của job chỉ đi qua MCP, nơi giới hạn từng công cụ theo workflow (TmTool)
        abort_if($token->kind === 'job' && ! $request->is('mcp'), 403, __('api.job_token'));

        return $next($request);
    }

    /** Token cá nhân: phải là thành viên của dự án được gọi, và được tạo token ở đó (Project Manager tắt được quyền này) */
    private function chooseProject(Request $request, User $user, ApiToken $token, ?Project $project): void
    {
        $code = $request->query('project');

        if ($project === null && is_string($code) && trim($code) !== '') {
            $project = Project::query()->where('code', Str::upper(trim($code)))->first();
            abort_if($project === null, 404);
        }

        if ($project === null) {
            // GET /me không nói dự án nào thì trả danh sách dự án
            abort_unless($request->is('api/v1/me'), 422, __('api.project_needed'));

            return;
        }

        abort_unless($user->is_admin || $user->isMemberOf($project), 404);
        abort_unless($user->canInProject($project, 'token.create'), 403, __('api.personal_off'));
        $token->useProject($project);
    }
}
