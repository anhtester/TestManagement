---
name: chuyen-may
description: Chốt phiên làm việc để chuyển sang máy khác hoặc nghỉ, sao cho máy sau pull về là làm tiếp được. Dùng khi người dùng nói "chuyển máy", "lưu lại để làm tiếp", "kết thúc phiên", "bàn giao", "đẩy lên để máy kia dùng".
---

# Chốt phiên để chuyển máy

Mục tiêu: mọi thứ máy sau cần đều nằm trong repo và đã lên `origin`.

## Trên máy đang dùng

1. **Gom ngữ cảnh của phiên.** Xem lại phiên này: người dùng đã quyết định gì, đang chờ gì, việc nào làm dở và dở ở bước nào.
2. **Ghi tiến độ** bằng skill `tien-do` (phần Cập nhật). Việc làm dở ghi rõ trong "Việc tiếp theo", kèm bước kế tiếp.
3. **Ghi memory** vào `.claude/memory/` cho những gì không suy ra được từ repo: quyết định, góp ý của người dùng, lý do, việc đang chờ ai. Nếu thấy memory nào trong thư mục người dùng (`~/.claude/projects/<dự-án>/memory/`) nói về dự án này, chuyển nó vào repo.
4. **Kiểm tra không có bí mật**: `git status` và `git diff`; không để `.env`, token, mật khẩu, `.claude/settings.local.json` hay `CLAUDE.local.md` lọt vào.
5. **Hỏi người dùng** trước khi commit. Liệt kê ngắn các file sẽ commit.
6. Được đồng ý thì commit (message tiếng Anh, thể mệnh lệnh) rồi `git push origin main` ngay. Nếu còn commit cũ chưa push, push luôn.
7. Báo lại: đã đẩy commit nào, máy sau cần chạy gì.

## Trên máy mới

```powershell
git clone https://github.com/anhtester/TestManagement.git
```

hoặc nếu đã có repo:

```powershell
git pull
```

Mở Claude Code trong thư mục repo. `CLAUDE.md`, rules, skills và memory tự nạp; hỏi "kế hoạch đến đâu rồi" để nhận báo cáo tiến độ.

Những thứ **không** đi theo repo, máy mới phải tự có: đăng nhập Claude, connector (claude-artifacts để mở mockup), quyền truy cập GitHub, và về sau là `.env` của dự án.
