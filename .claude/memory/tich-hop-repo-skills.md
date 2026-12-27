---
name: tich-hop-repo-skills
description: Mọi dữ liệu, tính năng phải đi qua đường tích hợp giữa UI hệ thống và repo skills ở máy local (token, tm sync push / pull, REST, MCP), không ghi thẳng database; trang Chat AI đi qua GitHub Actions (đã làm 22-12-2026)
metadata:
  type: feedback
---

Người dùng nhấn mạnh ngày 22-12-2026: "Tinh thần của cả hệ thống là phải integration được giữa UI hệ thống và repo source skill AI ở máy local".

Nhắc lại ngày 23-12-2026: tiêu chí của hệ thống là **làm việc cùng AI, đồng bộ liên tục, chạy liên tục**, "chứ không phải thao tác thủ công như Jira". Câu chuyện người dùng: app chạy trên cPanel, cầm điện thoại ra lệnh cho Claude / Codex làm việc (cả coding) trên repo GitHub, kết quả báo trong khung chat và tự về hệ thống. Thiết kế tính năng mới thì hỏi trước: bước nào còn phải bấm tay, AI hay việc chạy nền làm thay được không.

Nhắc lại ngày 25-12-2026: "tiêu chí cả hệ thống vẫn là làm việc với AI > tự động integration chứ không thao tác tay nhiều"; "chỗ chức năng sync data, import, export rất quan trọng". Hình dung của người dùng: repo skills và repo code automation do AI làm rồi đẩy lên GitHub; hệ thống này là **nơi lưu và hiện lại kết quả**, tự đồng bộ, **không sai lệch số liệu**. Sửa gì chạm tới đồng bộ, nhập, xuất thì chạy test nhóm đó và đối chiếu số đếm với repo. Hệ thống sẽ được share cho học viên, mỗi người tuỳ biến repo skills theo cách riêng: đừng giả định file luôn đúng mẫu gốc.

**Đối chiếu số liệu 25-12-2026** bằng bộ đếm viết riêng (không dùng mã của app): CRM 180 TC, 232 REQ, 5 lần chạy, 6 bug; BK 561 TC, 415 REQ, 2 lần chạy, 4 bug; khớp hết, kể cả nội dung test case và kết quả từng test case của từng lần chạy.

**Repo skills tuỳ biến, đã thử 25-12-2026** với 14 file mẫu. Nhận được: đổi tên cột sang chữ phổ biến VI / EN, bỏ cột phụ, thêm cột riêng, module mới. Chưa nhận: mã không theo dạng `<DỰ_ÁN>_<MODULE>_TC_nnn` / `REQ-<MODULE>-nn`, test case viết theo đề mục thay vì bảng, nền tảng ngoài web / mobile / api, priority `P1`. Tên cột mới phải sửa `config/formats.php` trên máy chủ. Đã đề xuất làm màn khai định dạng riêng từng dự án, chờ người dùng chọn.

**Why:** TestManagement là tầng quản lý phía trên repo skills; giá trị nằm ở vòng khép kín repo ↔ web. Dữ liệu nhét thẳng vào database thì không chứng minh được vòng đó chạy.

**How to apply:**
- Dựng dữ liệu, thử tính năng thì đi đường người dùng thật: token dự án trong `.env` của repo skills, `tm sync push` / `tm sync pull`, REST API, MCP, màn Nhập dữ liệu. Chỉ phần chưa có API mới làm bằng lệnh artisan (`tm:demo-data plans`). Cách dựng: [[chay-app]].
- Tính năng mới phải nghĩ cả hai chiều: web sửa thì về được repo (`tm sync pull`), repo đổi thì lên được web.
- Thử `tm sync pull` trên **bản sao** repo skills trong thư mục tạm, không ghi vào `docs/` thật; xong thì trả mục đã sửa trên web về như cũ.

