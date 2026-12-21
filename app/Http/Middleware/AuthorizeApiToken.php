<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sau auth:sanctum: token phải có quyền read / write / runner và đúng dự án của nó; người sở hữu phải còn là thành viên.
 * Dự án khác trả 404, không để lộ dự án nào đang có.
 */
class AuthorizeApiToken
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $token = $user->currentAccessToken();
        app()->setLocale($user->preferences['lang'] ?? (string) config('app.locale'));

        $project = $request->route('project');
        abort_if($project instanceof Project && $project->id !== $token->project_id, 404);
        abort_unless($user->is_admin || $user->isMemberOf($token->project_id), 403, __('api.not_member'));
        abort_unless($token->can($ability), 403, __('api.missing_ability', ['ability' => $ability]));

        // token của job chỉ đi qua MCP, nơi giới hạn từng công cụ theo workflow (TmTool)
        abort_if($token->kind === 'job' && ! $request->is('mcp'), 403, __('api.job_token'));

        return $next($request);
    }
}
