---
paths:
  - "design/**"
  - "resources/js/**"
  - "resources/css/**"
---

# Giao diện

Chi tiết ở mục 7.3 của `docs/PLAN.md` và trong `design/mockup/README.md`.

- Bố cục hai ngăn: danh sách bên trái, chi tiết bên phải, không nhảy trang khi bấm vào một dòng.
- Bàn phím là chính: Ctrl+K tìm mọi thứ; phím P / F / B / S chấm kết quả khi chạy test.
- Sáng và tối ngay từ đầu, dùng chung một bộ biến màu. Bộ biến màu gốc nằm ở đầu mỗi file `design/mockup/*.dc.html` (lớp `.app` và `.app.dark`); giao diện thật dùng lại đúng các biến này.
- Mật độ thông tin chỉnh được.
- Phản hồi tức thì: khung chờ thay vì vòng xoay, sửa tại chỗ thay vì mở form.
- Trạng thái Pass / Fail / Blocked / Skip luôn kèm icon và chữ, không chỉ dựa vào màu.
- Font: Inter cho chữ, JetBrains Mono cho ID và mã, Space Grotesk cho logo, tiêu đề trang và con số lớn.
