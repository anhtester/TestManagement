---
name: tien-do
description: Báo cáo hoặc cập nhật tiến độ dự án TestManagement. Dùng khi người dùng hỏi "kế hoạch đến đâu rồi", "tiến độ", "làm tới đâu", "việc tiếp theo là gì", khi mở phiên mới trên máy khác, hoặc khi vừa xong một việc cần đánh dấu hoàn thành.
---

# Tiến độ dự án

Nguồn tiến độ duy nhất là mục **Tiến độ** trong `README.md`. Lộ trình ở mục 10, điểm cần xác minh ở mục 11 của `docs/PLAN.md`.

## Báo cáo

1. Đọc mục Tiến độ trong `README.md`, mục 10 và 11 của `docs/PLAN.md`, và `.claude/memory/MEMORY.md`.
2. Chạy `git log --oneline -15` và `git status` để biết việc gần nhất và còn gì chưa commit.
3. So với lộ trình: đang ở giai đoạn nào (0 đến 5), giai đoạn đó còn thiếu gì.
4. Trả lời bằng tiếng Việt, ngắn:
   - Một câu trạng thái chung: đang ở giai đoạn nào, đã có mã nguồn chưa.
   - **Đã xong**: các mục chính, kèm link file.
   - **Chưa làm**: theo thứ tự ưu tiên, nói rõ việc nào đang chờ người dùng quyết định.
   - Nếu còn thay đổi chưa commit, nói rõ.
5. Nếu có việc đang chờ người dùng, kết thúc bằng một câu hỏi về đúng việc đó.

## Cập nhật

Khi một việc vừa xong hoặc có việc mới:

1. Trong `README.md`: chuyển mục sang "Đã xong" và đánh `[x]`, thêm việc mới vào "Việc tiếp theo", sửa dòng "Cập nhật dd-mm-yyyy" và dòng **Trạng thái** nếu giai đoạn đã đổi.
2. Nếu đã có mã nguồn hoặc giai đoạn đổi, sửa dòng trạng thái ở đầu `docs/PLAN.md`.
3. Nếu có quyết định của người dùng hoặc ngữ cảnh mới, ghi vào `.claude/memory/` theo hướng dẫn trong `CLAUDE.md`.
4. Hỏi người dùng trước khi commit.