**Chat AI (người dùng chốt "Làm theo đề xuất" 22-12-2026, đã làm):** chat trên web → issue / comment `@claude` trên repo skills → workflow `claude.yml` chạy Claude Code trên GitHub Actions → `tm sync push` về hệ thống. Thiết kế ở `docs/PLAN.md` mục 6.5, hướng dẫn `docs/AI-CHAT.md`.
- Repo skills `anhtester/claude-testing-skills-new` là **private**. **Đã chạy thật 22-12-2026** từ dự án BK (port 8000): secret `CLAUDE_CODE_OAUTH_TOKEN` và token GitHub do người dùng tự nhập; lệnh chỉ đọc mở issue #1, workflow chạy ~1m20s, trang tự hiện "Đã trả lời", số đếm của agent khớp database (561 TC, 104 @Smoke). Cùng ngày chạy đủ luồng có sửa file (issue #2): agent thêm `BK_AUTH_TC_211` trên nhánh `claude/issue-2-…`, bước `tm sync push` qua tunnel cloudflared đưa 1 TC mới về BK; tunnel đã tắt, secret `TM_URL` còn trỏ địa chỉ tunnel cũ (bước đẩy về sẽ lỗi tới khi có địa chỉ thật). Mỗi lần chạy claude-code-action ghi giá quy đổi API (0,40–0,58 USD); người dùng dùng gói subscription nên chỉ tính vào hạn mức, không nói theo USD. Claude in Chrome trên máy này hay mất kết nối: mở trang GitHub cho người dùng bằng `Start-Process <url>` (trình duyệt mặc định đã đăng nhập). Bước đẩy về cần `TM_URL` mở được từ Internet: app ở `localhost` thì phải có tunnel (máy có sẵn `ngrok`, `cloudflared`), hỏi người dùng trước khi mở ra ngoài.
- **Repo code và tự đưa bản sửa web về repo (người dùng giao 23-12-2026, "2 mục này làm luôn", đã làm):** thiết kế ở `docs/PLAN.md` mục 6.5. Mới thử với GitHub giả và bản sao repo skills; chưa chạy trên GitHub thật vì cần người dùng nhập token, secret (danh sách ở mục "Chạy thật Chat AI…" trên trang lộ trình). Không tự chép workflow vào repo dạy học của người dùng khi chưa được bảo. Quyết định của Claude chờ góp ý: repo skills đã nối thì đồng bộ web → repo mặc định tắt; workflow push thẳng vào `main`, không qua PR.
- **Repo thử cho repo code là `anhtester/tm-test`** (riêng tư, 27-12-2026): có mã mẫu, `npm test` và workflow `claude.yml` chép từ `docs/AI-CHAT.md`. **Đã chạy thật 27-12-2026** từ dự án CRM cổng 8000 tới khi mở PR (issue #11, PR #12). Bài học: claude-code-action có thể ghi "Hoàn thành" vài giây trước dòng "Claude finished", chỉ tin dòng đó; chép workflow từ tài liệu thì đừng cắt bằng dấu ``` vì trong script cũng có.
- Codex chưa nối vào Chat AI: `openai/codex-action` không tự trả lời issue hay đẩy nhánh như claude-code-action, và cần API key.
- Thử giao diện không đụng GitHub thật: máy chủ GitHub giả (`php -S` một router nhỏ) và chạy app ở cổng khác với biến `GITHUB_API_URL` trỏ tới nó.

**Bốn repo skills ở `D:\TestingSkills` (27-12-2026):** `claude-testing-skills-new` là bản chính; `claude-testing-skills`, `codex-testing-skills`, `antigravity-testing-skills` nhận cùng nội dung khi người dùng nói "port sang 3 repo còn lại" (`playwright-typescript-framework-ai` là khung automation, không tính). Câu chữ gần như giống nhau, khác chỗ đặt file: Codex ở `.agents/skills/` không có tiền tố `skills-`, Antigravity để workflow trong `references/`, quy tắc chung ở `.agents/rules/docs_structure_rules.md`. Đã port: Nhật ký Thay đổi ghi `DD-MM-YYYY HH:MM:SS` (người dùng muốn có cả giây), dòng cũ giữ nguyên. Trước khi port phải `git fetch`: hai repo Codex, Antigravity từng có commit mới từ máy khác.
