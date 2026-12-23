# Cài TestManagement trên cPanel

Gói zip đã có sẵn `vendor/` và giao diện đã build: server chỉ cần **PHP 8.4, MySQL và cron**. Không cần SSH, Composer hay Node.

## Cần chuẩn bị

| Mục | Yêu cầu |
|---|---|
| PHP | **8.4 trở lên**. Chọn ở cPanel → `Select PHP Version` hoặc `MultiPHP Manager` |
| Extension PHP | `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `dom`, `simplexml`, `ctype`, `tokenizer`; PHP phải băm được mật khẩu bằng Argon2id |
| MySQL | 8 hoặc MariaDB 10.6+, một database **trống** và một user có `ALL PRIVILEGES` trên database đó |
| Tải lên | `upload_max_filesize` nên từ 10M để đính kèm evidence |

Trình cài đặt tự kiểm tra các mục trên và báo mục nào thiếu.

## Các bước

1. **Tạo database**: cPanel → `MySQL Databases` → tạo database (ví dụ `cpaneluser_tm`), tạo user, thêm user vào database với `ALL PRIVILEGES`.
2. **Tải gói lên**: cPanel → `File Manager`, tải file `testmanagement-….zip` vào thư mục **ngoài** `public_html`, ví dụ `/home/cpaneluser/testmanagement`, rồi `Extract`.
3. **Trỏ tên miền vào `public/`**: cPanel → `Domains` (hoặc `Subdomains`) → tạo tên miền, ví dụ `tm.congty.vn`, ô `Document Root` ghi `testmanagement/public`.
   - Hosting không cho đổi document root: giải nén thẳng vào `public_html`. File `.htaccess` ở gốc gói tự chuyển mọi yêu cầu vào `public/`, nên `.env`, `vendor/`, `storage/` không tải được từ trình duyệt.
4. **Bật HTTPS**: cPanel → `SSL/TLS Status` → `Run AutoSSL`.
5. **Mở trang web** (`https://tm.congty.vn`): hệ thống chuyển sang trang **Cài đặt**. Điền địa chỉ trang, database, tài khoản Admin, email gửi đi (tuỳ chọn) rồi bấm **Cài đặt**.
6. **Thêm cron**: trang "Cài đặt xong" hiện sẵn dòng cron. cPanel → `Cron Jobs` → `Once Per Minute` → dán dòng đó, dạng:

   ```bash
   * * * * * php /home/cpaneluser/testmanagement/artisan schedule:run >> /dev/null 2>&1
   ```

   Cron dọn thùng rác sau 30 ngày, kết thúc job của agent bị treo, dọn ảnh đại diện mồ côi.

Cài xong thì trang `/install` không còn tồn tại.

## Trình cài đặt làm gì

| Bước | Việc |
|---|---|
| Lần đầu mở trang | `public/index.php` chép `.env.install` thành `.env`, sinh `APP_KEY` riêng cho máy chủ này, bật `APP_INSTALLER=true` |
| Bấm Cài đặt | Thử kết nối MySQL; từ chối database đã có dữ liệu TestManagement; ghi địa chỉ, database, email vào `.env`; tạo bảng; tạo Admin |
| Xong | Đặt `APP_INSTALLER=false`, đăng nhập Admin, hiện dòng cron |

Phiên đăng nhập và cache nằm trên đĩa (`storage/`), hàng đợi nằm trong MySQL. Máy chủ gửi mail sửa ngay trong app ở **Quản trị → Kênh thông báo**. Muốn sửa cấu hình khác (giới hạn API…) thì sửa file `.env` bằng `File Manager`.

## Nâng cấp lên bản mới

1. Sao lưu: trong app, **Quản trị → Sao lưu dữ liệu**; tải thêm thư mục `storage/app` (file đính kèm).
2. Giải nén gói mới **đè lên** thư mục cũ. Không xoá `.env` và `storage/`.
3. Chạy bảng mới: cPanel → `Cron Jobs` thêm tạm một lần `php /home/cpaneluser/testmanagement/artisan migrate --force`, hoặc chạy trong `Terminal` của cPanel nếu có.

## Đóng gói (người phát triển)

Trên máy dev, ở gốc repo:

```bash
npm run build
php artisan tm:package --composer="php C:/composer/composer.phar"
```

File zip nằm trong `dist/`. Gói chỉ lấy file git đang theo dõi trong danh sách cần chạy (không kèm `.env`, test, mã nguồn giao diện), cộng `vendor/` không có gói dev và `public/build`.
