---
name: mockup
description: Xem, sửa hoặc thêm màn hình mockup giao diện của TestManagement (canvas thiết kế trên claude.ai và các file design/mockup/*.dc.html). Dùng khi người dùng muốn mở mockup, góp ý giao diện, thêm màn hình mới (requirements, bug, truy vết, runner, kế hoạch) hoặc đồng bộ mockup về repo.
---

# Mockup giao diện

## Hai bản của mockup

| Bản | Ở đâu | Dùng để |
|---|---|---|
| Canvas trên claude.ai | Link trong `design/mockup/README.md` | Xem và sửa; riêng tư, chỉ chủ tài khoản mở được |
| Mã nguồn trong repo | `design/mockup/*.dc.html` + `canvas.json` | Tham chiếu khi dựng React, và để máy khác có bản sao |

File `.dc.html` cần trình chạy `support.js` của canvas nên mở trực tiếp bằng trình duyệt sẽ không hiển thị.

## Mở cho người dùng xem

1. Lấy link canvas từ `design/mockup/README.md`, kiểm tra bằng `get_artifact` của connector claude-artifacts.
2. Mở bằng Playwright MCP trong cửa sổ trình duyệt rời (`browser_navigate`) và maximize cửa sổ, theo mục "Kiểm tra giao diện" của rule `giao-dien`. Không dùng khung trình duyệt tích hợp của Claude desktop.
3. Nếu trang báo "Sign in to view this page": trình duyệt chưa đăng nhập claude.ai. Nhờ người dùng tự đăng nhập trong cửa sổ đó, hoặc đưa link để họ mở bằng trình duyệt của mình. Không tự nhập mật khẩu.

## Sửa hoặc thêm màn hình

Canvas được tạo từ một artifact type, nên không thay được cả trang bằng `publish_version`.

1. Gọi `list_files` trên canvas trước; làm theo cách nó hướng dẫn để đọc và sửa từng file.
2. Màn hình mới chỉ dùng token và component của UI Kit trong `design/ui-kit/` (chép biến từ `tokens.css` và lớp từ `components.css` vào `<helmet>` của artboard, không tự đặt giá trị khác), chữ từ 16px, có cả sáng và tối, sidebar đổi màu được, theo rule `giao-dien`.
3. Dữ liệu mẫu lấy từ repo skills (hệ thống Perfex CRM) như các màn hình hiện có. Phần bịa thêm thì ghi vào mục "Dữ liệu trong mockup" của `design/mockup/README.md`.
4. Sửa xong, chép bản mới của từng file về `design/mockup/` (cả `canvas.json` nếu vị trí đổi) để repo luôn khớp với canvas.
5. Cập nhật bảng file trong `design/mockup/README.md` và trang lộ trình `docs/roadmap.html` (skill `tien-do`).
6. Commit rồi push ngay, không hỏi (rule `git-va-tien-do`).

## Ghi nhận góp ý

Người dùng duyệt hoặc góp ý hướng giao diện thì ghi quyết định vào `.claude/memory/` (loại `project`, kèm ngày), và sửa mục 7.3 của `docs/PLAN.md` nếu nguyên tắc giao diện thay đổi.
