---
name: muc-dich-hai-chieu
description: Mục đích gốc của hệ thống - chạy được test case ngay trên web bằng AI agent đã nối, và kết quả chạy ở Local/Git đồng bộ lên hệ thống; hai chiều
metadata:
  type: project
---

Người dùng nhắc lại ngày 26-12-2026: "Mục đích từ đầu của hệ thống này tôi xây là phải chạy được test case trên này luôn khi kết nối AI Agent. Và sync kết quả chạy từ Local/Git lên hệ thống. Nghĩa là 2 chiều."

**Why:** hệ thống không chỉ là chỗ xem kết quả. Họ mở một test case Fail trong lần chạy, tìm chỗ chạy lại mà không thấy, vì lúc đó chỉ giao được cả lần chạy và chỉ chạy mục chưa có kết quả.

**How to apply:**
- Màn nào hiện test case thì từ đó phải bấm chạy bằng AI được (Claude mở trình duyệt qua Playwright MCP, làm từng bước), kết quả tự cập nhật tại chỗ, không bắt người dùng đi vòng.
- Kết quả chạy ở máy hoặc trên Git phải về đúng test case đó.
- Khi chọn việc làm tiếp hay cân nhắc thiết kế, ưu tiên hai chiều này trước tính năng quản lý khác.

Liên quan: [[runner-va-job]], [[tich-hop-repo-skills]], [[giai-doan-6]].
