# Cài TestManagement trên cPanel

Gói zip đã có sẵn `vendor/` và giao diện đã build: server chỉ cần **PHP 8.4 và MySQL**. Không cần SSH, Composer hay Node.

## Cần chuẩn bị

| Mục | Yêu cầu |
|---|---|
| PHP | **8.4 trở lên**. Chọn ở cPanel → `Select PHP Version` hoặc `MultiPHP Manager` |
| Extension PHP | `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `dom`, `simplexml`, `ctype`, `tokenizer`; PHP phải băm được mật khẩu bằng Argon2id |
| MySQL | 8 hoặc MariaDB 10.6+, một database **trống** và một user có `ALL PRIVILEGES` trên database đó |
| Tải lên | `upload_max_filesize` nên từ `100M`, `post_max_size` từ `128M`. Gói đã khai sẵn trong `public/.user.ini`; hosting không áp dụng thì sửa ở cPanel → `MultiPHP INI Editor`. Thấp hơn vẫn chạy: đính kèm, evidence gửi từng khúc nên vẫn tới 100 MB, chỉ lệnh gửi thẳng một file lớn từ CI bị chặn |
| Bộ nhớ PHP | `memory_limit` nên từ 512M: mỗi lần nhập được khoảng 34 MB. Thấp hơn vẫn chạy, mức nhập mỗi lần tự hạ xuống (128M được 8 MB); từ 768M thì được đủ 50 MB |

Trình cài đặt tự kiểm tra các mục trên và báo mục nào thiếu.

## Các bước

1. **Tạo database**: cPanel → `MySQL Databases` → tạo database (ví dụ `cpaneluser_tm`), tạo user, thêm user vào database với `ALL PRIVILEGES`.
2. **Tải gói lên**: cPanel → `File Manager`, tải file `testmanagement-….zip` vào thư mục **ngoài** `public_html`, ví dụ `/home/cpaneluser/testmanagement`, rồi `Extract`.
3. **Trỏ tên miền vào `public/`**: cPanel → `Domains` (hoặc `Subdomains`) → tạo tên miền, ví dụ `tm.congty.vn`, ô `Document Root` ghi `testmanagement/public`.
   - Hosting không cho đổi document root: giải nén thẳng vào `public_html`. File `.htaccess` ở gốc gói tự chuyển mọi yêu cầu vào `public/`, nên `.env`, `vendor/`, `storage/` không tải được từ trình duyệt.
4. **Bật HTTPS**: cPanel → `SSL/TLS Status` → `Run AutoSSL`.
5. **Mở trang web** (`https://tm.congty.vn`): hệ thống chuyển sang trang **Cài đặt**. Điền địa chỉ trang, database, tài khoản Admin, email gửi đi (tuỳ chọn) rồi bấm **Cài đặt**. Tích **Cài kèm dữ liệu mẫu** nếu muốn có sẵn một dự án để xem thử; xoá sau ở **Quản trị → Dọn dẹp dữ liệu**.
6. **Thêm cron (không bắt buộc)**: việc nền (gửi thông báo, lấy kết quả GitHub, dọn thùng rác) đã tự chạy mỗi khi có người mở hệ thống. Muốn chạy cả lúc không ai mở: vào **Quản trị → Chạy nền**, sao chép dòng lệnh ở đó; cPanel → `Cron Jobs` → `Common Settings` chọn `Once Per Minute` → dán vào ô `Command` → `Add New Cron Job`.

Cài xong thì trang `/install` không còn tồn tại.

## Trình cài đặt làm gì

| Bước | Việc |
|---|---|
| Lần đầu mở trang | `public/index.php` chép `.env.install` thành `.env`, sinh `APP_KEY` riêng cho máy chủ này, bật `APP_INSTALLER=true` |
| Bấm Cài đặt | Thử kết nối MySQL; từ chối database đã có dữ liệu TestManagement; ghi địa chỉ, database, email vào `.env`; tạo bảng; tạo Admin; tạo dự án mẫu nếu có tích |
| Xong | Đặt `APP_INSTALLER=false`, về trang đăng nhập |

Phiên đăng nhập và cache nằm trên đĩa (`storage/`), hàng đợi nằm trong MySQL. Máy chủ gửi mail sửa ngay trong app ở **Quản trị → Kênh thông báo**. Muốn sửa cấu hình khác (giới hạn API…) thì sửa file `.env` bằng `File Manager`.

