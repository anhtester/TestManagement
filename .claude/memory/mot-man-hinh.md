---
name: mot-man-hinh
description: Việc của một trang thì làm hết trên trang đó, bằng hộp thoại, không nhảy sang trang khác (học viên góp ý, người dùng giao sửa 30-12-2026); nhập file dùng ImportButton
metadata:
  type: feedback
---

Một học viên dùng thử góp ý ngày 30-12-2026: phần test case nên tối giản, "vào testcase mà tạo mới hay upload, nên để toàn bộ trên màn hình đó thôi, ko nhảy vào phần nhập dữ liệu nữa". Người dùng giao sửa, và rà luôn các chỗ tương tự.

**Why:** người dùng thật là tester làm tay, không phải ai cũng dùng repo skills; đang làm dở mà bị chuyển trang thì tưởng nhập sai.

**How to apply:**
- Trang có dữ liệu nhập được thì đặt `components/import-button.tsx` (chọn file, xem trước, ghi, ở lại trang). Trang Nhập dữ liệu vẫn giữ cho cả thư mục, file zip, lịch sử lô. Trang Tài liệu chưa có vì file phải có đường dẫn trong `docs/`.
- Thiếu thứ phải tạo trước (module) thì cho tạo ngay trong form, như `components/assets/module-field.tsx`.
- Lời nhắc khi nhập chỉ nói điều người dùng cần biết, một lần cho cả file. File làm tay thường thiếu cột Automation, có cột Note, ghi "Không có" trong bảng: đều là chuyện thường.

**Gọn màn hình (31-12-2026):** người dùng đồng ý ẩn bớt chứ không bỏ, trước ở Test case rồi "Tương tự fix cho các trang khác nữa gọn lại". Đã làm ở Test case, Requirement, AMB, RISK, Ticket, Lần chạy, Bộ test, Mốc release. Quy ước nằm ở rule `giao-dien`. Báo cáo, Automation, Thành viên đã xem và thấy không cần gọn thêm.

**Claude tự chọn, chờ góp ý:** trường nào nằm trong "Thêm trường" của từng form; nút Nhân bản trên thanh nổi khi tích test case, tên bản sao thêm "Bản sao:".

Liên quan: [[sua-het-cho-tuong-tu]], [[huong-giao-dien]].
