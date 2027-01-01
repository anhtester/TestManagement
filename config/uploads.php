<?php

/*
 * Bảo mật tệp tải lên, dùng chung cho cả app (rule .claude/rules/bao-mat.md, mục 9 docs/PLAN.md).
 * Mọi chỗ nhận file đều qua App\Rules\SafeFile và lưu bằng App\Support\SecureUpload.
 */
return [

    // Giới hạn chung: 100 MB mỗi file (người dùng nâng từ 10 MB ngày 25-12-2026); Admin chỉnh ở Cài đặt chung
    'max_kb' => (int) env('UPLOAD_MAX_KB', 102400),

    // Report Allure một file HTML của lần chạy automation (App\Automation\ReportStore): giới hạn riêng, không theo mức chung
    'report_max_kb' => (int) env('UPLOAD_REPORT_MAX_KB', 102400),

    // Ảnh đại diện: 2 MB
    'avatar_max_kb' => 2048,

    // Ảnh nền trang đăng nhập: ảnh AI, ảnh chụp thường vài MB; lưu lại đã thu nhỏ và nén
    'background_max_kb' => 10240,

    // Đính kèm của ticket, comment: số file mỗi lần gửi, và cỡ ảnh vẽ lại được mà không hết bộ nhớ trên hosting
    'attachments_per_request' => 10,
    'image_max_pixels' => 24_000_000,

    // Đính kèm, evidence, kết quả automation tải lên từng khúc cỡ này, để hosting giới hạn mỗi lần gửi vài MB vẫn nhận được file 100 MB
    'chunk_kb' => (int) env('UPLOAD_CHUNK_KB', 1024),

    // Mức PHP nên có, trình cài đặt kiểm và chỉ cách sửa; cùng số với public/.user.ini, public/.htaccess, tools/windows/tm.ps1, docker/php.ini
    'php_ini' => ['upload_max_filesize' => '100M', 'post_max_size' => '128M', 'memory_limit' => '512M'],

    // Đĩa lưu: "local" = storage/app/private, ngoài webroot, chỉ phục vụ qua URL ký có hạn
    'disk' => 'local',

    // Hạn của URL ký khi tải / xem file
    'url_ttl_minutes' => 30,

    /*
     * Đuôi bị chặn: chương trình, bộ cài, script, trang web chạy được, macro, ảnh đĩa.
     * Kiểm mọi đoạn sau dấu chấm của tên file, nên "bao-cao.pdf.exe" và "anh.php.jpg" cũng bị chặn.
     */
    'blocked_extensions' => [
        // chương trình, thư viện, bộ cài Windows
        'exe', 'msi', 'msp', 'mst', 'msix', 'msixbundle', 'appx', 'appxbundle', 'com', 'scr', 'pif', 'cpl', 'dll', 'sys', 'drv', 'ocx',
        'bat', 'cmd', 'vb', 'vbs', 'vbe', 'js', 'jse', 'mjs', 'cjs', 'ws', 'wsf', 'wsc', 'wsh', 'ps1', 'ps1xml', 'ps2', 'psm1', 'psd1', 'psc1',
        'hta', 'lnk', 'url', 'reg', 'inf', 'msc', 'gadget', 'application', 'appref-ms', 'jar', 'jnlp', 'chm', 'scf', 'xbap', 'xll',
        // script, mã chạy phía server
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'inc',
        'sh', 'bash', 'zsh', 'csh', 'ksh', 'fish', 'command', 'py', 'pyc', 'pyw', 'pl', 'pm', 'cgi', 'rb', 'lua',
        'asp', 'aspx', 'ascx', 'ashx', 'asmx', 'cer', 'jsp', 'jspx', 'war', 'class', 'shtml', 'htaccess', 'user.ini',
        // trang web, ảnh vector chạy được script
        'html', 'htm', 'xhtml', 'xht', 'mht', 'mhtml', 'svg', 'svgz', 'xsl', 'xslt',
        // macro Office
        'docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'pptm', 'potm', 'ppam', 'ppsm', 'sldm',
        // ứng dụng, ảnh đĩa, gói cài khác hệ điều hành
        'apk', 'aab', 'ipa', 'dmg', 'pkg', 'mpkg', 'app', 'deb', 'rpm', 'run', 'bin', 'elf', 'so', 'dylib', 'iso', 'img', 'vhd', 'vhdx', 'vmdk',
    ],

    // Loại nội dung (đọc từ chính file, không tin đuôi) bị chặn
    'blocked_mimes' => [
        'application/x-dosexec', 'application/x-msdownload', 'application/x-msdos-program', 'application/vnd.microsoft.portable-executable',
        'application/x-executable', 'application/x-sharedlib', 'application/x-mach-binary', 'application/x-elf', 'application/x-pie-executable',
        'application/x-msi', 'application/x-ms-installer',
        'application/java-archive', 'application/x-java-archive', 'application/x-java-applet',
        'text/x-php', 'application/x-php', 'application/x-httpd-php', 'text/x-shellscript', 'application/x-sh', 'text/x-python', 'text/x-perl',
        'application/javascript', 'text/javascript', 'application/x-javascript',
        'text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/hta',
        'application/x-iso9660-image', 'application/x-apple-diskimage',
    ],

    // Chuỗi ở 4 KB đầu / cuối file cho thấy có mã chạy được (chống file "ảnh" kẹp mã PHP / script).
    // Chỉ dùng chuỗi đủ dài để không trùng tình cờ với dữ liệu nén của ảnh thật.
    'blocked_signatures' => ['<?php', '<script', '<%@', 'eval(base64_decode'],
];
