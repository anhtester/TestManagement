# TestManagement

Hệ thống quản lý test case tự host, tích hợp với AI agent (Claude Code, Codex, Antigravity) thông qua bộ skills kiểm thử `claude-testing-skills-new`.

**Trạng thái:** đã xong giai đoạn 1 đến 6, đang làm giai đoạn 7 (mở rộng) và 8 (tính năng làm thêm). Đã dùng được:

| Mảng | Có gì |
|---|---|
| Tài sản kiểm thử | Requirement, test case, kho Tài liệu, change request; nhập và xuất Markdown, Excel, cả dự án bằng một file zip |
| Công việc | Ticket (Epic, User Story, Task, Subtask, Bug), Kanban, Backlog, comment, thông báo trong app, email, Telegram, Slack |
| Chạy test | Lần chạy, evidence, bug, kết quả automation và report Allure từ CI, tự lấy kết quả từ GitHub Actions, GitLab CI |
| Kế hoạch, báo cáo | Mốc release, bộ test, checklist, truy vết, go / no-go, rủi ro, xu hướng lỗi, chọn test |
| AI | REST API, MCP, runner giao việc cho agent trên máy tester, Chat AI qua GitHub Actions, đồng bộ hai chiều với repo skills |
| Kết nối | Đồng bộ ticket hai chiều với issue của Jira, GitLab, GitHub (tuỳ chọn) |
| Quản trị | Vai trò và quyền, đăng nhập Google / Microsoft / GitHub / GitLab, nhật ký, thùng rác, sao lưu và khôi phục, nâng cấp trên web, dữ liệu mẫu |

- Kế hoạch đầy đủ: [docs/PLAN.md](docs/PLAN.md)
- Gửi kết quả automation, đồng bộ tài liệu từ máy tester bằng lệnh `tm`: [docs/CLI.md](docs/CLI.md)
- Giao việc cho AI agent: [docs/RUNNER.md](docs/RUNNER.md) · nối agent qua MCP: [docs/MCP.md](docs/MCP.md) · Chat AI: [docs/AI-CHAT.md](docs/AI-CHAT.md) · REST API: [docs/API.md](docs/API.md), [OpenAPI](docs/openapi.json)
- Lỗi đã biết của hệ thống: [docs/BUGS.md](docs/BUGS.md)
- Mockup giao diện: [design/mockup/](design/mockup/README.md)
- Ngữ cảnh cho Claude Code: [CLAUDE.md](CLAUDE.md), cùng rule, skill và memory trong [.claude/](.claude/)

## Cài đặt

