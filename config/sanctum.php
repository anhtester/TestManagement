<?php

/** Token của REST API và MCP (docs/PLAN.md mục 6.2). Token gắn với một project: App\Models\ApiToken. */
return [
    // chỉ nhận token, không nhận phiên đăng nhập web: API không có bảo vệ CSRF
    'guard' => [],
    'stateful' => [],
    'routes' => false,

    // hạn dùng ghi trên từng token (expires_at)
    'expiration' => null,

    // tiền tố để bộ quét bí mật nhận ra token bị dán nhầm vào tài liệu
    'token_prefix' => 'tm_',
];
