---
name: kiem-tra-giao-dien
description: Thử giao diện luôn bằng Playwright MCP, cửa sổ hiện ra và maximize (người dùng chốt lại 22-12-2026; bỏ cách chạy ẩn)
metadata:
  type: feedback
---

**27-12-2026: "Tuyệt đối UI không được chạy Chrome ẩn".** Claude đã vi phạm: chạy smoke và bộ dò ẩn suốt nhiều phiên dù đã chốt từ 22-12, người dùng không thấy cửa sổ nào nên không tin kết quả. Đã đổi công cụ thành `tools/browser.cjs`, chỉ có đường mở cửa sổ thật, phóng to. Sửa giao diện xong thì đi qua các trang vừa sửa trên cổng 8000 với dữ liệu thật, trước khi báo xong.

**Chốt lại 22-12-2026 (sau cùng):** người dùng yêu cầu "Bạn chạy test phải bật browser với PW MCP. Luôn bật maximize browser". Mọi lần thử giao diện đều dùng Playwright MCP với cửa sổ hiện ra, maximize ngay; không chạy ẩn nữa (trước đó cùng ngày từng chuyển sang chạy ẩn vì cửa sổ bật lên che màn hình, nay người dùng muốn thấy).

Khi mở giao diện (mockup, UI Kit, trang HTML, màn hình thật), dùng Playwright MCP mở một cửa sổ trình duyệt rời, không dùng khung trình duyệt tích hợp của Claude desktop. Cửa sổ luôn maximize.

**Why:** Người dùng dặn ngày 20-12-2026. Kiểm tra ở cửa sổ rời kích thước đầy đủ thì thấy đúng bố cục như người dùng thật. Cùng ngày người dùng phàn nàn cửa sổ "không full maximize".

**How to apply:**
- `browser_resize` chỉ đổi kích thước vùng trang (viewport), **không** maximize cửa sổ. Đừng dùng nó để maximize.
- Nguyên nhân gốc: cấu hình Playwright MCP trên máy này (`C:/Users/votha/AppData/Roaming/Claude/playwright-mcp-config.json`) có `--start-maximized` nhưng thiếu `"contextOptions": {"viewport": null}`, nên Playwright khoá viewport. Ngày 20-12-2026 người dùng đồng ý và Claude đã thêm mục đó; có hiệu lực sau khi khởi động lại Claude. Trên máy khác, kiểm tra file cấu hình tương ứng có mục này chưa; thiếu thì hỏi người dùng trước khi sửa, vì nó ảnh hưởng mọi dự án.
- **Ẩn thanh "unsupported command-line flag: --disable-blink-features=AutomationControlled"** (người dùng yêu cầu 27-12-2026): Playwright MCP tự thêm cờ đó, không có tham số dòng lệnh để tắt. Bỏ cờ trong file cấu hình, mục `browser.launchOptions`: `"ignoreDefaultArgs": ["--disable-blink-features=AutomationControlled"]`; đừng dùng `--test-type` để che, vì che luôn các cảnh báo khác. Đo lại: `outerHeight - innerHeight` khoảng 87 là hết, 143 là còn thanh (Mac).
- Máy Mac: file cấu hình ở `~/Library/Application Support/Claude/playwright-mcp-config.json`, nối bằng `--config` trong `claude_desktop_config.json`, làm ngày 27-12-2026; có hiệu lực sau khi khởi động lại Claude. Máy Windows chưa thêm mục này.
- Sau khi khởi động lại (20-12-2026): viewport đã đi theo cửa sổ, nhưng cửa sổ vẫn mở ở 900×976 vì `--start-maximized` không được áp dụng trên máy này. Vì vậy **mỗi phiên, sau lần mở trang đầu tiên, luôn maximize qua CDP** bằng `browser_run_code_unsafe`: `Browser.getWindowForTarget` rồi `Browser.setWindowBounds` với `windowState: 'maximized'`. Kiểm tra lại bằng `innerWidth` gần bằng `screen.availWidth`.
- **Thử xong là đóng trình duyệt** bằng `browser_close` (người dùng hỏi 23-12-2026 "Sao lúc nào cũng có chrome bật lên không tắt vậy"). Các ngữ cảnh phụ (`newContext`) đóng ngay trong lần chạy; cửa sổ chính đóng khi xong phần thử, không để treo qua lượt chờ người dùng.
- Đi qua các trang bằng tài khoản thật của người dùng thì chặn `**/onboarding` (`page.route`): mỗi trang mở lần đầu tự ghi "đã xem tour", người dùng sẽ không thấy tour nữa (gặp 27-12-2026).
- `page.goto` treo mà không gửi yêu cầu nào thường là hộp hỏi rời trang (`beforeunload`) đang chờ: tìm ô bị Chrome tự điền (`input:autofill`) ở trang trước đó.
- **Safari thật trên Mac** (đã chạy 27-12-2026, Safari 27.3): Playwright không điều khiển được Safari, dùng `safaridriver -p <cổng>` và giao thức WebDriver. Người dùng phải tự bật Safari → Settings → Developer → Allow remote automation (Claude không tự bật); thử xong nhắc tắt lại. Safari mở cửa sổ riêng, chưa đăng nhập, nên thử trên bản tách riêng `tmsmoke` ở cổng 8090 với tài khoản thử, không xin mật khẩu của người dùng.
- Thử bề rộng điện thoại trong một tab riêng (`page.context().newPage()` rồi `setViewportSize`), đóng tab sau khi xong, để cửa sổ chính giữ maximize.
- Playwright chặn `file://`: chạy `python -m http.server 8765 --bind 127.0.0.1 --directory <repo>` ở chế độ nền rồi mở `http://127.0.0.1:8765/...`.
- Kiểm tra cả sáng và tối. Xem [[huong-giao-dien]], [[co-chu-trang-html]].
- Bộ dò tự động ở `tools/ui-scan.js` (viết 20-12-2026). Bài học khi dùng: tắt transition trước khi đo (đo lúc màu đang chuyển ra tương phản sai); đo lại sau khi `reload` phải nạp lại script; `page.screenshot` với `clip` dùng toạ độ khung nhìn.
- Lỗi thật bộ dò và phép thử đã bắt được hôm đó: menu trong bảng bị khung cắt; popover lệch vì phần tử cha có `filter`; class `.page` trùng tên; chữ ẩn `.sr-only` không neo làm trang tràn ngang; tooltip ẩn làm tràn ở mép; ô nhập bị bóp ở 360px; nhãn trục biểu đồ dính nhau ở 320px. Lỗi kiểu này chỉ thấy khi thử nhiều khổ màn hình và thao tác thật.
- Sau commit `a767338` người dùng vẫn chụp ra 2 lỗi bộ dò không bắt: lịch lệch trái (khung giãn theo ô, lưới cố định) và nhãn cách ô rất xa / nút mắt rơi khỏi ô (thẻ cùng hàng kéo cao, lưới chia khoảng trống). Đã thêm phép đo `spacing`, `offCenter` vào bộ dò. Bài học: ngoài bộ dò, phải tự xem ảnh chụp từng khối ở trạng thái mở, nhìn kỹ căn lề và khoảng cách, không chỉ tin số liệu.
