# TestManagement

Hệ thống quản lý test case tự host, tích hợp với AI agent (Claude Code, Codex, Antigravity) thông qua bộ skills kiểm thử `claude-testing-skills-new`.

**Trạng thái:** đã dùng được: requirement, test case, ticket và Kanban, chạy test, bug, cổng AI (REST, MCP), giao lần chạy cho agent qua runner. Đang ở giai đoạn 6 / 7.

- Kế hoạch đầy đủ: [docs/PLAN.md](docs/PLAN.md)
- Giao việc cho AI agent: [docs/RUNNER.md](docs/RUNNER.md) · nối agent qua MCP: [docs/MCP.md](docs/MCP.md) · REST API: [docs/API.md](docs/API.md)
- Mockup giao diện: [design/mockup/](design/mockup/README.md)
- Ngữ cảnh cho Claude Code: [CLAUDE.md](CLAUDE.md), cùng rule, skill và memory trong [.claude/](.claude/)

## Làm tiếp trên máy khác

Mọi ngữ cảnh đều nằm trong repo, kể cả memory của Claude. Trên máy mới, clone hoặc pull repo rồi mở Claude Code trong thư mục repo và hỏi "kế hoạch đến đâu rồi". Trước khi rời một máy, bảo Claude "chuyển máy" để nó ghi lại tiến độ và memory, rồi commit và push.

## Tiến độ

Tiến độ chi tiết theo từng giai đoạn và từng hạng mục chức năng nằm ở trang lộ trình [docs/roadmap.html](docs/roadmap.html). Trang được cập nhật ngay khi bắt đầu hoặc xong một việc.

- Xem trong repo: mở `docs/roadmap.html` bằng trình duyệt.
- Xem trên claude.ai (riêng tư, chỉ chủ tài khoản): <https://claude.ai/artifact/VXg81Z2YLnGNiokg4h4yqA>
