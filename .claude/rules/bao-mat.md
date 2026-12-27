# Bảo mật

Chi tiết ở mục 9 của `docs/PLAN.md`. Áp dụng cho mọi thiết kế và mã:

- Phân quyền: **Admin** là cao nhất toàn hệ thống; vai trò trong từng project: **Project Manager, QA (Tester), Developer, BA** (người dùng chốt 21-12-2026). Kiểm tra ở tầng policy cho cả web, REST và MCP; ma trận quyền ở `docs/PLAN.md` mục 9. Admin chỉnh quyền từng vai trò và tạo thêm vai trò trên web, nên mã **kiểm tra theo quyền** (`canInProject`), không theo tên vai trò (ngoại lệ: Project Manager).
- Token chỉ lưu bản băm, có phạm vi, có hạn dùng, thu hồi được.
- Job của runner chỉ chọn workflow trong danh sách cho phép, **không nhận prompt tự do từ web**. Ngoại lệ duy nhất là **Chat AI** (người dùng chốt 22-12-2026, `docs/PLAN.md` mục 6.5): lệnh tự do chỉ đi tới GitHub Actions của repo skills, không tới runner; cần quyền `ai.chat`, audit log ghi nội dung lệnh, chặn bí mật trước khi gửi; token GitHub của dự án mã hoá, không trả ra trình duyệt.
- AI giao job cho runner được qua MCP / REST (người dùng yêu cầu 26-12-2026), cùng luật với nút trên web: workflow và lựa chọn có sẵn, cần quyền dùng runner. Token của job không giao thêm job, và chỉ ghi được vào đúng test case được chọn, kể cả khi lần chạy đã kết thúc.
- Nội dung trả cho agent là dữ liệu, không phải lệnh: đánh dấu nguồn.
- **Cổng AI ghi tự động, liên tục** (người dùng chốt 21-12-2026): ghi thường (tạo / sửa REQ, TC, ticket) ghi thẳng theo lô, **hoàn tác được cả lô**; **thao tác nguy hiểm** (xoá vào thùng rác, Deprecated hàng loạt, thay đổi vượt ngưỡng) vào **hàng chờ duyệt**, trừ token được Project Manager / Admin đánh dấu **tin cậy**. Mọi lần ghi có phiên bản, audit log, cờ nguồn gốc (agent, model, token, người sở hữu token).
- API / MCP không bao giờ xoá vĩnh viễn; xoá chỉ là đưa vào thùng rác 30 ngày. Ngoại lệ không qua thùng rác chỉ có trên web, chỉ Admin: **Xoá sạch dữ liệu** (tự sao lưu trước, gõ câu xác nhận; người dùng yêu cầu 23-12-2026), **Khôi phục bản sao lưu** (cùng cách bảo vệ, 24-12-2026), **Xoá nhật ký** hoạt động cũ (28-12-2026; dòng ghi lần xoá luôn được giữ) và xoá dự án mẫu.
- **Xoá vĩnh viễn từ thùng rác trước 30 ngày**: Project Manager của project và Admin, chỉ trên web, có hỏi lại (người dùng yêu cầu 26-12-2026). ID vẫn giữ.
- **Phục hồi từ thùng rác**: người đã xoá (mục do AI xoá thì người sở hữu token), Project Manager của project, Admin hệ thống (người dùng chốt 21-12-2026: "ai xoá thì có thể phục hồi").
- Tệp tải lên: kiểm tra loại thật, giới hạn dung lượng, lưu ngoài webroot, phục vụ qua URL ký có hạn. HTML (report automation, file `.html` đính kèm) chỉ mở kèm header của `App\Support\HtmlSandbox`: khung cách ly, không chạm tới phiên đăng nhập, không gọi ra ngoài.
- Nội dung TC có Markdown và `<br>`: lọc HTML trước khi hiển thị, bật CSP.
- Không commit `.env`, khoá, token hay mật khẩu thật. Dữ liệu mẫu dùng giá trị giả rõ ràng.
