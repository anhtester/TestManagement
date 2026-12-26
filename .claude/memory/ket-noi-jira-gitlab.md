---
name: ket-noi-jira-gitlab
description: Kết nối Jira, GitLab, GitHub làm 24-12-2026 theo yêu cầu người dùng - đã chạy thật tới đâu, giới hạn khi thử, lựa chọn chờ góp ý, ý học từ Jira
metadata:
  type: project
---

Ngày 24-12-2026 người dùng yêu cầu "Ưu tiên chức năng dễ dùng, tiện lợi kết nối nhiều bên, ví dụ có thể bổ sung chỗ GitLab, Jira". Thay quyết định cũ "Jira bỏ khỏi lộ trình": Jira là **kết nối tuỳ chọn**, hệ thống vẫn chạy đủ khi không nối. Cách làm: `docs/PLAN.md` mục 6.7.

**Đã chạy thật:** issue hai chiều với Jira Cloud, gitlab.com và GitHub (25-12-2026); GitLab CI trên gitlab.com và GitHub Actions, kể cả chạy lại job (25-12-2026), đạt. Repo thử GitHub có sẵn workflow `e2e.yml` cho kết quả giả (1 Pass, 1 Fail, 1 test dự án khác). **Chưa chạy thật:** đăng nhập GitLab, GitLab tự dựng, Jira Server.

**Giới hạn khi thử trên tài khoản thật của người dùng:** Jira chỉ project `TMT` ("không đụng project khác", "không đụng issue có sẵn"); GitLab chỉ project `tm-test`; GitHub chỉ repo riêng tư `anhtester/tm-test`. Người dùng tự đăng nhập, tự dán token. App thử dùng SQLite tạm, không dùng database `testmanagement`.

**Lựa chọn tự quyết, chờ góp ý:**
- Trạng thái theo nhóm chưa làm / đang làm / xong; hai bên cùng đổi thì theo hệ thống này.
- Dev đóng issue thì bug về Testing chờ retest; retest không đạt thì issue mở lại.
- Bug do AI mở chỉ gửi đi sau khi người xác nhận. Chỉ gửi bug tạo từ lúc bật.
- Tiêu đề, mô tả, priority chép một lần; comment và tệp không đồng bộ. Lần nhập đầu tối đa 200 issue đang mở.
- Dự án nối hai nơi thì bug mới gửi sang cả hai.
- Đổi địa chỉ GitLab ở phần SSO thì gỡ các tài khoản GitLab đã liên kết.

**Học từ Jira:** đã làm 25-12-2026 (người dùng chọn): ẩn ticket xong, lọc theo ảnh người, lưu bộ lọc, thu gọn và chuyển cột, thanh thao tác nổi khi chọn tất cả. **Chưa làm, người dùng bảo khoan:** Group by, phím M để viết comment, xuất đúng cột đang hiện. Người dùng muốn đơn giản hơn Jira nên hỏi trước.

**Loại issue lạ (25-12-2026, người dùng hỏi "có tự thêm hoặc mapping không"):** nhập từ Jira, API, MCP đều khớp theo tên, chưa có thì tự thêm loại vào dự án, không có quyền thì thành Task. Hoàn tác lô không gỡ loại đã tự thêm. Gửi ticket sang Jira thì tìm loại cùng tên bên đó, không có thì gửi là Task.

**Phiên Jira đã đăng nhập** (chỉ để xem tham khảo): cookie Atlassian ở `.playwright-mcp/jira-state.json` (git bỏ qua, chỉ có trên máy này), mở bằng `newContext({ storageState })`. Hết hạn thì nhờ người dùng đăng nhập lại.

**Why:** người dùng muốn hệ thống nối được với nơi đội dev đang làm việc, không phải thay thế chúng.
**How to apply:** thêm nơi mới thì thêm một lớp trong `app/Integrations/Trackers/`. Thử thật thì xin phạm vi trước và ghi chữ `[TM test]` vào issue.

Liên quan: [[quan-ly-cong-viec]], [[sso]], [[ra-tinh-nang-23-12]].
