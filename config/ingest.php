<?php

/** Giới hạn của cổng nhập (docs/PLAN.md mục 2.2, 6.2, 11.1). */
return [
    'max_files' => (int) env('INGEST_MAX_FILES', 1000),

    // một file Markdown, và tổng một lần gửi. Máy chủ cho ít bộ nhớ hay post_max_size thấp thì tổng tự hạ xuống
    // (ImportFiles::maxTotalKb), không phải sửa ở đây
    'max_file_kb' => 10 * 1024,
    'max_total_kb' => (int) env('INGEST_MAX_TOTAL_KB', 50 * 1024),

    // một file vào kho Tài liệu: mỗi phiên bản giữ cả nội dung
    'max_document_kb' => 1024,

    // file kết quả automation (JUnit, Playwright, Allure .zip); gửi theo khúc nên không phụ thuộc upload_max_filesize
    'automation_max_kb' => 100 * 1024,

    // tự lấy kết quả từ GitHub Actions: một artifact lớn nhất, và số lượt chạy lấy mỗi lần cron gọi
    'github' => [
        'artifact_max_mb' => (int) env('GITHUB_ARTIFACT_MAX_MB', 300),
        'runs_per_check' => 10,
    ],

    // REST API, MCP: cỡ một lô; không giới hạn số lần gọi
    'api' => [
        'max_rows' => (int) env('INGEST_API_MAX_ROWS', 500),
        'max_kb' => (int) env('INGEST_API_MAX_KB', 2 * 1024),
    ],

    // lô của token thường vượt một trong các ngưỡng này thì chờ người duyệt; mức riêng của từng project: ReviewLimits
    'review' => [
        'updated_rows' => (int) env('INGEST_REVIEW_UPDATED_ROWS', 200),            // sửa trên N bản ghi đã có
        'module_percent' => (int) env('INGEST_REVIEW_MODULE_PERCENT', 30),         // sửa trên N% test case của một module…
        'module_min_rows' => (int) env('INGEST_REVIEW_MODULE_MIN_ROWS', 10),       // …và ít nhất N test case, để module nhỏ không vướng
        'deprecated_rows' => (int) env('INGEST_REVIEW_DEPRECATED_ROWS', 10),       // chuyển Deprecated từ N mục
    ],

    'token' => [
        'days' => [30, 90, 365],
        'trusted_max_days' => 90,
        'remind_days' => 7, // báo chủ token trước khi hết hạn chừng này ngày
    ],
];
