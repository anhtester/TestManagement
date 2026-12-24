---
name: bo-cuc-tong-quan
description: Bố cục trang Tổng quan (25-12-2026) - nhiều hàng 1 đến 4 cột, khung gợi ý khi kéo, biểu đồ, lịch; người dùng yêu cầu gì, Claude tự chọn gì
metadata:
  type: project
---

**Người dùng yêu cầu 25-12-2026, theo thứ tự:** sắp xếp bố cục và thêm bớt widget; bố cục đa dạng hơn, có biểu đồ và lịch; thêm vùng ngang / trái / phải tuỳ ý, "kéo đến đâu thì hiện gợi ý vùng đến đó khi thả chuột thì dính vào"; hàng 3 cột, 4 cột; mặc định "đẹp mắt và đầy đủ nhất"; làm thẳng trên `main`.

**Claude tự chọn, chờ góp ý:**
- Sắp xếp trên ô gọn (tên, mô tả), không kéo widget thật; chưa cho kéo giãn chiều cao, bề rộng tự do.
- Biểu đồ lần chạy xem từng dự án một, không trộn nhiều dự án vào một trục.
- Admin chưa đặt được bố cục mặc định cho người mới.

**Bài học:** bản đầu dùng danh sách sắp xếp của dnd-kit, đổi bố cục ngay lúc đang kéo nên toạ độ các vùng bị cũ, widget nhảy về "Đang ẩn"; Claude lại chỉ thử kéo trong tab cao 1300px nên bỏ sót, người dùng gặp trước. Nay bố cục đứng yên lúc kéo, chỗ thả đọc từ màn hình (`drop-hint.ts`). **Thử kéo thả phải ở cỡ cửa sổ thật, có cả đích nằm ngoài màn hình.**

Liên quan: [[huong-giao-dien]], [[tour-di-kem]], [[kiem-tra-giao-dien]].
