---
name: bo-cuc-tong-quan
description: Tuỳ chỉnh bố cục trang Tổng quan (25-12-2026) - các lựa chọn Claude tự quyết, chờ người dùng góp ý
metadata:
  type: project
---

Người dùng yêu cầu 25-12-2026: "nghiên cứu bổ sung chức năng cho sắp xếp bố cục trang Dashboard và thêm bớt widget hiển thị".

**Claude tự chọn, chờ góp ý:**
- Sắp xếp trên ô gọn (tên, mô tả), không kéo widget thật: widget cao cả màn hình thì không kéo nổi, trên điện thoại càng không.
- Ba vùng: cả chiều ngang, cột trái, cột phải; chưa cho kéo giãn kích thước tự do.
- Bố cục lưu theo tài khoản (`preferences.dashboard`), không ghi vào cookie; Admin chưa đặt được bố cục mặc định cho người mới.
- Thêm 3 widget mới, mặc định ẩn: kết quả test case, độ phủ requirement theo dự án, automation theo dự án.

**How to apply:** kéo thả thử bằng Playwright thì ô phải nằm trong màn hình lúc bấm chuột, nếu không sẽ tưởng là lỗi. Liên quan: [[huong-giao-dien]], [[tour-di-kem]].
