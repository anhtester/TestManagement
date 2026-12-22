---
name: tich-hop-repo-skills
description: Mọi dữ liệu, tính năng phải đi qua đường tích hợp giữa UI hệ thống và repo skills ở máy local (token, tm sync push / pull, REST, MCP), không ghi thẳng database; ý tưởng trang Chat AI đang chờ chốt
metadata:
  type: feedback
---

Người dùng nhấn mạnh ngày 22-12-2026: "Tinh thần của cả hệ thống là phải integration được giữa UI hệ thống và repo source skill AI ở máy local".

**Why:** TestManagement là tầng quản lý phía trên repo skills; giá trị nằm ở vòng khép kín repo ↔ web. Dữ liệu nhét thẳng vào database thì không chứng minh được vòng đó chạy.

**How to apply:**
- Dựng dữ liệu, thử tính năng thì đi đường người dùng thật: token dự án trong `.env` của repo skills, `tm sync push` / `tm sync pull`, REST API, MCP, màn Nhập dữ liệu. Chỉ phần chưa có API mới làm bằng lệnh artisan (`tm:demo-data plans`). Cách dựng: [[chay-app]].
- Tính năng mới phải nghĩ cả hai chiều: web sửa thì về được repo (`tm sync pull`), repo đổi thì lên được web.
- Thử `tm sync pull` trên **bản sao** repo skills trong thư mục tạm, không ghi vào `docs/` thật; xong thì trả mục đã sửa trên web về như cũ.

**Đề xuất chờ chốt (22-12-2026):** người dùng muốn trang Chat AI trên hệ thống ra lệnh cho AI làm trên repo skills đưa lên GitHub. Claude đề xuất: chat → issue / comment `@claude` trên GitHub → GitHub Actions chạy agent, mở PR, `tm sync push` về hệ thống; khoá AI ở GitHub Secrets, không trên server; cần đổi quy tắc "job không nhận prompt tự do từ web" (quyền riêng, audit, chỉ sửa `docs/` qua PR). Mục ở lộ trình giai đoạn 7.
