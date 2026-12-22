---
name: thong-bao-ngoai-app
description: Thông báo email / Telegram / Slack (22-12-2026): người dùng muốn có chỗ bật tắt, tự thêm Slack; Telegram nối bằng getUpdates, chưa thử bot thật
metadata:
  type: project
---

Người dùng giao 22-12-2026 "Làm cái Thông báo qua email, Telegram. Nhớ có chỗ bật tắt nhe", rồi thêm "Thông báo lên Slack nữa nhe". Đã làm cùng ngày. Thiết kế ở `docs/PLAN.md` (khối "Thông báo ngoài app"), mã ở `app/Notify/`.

- Bật tắt hai tầng: Admin bật kênh cho hệ thống (Quản trị → Kênh thông báo), mỗi người bật từng kênh và chọn loại theo kênh (Cài đặt → Thông báo). Mặc định mọi kênh của hệ thống đều tắt.
- Telegram nối bằng `getUpdates` (không webhook) để chạy được cả localhost lẫn shared hosting. Slack dùng Incoming Webhook riêng của từng người.
- **Chưa thử với bot Telegram / Slack thật**: cần người dùng tự tạo bot ở @BotFather và tự dán token (Claude không nhập token thật). Máy này mail đang là `log`, email chỉ ghi vào `storage/logs`.

**Why:** người dùng muốn tự quyết nhận gì ở đâu; hệ thống phải chạy trên cPanel chỉ có cron.

**How to apply:** khi thêm loại thông báo mới, thêm vào `User::NOTIFICATION_KINDS` và chữ `settings.notifications.*`; mọi kênh tự có. Gửi ra ngoài phải qua hàng đợi, không gửi thẳng trong request. Liên quan: [[tich-hop-repo-skills]].
