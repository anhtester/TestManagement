---
name: cai-docker
description: Cài bằng Docker cho macOS (người dùng chọn 25-12-2026 thay cho bộ cài Homebrew, "yêu cầu cài docker trước"); cách thử, phần chưa thử
metadata:
  type: project
---

Người dùng yêu cầu bộ cài macOS ngày 25-12-2026, rồi chọn Docker cho đơn giản: "Phức tạp không, có thể dùng docker cho tiện không / Khi ấy yêu cầu cài docker trước". Bản viết bằng Homebrew đã bỏ, đừng làm lại.

**Claude tự chọn, chờ góp ý:** chỉ mở cho `127.0.0.1`; dữ liệu nằm trong volume; mật khẩu cơ sở dữ liệu tạo ngẫu nhiên, nằm ở volume `secrets`.

**File bấm đúp cho Mac và gói zip** (người dùng yêu cầu 27-12-2026: "Một gói cho Windows và Mac, có file bấm đúp cho Mac, bỏ phần nội bộ"): `php artisan tm:package --desktop`, danh sách file ở `Package::DESKTOP`. Gói để gửi thì tạo sau khi commit, tên file không được có `-dirty`. `install.command` tự gỡ dấu chặn của macOS cho đúng hai file `start.command`, `stop.command` đi kèm. **Chưa thử:** bấm đúp thật trên máy Mac và hộp cảnh báo của macOS với file tải từ mạng.

