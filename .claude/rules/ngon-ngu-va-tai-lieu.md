# Ngôn ngữ và cách viết tài liệu

- Trả lời người dùng bằng tiếng Việt.
- Tài liệu trong repo (`README.md`, `docs/`, `design/`, `.claude/`) viết bằng tiếng Việt có dấu. Tên định danh trong mã, tên file, tên bảng và tên trường dữ liệu viết bằng tiếng Anh.
- Văn phong của `docs/PLAN.md`: câu ngắn, đi thẳng vào ý; dùng bảng cho so sánh và danh mục; in đậm điểm then chốt; không viết lời dẫn hay kết luận sáo rỗng.
- **Không dùng dấu gạch dài (U+2014)** ở bất kỳ đâu: chữ giao diện, tài liệu, file xuất ra, comment trong mã, commit message, câu trả lời (người dùng yêu cầu 26-12-2026, vì đọc ra giọng AI). Dùng `-`; trong câu văn thì ưu tiên dấu phẩy, hai chấm hoặc tách câu. Ô trống trong bảng hiện `-`. `node tools/test.cjs code` bắt lỗi này. Ngoại lệ: bộ đọc file (`app/Ingest/`, `lib/markdown.ts`) và test của nó phải nhận được dấu cũ, vì tài liệu đã có của repo skills còn dùng.
- Ngày tháng viết dạng `dd-mm-yyyy`.
- Thuật ngữ kiểm thử giữ tiếng Anh khi tiếng Việt gây khó hiểu: test case, test run, runner, evidence, regression, flaky.
- Một sự việc chỉ ghi ở một chỗ. Tiến độ ở `docs/roadmap.html`, kế hoạch ở `docs/PLAN.md`, quyết định và ngữ cảnh ở `.claude/memory/`. Chỗ khác thì trỏ link, không chép lại.
