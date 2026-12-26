<?php

use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AutomationController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\PullController;
use App\Http\Controllers\Api\RunController;
use App\Http\Controllers\Api\RunnerController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\WorkItemController;
use Illuminate\Support\Facades\Route;

/*
 * REST API /api/v1 cho AI agent, CLI (docs/API.md). Chỉ nhận token của dự án, không nhận phiên đăng nhập web.
 * Không có đường xoá, hoàn tác, duyệt lô hay quản lý token ở đây: những việc đó chỉ người làm trên web.
 */
// URL ký có hạn thay cho token: trình duyệt và agent dùng chung (UploadController)
Route::put('uploads/{upload}', [UploadController::class, 'append'])->middleware('signed:relative,offset')->name('uploads.append');

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('token:read')->group(function () {
        Route::get('me', [AssetController::class, 'me']);
        Route::get('projects/{project}/modules', [AssetController::class, 'modules']);
        Route::get('projects/{project}/stories', [AssetController::class, 'stories']);
        Route::get('projects/{project}/requirements', [AssetController::class, 'requirements']);
        Route::get('projects/{project}/requirements/{reqId}', [AssetController::class, 'requirement']);
        Route::get('projects/{project}/test-cases', [AssetController::class, 'testCases']);
        Route::get('projects/{project}/test-cases/{tcId}', [AssetController::class, 'testCase']);
        Route::get('projects/{project}/{list}', [AssetController::class, 'notes'])->whereIn('list', ['ambiguities', 'risks']);
        Route::get('projects/{project}/documents', [AssetController::class, 'documents']);
        Route::get('projects/{project}/documents/content', [AssetController::class, 'document']);
        Route::get('projects/{project}/ticket-options', [WorkItemController::class, 'options']);
        Route::get('projects/{project}/work-items', [WorkItemController::class, 'index']);
        Route::get('projects/{project}/work-items/{key}', [WorkItemController::class, 'show']);
        Route::get('projects/{project}/runs', [RunController::class, 'index']);
        Route::get('projects/{project}/runs/{key}', [RunController::class, 'show']);
        Route::get('projects/{project}/runners', [JobController::class, 'runners']);
        Route::get('projects/{project}/jobs/{key}', [JobController::class, 'show']);
        Route::get('projects/{project}/automation', [AutomationController::class, 'index']);
        Route::get('projects/{project}/automation/cases', [AutomationController::class, 'cases']);
        Route::get('projects/{project}/changes', [AssetController::class, 'changes']);
        Route::get('projects/{project}/batches/{code}', [BatchController::class, 'show']);
        // tm sync pull: xem và tính nội dung file mới, chưa ghi gì
        Route::get('projects/{project}/pull', [PullController::class, 'index']);
        Route::post('projects/{project}/pull', [PullController::class, 'plan']);
    });

    // tm-runner: token riêng, chỉ hỏi việc và báo tiến độ (docs/RUNNER.md)
    Route::prefix('runner')->middleware('token:runner')->group(function () {
        Route::post('hello', [RunnerController::class, 'hello']);
        Route::post('jobs/next', [RunnerController::class, 'next']);
        Route::post('jobs/{number}/events', [RunnerController::class, 'events'])->whereNumber('number');
        Route::post('jobs/{number}/finish', [RunnerController::class, 'finish'])->whereNumber('number');
    });

    Route::middleware('token:write')->group(function () {
        Route::post('projects/{project}/batches', [BatchController::class, 'store']);
        Route::post('projects/{project}/work-items', [WorkItemController::class, 'store']);
        Route::patch('projects/{project}/work-items/{key}', [WorkItemController::class, 'update']);
        Route::post('projects/{project}/work-items/{key}/comments', [WorkItemController::class, 'comment']);
        Route::post('projects/{project}/work-items/{key}/retests', [WorkItemController::class, 'retest']);
        Route::post('projects/{project}/runs', [RunController::class, 'store']);
        Route::post('projects/{project}/runs/{key}/results', [RunController::class, 'results']);
        Route::post('projects/{project}/jobs', [JobController::class, 'store']);
        Route::post('projects/{project}/automation', [AutomationController::class, 'store']);
        Route::post('projects/{project}/automation/uploads', [AutomationController::class, 'upload']);
        Route::post('projects/{project}/automation/{key}/report', [AutomationController::class, 'report']);
        Route::post('projects/{project}/uploads', [RunController::class, 'upload']);
        Route::post('projects/{project}/files', [BatchController::class, 'files']);
        Route::post('projects/{project}/pull/ack', [PullController::class, 'ack']);
    });
});
