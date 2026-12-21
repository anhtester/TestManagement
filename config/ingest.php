<?php

/** Giới hạn của cổng nhập (docs/PLAN.md mục 2.2, 6.2). */
return [
    'max_files' => 200,

    // một file Markdown, và tổng một lần gửi: phải nhỏ hơn post_max_size của hosting (public/.user.ini)
    'max_file_kb' => 10 * 1024,
    'max_total_kb' => 20 * 1024,
];
