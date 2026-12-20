---
name: kiem-tra-giao-dien
description: Kiểm tra giao diện phải dùng Playwright MCP mở trình duyệt rời và luôn maximize, không dùng khung trình duyệt trong app
metadata:
  type: feedback
---

Khi kiểm tra giao diện (mockup, UI Kit, màn hình thật), dùng Playwright MCP mở một cửa sổ trình duyệt rời, không dùng khung trình duyệt tích hợp của Claude desktop. Cửa sổ luôn maximize.

**Why:** Người dùng dặn ngày 20-12-2026. Kiểm tra ở cửa sổ rời kích thước đầy đủ thì thấy đúng bố cục như người dùng thật.

**How to apply:** Dùng các công cụ `browser_*` của Playwright MCP. Mở trang xong thì maximize: nếu cửa sổ chưa full màn hình, lấy `screen.availWidth` / `screen.availHeight` bằng `browser_evaluate` rồi `browser_resize` đúng kích thước đó. Kiểm tra cả sáng và tối. Quy trình ở rule `giao-dien` và skill `mockup`. Xem [[huong-giao-dien]].
