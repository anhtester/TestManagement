---
name: chay-app
description: Cách chạy và kiểm tra app Laravel trên máy này — PATH PHP hỏng, database MySQL testmanagement đã migrate, chạy thử bằng SQLite tạm, bộ dò cả app
metadata:
  type: project
---

App dựng ngày 20/21-12-2026 ở gốc repo (Laravel 13.48, PHP 8.4, Inertia 3, React 19, Vite+ `vp`).

- **Chạy test bằng `node tools/test.cjs`** (tự tìm PHP, chia tiến trình), xem skill `chay-test`.
- **PATH PHP của máy hỏng**: trỏ vào `php8.4.22` đã gỡ. Mọi lệnh `php`, `composer`, `npm run build` (Wayfinder gọi PHP) chạy kèm `export PATH="/c/wamp64/bin/php/php8.4.27.1:$PATH"`. Composer: `php /c/composer/composer.phar`. Đã đề xuất người dùng sửa PATH, chưa sửa.
- **MySQL 8.4 của WAMP** là CSDL người dùng chọn (`.env`: `testmanagement`, root, không mật khẩu). Ngày 21-12-2026 đã tạo database `testmanagement` (utf8mb4_unicode_ci), migrate và seed 3 tài khoản test. Cách bật MySQL khi không có quyền admin: [[tu-bat-moi-truong]].
- Không có MySQL thì chạy thử bằng SQLite tạm, ghi đè biến môi trường cho riêng phiên đó (không sửa `.env`): `DB_CONNECTION=sqlite DB_DATABASE=<file tạm> SESSION_DRIVER=file CACHE_STORE=file php artisan migrate --seed` rồi `php artisan serve` cùng biến đó.
- Test: `php artisan test` (SQLite trong bộ nhớ theo `phpunit.xml`), 235 test đạt ngày 21-12-2026; chạy với `XDEBUG_MODE=off` và chia phần song song. Các file dùng `Storage::fake('local')` phải nằm **chung một tiến trình**, vì chung thư mục tạm.
- **Test chạy SQLite không bắt được lỗi quá độ dài cột của MySQL** (23-12-2026: tạo dữ liệu mẫu đạt hết test nhưng hỏng trên MySQL). Phần ghi nhiều loại dữ liệu thì thử thêm một lần trên bản sao MySQL (`mysqldump` ra database tạm, `LARAVEL_STORAGE_PATH` riêng, xong thì xoá), không thử trên `testmanagement`.
- Kiểm giao diện cả app: `tools/ui-scan-app.js` chạy qua `browser_run_code_unsafe` với `filename`. Playwright MCP chỉ đọc file trong repo hoặc `AppData/Local/playwright-mcp-output`, không đọc được scratchpad.
- **Có migration mới thì chạy `php artisan migrate --force` trên MySQL local cùng lúc với sửa mã** khi người dùng đang mở app: ngày 21-12-2026 sửa mã trước, migrate sau làm người dùng gặp lỗi 500 trên mọi trang.
- Kiểm giao diện khi người dùng đang xem app: chạy server riêng trên SQLite tạm và mở trình duyệt ẩn (`browserType().launch({ headless: true, channel: 'chrome' })`; bản Chromium ẩn của Playwright trên máy này thiếu file) trong `browser_run_code_unsafe`, không đụng cửa sổ và dữ liệu của họ. Cửa sổ Playwright giữ hộp chọn file lại, người dùng thử tải ảnh thì dùng trình duyệt của họ.
- **Tắt Xdebug khi chạy app**: PHP của WAMP bật sẵn Xdebug (`mode=develop`) làm app chậm khoảng 20 lần (nhập 1.000 mục 21 giây còn 2 giây). Chạy `XDEBUG_MODE=off php artisan serve …`.
- **Dữ liệu thử CRM + BK (22-12-2026, người dùng: "phải integration được giữa UI hệ thống và repo source skill AI ở máy local")**: đi đúng đường tích hợp, không ghi thẳng database. `php artisan tm:demo-data setup <repo skills>` (tài khoản admin / pm / qa / dev / ba, dự án CRM và BK, token tin cậy ghi vào `.env` của repo skills) → ở repo skills `node scripts/test-management/tm.mjs sync push` → 16 test case BK có mật khẩu giả nhập lại trên màn Nhập dữ liệu và tích xác nhận → `php artisan tm:demo-data plans` (mốc Release 1.0, nhãn, môi trường). Ticket Epic / Task / Subtask, comment, lần chạy tay dở, automation JUnit: gọi REST API bằng token đó (script tạm, không commit). Kết quả: CRM 232 REQ, 180 TC; BK 415 REQ, 561 TC.
- **Thử gói cài đặt cPanel (22-12-2026)**: người dùng dặn "tách source ra folder mới sau đó chạy cài với Database mới", cài vào MySQL local bằng root. Cách làm: `php artisan tm:package --composer="php C:/composer/composer.phar"` → giải nén `dist/*.zip` vào `D:\ANHTESTER\tm-cpanel-test`, database mới `tm_cpanel_test`, chạy `php -S 127.0.0.1:8013 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` trong `public/`, mở trong **context Playwright riêng** (cookie của cổng 8000 và 8013 cùng host sẽ đè nhau). Tài khoản thử ghi trong `TAI-KHOAN-THU.txt` của thư mục đó; thư mục và database này xoá được bất cứ lúc nào.
- **Repo skills trên máy này**: `D:\ANHTESTER\ClaudeCode\claude-testing-skills-new` (commit và push luôn, không hỏi). Lệnh `tm sync push` nằm ở `scripts/test-management/`. Thử nhập thật bằng thư mục `docs` của nó: gốc `docs/` là hệ thống CRM, `_book-api/` là hệ thống BK.
- **App có CSP** (`SecurityHeaders`): chạy bộ dò phải mở ngữ cảnh bằng `newContext({ bypassCSP: true })`. Class `grid` / `flex` của Tailwind đè được `display: none` khai trong `components.css`.
- Thêm route file, middleware hay migration thì tạo đủ file rồi mới nối vào `bootstrap/app.php`: ngày 21-12-2026 nối trước khi có `routes/api.php` làm app người dùng đang mở lỗi trong chốc lát.
- App thử chạy bằng `php -S` **phải thêm `-d variables_order=EGPCS`** thì `LARAVEL_STORAGE_PATH` mới có tác dụng; thiếu là dùng chung `storage/app/private` với app của người dùng (23-12-2026: smoke UI đã xoá mất ảnh đại diện Admin qua `avatars:prune`; `tools/test.cjs` đã sửa và tự dừng nếu kho riêng không được dùng). `php artisan serve` không nhận biến này. `npm run build` thiếu PATH PHP thì hỏng giữa chừng.
- Bẫy đã gặp: component trong `withApp` của `createInertiaApp` (Toaster) nằm ngoài cây Inertia, gọi `usePage` sẽ trắng trang; trang Bảo mật đòi xác nhận mật khẩu trước khi vào; cookie `tm_prefs` được mã hoá nên test phải đọc bằng `getCookie(..., true)`.

Liên quan: [[kiem-tra-giao-dien]], [[huong-giao-dien]].
