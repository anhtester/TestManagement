---
name: co-chu-trang-html
description: Cỡ chữ: phần mềm mặc định 15px (đổi từ 16px ngày 22-12-2026), ô nhập cảm ứng từ 16px; trang đọc nội dung chính 18px
metadata:
  type: feedback
---

Chữ từ 16px trở lên ở mọi nơi:

- Trang HTML để đọc (lộ trình, báo cáo): chữ phụ như ngày, nhãn, ghi chú là 16px; nội dung chính 18px; tiêu đề và con số lớn tăng theo.
- Giao diện phần mềm (UI Kit, mọi màn hình): chữ nền 16px, không có chữ nào nhỏ hơn 16px, kể cả badge, nhãn cột, chữ phụ. Phân cấp bằng màu, độ đậm và cỡ tiêu đề, không bằng chữ nhỏ.

**Why:** Người dùng dặn ngày 20-12-2026. Trang lộ trình chữ 12 đến 14px quá nhỏ. Với phần mềm, người dùng chọn chữ nền 16px thay vì 13px như mockup đã duyệt, vì trên điện thoại ô nhập có chữ dưới 16px sẽ bị trình duyệt tự phóng to khi bấm vào.

**How to apply:** Ô nhập, select, textarea luôn 16px. Sau khi sửa giao diện, cho trình duyệt đếm để chắc không còn phần tử chữ nào dưới 16px. Ba mockup cũ dùng 13px nên phải đưa về UI Kit. Xem [[kiem-tra-giao-dien]], [[huong-giao-dien]].

Từ 22-12-2026 người dùng tự chọn cỡ chữ gốc trong Cài đặt giao diện (12–24px, mặc định 16): "Chỗ nào to nhỏ thì cứ ngầm cộng trừ từ số nhập". Mức 16px ở trên là mặc định khi chưa đổi; ô nhập trên màn cảm ứng vẫn không bao giờ dưới 16px.

**Đổi 22-12-2026:** người dùng: "Bạn chỉnh text size mặc định về 15px đi thay vì hiện tại 16px" → cỡ gốc mặc định của phần mềm là **15px** (`Preferences::TEXT_SIZE`, `--fs-base`, `theme.js`). Ô nhập trên màn cảm ứng vẫn tối thiểu 16px. Trang HTML để đọc (lộ trình) giữ như trên.
