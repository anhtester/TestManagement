<?php

namespace App\Http\Controllers;

use App\Support\Guide;
use Illuminate\Http\Response as FileResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Trang Hướng dẫn kết nối: REST API, MCP, Runner */
class GuideController extends Controller
{
    public function __invoke(string $guide): Response
    {
        return Inertia::render('guide', ['guide' => $guide, ...Guide::render($guide, app()->getLocale())]);
    }

    public function openapi(): FileResponse
    {
        return response(Guide::openApi(app()->getLocale()), 200, [
            'Content-Type' => 'application/json', 'Content-Disposition' => 'attachment; filename="openapi.json"',
        ]);
    }
}
