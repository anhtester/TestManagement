---
name: cai-docker
description: Cài bằng Docker cho macOS (người dùng chọn 25-12-2026 thay cho bộ cài Homebrew, "yêu cầu cài docker trước"); cách thử, phần chưa thử
metadata:
  type: project
---

Người dùng yêu cầu bộ cài macOS ngày 25-12-2026, rồi chọn Docker cho đơn giản: "Phức tạp không, có thể dùng docker cho tiện không / Khi ấy yêu cầu cài docker trước". Bản viết bằng Homebrew đã bỏ, đừng làm lại.

**Claude tự chọn, chờ góp ý:** không có file bấm đúp, chỉ một lệnh `docker compose up -d --build`; chỉ mở cho `127.0.0.1`; dữ liệu nằm trong volume; mật khẩu cơ sở dữ liệu tạo ngẫu nhiên, nằm ở volume `secrets`.

**How to apply:**
- Sửa `Dockerfile`, `compose.yaml`, `docker/` thì đẩy lên nhánh `docker-…` trước: workflow `docker` chạy `docker/smoke.sh` (cài, tạo Admin, đăng nhập, tắt hẳn rồi bật lại) trên chip Intel và ARM. Đạt mới đưa vào `main`.
- `.dockerignore` không được loại `design/ui-kit` (CSS của app lấy từ đó) và `docs/` (trang Hướng dẫn đọc từ đó).
- `/var/www/html` của image php để quyền 1777, `.env` lại là lối tắt sang volume: Linux chặn Apache đi theo, `file_exists` sai nên `public/index.php` ghi đè `.env` mỗi lần mở trang (lỗi 419 ở trang cài đặt, 25-12-2026). `Dockerfile` đổi quyền thư mục về 755; đừng bỏ dòng đó.
- Đã chạy thật ngày 25-12-2026 trên Windows 11 với Docker Desktop (cài kiểu All-users, WSL 2, phải khởi động lại máy): dựng lần đầu khoảng 2 phút rưỡi, `docker/smoke.sh` đạt. Chạy bài thử trên Windows cần có lệnh `python3`.
- Người dùng xem app cả ở bản Docker cổng 8080 (dự án DEMO), không chỉ cổng 8000. Mã nằm sẵn trong image nên push hay `npm run build` không đổi bản này (25-12-2026 người dùng hỏi "Code bên Docker sao chưa thấy cập nhật"). Nguồn của nó ở `D:\ANHTESTER\tm-docker` (người dùng đồng ý chuyển tới đây 25-12-2026): vào đó chạy `git pull --ff-only` rồi `docker compose up -d --build`. Cổng 8080 ghi trong `.env` của thư mục này (`TM_PORT=8080`, chỉ Docker Compose đọc); mất file đó là nhảy về cổng 8000, trùng app đang chạy.
- **Sửa app xong, push xong là Claude tự cập nhật luôn bản Docker này rồi kiểm tra trang mở được**, không đưa lệnh cho người dùng chạy tay (người dùng nhắc 25-12-2026: "bạn chạy cho tôi luôn chứ sao tôi chạy tay").
- **Hai bản Docker trên máy này (từ 26-12-2026)**, chung mã và image ở `D:\ANHTESTER\tm-docker`, kho dữ liệu riêng: cổng **8080** (project `testmanagement`, dự án DEMO, file `.env`) và cổng **8000** (project `tmcrm`, dữ liệu CRM + BK của người dùng, file `.env.crm`). Người dùng yêu cầu "cho cổng 8000 chạy trên Docker luôn" vì nhanh hơn khoảng 10 lần.
- Cập nhật cả hai sau mỗi lần push: `git pull --ff-only`, `docker compose up -d --build`, rồi `docker compose --env-file .env.crm up -d`. Thiếu `--env-file .env.crm` là chạm nhầm bản 8080. `npm run build` ở repo không còn đổi cổng 8000.
- MySQL của WAMP (`testmanagement`) là bản cũ lúc chuyển, giữ để phòng hờ và để thử mã trước khi push; không phải dữ liệu đang dùng.
- Chuyển dữ liệu từ MySQL trên máy sang Docker: giữ `APP_KEY` cũ (token mã hoá), để web tạo khung `storage` trước rồi mới chép file, và dùng bản sao lưu tạo từ 26-12-2026 (bản cũ hơn lệch giờ, docs/BUGS.md L-67).
- Cài từ đầu kèm dữ liệu mẫu mất khoảng 58 giây ở bước Cài đặt (26-12-2026), dễ vượt giới hạn thời gian của hosting: chưa xem.
- **Đồng hồ Docker chạy giờ Việt Nam** (người dùng yêu cầu 26-12-2026), biến `TM_TZ`. App vẫn ghi giờ UTC; `.env` trong volume có `DB_TIMEZONE=+00:00` để kết nối không theo giờ của MariaDB. Đừng bỏ biến đó: thiếu là mọi mốc giờ nhảy 7 tiếng.
- Chưa thử: máy Mac thật.

Liên quan: [[cai-dat-windows]].
