<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Runners\JobGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REST API giao lần chạy cho runner (docs/API.md): AI, script tạo lần chạy rồi tự cho chạy, hỏi lại tới khi xong. */
class JobController extends Controller
{
    public function __construct(private JobGateway $jobs) {}

    public function runners(Request $request, Project $project): JsonResponse
    {
        $this->authorize('runJobs', $project);

        return response()->json(['data' => $this->jobs->runners($project, $request->user())]);
    }

    public function show(Project $project, string $key): JsonResponse
    {
        $this->authorize('viewRuns', $project);

        return response()->json(['data' => JobGateway::present($this->jobs->find($project, $key))]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorize('runJobs', $project);

        return response()->json(['data' => JobGateway::present($this->jobs->start($project, $request->user(), $request->all()))]);
    }
}
