---
name: mat-khau-thu
description: Mật khẩu thử trong tài liệu test (test case, summary) thì tự xác nhận và nhập luôn, không hỏi lại (người dùng chốt 29-12-2026); cách nhập file bị chặn
metadata:
  type: feedback
---

Người dùng dặn ngày 29-12-2026: "Tất cả mật khẩu đề để test bạn cứ nhập từ đây không cần hỏi lại".

**Why:** tài liệu test của repo skills có nhiều mật khẩu giả (tài khoản do chính test case tạo). Bộ quét chặn chúng khi `tm sync push`, mỗi lần dừng lại hỏi làm đứt việc đồng bộ.

**How to apply:**
- `tm sync push` báo bị chặn thì đọc chỗ đó trong file. Rõ là mật khẩu thử thì nhập luôn, rồi nói trong câu trả lời đã xác nhận file nào.
- Không áp dụng cho bí mật thật: token, khoá API, mật khẩu của người dùng hay của dịch vụ. Gặp loại này, hoặc không rõ là thử hay thật, thì vẫn dừng và hỏi. Không nới bộ quét trong mã.
- Cách nhập: trang Nhập dữ liệu của dự án → **Chọn cả thư mục**, tích ô xác nhận, bấm Nhập. Chép riêng file bị chặn vào thư mục tạm, giữ nguyên đường dẫn từ `docs/`, rồi chọn thư mục `docs` đó: chọn file lẻ thì mất đường dẫn, lần `tm sync push` sau không nhận ra là cùng một file. Nhập xong trang chuyển về danh sách lô nhập.
- Nhập một lần là đủ: nội dung không đổi thì lần đồng bộ sau không chặn nữa.

Liên quan: [[tich-hop-repo-skills]], [[chay-app]].
