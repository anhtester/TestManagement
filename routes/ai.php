<?php

use App\Mcp\TmServer;
use Laravel\Mcp\Facades\Mcp;

/*
 * MCP cho AI agent (docs/MCP.md). Cùng token, cùng cổng ghi với REST API. Mỗi công cụ tự kiểm quyền đọc / ghi;
 * công cụ ghi dùng thêm giới hạn tần suất của api-write.
 */
Mcp::web('/mcp', TmServer::class)->middleware(['auth:sanctum', 'throttle:api-read', 'token:read'])->name('mcp');
