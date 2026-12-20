# TestManagement

Hệ thống quản lý test case tự host, tích hợp với AI agent (Claude Code, Codex, Antigravity) thông qua bộ skills kiểm thử `claude-testing-skills-new`.

**Trạng thái:** đang ở bước lập kế hoạch và thiết kế giao diện, chưa có mã nguồn.

- Kế hoạch đầy đủ: [docs/PLAN.md](docs/PLAN.md)
- Mockup giao diện: [design/mockup/](design/mockup/README.md)

## Tiến độ

Cập nhật 20-12-2026.

Đã xong:

- [x] Kế hoạch: phạm vi, 12 hạng mục chức năng, kiến trúc Runner + MCP, công nghệ, môi trường chạy, bảo mật, lộ trình 6 giai đoạn
- [x] Chọn thư viện backend và frontend
- [x] Mockup 3 màn hình chính: kho test case, chạy test, tổng quan (có chế độ sáng và tối)

Việc tiếp theo:

- [ ] Duyệt hướng giao diện của mockup
- [ ] Mockup các màn còn lại: requirements, bug, truy vết, runner, kế hoạch
- [ ] Giai đoạn 0: chốt schema cơ sở dữ liệu, hợp đồng ID, định dạng JSON giữa CLI và server
- [ ] Xác minh 4 điểm ở mục 11 của plan (Antigravity headless, xác thực `claude -p`, gói MCP cho Laravel, giới hạn tải lên của hosting)
