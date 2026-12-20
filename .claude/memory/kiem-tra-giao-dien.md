---
name: kiem-tra-giao-dien
description: Kiểm tra giao diện phải dùng Playwright MCP mở trình duyệt rời và maximize cửa sổ thật; browser_resize không maximize được
metadata:
  type: feedback
---

Khi kiểm tra giao diện (mockup, UI Kit, trang HTML, màn hình thật), dùng Playwright MCP mở một cửa sổ trình duyệt rời, không dùng khung trình duyệt tích hợp của Claude desktop. Cửa sổ luôn maximize.

**Why:** Người dùng dặn ngày 20-12-2026. Kiểm tra ở cửa sổ rời kích thước đầy đủ thì thấy đúng bố cục như người dùng thật. Cùng ngày người dùng phàn nàn cửa sổ "không full maximize".

**How to apply:**
- `browser_resize` chỉ đổi kích thước vùng trang (viewport), **không** maximize cửa sổ. Đừng dùng nó để maximize.
- Nguyên nhân gốc: cấu hình Playwright MCP trên máy này (`C:/Users/votha/AppData/Roaming/Claude/playwright-mcp-config.json`) có `--start-maximized` nhưng thiếu `"contextOptions": {"viewport": null}`, nên Playwright khoá viewport. Ngày 20-12-2026 người dùng đồng ý và Claude đã thêm mục đó; có hiệu lực sau khi khởi động lại Claude. Trên máy khác, kiểm tra file cấu hình tương ứng có mục này chưa; thiếu thì hỏi người dùng trước khi sửa, vì nó ảnh hưởng mọi dự án.
- Khi chưa sửa được cấu hình: maximize cửa sổ qua CDP bằng `browser_run_code_unsafe` (`Browser.getWindowForTarget` rồi `Browser.setWindowBounds` với `windowState: 'maximized'`).
- Playwright chặn `file://`: chạy `python -m http.server 8765 --bind 127.0.0.1 --directory <repo>` ở chế độ nền rồi mở `http://127.0.0.1:8765/...`.
- Kiểm tra cả sáng và tối. Xem [[huong-giao-dien]], [[co-chu-trang-html]].
