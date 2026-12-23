<?php

namespace App\Http\Controllers\Projects;

use App\AiChat\ChatService;
use App\AiChat\WebSync;
use App\Http\Controllers\Controller;
use App\Models\AiChat;
use App\Models\AiChatMessage;
use App\Models\AiChatSetting;
use App\Models\Project;
use App\Models\User;
use App\Notify\NoticePresenter;
use App\Support\GitHubRepo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Chat AI (docs/AI-CHAT.md): ra lệnh cho Claude Code chạy trên GitHub Actions của repo skills hoặc repo code. */
class AiChatController extends Controller
{
    /** Hội thoại hiện ở cột trái */
    private const LIST = 50;

    public function __construct(private ChatService $chats) {}

    public function index(Request $request, Project $project): Response
    {
        $this->authorize('viewChats', $project);

        return $this->page($request, $project, null);
    }

    public function show(Request $request, Project $project, int $chat): Response
    {
        $this->authorize('viewChats', $project);
        $found = $this->find($project, $chat);
        $error = $this->chats->sync($found);
        NoticePresenter::markSeen($request->user(), 'ai_chat_id', $found->id);

        return $this->page($request, $project, $found, $error);
    }

    /** Trình duyệt hỏi định kỳ khi agent đang làm: tin mới, trạng thái, link nhánh / PR (không cần websocket) */
    public function feed(Request $request, Project $project, int $chat): JsonResponse
    {
        $this->authorize('viewChats', $project);
        $found = $this->find($project, $chat);
        $error = $this->chats->sync($found);

        // tab đang hiện trên màn hình thì coi như đã xem; tab mở mà bỏ đó thì chuông vẫn giữ số
        if ($request->boolean('seen')) {
            NoticePresenter::markSeen($request->user(), 'ai_chat_id', $found->id);
        }

        return response()->json([...$this->thread($request->user(), $found->refresh()), 'error' => $error]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('chatAi', $project);
        $data = $request->validate(['body' => ['required', 'string', 'max:'.ChatService::MAX_PROMPT], 'repo_id' => ['nullable', 'integer']]);
        $setting = isset($data['repo_id']) ? $this->repo($project, (int) $data['repo_id']) : null;
        $chat = $this->chats->start($project, $request->user(), $data['body'], $setting);

        return to_route('projects.chat.show', [$project, $chat->id]);
    }

    public function message(Request $request, Project $project, int $chat): RedirectResponse
    {
        $this->authorize('chatAi', $project);
        $data = $request->validate(['body' => ['required', 'string', 'max:'.ChatService::MAX_PROMPT]]);
        $this->chats->send($this->find($project, $chat), $request->user(), $data['body']);

        return back();
    }

    public function close(Request $request, Project $project, int $chat): RedirectResponse
    {
        $this->authorize('chatAi', $project);
        $this->chats->close($this->find($project, $chat), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ai_chat.closed_done')]);

        return back();
    }

    public function settings(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);
        $data = $request->validate([
            // owner/name như trên GitHub; dán cả địa chỉ repo cũng được
            'repo' => ['required', 'string', 'max:200'],
            'branch' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\/-]+$/'],
            'token' => ['nullable', 'string', 'max:255'],
            // sửa repo đã nối thì có id; nối mới thì cho biết là repo skills hay repo code
            'id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::in(AiChatSetting::KINDS)],
            'sync_web' => ['nullable', 'boolean'],
        ]);
        $current = isset($data['id']) ? $this->repo($project, (int) $data['id']) : null;
        $repo = GitHubRepo::name($data['repo']);

        if ($repo === null) {
            return back()->withErrors(['repo' => __('ai_chat.error.repo_format')]);
        }

        $warnings = $this->chats->configure($project, $request->user(), $repo, $data['branch'] ?? null, $data['token'] ?? null, $data['kind'] ?? 'skills', $current, (bool) ($data['sync_web'] ?? false));
        Inertia::flash('toast', $warnings === []
            ? ['type' => 'success', 'message' => __('ai_chat.connected')]
            : ['type' => 'warning', 'message' => implode(' ', array_map(fn (string $w) => __('ai_chat.warn.'.$w), $warnings))]);

        return back();
    }

