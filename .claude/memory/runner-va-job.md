---
name: runner-va-job
description: Runner và job giao cho agent (giai đoạn 5) - quyết định của Claude chờ người dùng góp ý, cách thử lại từ đầu đến cuối, việc còn thiếu
metadata:
  type: project
---

Làm ngày 22-12-2026. Cách dùng và thiết kế: `docs/RUNNER.md`. Mã runner ở repo skills `D:\ANHTESTER\ClaudeCode\claude-testing-skills-new`, thư mục `scripts/test-management/`.

**Claude tự quyết, người dùng chưa góp ý:**
- Runner mặc định chỉ chủ máy giao việc được, bật dùng chung được. **Why:** agent chạy bằng gói AI cá nhân của chủ máy, Anthropic không cho dùng gói đó chạy việc cho người khác.
- Mỗi job một token riêng mang quyền **người giao**, chỉ ghi vào lần chạy được giao.
- Bỏ công cụ MCP `tm_next_job`, `tm_update_job` của plan gốc: runner là chương trình, gọi REST.
- Chạy lại đúng vài test case (26-12-2026): lần chạy **đã kết thúc vẫn ghi được** từ job, ngày kết thúc giữ nguyên; kết quả cũ còn trong lịch sử. Người dùng yêu cầu chạy lại mục đang mở và "cập nhật trạng thái lại luôn", còn cách không mở lại lần chạy là Claude tự chọn.
- AI giao job được qua MCP / REST (`tm_start_job`): dùng gói AI của chủ máy runner; token của job không giao thêm job.
- Retest xong mà chưa ghi kết quả thì job báo hỏng (`no_result`), không báo xong (25-12-2026).

**Tài khoản AI (29-12-2026):** người dùng hỏi về đăng nhập tài khoản cá nhân, "nối tiếp nhiều tài khoản khi tài khoản đầu hết token", và để Project Manager chọn tài khoản chung hay cá nhân. Đã làm chế độ theo dự án và tự chuyển khi hết hạn mức. Claude tự quyết, chờ góp ý:
- Không xoay vòng nhiều gói cá nhân của cùng một agent. **Why:** điều khoản Anthropic cấm chia sẻ tài khoản và lách biện pháp bảo vệ; không câu nào nói thẳng về xoay vòng nên chọn phía an toàn. Đừng thêm danh sách `CLAUDE_CONFIG_DIR` để xoay vòng.
- Mặc định của ô "Khi tài khoản AI hết hạn mức" là tự chuyển; chế độ mặc định của dự án là cả hai, như trước.
- Chưa chạy thật: hết hạn mức thật rồi chuyển sang Codex hoặc máy dùng API key. Kiểu đăng nhập của Codex đọc theo chữ nó in ra, chưa thử trên máy có Codex.

**Người dùng chốt 26-12-2026:** muốn chạy bằng AI thì bắt buộc có runner đã kết nối; chạy được từng test case, nhóm đã chọn, mục Fail, cả bộ; nhiều nền tảng, môi trường trong một lần. Mobile trên GitHub không chạy với thiết bị trực tiếp mà nối device cloud (BrowserStack, Sauce Labs, Applitools…). Server ở cPanel: trình duyệt mở trên máy có runner, không mở trên cPanel.

**Runner thật trên cổng 8000 (26-12-2026):** dự án CRM có runner `LAPTOP ANHTESTER` (tên người dùng đặt) của tài khoản Admin; token ở `TM_RUNNER_TOKEN` trong `.env` của repo skills `D:\TestingSkills\claude-testing-skills-new`. Người dùng dặn **giữ lại runner và dữ liệu thử để chạy lâu dài**, không dọn. Mở bằng `node scripts/test-management/tm-runner.mjs` ở repo đó. Lần chạy thật đầu tiên: `CRM-R6` / `CRM-J1`, haiku, 50 giây. Chưa chạy thật: chạy lại đúng một mục trong lần chạy đã kết thúc.

**Còn thiếu:** runner trên device cloud, trên Linux không màn hình và test case API chưa chạy thật. Codex và Antigravity chưa chạy thật vì máy này không cài. Máy nào có thì thử trước khi tin.

**Cách thử thật (khoảng 1 phút, tốn hạn mức Claude của người dùng, nên chọn model `haiku`):** app riêng trên SQLite tạm bằng `php -S 127.0.0.1:8011 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` chạy trong `public/`. Cách này nhận được `LARAVEL_STORAGE_PATH` nên không đụng `storage/` của app người dùng, khác `artisan serve` (xem [[chay-app]]). Kèm một trang web giả và bản sao repo skills trong thư mục tạm. Retest và review đã chạy thật 25-12-2026 với haiku (mỗi job 1 đến 1,5 phút): dữ liệu thử là dự án mẫu (`DemoProject::create`) trên SQLite tạm; dự án này có thư mục hệ thống nên khai `TM_RUNNER_TOKEN_DEMO` và mở runner bằng `--system _demo`. Mở runner từ phiên Claude Code thì gỡ hết biến `CLAUDE*`, `ANTHROPIC*` trước. Cài sẵn đáp án (một bug đã sửa, một bug còn lỗi) và **đọc bug sau khi chạy**, đừng tin chữ "xong" của job. Thử bằng haiku vì model yếu dễ lộ câu lệnh viết chưa rõ. Agent mở cửa sổ Chrome thật: **báo người dùng trước**, họ đã hỏi "Cái gì đây??" khi thấy cửa sổ lạ.

**Runner thật trên máy Mac (27-12-2026):** bản Docker cổng 8080, dự án CRM có runner `MacBook`, token ở `TM_RUNNER_TOKEN` trong `.env` của `~/AnhTester/ClaudeCode/claude-testing-skills-new`. Claude Code chạy xong CRM-J1 (2 test case, 1 phút 41 giây, có ảnh và video); bấm Dừng CRM-J2 thì tắt sạch trong khoảng 5 giây. Mở runner từ phiên Claude Code thì dùng môi trường sạch (`env -i` kèm `HOME`, `PATH`…) để agent không nhận biến của phiên. Trên Mac mở bằng `caffeinate -di` kẻo máy ngủ.
