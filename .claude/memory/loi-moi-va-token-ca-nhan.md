---
name: loi-moi-va-token-ca-nhan
description: Mời vào dự án qua email, API token cá nhân, xoá vĩnh viễn từ thùng rác (người dùng yêu cầu 26-12-2026, theo mẫu Jira / Atlassian); lựa chọn chờ góp ý, phần chưa thử thật
metadata:
  type: project
---

Người dùng gửi ảnh Jira (Add people) và trang API tokens của Atlassian ngày 26-12-2026, yêu cầu làm tương tự; cùng ngày yêu cầu thùng rác "phải có chức năng xoá vĩnh viễn" và "dọn sạch thùng rác chủ động".

**Claude tự chọn, chờ góp ý:**
- Project Manager chỉ mời được người đã có tài khoản; muốn mời người mới thì Admin bật ở Cài đặt chung (mặc định tắt), vì trước đó người dùng chốt chỉ Admin tạo tài khoản.
- Token cá nhân không bao giờ là token tin cậy; Project Manager không thấy token cá nhân của thành viên, chỉ chặn được bằng cách tắt quyền tạo token. Lệnh `tm` và runner chưa dùng được token cá nhân.
- Xoá vĩnh viễn trước 30 ngày: chỉ Project Manager và Admin, chỉ trên web; mã vẫn giữ, không cấp lại.

**Chưa thử:** gửi email mời qua máy chủ mail thật.

Liên quan: [[sso]], [[thong-bao-ngoai-app]], [[quan-ly-cong-viec]].
- **Hạn dùng token** (27-12-2026, người dùng yêu cầu chọn bằng lịch, rồi "hoàn thiện để share cho người dùng"): Claude tự chọn, chờ góp ý: tối đa 365 ngày, dùng đến hết ngày đã chọn, nhắc trước 7 ngày và khi vừa hết hạn. Không làm gia hạn token cũ: kế hoạch chốt hết hạn thì cấp lại.