    public function disconnect(Request $request, Project $project, int $repo): RedirectResponse
    {
        $this->authorize('update', $project);
        $this->chats->disconnect($this->repo($project, $repo), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ai_chat.disconnected')]);

        return back();
    }

    /** Đưa bản sửa trên web về repo skills ngay, không chờ việc nền */
    public function syncWeb(Request $request, Project $project, int $repo, WebSync $sync): RedirectResponse
    {
        $this->authorize('update', $project);
        $setting = $this->repo($project, $repo);
        abort_unless($setting->kind === 'skills' && $setting->sync_web, 404);
        $sync->now($setting, $request->user());
        Inertia::flash('toast', match (true) {
            $setting->web_error !== null => ['type' => 'error', 'message' => __('ai_chat.web.error.'.$setting->web_error)],
            $setting->web_pending === 0 => ['type' => 'info', 'message' => __('ai_chat.web.nothing')],
            default => ['type' => 'success', 'message' => __('ai_chat.web.started', ['count' => (string) $setting->web_pending])],
        });

        return back();
    }

    private function repo(Project $project, int $id): AiChatSetting
    {
        return AiChatSetting::query()->where('project_id', $project->id)->findOrFail($id);
    }

    private function page(Request $request, Project $project, ?AiChat $chat, ?string $error = null): Response
    {
        $user = $request->user();
        $settings = AiChatSetting::query()->with('editor')->where('project_id', $project->id)->orderByRaw("case when kind = 'skills' then 0 else 1 end")->orderBy('id')->get();
        $list = AiChat::query()->where('project_id', $project->id)->with(['user', 'messages'])
            ->orderByDesc('last_message_at')->orderByDesc('id')->limit(self::LIST)->get();

        return Inertia::render('projects/chat', [
            'project' => ProjectController::projectProps($project),
            'can' => [...ProjectController::abilities($user, $project), 'configureChat' => $user->can('update', $project)],
            'settings' => $settings->map(fn (AiChatSetting $setting) => [
                'id' => $setting->id,
                'kind' => $setting->kind,
                'repo' => $setting->repo,
                'branch' => $setting->branch,
                'login' => $setting->github_login,
                'token_hint' => $setting->token_hint,
                'updated_at' => $setting->updated_at?->toIso8601String(),
                'editor' => $setting->editor?->name,
                'web' => $setting->sync_web ? [
                    'pending' => $setting->web_pending,
                    'sent_at' => $setting->web_sent_at?->toIso8601String(),
                    'checked_at' => $setting->web_checked_at?->toIso8601String(),
                    'error' => $setting->web_error,
                ] : null,
            ]),
            'chats' => $list->map(fn (AiChat $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'issue_number' => $c->issue_number,
                'repo' => $c->repo,
                'status' => ChatService::status($c, $c->messages),
                'user' => $c->user?->name,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ]),
            'chat' => $chat ? [...$this->thread($user, $chat), 'error' => $error] : null,
            'workflow' => ChatService::WORKFLOW,
        ]);
    }

    /** @return array<string, mixed> */
    private function thread(User $user, AiChat $chat): array
    {
        $messages = $chat->messages()->with('user')->get();

        return [
            'id' => $chat->id,
            'title' => $chat->title,
            'issue_number' => $chat->issue_number,
            'issue_url' => $chat->issueUrl(),
            'repo' => $chat->repo,
            'kind' => $chat->kind,
            'state' => $chat->state,
            'status' => ChatService::status($chat, $messages),
            'pr_url' => $chat->pr_url,
            'branch_url' => $chat->branch_url,
            'user' => $chat->user?->name,
            'created_at' => $chat->created_at?->toIso8601String(),
            'synced_at' => $chat->synced_at?->toIso8601String(),
            'messages' => $messages->map(fn (AiChatMessage $m) => [
                'id' => $m->id,
                'author' => $m->user->name ?? $m->author,
                'login' => $m->author,
                'avatar' => $m->user?->avatar,
                'is_bot' => $m->is_bot,
                'mine' => $m->user_id === $user->id,
                'from_web' => $m->user_id !== null,
                'body' => $m->is_bot ? ChatService::readable($m->body) : $m->body,
                'posted_at' => $m->posted_at->toIso8601String(),
                'edited_at' => $m->edited_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function find(Project $project, int $id): AiChat
    {
        return AiChat::query()->where('project_id', $project->id)->findOrFail($id);
    }
}
