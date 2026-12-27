---
name: quan-ly-cong-viec
description: Quyết định 21-12-2026 - chạy đủ mà không cần Jira (nối Jira là tuỳ chọn từ 24-12-2026), hệ thống tự quản lý ticket kiểu Jira (Epic/Story/Task/Subtask/Bug, Kanban); Story là gốc; Admin hệ thống + thùng rác 30 ngày; audit log làm trước
metadata:
  type: project
---

Người dùng chốt ngày 21-12-2026, khi đang dựng schema giai đoạn 1:

- **Không dùng Jira** (từ 24-12-2026 có thêm kết nối tuỳ chọn, xem [[ket-noi-jira-gitlab]]). Hệ thống phải tự có quản lý công việc kiểu Jira: User Story, ticket, comment từng ticket, task, subtask, assignee, status, Kanban board. Câu gốc: "Tôi không dùng Jira. Tôi muốn làm hệ thống này có chức năng tương tự… Chỗ này cần lập kế hoạch lại."
- Loại ticket: **Epic, User Story, Task + Subtask, Bug**. Bug dùng chung loại ticket với bug sinh từ lần chạy test.
- **User Story là gốc**: REQ và test case gắn vào Story; STORY-… của repo skills nhập vào thành ticket Story. Truy vết: Epic → Story → REQ → TC → run → Bug.
- Trạng thái: bộ cố định trước (To Do → In Progress → In Review → Testing → Done, + Blocked), tuỳ biến theo project để sau.
- **Không làm Sprint, story point, time tracking** (người dùng chốt 23-12-2026: "Tôi muốn hệ thống đơn giản hơn Jira chứ không phải cái gì cũng cần có"; việc chủ yếu do AI làm nên ước lượng điểm và ghi giờ tay ít giá trị). Kế hoạch theo đợt dùng mốc release + Kanban + backlog. Trước đó ghi: **Kanban trước, sprint sau.**
- **Cột Kanban riêng từng dự án** (người dùng hỏi 22-12-2026: "Các trạng thái này không linh động được sao, không sắp xếp được sao", rồi "Làm luôn"): người quản lý module thêm, đổi tên, màu, nhóm, kéo, xoá cột. Claude tự chọn, chưa được góp ý: chia ba nhóm Chưa làm / Đang làm / Xong để nghiệp vụ (đóng bug, đếm bug mở) theo nhóm; Blocked mặc định ở nhóm Đang làm; không làm "ẩn cột", chỉ có xoá kèm chuyển ticket; chưa có luật cấm chuyển giữa các cột.
- **Audit log làm trước** mọi tính năng khác; không sửa được. **Admin xoá được** từ 28-12-2026 ("Trang này giờ cho Admin xoá luôn, chứ không xoá thì dài lâu bị nặng"). Claude tự chọn, chờ góp ý: xoá theo tuổi và theo bộ lọc, chỉ ở trang toàn hệ thống; dòng ghi lần xoá luôn giữ; mục Lịch sử của ticket, TC, REQ mất theo; chưa làm tự xoá định kỳ.
- **Vai trò** (chốt 21-12-2026, thay Admin / Lead / Tester / Viewer và "Super Admin"): **Admin** cao nhất toàn hệ thống; trong project: **Project Manager, QA (Tester), Developer, BA**. Người dùng sửa: "Project Manager chứ không phải Admin". **Phục hồi**: ai xoá thì người đó phục hồi được (kể cả QA / Tester; mục AI xoá thì người sở hữu token), thêm Project Manager của project và Admin. Xoá = thùng rác; **30 ngày** sau xoá vĩnh viễn: bỏ nội dung, chỉ giữ ID + người xoá + thời điểm (ID không bao giờ cấp lại).
- **Vai trò tự tạo** (chốt 21-12-2026): "Phải cho add Role > chọn Permission, vì có thể có thêm các role phụ như chỉ xem phần nào đó, duyệt, reviewer"; có nút chọn tất cả quyền và nhân bản vai trò. Admin làm ở Quản trị → Vai trò và quyền. Vì vậy quyền xem requirement / test case tắt được theo vai trò.
- Từ ngữ: "Đang dùng / Đã xoá / Đã xoá vĩnh viễn". Người dùng **không chấp nhận từ "bia mộ"**; dùng từ dễ hiểu như vô hiệu hoá, deleted, removed.
- **Luồng người dùng** (chốt 21-12-2026): Admin tạo tài khoản theo từng project và chỉ định Project Manager; PM gán thành viên (Dev, BA, QA…) và **phân quyền chi tiết từng tài khoản** (vai trò = bộ quyền mặc định, PM bật / tắt thêm từng quyền). Tắt đăng ký công khai. **Chỉ Admin tạo tài khoản**; PM chỉ gán người đã có. Lúc tạo Admin **đặt sẵn mật khẩu** để cấp cho người đó dùng ngay (không gửi email); **để trống** thì gửi **email mời** kèm link tự đặt mật khẩu có hạn. **Admin gỡ được cả Project Manager cuối cùng** (người dùng chọn 28-12-2026, bỏ luật mỗi dự án phải còn ít nhất một): báo trước, không chặn.
- **Requirement và test case hầu như không tạo tay trên web**: nguồn chính là tải file Markdown / Excel lên, hoặc AI đẩy thẳng qua MCP / REST API. Web cho REQ / TC tập trung xem, lọc, so sánh phiên bản, review, gắn Story. Ticket thì ngược lại: làm chủ yếu trên web. **Markdown là định dạng chính**, Excel là phụ; mẫu Excel dùng đúng tên và thứ tự cột của file MD (13 cột test case, 7 cột requirement), không thêm cột riêng.
  - **Đổi 22-12-2026**: người dùng yêu cầu "Các chức năng ngoài ưu tiên import file thì cũng có nút cho tạo thủ công chứ... có nút edit lại hoặc delete. Và có export ngược lại đầy đủ". File / AI vẫn là nguồn chính, nhưng web có đủ Tạo / Sửa / Xoá. Kế hoạch theo đợt (do Fable lập, đối chiếu Xray, TestRail, Squash TM) dùng các đề xuất mặc định vì người dùng chỉ nói "Tiếp tục": server tự cấp mã, không cho gõ; sửa trên web rồi đẩy file lên thì chỉ một bên đổi là lấy bên đó, cả hai đổi thì báo xung đột (chưa làm); xoá dự án chỉ là lưu trữ (chưa làm).
