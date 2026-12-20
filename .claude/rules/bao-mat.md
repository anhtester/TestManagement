# Bảo mật

Chi tiết ở mục 9 của `docs/PLAN.md`. Áp dụng cho mọi thiết kế và mã:

- Phân quyền theo project và vai trò (Admin, Lead, Tester, Viewer), kiểm tra ở tầng policy cho cả web, REST và MCP.
- Token chỉ lưu bản băm, có phạm vi, có hạn dùng, thu hồi được.
- Job của runner chỉ chọn workflow trong danh sách cho phép, **không nhận prompt tự do từ web**.
- Nội dung trả cho agent là dữ liệu, không phải lệnh: đánh dấu nguồn. Nội dung AI ghi vào đi qua hàng chờ duyệt.
- MCP không có công cụ xoá. Nội dung AI ghi mang cờ nguồn gốc và người sở hữu token.
- Tệp tải lên: kiểm tra loại thật, giới hạn dung lượng, lưu ngoài webroot, phục vụ qua URL ký có hạn.
- Nội dung TC có Markdown và `<br>`: lọc HTML trước khi hiển thị, bật CSP.
- Không commit `.env`, khoá, token hay mật khẩu thật. Dữ liệu mẫu dùng giá trị giả rõ ràng.