## Nâng cấp lên bản mới

1. Giải nén gói mới **đè lên** thư mục cũ. Không xoá `.env` và `storage/`.
2. Mở hệ thống bằng trình duyệt. Bản mới có đổi cơ sở dữ liệu thì mọi trang chuyển sang **Cần nâng cấp cơ sở dữ liệu**.
3. Đăng nhập bằng tài khoản **Admin**, bấm **Nâng cấp ngay** và giữ trang mở tới khi xong. Không thấy trang này nghĩa là bản mới không đổi cơ sở dữ liệu, dùng được luôn.

Hệ thống tự sao lưu cơ sở dữ liệu trước. Từ lúc chép gói mới tới lúc bấm xong, người khác, REST API, MCP và việc nền đều tạm dừng, nên làm lúc ít người dùng.

Nâng cấp lỗi thì dữ liệu tự trở về như cũ và trang ghi rõ lý do. Muốn dùng tiếp ngay thì xoá thư mục `database/migrations` rồi giải nén lại gói **cũ** đè lên: giải nén không tự xoá file của bản mới, còn file là hệ thống vẫn đòi nâng cấp.

## Khôi phục bản sao lưu

**Quản trị → Sao lưu dữ liệu**, chọn bản, bấm **Khôi phục** và gõ câu xác nhận.

- Toàn bộ dữ liệu của **mọi dự án** trở về lúc tạo bản đó, gồm cả tài khoản, mật khẩu, token và nhật ký hoạt động. Mọi người đăng nhập lại.
- Hệ thống tự sao lưu dữ liệu hiện tại trước, nên chọn nhầm vẫn khôi phục ngược lại được. Lỗi giữa chừng thì tự trả về như cũ.
- File đính kèm, ảnh, video không nằm trong bản sao lưu: chép riêng thư mục `storage/app/private`.
- Khôi phục từ file đã tải về máy: dùng `File Manager` chép file vào `storage/app/private/backups`, giữ nguyên tên, rồi tải lại trang Sao lưu dữ liệu. Chỉ nhận file do TestManagement tạo.
- Bản sao lưu tạo từ 26-12-2026 mang sang máy chủ múi giờ nào cũng giữ đúng mốc giờ. Bản tạo trước đó chỉ đúng giờ khi khôi phục trên máy chủ cùng múi giờ: muốn chuyển máy thì nâng cấp trước rồi tạo bản sao lưu mới.
- **Chuyển sang máy chủ khác thì mang theo `APP_KEY`**: chép dòng `APP_KEY=` trong `.env` của máy chủ cũ đè lên `.env` của máy chủ mới, làm trước khi khôi phục. Mỗi máy tự sinh một khoá riêng, khác khoá thì các mục mã hoá không đọc được nữa: mật khẩu gửi mail, khoá SSO, reCAPTCHA, token Telegram, Slack, Jira, GitLab, GitHub và mã 2 lớp. Lỡ khôi phục rồi thì đặt lại khoá cũ là dùng được ngay. Không còn khoá cũ thì:
    - Nhập lại từng khoá ở Quản trị và ở trang Kết nối của dự án. Tới lúc đó SSO, reCAPTCHA và các kênh thông báo coi như chưa cấu hình; đăng nhập bằng mật khẩu vẫn được.
    - Người đã bật 2 lớp không qua được bước nhập mã, hệ thống không bỏ qua bước này. Tắt 2 lớp cho từng người bằng phpMyAdmin rồi họ tự bật lại: `UPDATE users SET two_factor_secret = NULL, two_factor_recovery_codes = NULL, two_factor_confirmed_at = NULL WHERE email = '…';`
- Bản sao lưu của phiên bản cũ hơn: khôi phục xong hệ thống mở trang Nâng cấp, bấm thêm một lần là xong.

## Đóng gói (người phát triển)

Trên máy dev, ở gốc repo:

```bash
npm run build
php artisan tm:package --composer="php C:/composer/composer.phar"
```

File zip nằm trong `dist/`. Gói chỉ lấy file git đang theo dõi trong danh sách cần chạy (không kèm `.env`, test, mã nguồn giao diện), cộng `vendor/` không có gói dev và `public/build`.