**How to apply:**
- Cài thử từ gói mà không đụng cổng 8000: giải nén ra `D:\ANHTESTER\<thư mục tạm>`, đặt `COMPOSE_PROJECT_NAME`, `COMPOSE_FILE="compose.yaml;<file đổi image>"`, `TM_PORT`, `TM_NO_BROWSER=1` rồi chạy `./install.command` trong Git Bash. Sửa `tools/mac/tm.sh` thì chạy `bash tools/mac/test.sh` (Docker giả).
- Sửa `Dockerfile`, `compose.yaml`, `docker/` thì đẩy lên nhánh `docker-…` trước: workflow `docker` chạy `docker/smoke.sh` (cài, tạo Admin, đăng nhập, tắt hẳn rồi bật lại) trên chip Intel và ARM. Đạt mới đưa vào `main`.
- `.dockerignore` không được loại `design/ui-kit` (CSS của app lấy từ đó) và `docs/` (trang Hướng dẫn đọc từ đó).
- `/var/www/html` của image php để quyền 1777, `.env` lại là lối tắt sang volume: Linux chặn Apache đi theo, `file_exists` sai nên `public/index.php` ghi đè `.env` mỗi lần mở trang (lỗi 419 ở trang cài đặt, 25-12-2026). `Dockerfile` đổi quyền thư mục về 755; đừng bỏ dòng đó.
- Đã chạy thật ngày 25-12-2026 trên Windows 11 với Docker Desktop (cài kiểu All-users, WSL 2, phải khởi động lại máy): dựng lần đầu khoảng 2 phút rưỡi, `docker/smoke.sh` đạt. Chạy bài thử trên Windows cần có lệnh `python3`.
- Mã nằm sẵn trong image nên push hay `npm run build` không đổi bản Docker (25-12-2026 người dùng hỏi "Code bên Docker sao chưa thấy cập nhật").
- **Sửa app xong, push xong là Claude tự cập nhật luôn bản Docker này rồi kiểm tra trang mở được**, không đưa lệnh cho người dùng chạy tay (người dùng nhắc 25-12-2026: "bạn chạy cho tôi luôn chứ sao tôi chạy tay").
- **Trên máy này chỉ còn một bản Docker: cổng 8000** (project `tmcrm`, dữ liệu CRM + BK của người dùng), mã ở `D:\ANHTESTER\tm-docker`, cấu hình ở file `.env.crm`. Chuyển từ `php artisan serve` sang ngày 26-12-2026 vì nhanh hơn khoảng 10 lần. Bản DEMO cổng 8080 (project `testmanagement`) người dùng cho xoá vĩnh viễn cùng ngày: "sau này chạy lại cài lại mới test sau"; chỉ dựng lại khi được yêu cầu, bằng `docker compose up -d --build` ở thư mục đó.
- Cập nhật sau mỗi lần push: `git pull --ff-only`, rồi `docker compose --env-file .env.crm up -d --build`. **Thiếu `--env-file .env.crm` là dựng ra một bản mới trống ở cổng 8080.** `npm run build` ở repo không đổi cổng 8000.
- MySQL của WAMP (`testmanagement`) là bản cũ lúc chuyển, giữ để phòng hờ và để thử mã trước khi push; không phải dữ liệu đang dùng.
- Chuyển dữ liệu từ MySQL trên máy sang Docker: giữ `APP_KEY` cũ (token mã hoá), để web tạo khung `storage` trước rồi mới chép file, và dùng bản sao lưu tạo từ 26-12-2026 (bản cũ hơn lệch giờ, docs/BUGS.md L-67).
- Bước Cài đặt từng mất 30 đến 58 giây vì tạo bảng, không phải vì dữ liệu mẫu (0,6 giây). Từ 26-12-2026 `MergedBlueprint` gộp lệnh, còn khoảng 7 giây trên MariaDB.
- Thử bản Docker riêng mà không đè image `testmanagement` của cổng 8000: thêm file compose đổi `image` cho cả ba service, đặt `COMPOSE_PROJECT_NAME`, `COMPOSE_FILE`, `TM_PORT` rồi chạy `docker/smoke.sh`.
- **Đồng hồ Docker chạy giờ Việt Nam** (người dùng yêu cầu 26-12-2026), biến `TM_TZ`. App vẫn ghi giờ UTC; `.env` trong volume có `DB_TIMEZONE=+00:00` để kết nối không theo giờ của MariaDB. Đừng bỏ biến đó: thiếu là mọi mốc giờ nhảy 7 tiếng.
- Máy Mac thật (Apple silicon, 27-12-2026): dựng được, trang cài đặt mở được, mọi mục kiểm tra máy chủ đạt. Trên máy này cổng 8000 là `nginx-dev` của người dùng, đừng tắt; TestManagement chạy ở **8080**: `TM_PORT=8080 docker compose up -d --build` ở thư mục repo. Người dùng đã tạo Admin trên bản này; đăng nhập, các trang chung và Quản trị mở được, build lại dữ liệu còn nguyên. Bản này có hai dự án `CRM` và `BK` (thư mục `_book-api`), nhập ngày 27-12-2026 bằng nút Nhập cả dự án từ repo skills ở `~/AnhTester/ClaudeCode/claude-testing-skills-new`. `docker/smoke.sh` đạt trên Mac này (27-12-2026), chạy ở project riêng `tmsmoke`, cổng 8090. Safari thật và runner chạy job thật cũng đã đạt trên Mac này. Chưa thử: Mac chip Intel.
- Thử giao diện bằng nhân Safari: máy Mac có WebKit bản 2287 trong `~/Library/Caches/ms-playwright`, không khớp bản Playwright nào đang cài nên phải mở bằng `executablePath` trỏ tới `pw_run.sh`.
- Máy này không có `node_modules`, PHP chỉ có trong container: kiểm mã bằng ảnh Docker dựng từ tầng `build` của `Dockerfile`, bỏ bước xoá `node_modules`. Chạy PHPUnit cũng vậy: thêm gói dev, gắn `tests/`, `phpunit.xml` và một `.env` chép từ `.env.example` có `APP_KEY` (cả ba bị `.dockerignore` loại; thiếu `.env` thì app chạy tiếng Anh, nhiều test hỏng oan).

Liên quan: [[cai-dat-windows]].
