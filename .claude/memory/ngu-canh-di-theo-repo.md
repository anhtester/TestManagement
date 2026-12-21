---
name: ngu-canh-di-theo-repo
description: Memory, rule, skill và CLAUDE.md của dự án phải nằm trong repo để chuyển máy vẫn làm tiếp được
metadata:
  type: feedback
---

Mọi ngữ cảnh của dự án (CLAUDE.md, `.claude/rules/`, `.claude/skills/`, memory) phải nằm trong repo. Memory ghi vào `.claude/memory/`, không ghi vào thư mục người dùng `~/.claude/projects/...`.

**Why:** Người dùng làm trên nhiều máy tính (yêu cầu ngày 20-12-2026) và muốn máy khác pull về là hiểu được nội dung và tiến trình.

**How to apply:** Có quyết định hoặc ngữ cảnh mới thì ghi ngay vào `.claude/memory/`. Trước khi người dùng rời máy, chạy skill `chuyen-may` để ghi tiến độ, memory rồi commit. **Không hỏi trước khi commit hay push** (người dùng dặn 20-12-2026, nhắc lại 22-12-2026 vì Claude vẫn hỏi). Xem [[nguoi-dung]].
