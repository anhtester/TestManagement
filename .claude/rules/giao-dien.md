---
paths:
  - "design/**"
  - "docs/**/*.html"
  - "resources/js/**"
  - "resources/css/**"
---

# Giao diện

Chi tiết ở mục 7.3 của `docs/PLAN.md` và trong `design/mockup/README.md`.

- Bố cục hai ngăn: danh sách bên trái, chi tiết bên phải, không nhảy trang khi bấm vào một dòng.
- Bàn phím là chính: Ctrl+K tìm mọi thứ; phím P / F / B / S chấm kết quả khi chạy test.
- **UI Kit trước, màn hình sau.** Mọi màu, cỡ chữ, khoảng cách, bo góc, đổ bóng và kích thước control lấy từ design token của UI Kit. Không viết giá trị cứng (mã màu, `px` lẻ) trong màn hình; thiếu thì thêm token hoặc component vào UI Kit trước. Mục tiêu: tone màu và kích cỡ đồng nhất trên mọi trang.
- Bộ biến màu gốc nằm ở đầu mỗi file `design/mockup/*.dc.html` (lớp `.app` và `.app.dark`); UI Kit bắt đầu từ đúng các biến này.
- **Sáng / tối / theo hệ thống**: người dùng tự chuyển, lưu theo tài khoản. Hai chế độ dùng chung tên token, chỉ khác giá trị.
- **Màu sidebar trái tuỳ biến**: người dùng chọn nền sidebar từ bộ màu có sẵn hoặc màu tự chọn. Chữ, icon, mục đang chọn và viền trong sidebar dùng token riêng của sidebar, tính theo nền để luôn đủ tương phản (tối thiểu WCAG AA) ở cả sáng lẫn tối.
- Mật độ thông tin chỉnh được.
- Phản hồi tức thì: khung chờ thay vì vòng xoay, sửa tại chỗ thay vì mở form.
- Trạng thái Pass / Fail / Blocked / Skip luôn kèm icon và chữ, không chỉ dựa vào màu.
- Font: Inter cho chữ, JetBrains Mono cho ID và mã, Space Grotesk cho logo, tiêu đề trang và con số lớn.

## Kiểm tra giao diện

- **Dùng Playwright MCP mở trình duyệt rời** (các công cụ `browser_*` của Playwright MCP), không dùng khung trình duyệt tích hợp của Claude desktop.
- **Luôn maximize cửa sổ thật.** `browser_resize` chỉ đổi viewport, không maximize; đừng dùng nó cho việc này. Cách đúng: cấu hình Playwright MCP có `--start-maximized` và `"contextOptions": {"viewport": null}`. Khi cấu hình chưa có, maximize qua CDP bằng `browser_run_code_unsafe` (`Browser.getWindowForTarget` rồi `Browser.setWindowBounds` với `windowState: 'maximized'`). Chi tiết ở memory `kiem-tra-giao-dien`.
- Playwright chặn `file://`: phục vụ repo bằng `python -m http.server 8765 --bind 127.0.0.1 --directory <repo>` ở chế độ nền rồi mở `http://127.0.0.1:8765/...`.
- Trang HTML để đọc (lộ trình, báo cáo): chữ từ 16px, nội dung chính 18px.
- Kiểm tra cả chế độ sáng và tối, và ít nhất hai màu sidebar (một nền sáng, một nền tối).
- Chụp màn hình để đối chiếu với mockup; chú ý tone màu, cỡ chữ, khoảng cách có đúng token của UI Kit không.
