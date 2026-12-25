<?php

return [
    'mail' => [
        'subject' => 'Lời mời tham gia :app',
        'greeting' => 'Xin chào :name,',
        'intro' => ':inviter đã tạo cho bạn một tài khoản trên :app. Bấm nút bên dưới để đặt mật khẩu và đăng nhập.',
        'intro_project' => ':inviter mời bạn vào dự án :project trên :app. Bấm nút bên dưới để đặt mật khẩu và đăng nhập.',
        'action' => 'Đặt mật khẩu',
        'expires' => 'Link có hiệu lực trong :hours giờ và chỉ dùng được một lần.',
        'ignore' => 'Nếu bạn không chờ lời mời này, hãy bỏ qua email.',
    ],
    'added' => [
        'subject' => 'Bạn vừa được thêm vào dự án :project',
        'intro' => ':inviter đã thêm bạn vào dự án :project trên :app.',
        'action' => 'Mở dự án',
    ],
    'accepted' => 'Đã đặt mật khẩu. Chào mừng bạn!',
];
