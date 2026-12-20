# Git và ghi tiến độ

- Hỏi người dùng trước khi commit.
- **Commit xong thì push ngay** lên `origin main`, không hỏi lại. Người dùng đã yêu cầu vậy để máy khác luôn pull được bản mới nhất.
- Commit message bằng tiếng Anh, thể mệnh lệnh, như các commit hiện có (`Add project plan for ...`).
- Remote: `origin` trên GitHub, nhánh chính `main`.
- **Làm đến đâu cập nhật đến đó**: bắt đầu hay xong một việc thì sửa ngay trang lộ trình `docs/roadmap.html`, theo skill `tien-do`. Không cập nhật bản trên claude.ai (người dùng bỏ ngày 21-12-2026 vì mất thời gian). Trang này là nơi duy nhất ghi tiến độ; README chỉ trỏ tới nó. Đưa thay đổi của trang vào cùng commit với việc đó.
- Có quyết định mới hoặc ngữ cảnh không suy ra được từ repo (người dùng chọn hướng nào, vì sao, đang chờ ai) thì ghi vào `.claude/memory/`.
- Không commit `.claude/settings.local.json` và `CLAUDE.local.md`: đó là cấu hình riêng của từng máy.
