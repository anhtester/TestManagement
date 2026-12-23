---
name: nang-cap-va-khoi-phuc
description: Nâng cấp và khôi phục sao lưu trên web (người dùng giao 24-12-2026 "Làm cả hai"); các điểm Claude tự chọn, chờ góp ý; phần chưa thử
metadata:
  type: project
---

Người dùng hỏi hai việc này là gì, nghe giải thích xong thì nói "Làm cả hai". Thiết kế ở `docs/PLAN.md` mục 4.2, hướng dẫn ở `docs/INSTALL.md`.

**Claude tự chọn, chờ góp ý:**
- Còn migration chưa chạy thì **dừng cả hệ thống** (web, API, MCP, việc nền) tới khi Admin bấm Nâng cấp. **Why:** mã mới chạy trên bảng cũ thì lỗi 500 hoặc ghi sai dữ liệu.
- Khôi phục đưa **cả nhật ký hoạt động** về lúc sao lưu, trái với "audit log không sửa được"; bù lại luôn có bản sao lưu an toàn và một dòng `backup_restored`.
- Khôi phục xong mọi người đăng nhập lại: cùng số id có thể là người khác ở bản sao lưu.
- Không cho tải file `.sql` lên qua web, vì chạy file đó là chạy SQL tuỳ ý. File đã tải về thì chép vào `storage/app/private/backups`.

**Chưa thử:** hosting cPanel thật, cơ sở dữ liệu rất lớn.

Liên quan: [[chay-app]], [[cai-dat-windows]], [[ra-tinh-nang-23-12]].
