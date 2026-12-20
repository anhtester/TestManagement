---
name: huong-giao-dien
description: Người dùng đã duyệt hướng giao diện của 3 mockup và thêm 3 yêu cầu: chuyển sáng tối, tuỳ biến màu sidebar, UI Kit đồng nhất từ đầu
metadata:
  type: project
---

Ngày 20-12-2026, người dùng duyệt hướng giao diện của 3 mockup (kho test case, chạy test, tổng quan): "đúng ý". Kèm 3 yêu cầu bắt buộc:

1. Có chức năng chuyển giao diện sáng / tối.
2. Màu sidebar bên trái tuỳ biến được.
3. Tone màu và kích cỡ đồng nhất theo một UI Kit, làm từ đầu.

**Why:** Giao diện là ưu tiên của dự án (vì vậy chọn shadcn/ui thay cho Filament). Làm UI Kit trước để các màn sau không lệch tone, lệch cỡ.

**How to apply:** Đã ghi vào mục 7.3 và lộ trình (giai đoạn 0 và 1) của `docs/PLAN.md` và rule `giao-dien`. Việc tiếp theo về giao diện là dựng UI Kit (token + component chuẩn) trước rồi mới mockup các màn còn lại. Lưu cài đặt sáng / tối và màu sidebar theo tài khoản là giả định của Claude, người dùng chưa xác nhận. Xem [[mockup-canvas]], [[kiem-tra-giao-dien]].
