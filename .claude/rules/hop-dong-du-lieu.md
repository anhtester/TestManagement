# Hợp đồng dữ liệu kế thừa từ repo skills

Hệ thống phải giữ nguyên các hợp đồng của `claude-testing-skills-new`. Chi tiết ở mục 2 và 5 của `docs/PLAN.md`. Khi thiết kế schema, parser, API hay giao diện, kiểm tra lại các điểm sau:

- Chuỗi truy vết `REQ ID → TC ID → run → BUG` là khoá ngoại chính.
- **TC ID không bao giờ đổi hay đánh lại.** Nhập lại là cập nhật theo TC ID và tạo phiên bản mới, không tạo bản ghi mới.
- Một nghiệp vụ dùng một prefix trên mọi nền tảng. Module có đúng một prefix, dải ID dùng chung cho web, mobile, api.
- Chỉ có ba nền tảng `web` · `mobile` · `api`. Android và iOS phân biệt bằng tag `@Android` / `@iOS`.
- Namespace `_<hệ-thống>/` tương ứng một Project.
- TC bị gỡ thì gắn `@Deprecated` và xoá mềm, luôn giữ lịch sử. Không xoá cứng.
- `testId` của script automation chính là TC ID; kết quả CI nối về test case theo trường này.
- Không ghi bí mật thật vào tài liệu. Bước nhập phải quét và chặn giá trị trông như mật khẩu, token.

Muốn đổi một hợp đồng thì hỏi người dùng trước, vì nó ảnh hưởng cả repo skills.
