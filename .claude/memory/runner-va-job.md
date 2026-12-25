---
name: runner-va-job
description: Runner và job giao cho agent (giai đoạn 5) — quyết định của Claude chờ người dùng góp ý, cách thử lại từ đầu đến cuối, việc còn thiếu
metadata:
  type: project
---

Làm ngày 22-12-2026. Cách dùng và thiết kế: `docs/RUNNER.md`. Mã runner ở repo skills `D:\ANHTESTER\ClaudeCode\claude-testing-skills-new`, thư mục `scripts/test-management/`.

**Claude tự quyết, người dùng chưa góp ý:**
- Runner mặc định chỉ chủ máy giao việc được, bật dùng chung được. **Why:** agent chạy bằng gói AI cá nhân của chủ máy, Anthropic không cho dùng gói đó chạy việc cho người khác.
- Mỗi job một token riêng mang quyền **người giao**, chỉ ghi vào lần chạy được giao.
- Bỏ công cụ MCP `tm_next_job`, `tm_update_job` của plan gốc: runner là chương trình, gọi REST.
- Retest xong mà chưa ghi kết quả thì job báo hỏng (`no_result`), không báo xong (25-12-2026).

**Còn thiếu:** Codex và Antigravity chưa chạy thật vì máy này không cài. Máy nào có thì thử trước khi tin.

**Cách thử thật (khoảng 1 phút, tốn hạn mức Claude của người dùng, nên chọn model `haiku`):** app riêng trên SQLite tạm bằng `php -S 127.0.0.1:8011 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` chạy trong `public/`. Cách này nhận được `LARAVEL_STORAGE_PATH` nên không đụng `storage/` của app người dùng, khác `artisan serve` (xem [[chay-app]]). Kèm một trang web giả và bản sao repo skills trong thư mục tạm. Retest và review đã chạy thật 25-12-2026 với haiku (mỗi job 1 đến 1,5 phút): dữ liệu thử là dự án mẫu (`DemoProject::create`) trên SQLite tạm; dự án này có thư mục hệ thống nên khai `TM_RUNNER_TOKEN_DEMO` và mở runner bằng `--system _demo`. Mở runner từ phiên Claude Code thì gỡ hết biến `CLAUDE*`, `ANTHROPIC*` trước. Cài sẵn đáp án (một bug đã sửa, một bug còn lỗi) và **đọc bug sau khi chạy**, đừng tin chữ "xong" của job. Thử bằng haiku vì model yếu dễ lộ câu lệnh viết chưa rõ. Agent mở cửa sổ Chrome thật: **báo người dùng trước**, họ đã hỏi "Cái gì đây??" khi thấy cửa sổ lạ.
