<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    // Chat AI (docs/AI-CHAT.md): đổi cho GitHub Enterprise
    'github' => [
        'api' => env('GITHUB_API_URL', 'https://api.github.com'),
        'web' => env('GITHUB_WEB_URL', 'https://github.com'),
    ],

    // GitLab: địa chỉ khi người dùng để trống ô máy chủ. Mỗi dự án nhập được địa chỉ GitLab tự dựng của mình trên web
    'gitlab' => [
        'url' => env('GITLAB_URL', 'https://gitlab.com'),
    ],

    // Thông báo qua Telegram: token bot do Admin nhập trên web (Quản trị → Kênh thông báo), không nằm ở đây
    'telegram' => [
        'api' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),
    ],

    // reCAPTCHA ở trang đăng nhập và Quên mật khẩu: khoá do Admin nhập trên web. Đặt RECAPTCHA_OFF=true khi ô captcha hỏng làm không ai vào được
    'recaptcha' => [
        'off' => (bool) env('RECAPTCHA_OFF', false),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