- **Bắt buộc có cổng để AI đẩy dữ liệu lên tự động, liên tục** (REST API + MCP, theo lô, idempotent theo TC ID / REQ ID, có nguồn gốc và audit). Người dùng chốt cách dung hoà với hàng chờ duyệt ("ý này hay"): ghi thẳng, hoàn tác theo lô; thao tác nguy hiểm vào hàng chờ duyệt; token "tin cậy" (PM / Admin đánh dấu) ghi thẳng cả thao tác nguy hiểm. Đã sửa rule bao-mat.
- Người dùng **duyệt cả 20 đề xuất** ở `docs/PLAN.md` mục 11.1 ("OK hết"), gồm ma trận quyền 9.1, PHP 8.4, TC đã chạy thì chỉ Deprecated không xoá. Người dùng muốn: chỗ nào cần hỏi thì liệt kê ngắn để họ confirm nhanh; cái gì đã rõ thì làm luôn, không hỏi lại.

- Quyền **đổi trạng thái ticket** đang theo đúng tên quyền trên màn Vai trò ("mọi ticket"), nới hơn ma trận 9.1 ở hai ô (QA / BA với Task, BA với Bug); đã báo người dùng ngày 21-12-2026, chưa có ý kiến lại.

- Người dùng muốn các trang quản trị và cá nhân **theo mẫu AnhTester LMS** (21-12-2026, gửi ảnh từng trang): "Audit log" đổi tên thành **Nhật ký hoạt động** (chữ "audit log" trong plan và mã vẫn giữ), thêm trang **Sao lưu dữ liệu** chỉ Admin thấy, nút **Tạo mật khẩu** ở Bảo mật, trang **Thông báo** cá nhân tích chọn từng loại. Cột quốc gia, nhà mạng của IP như LMS chưa làm vì phải gửi IP ra dịch vụ ngoài.
- Đính kèm, evidence, kết quả automation tối đa **100 MB mỗi file** (người dùng nâng từ 10 MB ngày 25-12-2026); tải chia khúc để vượt giới hạn của hosting. File `.html` được đính kèm vì người dùng hay nhờ AI gói cả bug (ảnh, video) vào một file HTML.
- **Không làm sao lưu tự động** (22-12-2026): biết bản sao lưu nằm cùng máy với app và cần cron, người dùng nói "Vậy thôi khỏi làm". Giữ trang Sao lưu dữ liệu bấm tay.
- **Mặc định khi mở bug** (25-12-2026, Claude chọn, chờ góp ý): "Tự chọn người nhận" mặc định **tắt**, vì tự giao việc cho người khác dễ gây bất ngờ; chưa đặt priority thì bug lấy theo test case.

**Why:** người dùng tự quản lý dự án kiểm thử, không có Jira; cần một chỗ duy nhất từ story tới bug.

**How to apply:** kế hoạch chi tiết ở `docs/PLAN.md` (lập lại 21-12-2026 bằng model Fable). Khi lập kế hoạch, người dùng muốn **dùng model Fable** (agent với `model: "fable"`). Xem [[lo-trinh-html]], [[huong-giao-dien]].