**Chạy trên máy Windows của mình:** lấy [gói zip cho máy cá nhân](#gói-zip-cho-máy-cá-nhân) hoặc clone repo về, rồi bấm đúp `install.bat`. Máy chưa có PHP, MySQL thì bộ cài tự tải; xem [docs/INSTALL-WINDOWS.md](docs/INSTALL-WINDOWS.md).

**Chạy trên máy Mac (hoặc Linux):** cài [Docker Desktop](https://www.docker.com/products/docker-desktop/) trước, lấy gói zip hoặc clone repo về, rồi bấm đúp `install.command` (Linux: `docker compose up -d --build`); xem [docs/INSTALL-DOCKER.md](docs/INSTALL-DOCKER.md). Windows có Docker cũng dùng được cách này.

### Gói zip cho máy cá nhân

Để gửi cho người không có quyền vào repo: một file dùng chung cho Windows và Mac, bên trong có `DOC-TRUOC.txt` chỉ từng bước. Gói không có ghi chú làm việc, kế hoạch, lộ trình; vẫn có mã nguồn của app. Tạo ở máy phát triển:

```bash
php artisan tm:package --desktop
```

File ra ở `dist/testmanagement-windows-mac-<ngày>-<mã commit>.zip`. Gói này không dùng cho hosting; hosting dùng gói ở Cách 1.

### Lên server, hoặc để phát triển

Chọn một trong ba cách:

| Cách | Dùng khi | Server cần |
|---|---|---|
| **[Gói zip](#cách-1-gói-zip-nhanh-nhất)** (nên dùng) | Đưa lên hosting cPanel, hoặc server không có Composer / Node | PHP, MySQL |
| [Từ mã nguồn lên server](#cách-2-từ-mã-nguồn-lên-server) | VPS, muốn cập nhật bằng `git pull` | Thêm Composer |
| [Trên máy để phát triển](#cách-3-trên-máy-để-phát-triển) | Sửa mã, chạy thử | Thêm Composer, Node |

### Yêu cầu

| Thành phần | Phiên bản |
|---|---|
| [PHP](https://www.php.net/downloads.php) | 8.4 trở lên, có extension `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `dom`, `simplexml`, `ctype`, `tokenizer` và băm được mật khẩu Argon2id. Trang Cài đặt tự kiểm tra và báo mục thiếu |
| [Composer](https://getcomposer.org/download/) | 2 (gói zip không cần trên server) |
| [Node.js](https://nodejs.org/en/download) | 24.11 trở lên, hoặc 22.18 trở lên của nhánh 22 (chỉ để build giao diện ở máy dev; server không cần) |
| Cơ sở dữ liệu | [MySQL 8](https://dev.mysql.com/downloads/mysql/) hoặc [MariaDB 10.6](https://mariadb.org/download/) trở lên. Chạy thử nhanh có thể dùng SQLite |

Chạy được trên cPanel shared hosting (chỉ cần PHP, MySQL) lẫn VPS, cùng một mã nguồn, khác nhau ở file `.env`. Cron không bắt buộc: không có thì việc nền tự chạy khi có người mở hệ thống.

### Cách 1: gói zip (nhanh nhất)

Gói đã có sẵn thư viện và giao diện, cài bằng trình cài đặt trên web, không gõ lệnh nào trên server.

1. **Tạo gói** ở máy đã [cài để phát triển](#cách-3-trên-máy-để-phát-triển) (máy này cần Composer và Node):

   ```bash
   npm run build
   php artisan tm:package
   ```

   File `dist/testmanagement-<ngày>-<mã commit>.zip` khoảng 13 MB. Composer không nằm trong PATH thì chỉ rõ: `php artisan tm:package --composer="php C:/composer/composer.phar"`.

2. **Tạo database trống** (MySQL / MariaDB) và một user có toàn quyền trên database đó.
3. **Tải file zip lên server và giải nén** vào thư mục ngoài webroot, ví dụ `/home/<user>/testmanagement`.
4. **Trỏ tên miền vào thư mục `public/`** của gói. Hosting không cho đổi thì giải nén thẳng vào `public_html`, file `.htaccess` có sẵn sẽ lo phần còn lại.
5. **Mở tên miền trên trình duyệt**: trang Cài đặt tự kiểm tra máy chủ, rồi hỏi thông tin database và tài khoản Admin. Bấm **Cài đặt** là xong; file `.env` và khoá ứng dụng được tạo tự động.
6. **Thêm cron mỗi phút (không bắt buộc)** để việc nền chạy cả lúc không ai mở hệ thống: dòng lệnh có sẵn ở **Quản trị → Chạy nền**.

Từng bước trên cPanel: [docs/INSTALL.md](docs/INSTALL.md).

**Nâng cấp lên bản mới**, không phải gõ lệnh:

1. Giải nén gói mới đè lên thư mục cũ, giữ nguyên `.env` và `storage/`.
2. Mở hệ thống. Bản mới có đổi cơ sở dữ liệu thì mọi trang chuyển sang **Cần nâng cấp cơ sở dữ liệu**; Admin đăng nhập rồi bấm **Nâng cấp ngay**.

Hệ thống tự sao lưu trước, nâng cấp lỗi thì tự trả dữ liệu về như cũ. Trong lúc chờ Admin bấm, người khác, API và MCP tạm thời không dùng được.

**Khôi phục dữ liệu**: **Quản trị → Sao lưu dữ liệu** → **Khôi phục** ở bản muốn quay về. Cách này ghi đè dữ liệu của mọi dự án; file đính kèm không nằm trong bản sao lưu.

### Cách 2: từ mã nguồn lên server

1. Build giao diện trên máy mình (`npm run build`) rồi đưa cả thư mục lên server, gồm `public/build`. Server không cần Node.
2. Trên server: `composer install --no-dev --optimize-autoloader`, tạo `.env` với `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` là tên miền thật, rồi chạy `php artisan key:generate` và `php artisan migrate --force`.
3. Trỏ document root của tên miền vào thư mục `public/`. Tệp tải lên nằm trong `storage/`, ngoài webroot, và chỉ phục vụ qua đường dẫn có chữ ký.
4. Tạo cron chạy mỗi phút (nên có) để gửi thông báo, lấy kết quả GitHub, đọc trả lời của Chat AI, dọn thùng rác quá 30 ngày cả khi không ai mở hệ thống:

   ```bash
   * * * * * cd /đường/dẫn/TestManagement && php artisan schedule:run >> /dev/null 2>&1
   ```

5. Tạo Admin hệ thống đầu tiên (app không có trang đăng ký công khai, mọi người khác vào bằng lời mời):

   ```bash
   php artisan tm:admin admin@congty.vn "Tên của bạn"
   ```

   Lệnh in mật khẩu tạm một lần; đăng nhập rồi đổi ở Cài đặt → Bảo mật, sau đó vào Quản trị → Người dùng để mời người khác. Chạy lại với email đã có thì tài khoản đó được nâng lên Admin.
6. Sau mỗi lần cập nhật mã: `composer install --no-dev`, `php artisan optimize`, rồi `php artisan migrate --force`; bỏ qua lệnh cuối cũng được, Admin mở web sẽ có nút **Nâng cấp ngay**, kèm tự sao lưu.

### Cách 3: trên máy để phát triển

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

5. Tạo tài khoản và dự án thử (chỉ dùng trên máy dev, không chạy trên server thật):

   ```bash
   php artisan db:seed
   ```

   Có sẵn dự án mẫu `CRM` và ba tài khoản `admin@example.com` (Admin hệ thống), `pm@example.com` (Project Manager), `qa@example.com` (QA). Mật khẩu ghi trong `database/seeders/DatabaseSeeder.php`. Muốn một dự án có đủ dữ liệu để xem thử thì vào **Quản trị → Dọn dẹp dữ liệu** bấm tạo dữ liệu mẫu.

6. Chạy app:

   ```bash
   composer dev
   ```

   Lệnh này bật server PHP và Vite (giao diện tự tải lại khi sửa mã). Mở `http://127.0.0.1:8000`. Chỉ cần server PHP thì dùng `php artisan serve`.

   Việc chạy nền (tự lấy kết quả GitHub, gửi thông báo, dọn thùng rác) tự chạy khi có người mở hệ thống; xem ở **Quản trị → Chạy nền**. Kéo mã mới về mà có migration thì app chuyển sang trang Nâng cấp cho tới khi bấm nút hoặc chạy `php artisan migrate`.

### Kiểm tra

```bash
node tools/test.cjs smoke      # luồng chính: test PHP và giao diện, khoảng 1 phút
node tools/test.cjs changed    # test của phần đang sửa
node tools/test.cjs all code   # toàn bộ test PHP, PHPStan, lint, TypeScript như GitHub Actions
```

Chạy `node tools/test.cjs` để xem các nhóm test theo tính năng. Phần giao diện cần [Google Chrome](https://www.google.com/chrome/) và `npm i -g playwright`. Trong Claude Code thì nói "chạy test".

Nối AI agent sau khi cài: xem [docs/MCP.md](docs/MCP.md) (MCP), [docs/API.md](docs/API.md) (REST API), [docs/CLI.md](docs/CLI.md) (lệnh `tm`), [docs/RUNNER.md](docs/RUNNER.md) (giao việc cho agent trên máy tester). Bốn tài liệu này cũng xem được ngay trong app, ở mục Hướng dẫn kết nối.

## Làm tiếp trên máy khác

Mọi ngữ cảnh đều nằm trong repo, kể cả memory của Claude. Trên máy mới, clone hoặc pull repo rồi mở Claude Code trong thư mục repo và hỏi "kế hoạch đến đâu rồi". Trước khi rời một máy, bảo Claude "chuyển máy" để nó ghi lại tiến độ và memory, rồi commit và push.

## Tiến độ

Tiến độ chi tiết theo từng giai đoạn và từng hạng mục chức năng nằm ở trang lộ trình [docs/roadmap.html](docs/roadmap.html). Trang được cập nhật ngay khi bắt đầu hoặc xong một việc.

- Xem trong repo: mở `docs/roadmap.html` bằng trình duyệt.
