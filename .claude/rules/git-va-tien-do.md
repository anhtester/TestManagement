# Git và ghi tiến độ

- **Pull mã mới nhất trước, rồi mới làm việc.** Đầu mỗi việc, kể cả việc chỉ chạy hay build app, chạy `git pull --ff-only origin main` trước mọi bước khác (người dùng yêu cầu 27-12-2026: "Lúc nào cũng cần pull source mới nhất về trước rồi mới làm việc"). Áp dụng cho mọi repo được làm việc cùng. Không pull được vì có thay đổi chưa commit hay lệch nhánh thì báo người dùng, không tự bỏ thay đổi.
- **Xong một việc và kiểm tra đạt thì tự commit, push luôn, không hỏi.** Người dùng nhắc lại ngày 22-12-2026: "Tôi bảo là lúc nào cũng commit push mà sao hỏi quài vậy". Áp dụng cho repo này, repo skills `claude-testing-skills-new` và repo dạy học `playwright-typescript-framework-ai` (nhắc lại 23-12-2026: "Luôn commit push khỏi hỏi").
- Nhiều phiên có thể cùng sửa một thư mục: chỉ `git add` đúng file của việc mình làm; file có thay đổi của phiên khác thì tách ra, không gộp phần đang làm dở của họ.
- **Commit xong thì push ngay** lên `origin main`, không hỏi lại. Người dùng đã yêu cầu vậy để máy khác luôn pull được bản mới nhất.
- Commit message bằng tiếng Anh, thể mệnh lệnh, như các commit hiện có (`Add project plan for ...`).
- Remote: `origin` trên GitHub, nhánh chính `main`.
- **Làm đến đâu cập nhật đến đó**: bắt đầu hay xong một việc thì sửa ngay trang lộ trình `docs/roadmap.html`, theo skill `tien-do`. Không cập nhật bản trên claude.ai (người dùng bỏ ngày 21-12-2026 vì mất thời gian). Trang này là nơi duy nhất ghi tiến độ; README chỉ trỏ tới nó. Đưa thay đổi của trang vào cùng commit với việc đó.
- Có quyết định mới hoặc ngữ cảnh không suy ra được từ repo (người dùng chọn hướng nào, vì sao, đang chờ ai) thì ghi vào `.claude/memory/`.
- Không commit `.claude/settings.local.json` và `CLAUDE.local.md`: đó là cấu hình riêng của từng máy.
