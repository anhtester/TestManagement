<?php

namespace App\Http\Controllers;

use App\Support\Guide;
use Inertia\Inertia;
use Inertia\Response;

/** Trang Hướng dẫn kết nối: REST API, MCP, Runner */
class GuideController extends Controller
{
    public function __invoke(string $guide): Response
    {
        return Inertia::render('guide', ['guide' => $guide, ...Guide::render($guide, app()->getLocale())]);
    }
}
