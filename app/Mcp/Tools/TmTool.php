<?php

namespace App\Mcp\Tools;

use App\Models\ApiToken;
use App\Models\Project;
use App\Models\TestResult;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Pagination\LengthAwarePaginator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Khung chung của công cụ MCP (docs/PLAN.md mục 6.3). Token (hoặc ?project= trên địa chỉ, với token cá nhân) quyết định project nên công cụ không hỏi project nào.
 * Công cụ mà token hoặc người sở hữu không có quyền dùng thì không hiện trong danh sách và không gọi được.
 */
abstract class TmTool extends Tool
{
    /** Quyền của token */
    protected const ABILITY = 'read';

    /** Người sở hữu cần một trong các quyền này trong project; rỗng: thành viên nào cũng dùng được */
    protected const PERMISSIONS = ['requirement.view'];

    /** Số dòng mỗi trang của công cụ tìm */
    protected const PER_PAGE = 25;

    /** @return array<string, mixed> */
    abstract protected function run(Request $request): array;

    public function shouldRegister(): bool
    {
        $user = request()->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        $project = $token instanceof ApiToken ? $token->currentProject() : null;

        if (! $token instanceof ApiToken || $project === null || ! $token->can(static::ABILITY)) {
            return false;
        }

        // agent chạy job: chỉ ghi được bằng những công cụ workflow đó cần
        if ($token->kind === 'job' && static::ABILITY === 'write' && ! in_array($this->name(), $token->job?->writeTools() ?? [], true)) {
            return false;
        }

        foreach (static::PERMISSIONS as $permission) {
            if ($user->canInProject($project, $permission)) {
                return true;
            }
        }

        return static::PERMISSIONS === [];
    }

    public function handle(Request $request): Response
    {
        try {
            return Response::json($this->run($request));
        } catch (ModelNotFoundException) {
            return Response::error(__('mcp.not_found'));
        } catch (HttpExceptionInterface $e) {
            // câu báo lỗi do app viết ra, an toàn để trả cho agent
            return Response::error($e->getMessage() !== '' ? $e->getMessage() : __('mcp.failed'));
        }
    }

    protected function user(): User
    {
        $user = request()->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    protected function token(): ApiToken
    {
        return $this->user()->currentAccessToken();
    }

    protected function project(): Project
    {
        $project = $this->token()->currentProject();
        abort_if($project === null, 422, __('api.project_needed'));

        return $project;
    }

    /** Agent chạy job chỉ ghi vào lần chạy được giao. */
    protected function ensureJobRun(?string $run): void
    {
        $token = $this->token();

        if ($token->kind === 'job' && $run !== null) {
            $own = $token->job?->testRun?->setRelation('project', $this->project());
            abort_unless($own !== null && in_array($run, [$own->key(), $own->external_code], true), 403, __('mcp.other_run', ['run' => $own?->key() ?? '-']));
        }
    }

    /** Job chạy các test case được chọn: chỉ ghi vào đúng các mục đó. */
    protected function ensureJobCase(?string $tcId): void
    {
        $job = $this->token()->kind === 'job' ? $this->token()->job : null;

        if ($job?->result_ids !== null && $tcId !== null) {
            $own = TestResult::query()->whereIn('id', $job->result_ids)->whereHas('testCase', fn ($q) => $q->where('tc_id', $tcId))->exists();
            abort_unless($own, 403, __('mcp.other_case', ['key' => $tcId]));
        }
    }

    /** Job retest chỉ ghi vào đúng bug được giao */
    protected function ensureJobBug(?string $key): void
    {
        $token = $this->token();
        $bug = $token->kind === 'job' ? $token->job?->workItem?->setRelation('project', $this->project()) : null;
        abort_if($bug !== null && $key !== null && ! in_array($key, [$bug->key(), $bug->external_code], true), 403, __('mcp.other_bug', ['key' => $bug?->key() ?? '-']));
    }

    /** Request cho các lớp App\Queries: chỉ mang số trang */
    protected function pageRequest(Request $request): HttpRequest
    {
        return HttpRequest::create('/', 'GET', ['page' => (string) max(1, (int) $request->get('page', 1))]);
    }

    /**
     * Bộ lọc agent gửi, đã kiểm tra; ô trống bỏ qua.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, string>
     */
    protected function filters(Request $request, array $rules): array
    {
        $data = $request->validate([...$rules, 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        unset($data['page']);

        return array_map(strval(...), array_filter($data, fn ($value) => $value !== null));
    }

    /**
     * @template T
     *
     * @param  LengthAwarePaginator<int, T>  $page
     * @param  callable(T): array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function list(LengthAwarePaginator $page, callable $row): array
    {
        return [
            'items' => array_map($row, $page->items()),
            'total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(),
        ];
    }
}
