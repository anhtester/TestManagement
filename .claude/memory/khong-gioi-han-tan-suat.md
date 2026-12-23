---
name: khong-gioi-han-tan-suat
description: Hệ thống riêng, tuyệt đối không để người dùng hay agent gặp 429 (người dùng chốt 24-12-2026); không thêm throttle vào route, API, MCP; chỉ chống dò mật khẩu và báo ngay ở form
metadata:
  type: feedback
---

Người dùng dặn ngày 24-12-2026: "Đây là hệ thống riêng nên tuyệt đối không để bị 429 nhe".

**Why:** hệ thống dùng nội bộ. Lúc cài thử, vừa mở vài trang rồi bấm "Tạo dữ liệu mẫu" đã gặp trang "Bạn thao tác quá nhanh": `throttle:n,m` của Laravel đếm chung mọi route của một người vào một bộ đếm.

**How to apply:**
- Không thêm `throttle` vào route web, REST API, MCP hay runner. `RateLimitTest` quét mọi route và báo hỏng nếu có.
- Chỗ dễ bị dò (đăng nhập, mã 2 lớp, xác nhận mật khẩu, đổi mật khẩu) vẫn giữ mức 5 lần **sai** một phút, trả lỗi dưới ô nhập chứ không trả 429 (`FortifyServiceProvider::guard`). Claude tự chọn giữ phần này, đã báo người dùng.
- Việc nặng cần tránh chạy chồng thì dùng khoá (`Cache::lock`) và báo đang bận, không dùng giới hạn tần suất.

Liên quan: [[cai-dat-windows]].
