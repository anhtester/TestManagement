<?php

/*
 * Runner và hàng đợi job (docs/PLAN.md mục 6.4). Runner chỉ nhận workflow có tên ở đây, kèm các lựa chọn có sẵn; target: job làm trên một lần chạy, một bug hay một module;
 * không có chỗ nào cho web gửi câu lệnh tự do. Runner giữ thêm danh sách riêng của nó và tự dựng câu lệnh.
 */
return [
    // runner hỏi việc và báo tiến độ mỗi chừng này giây
    'poll_seconds' => (int) env('RUNNER_POLL_SECONDS', 10),

    // quá chừng này giây không thấy runner thì coi là mất kết nối
    'offline_seconds' => (int) env('RUNNER_OFFLINE_SECONDS', 45),

    // job đang chạy mà runner im lặng quá lâu thì báo hỏng; job xếp hàng quá lâu thì bỏ
    'lost_minutes' => (int) env('RUNNER_LOST_MINUTES', 5),
    'queue_hours' => (int) env('RUNNER_QUEUE_HOURS', 24),

    'token_days' => 365,

    // nhật ký chạy: số dòng tối đa mỗi job, và giữ trong bao lâu
    'max_events' => 5000,
    'event_days' => (int) env('RUNNER_EVENT_DAYS', 90),

    'timeouts' => [30, 60, 120, 240, 480],

    // agent và model chọn được; model để trống là theo cài đặt của agent trên máy runner
    'agents' => [
        'claude-code' => ['haiku', 'sonnet', 'opus'],
        'codex' => [],
        'antigravity' => [],
    ],

    'workflows' => [
        'execute-test-cases' => [
            'target' => 'run',
            'platforms' => ['web', 'mobile'],
            // công cụ ghi mà agent dùng được trong job; công cụ đọc thì theo quyền của người giao
            'tools' => ['tm_report_result', 'tm_request_upload', 'tm_create_bug', 'tm_add_comment'],
            // giá trị đầu tiên là mặc định
            'options' => [
                'shared_environment' => ['yes', 'no'],
                'video' => ['fail_only', 'yes', 'no'],
                'open_bugs' => ['yes', 'no'],
            ],
        ],
        'retest-fixed-bugs' => [
            'target' => 'bug',
            'platforms' => ['web', 'mobile'],
            'tools' => ['tm_retest_bug', 'tm_request_upload', 'tm_add_comment'],
            'options' => [
                'scope' => ['bug_only', 'with_regression'],
                'shared_environment' => ['yes', 'no'],
                'video' => ['fail_only', 'yes', 'no'],
            ],
        ],
        'review-testcases' => [
            'target' => 'module',
            'platforms' => ['web', 'mobile', 'api'],
            'tools' => ['tm_create_work_item'],
            'options' => [
                'review_scope' => ['all', 'not_approved'],
                'open_task' => ['yes', 'no'],
            ],
        ],
    ],
];
