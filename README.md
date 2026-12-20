# TestManagement

Hệ thống quản lý test case tự host, tích hợp với AI agent (Claude Code, Codex, Antigravity) thông qua bộ skills kiểm thử `claude-testing-skills-new`.

**Trạng thái:** đang ở bước lập kế hoạch và thiết kế giao diện, chưa có mã nguồn.

- Kế hoạch đầy đủ: [docs/PLAN.md](docs/PLAN.md)
- Mockup giao diện: [design/mockup/](design/mockup/README.md)
- Ngữ cảnh cho Claude Code: [CLAUDE.md](CLAUDE.md), cùng rule, skill và memory trong [.claude/](.claude/)

## Làm tiếp trên máy khác

Mọi ngữ cảnh đều nằm trong repo, kể cả memory của Claude. Trên máy mới, clone hoặc pull repo rồi mở Claude Code trong thư mục repo và hỏi "kế hoạch đến đâu rồi". Trước khi rời một máy, bảo Claude "chuyển máy" để nó ghi lại tiến độ và memory, rồi commit và push.

## Tiến độ

Cập nhật 20-12-2026.

Đã xong:

- [x] Kế hoạch: phạm vi, 12 hạng mục chức năng, kiến trúc Runner + MCP, công nghệ, môi trường chạy, bảo mật, lộ trình 6 giai đoạn
- [x] Chọn thư viện backend và frontend
- [x] Mockup 3 màn hình chính: kho test case, chạy test, tổng quan (có chế độ sáng và tối)
- [x] Ngữ cảnh cho Claude Code nằm trong repo: `CLAUDE.md`, 6 rule, 3 skill (`tien-do`, `mockup`, `chuyen-may`), memory dự án
- [x] Duyệt hướng giao diện của mockup. Bổ sung 3 yêu cầu bắt buộc: chuyển sáng / tối, tuỳ biến màu sidebar trái, tone màu và kích cỡ đồng nhất theo UI Kit (mục 7.3 của plan)

Việc tiếp theo:

- [ ] UI Kit: bảng design token (màu sáng / tối, token riêng cho sidebar, cỡ chữ, khoảng cách, bo góc, kích thước control) và các component chuẩn; có mockup trang UI Kit, nút chuyển sáng / tối và bộ chọn màu sidebar
- [ ] Mockup các màn còn lại theo UI Kit: requirements, bug, truy vết, runner, kế hoạch
- [ ] Giai đoạn 0: chốt schema cơ sở dữ liệu, hợp đồng ID, định dạng JSON giữa CLI và server
- [ ] Xác minh 4 điểm ở mục 11 của plan (Antigravity headless, xác thực `claude -p`, gói MCP cho Laravel, giới hạn tải lên của hosting)
