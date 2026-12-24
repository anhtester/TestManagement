#!/bin/bash
set -e
cd /var/www/html

as_app() { su -s /bin/bash www-data -c "$1"; }

case "${1:-web}" in
    setup)
        php docker/setup.php
        ;;
    web)
        # đã cài từ trước (cập nhật bản mới): thêm bảng, cột mới. Lần đầu thì trang cài đặt tự tạo bảng
        if grep -q '^APP_INSTALLER=false' .env; then
            as_app 'php artisan migrate --force'
        fi
        exec apache2-foreground
        ;;
    worker)
        exec su -s /bin/bash www-data -c 'exec php artisan schedule:work'
        ;;
    *)
        exec "$@"
        ;;
esac
