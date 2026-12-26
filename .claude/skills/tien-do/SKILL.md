---
name: tien-do
description: Báo cáo hoặc cập nhật tiến độ dự án TestManagement, kể cả trang lộ trình HTML. Dùng khi người dùng hỏi "kế hoạch đến đâu rồi", "tiến độ", "làm tới đâu", "việc tiếp theo là gì", khi mở phiên mới trên máy khác, hoặc khi vừa xong, vừa bắt đầu một việc.
---

# Tiến độ dự án

Nguồn tiến độ duy nhất là trang **`docs/roadmap.html`**. Dữ liệu nằm trong khối `<script>` của trang:

| Biến | Nội dung |
|---|---|
| `UPDATED` | Ngày cập nhật gần nhất, `dd-mm-yyyy` |
| `CURRENT` | Giai đoạn đang làm (số). Chuyển giai đoạn thì sửa ở đây |
| `PHASES` | 9 giai đoạn (0–8) theo mục 10 của `docs/PLAN.md`; **8 là mọi việc làm ngoài kế hoạch của giai đoạn 1 đến 7** (người dùng chốt 26-12-2026) |
| `GROUPS` | "Chuẩn bị" và 13 hạng mục chức năng theo mục 4 của plan (hạng mục 13 "Quản lý công việc" thêm 21-12-2026, nằm cuối mảng) |
| `ITEMS` | Từng việc (STT = vị trí trong mảng): `p` giai đoạn, `g` hạng mục, `s` trạng thái (`done` · `doing` · `todo` · `drop` = đã bỏ, không tính vào số việc), `d` ngày xong, `t` tên việc, `n` ghi chú, `l` link |
| `ORDER` | Thứ tự đã build thật (mã # của việc), lấy từ lịch sử commit. Trang xếp theo mảng này và đánh số bước `2.5`. Việc mới không cần khai: tự xếp cuối giai đoạn |
| `GUIDE` | Phần "Dựng lại từ đầu": kiến trúc, hợp đồng dữ liệu, bảng, quyền, cổng AI, bảo mật. Người dùng chia sẻ trang này cho người khác dựng lại hệ thống (26-12-2026), nên đổi kiến trúc, bảng, quyền hay công cụ MCP thì sửa cả ở đây |
| `LOG` | Nhật ký cập nhật, mỗi dòng một mốc, cũ trước mới sau |

Bản cũ trên claude.ai (<https://claude.ai/artifact/VXg81Z2YLnGNiokg4h4yqA>) **không cập nhật nữa** từ 21-12-2026.

## Báo cáo

1. Đọc `ITEMS`, `LOG` trong `docs/roadmap.html`, và `.claude/memory/MEMORY.md`.
2. Chạy `git log --oneline -15` và `git status` để biết việc gần nhất và còn gì chưa commit.
3. Trả lời bằng tiếng Việt, ngắn:
   - Một câu trạng thái chung: đang ở giai đoạn nào, đã có mã nguồn chưa, bao nhiêu phần trăm việc đã xong.
   - **Đã xong**, **Đang làm**, **Việc tiếp theo**: theo thứ tự trong `ITEMS`; nói rõ việc nào đang chờ người dùng quyết định.
   - Nếu còn thay đổi chưa commit, nói rõ.
4. Đưa link trang lộ trình để người dùng xem chi tiết.
5. Nếu có việc đang chờ người dùng, kết thúc bằng một câu hỏi về đúng việc đó.

## Cập nhật - làm đến đâu cập nhật đến đó

Người dùng muốn trang luôn phản ánh đúng việc đang làm. Cập nhật **ngay khi bắt đầu một việc** (`s:'doing'`) và **ngay khi xong** (`s:'done'`, `d:` ngày hôm nay), không đợi cuối phiên.

1. Sửa `ITEMS`: đổi `s`, thêm `d` khi xong. Việc mới phát sinh thì thêm dòng với `p` / `g` đúng giai đoạn và hạng mục, **luôn thêm vào cuối mảng** `ITEMS`: STT hiện trên trang (`#12`) là vị trí trong mảng, người dùng dùng số này để trao đổi (yêu cầu 23-12-2026), chèn giữa sẽ làm lệch số. Tính năng làm thêm mà plan không có thì để `p:8`; phải có dòng trong `ITEMS`, không chỉ ghi `LOG`. Việc nào cũng có `n`: nêu cách làm đủ để người ngoài dựng lại, không ghi tên repo thử, địa chỉ hay dữ liệu riêng. Không xoá việc đã có; việc bỏ thì đặt `s:'drop'` và ghi lý do vào `n`.
2. Thêm một dòng vào cuối `LOG` (kèm mã commit nếu đã có) và sửa `UPDATED`.
3. Nếu giai đoạn đổi hoặc đã có mã nguồn, sửa câu "Chưa có mã nguồn" trong `$('lead')` và dòng trạng thái đầu `docs/PLAN.md`, `README.md`.
4. Kiểm tra bằng Playwright theo rule `giao-dien`: chạy `python -m http.server 8765 --bind 127.0.0.1 --directory <repo>` ở chế độ nền (Playwright chặn `file://`), mở `http://127.0.0.1:8765/docs/roadmap.html`, maximize, xem cả sáng và tối. Không có lỗi script nào trong console.
5. **Không** cập nhật bản trên claude.ai: người dùng bỏ bước này ngày 21-12-2026 vì mất thời gian; xem trực tiếp `docs/roadmap.html`.
6. Có quyết định của người dùng hoặc ngữ cảnh mới thì ghi vào `.claude/memory/`.
7. **Xong một giai đoạn** thì rà lại mọi mục còn `todo` của **các giai đoạn trước**, đối chiếu với mã: đã có thì `done`, không cần nữa thì `drop`. Ngày 22-12-2026 người dùng thấy giai đoạn 0 và 1 còn "Chưa làm" những việc đã xong từ lâu.
8. **Xong một giai đoạn** (hoặc xong phần việc người dùng vừa giao) thì mở `docs/roadmap.html` cho người dùng xem, cuộn tới đúng giai đoạn đó và mở phần chi tiết (người dùng dặn 21-12-2026). Mở trong cửa sổ Playwright đã maximize.
9. Commit rồi push ngay, không hỏi (rule `git-va-tien-do`).
