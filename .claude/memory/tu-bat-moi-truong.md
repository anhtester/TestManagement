---
name: tu-bat-moi-truong
description: Claude tự bật MySQL, chạy app và mở giao diện cho người dùng xem; không nhờ người dùng bật WAMP
metadata:
  type: feedback
---

Người dùng dặn ngày 21-12-2026: "Từ bây giờ không cần bật wamp, bạn cứ tự bật và chạy mở lên giao diện cho tôi luôn".

**Why:** Người dùng không muốn tự thao tác WAMP mỗi lần cần xem hay kiểm tra app.

**How to apply:**
- Cần app thì tự làm đủ: bật MySQL, chạy `php artisan serve`, build nếu cần, rồi mở trang bằng Playwright (cửa sổ rời, maximize) để người dùng thấy giao diện. Không hỏi lại, không nhờ người dùng bật WAMP.
- Dịch vụ Windows `wampmysqld64` không bật được vì phiên Claude không có quyền admin. Thay vào đó chạy thẳng `C:/wamp64/bin/mysql/mysql8.4.13/bin/mysqld.exe --defaults-file=C:/wamp64/bin/mysql/mysql8.4.13/my.ini --console` ở chế độ nền (cùng thư mục dữ liệu với WAMP, cổng 3306). Kiểm cổng 3306 trước: đã có tiến trình nghe thì dùng luôn, không bật thêm.
- Nếu người dùng tự bật WAMP sau đó thì dịch vụ sẽ báo trùng cổng: dừng tiến trình mysqld mình đã bật trước.
- **Mở là phải full maximize** (người dùng nhắc lại 21-12-2026): Playwright hay mở tab mới khi tab cũ bị đóng, tab mới không giữ trạng thái maximize. Ngay sau mỗi lần mở trang để người dùng xem, maximize qua CDP trước mọi thao tác khác, rồi kiểm `outerWidth == screen.availWidth` và `outerHeight == screen.availHeight`.
- **Cả cửa sổ phụ** (người dùng nhắc lần 3, 21-12-2026): `browser.newContext()` để đăng nhập tài khoản khác cũng mở một cửa sổ mới, người dùng nhìn thấy. Tạo bằng `newContext({ viewport: null })` rồi maximize qua CDP ngay sau `newPage()`; cần thử bề rộng nhỏ thì `setViewportSize` sau khi đã maximize. Mẫu: hàm `maximize` trong `tools/ui-scan-app.js`.
- Tài khoản test ở local (seed): `admin@example.com` là **Admin hệ thống**, `pm@example.com` là **PM** và `qa@example.com` là **QA** của project mẫu **CRM**; mật khẩu chung trong `database/seeders/DatabaseSeeder.php`. Bộ dò `tools/ui-scan-app.js` đăng nhập bằng admin và trả lại cài đặt giao diện như cũ sau khi dò.

Liên quan: [[chay-app]], [[kiem-tra-giao-dien]].
