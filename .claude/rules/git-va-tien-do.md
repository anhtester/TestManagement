# Git và ghi tiến độ

- Hỏi người dùng trước khi commit.
- **Commit xong thì push ngay** lên `origin main`, không hỏi lại. Người dùng đã yêu cầu vậy để máy khác luôn pull được bản mới nhất.
- Commit message bằng tiếng Anh, thể mệnh lệnh, như các commit hiện có (`Add project plan for ...`).
- Remote: `origin` trên GitHub, nhánh chính `main`.
- Xong một việc trong danh sách "Việc tiếp theo" của `README.md` thì đánh dấu `[x]`, cập nhật ngày, và thêm việc mới phát sinh. Làm trong cùng commit với thay đổi đó.
- Có quyết định mới hoặc ngữ cảnh không suy ra được từ repo (người dùng chọn hướng nào, vì sao, đang chờ ai) thì ghi vào `.claude/memory/`.
- Không commit `.claude/settings.local.json` và `CLAUDE.local.md`: đó là cấu hình riêng của từng máy.
