---
name: thong-bao-ngoai-app
description: Thông báo email / Telegram / Slack (22-12-2026): bật tắt hai tầng, Telegram nối bằng getUpdates và đã chạy thật với bot của người dùng; email thật chạy từ 27-12-2026, Slack chưa thử
metadata:
  type: project
---

Người dùng giao 22-12-2026 "Làm cái Thông báo qua email, Telegram. Nhớ có chỗ bật tắt nhe", rồi thêm "Thông báo lên Slack nữa nhe". Đã làm cùng ngày. Thiết kế ở `docs/PLAN.md` (khối "Thông báo ngoài app"), mã ở `app/Notify/`.

- Bật tắt hai tầng: Admin bật kênh cho hệ thống (Quản trị → Kênh thông báo), mỗi người bật từng kênh và chọn loại theo kênh (Cài đặt → Thông báo). Mặc định mọi kênh của hệ thống đều tắt.
- **SMTP nhập trên web từ 23-12-2026** (người dùng hỏi "không cho cấu hình trên UI được sao"): lưu ở `system_settings`, đè lên `.env` qua `app/Notify/MailServer.php`; cấu hình nào Admin cần đổi thì làm ô trên giao diện, không bắt sửa `.env`.
- **Lỗi gửi phải thấy trong Nhật ký hoạt động** (người dùng báo 23-12-2026, rồi "Kiểm tra các action chỗ khác luôn"): việc gửi ra ngoài hay thao tác mới thì ghi qua `app/Support/FailureLog.php` / `activity()`, khai ở `AuditTrail::EVENTS`, tên trường thêm `audit.field.*`.
- Telegram nối bằng `getUpdates` (không webhook) để chạy được cả localhost lẫn shared hosting. Slack dùng Incoming Webhook riêng của từng người.
- **Telegram đã chạy thật 22-12-2026** với bot `@anhtester_tm_bot` (người dùng tự tạo, tự dán token), nối vào tài khoản Admin: tin chào, Gửi thử, và ticket thử giao qua hàng đợi đều tới. Hàng đợi tự chạy khi có người mở app (trang Quản trị → Chạy nền). Slack và email thật chưa thử; mail máy này là `log`.
- Người dùng thấy chuông còn số dù đã xem tin Telegram: từ đó mở trang ticket / lần chạy / job thì thông báo của mục đó tự thành đã đọc, và thông báo của mục đã xoá không còn tính vào số.

- **Email (27-12-2026)**: đã gửi đủ thư mời, quên mật khẩu, xác minh, thông báo qua SMTP giả có STARTTLS; container cổng 8000 nối được Gmail cổng 587 và 465. Người dùng tự nhập Gmail ở cổng 8000, thư thật đã tới hộp thư cùng ngày. `APP_URL` của cổng 8000 là `127.0.0.1`, nên link trong thư chỉ mở được trên máy này.

- **Mẫu email (27-12-2026)**: người dùng chê mẫu Laravel "quá xấu", muốn chữ to, xanh dương theo màu đang chọn; nút nhỏ, logo nằm giữa trong khung. Chê bản có dải tiêu đề xanh chen giữa thẻ; chọn **kiểu 7** trong 7 kiểu: nền xanh phía sau, thẻ trắng nổi lên, logo và tiêu đề một khối. Góp ý về thẩm mỹ thì dựng ảnh vài kiểu với logo thật cho chọn trước, đừng sửa thẳng rồi gửi. Mẫu ở `resources/views/vendor/mail` và `vendor/notifications`, màu và logo ở `app/Notify/MailLook.php`. Email mới thì dùng `MailMessage` là tự có mẫu, không viết HTML riêng.

**Why:** người dùng muốn tự quyết nhận gì ở đâu; hệ thống phải chạy trên cPanel chỉ có cron.

**How to apply:** khi thêm loại thông báo mới, thêm vào `User::NOTIFICATION_KINDS` và chữ `settings.notifications.*`; mọi kênh tự có. Gửi ra ngoài phải qua hàng đợi, không gửi thẳng trong request. Liên quan: [[tich-hop-repo-skills]].
