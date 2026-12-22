# TestManagement

Hệ thống quản lý test case tự host, tích hợp với AI agent (Claude Code, Codex, Antigravity) thông qua bộ skills kiểm thử `claude-testing-skills-new`.

**Trạng thái:** đã dùng được: requirement, test case, ticket và Kanban, chạy test, bug, cổng AI (REST, MCP), giao lần chạy cho agent qua runner, automation, mốc release, báo cáo. Đã xong giai đoạn 1 đến 6; đang ở giai đoạn 7 (mở rộng).

- Kế hoạch đầy đủ: [docs/PLAN.md](docs/PLAN.md)
- Giao việc cho AI agent: [docs/RUNNER.md](docs/RUNNER.md) · nối agent qua MCP: [docs/MCP.md](docs/MCP.md) · REST API: [docs/API.md](docs/API.md), [OpenAPI](docs/openapi.json)
- Mockup giao diện: [design/mockup/](design/mockup/README.md)
- Ngữ cảnh cho Claude Code: [CLAUDE.md](CLAUDE.md), cùng rule, skill và memory trong [.claude/](.claude/)

## Cài đặt

### Yêu cầu

| Thành phần | Phiên bản |
|---|---|
| PHP | 8.4 trở lên, có extension `pdo_mysql`, `mbstring`, `intl`, `fileinfo`, `zip`, `xml`, `curl`, `gd`, `sodium` (băm mật khẩu Argon2id) |
| Composer | 2 |
| Node.js | 22 (chỉ cần để build giao diện; server chạy thật không cần Node) |
| Cơ sở dữ liệu | MySQL 8 hoặc MariaDB 10.6 trở lên. Chạy thử nhanh có thể dùng SQLite |

Chạy được trên cPanel shared hosting (chỉ cần PHP, MySQL, cron) lẫn VPS, cùng một mã nguồn, khác nhau ở file `.env`.

### Cài trên máy để phát triển

1. Lấy mã nguồn và vào thư mục:

   ```bash
   git clone https://github.com/anhtester/TestManagement.git
   cd TestManagement
   ```

2. Tạo database rỗng, ví dụ `testmanagement` (mã hoá `utf8mb4`).

3. Tạo file cấu hình rồi sửa phần database:

   ```bash
   cp .env.example .env
   ```

   | Biến | Ý nghĩa |
   |---|---|
   | `APP_URL` | Địa chỉ mở app, ví dụ `http://127.0.0.1:8000` |
   | `APP_LOCALE` | Ngôn ngữ mặc định: `vi` hoặc `en`. Mỗi người tự đổi được trong Cài đặt giao diện |
   | `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Kết nối MySQL / MariaDB |
   | `MAIL_*` | Máy chủ gửi mail (mời thành viên, quên mật khẩu). Để `MAIL_MAILER=log` thì mail chỉ ghi vào log |
   | `INGEST_API_MAX_ROWS`, `INGEST_API_MAX_KB` | Giới hạn mỗi lô ghi qua REST API / MCP |

4. Cài thư viện, tạo khoá, tạo bảng, build giao diện. Lệnh gộp sẵn:

   ```bash
   composer setup
   ```

   Lệnh này chạy lần lượt `composer install`, `php artisan key:generate`, `php artisan migrate --force`, `npm install`, `npm run build`.

5. Tạo dữ liệu mẫu (chỉ dùng trên máy dev, không chạy trên server thật):

   ```bash
   php artisan db:seed
   ```

   Có sẵn dự án mẫu `CRM` và ba tài khoản `admin@example.com` (Admin hệ thống), `pm@example.com` (Project Manager), `qa@example.com` (QA). Mật khẩu ghi trong `database/seeders/DatabaseSeeder.php`.

6. Chạy app:

   ```bash
   composer dev
   ```

   Lệnh này bật server PHP và Vite (giao diện tự tải lại khi sửa mã). Mở `http://127.0.0.1:8000`. Chỉ cần server PHP thì dùng `php artisan serve`.

### Đưa lên server

1. Build giao diện trên máy mình (`npm run build`) rồi đưa cả thư mục lên server, gồm `public/build`. Server không cần Node.
2. Trên server: `composer install --no-dev --optimize-autoloader`, tạo `.env` với `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` là tên miền thật, rồi chạy `php artisan key:generate` và `php artisan migrate --force`.
3. Trỏ document root của tên miền vào thư mục `public/`. Tệp tải lên nằm trong `storage/`, ngoài webroot, và chỉ phục vụ qua đường dẫn có chữ ký.
4. Tạo cron chạy mỗi phút để dọn thùng rác quá 30 ngày, dọn ảnh đại diện bỏ đi, đánh dấu job runner bị treo:

   ```bash
   * * * * * cd /đường/dẫn/TestManagement && php artisan schedule:run >> /dev/null 2>&1
   ```

5. Tạo Admin hệ thống đầu tiên (app không có trang đăng ký công khai, mọi người khác vào bằng lời mời):

   ```bash
   php artisan tm:admin admin@congty.vn "Tên của bạn"
   ```

   Lệnh in mật khẩu tạm một lần; đăng nhập rồi đổi ở Cài đặt → Bảo mật, sau đó vào Quản trị → Người dùng để mời người khác. Chạy lại với email đã có thì tài khoản đó được nâng lên Admin.
6. Sau mỗi lần cập nhật mã: `composer install --no-dev`, `php artisan migrate --force`, `php artisan optimize`.

### Cài trên cPanel (shared hosting)

Không cần SSH, Composer hay Node trên server: đóng gói ở máy dev bằng `php artisan tm:package`, tải file zip lên, trỏ tên miền vào `public/`, mở trang web và làm theo trình cài đặt. Hướng dẫn từng bước: [docs/INSTALL.md](docs/INSTALL.md).

### Kiểm tra

```bash
composer test        # lint, PHPStan, test PHP
npm test             # test của phần giao diện
npm run types:check  # kiểm kiểu TypeScript
```

Nối AI agent sau khi cài: xem [docs/MCP.md](docs/MCP.md) (MCP), [docs/API.md](docs/API.md) (REST API), [docs/RUNNER.md](docs/RUNNER.md) (giao việc cho agent trên máy tester). Ba tài liệu này cũng xem được ngay trong app, ở mục Hướng dẫn kết nối.

## Làm tiếp trên máy khác

Mọi ngữ cảnh đều nằm trong repo, kể cả memory của Claude. Trên máy mới, clone hoặc pull repo rồi mở Claude Code trong thư mục repo và hỏi "kế hoạch đến đâu rồi". Trước khi rời một máy, bảo Claude "chuyển máy" để nó ghi lại tiến độ và memory, rồi commit và push.

## Tiến độ

Tiến độ chi tiết theo từng giai đoạn và từng hạng mục chức năng nằm ở trang lộ trình [docs/roadmap.html](docs/roadmap.html). Trang được cập nhật ngay khi bắt đầu hoặc xong một việc.

- Xem trong repo: mở `docs/roadmap.html` bằng trình duyệt.
- Xem trên claude.ai (riêng tư, chỉ chủ tài khoản): <https://claude.ai/artifact/VXg81Z2YLnGNiokg4h4yqA>
