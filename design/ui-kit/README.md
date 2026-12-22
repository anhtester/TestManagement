# UI Kit

Bộ design token và component chuẩn của TestManagement, **cùng hệ với AT UI kit** của AnhTester LMS (`anhtester_lms`: `public/build/css/at-ui.css`, trang mẫu `/ui-kit`). Mọi màn hình chỉ ghép từ đây: không đặt mã màu, cỡ chữ hay khoảng cách cứng; thiếu thì thêm vào UI Kit trước.

| File | Nội dung |
|---|---|
| `tokens.css` | Token: màu sáng / tối, màu đang chọn (5 lựa chọn), tone trang trí, chữ, khoảng cách, bo góc, đổ bóng, kích thước, mật độ, sidebar |
| `components.css` | Component, chỉ dùng biến trong `tokens.css` |
| `theme.js` | Cài đặt của từng người: sáng / tối / theo hệ thống, màu đang chọn, màu sidebar, mật độ, ngôn ngữ |
| `kit.js` | Hành vi component tự vẽ (dropdown, chọn ngày, chọn file, mật khẩu, menu, hộp thoại, ô tự giãn) + từ điển VI / EN |
| `index.html` | Trang UI Kit: mọi token, component, cài đặt và một màn "Danh sách test case" mẫu |
| `../../tools/ui-scan.js` | Bộ dò tự động dùng khi kiểm tra bằng Playwright |

## Cách xem

- Trên claude.ai (riêng tư, chỉ chủ tài khoản): <https://claude.ai/artifact/GfhEmjgLXQLRgTzePzhWXg>
- Trong repo: mở thẳng `design/ui-kit/index.html` bằng trình duyệt.
- Kiểm tra bằng Playwright MCP: Playwright chặn `file://`, nên chạy máy chủ web ở thư mục repo rồi mở `http://127.0.0.1:8765/design/ui-kit/`:

```powershell
python -m http.server 8765 --bind 127.0.0.1
```

## Quyết định chính (người dùng chốt 20-12-2026)

| Hạng mục | Chốt |
|---|---|
| Hệ màu | Theo AT UI kit: **nút chính** xanh da trời = hành động chính (1 nút / màn hình), **xanh dương** = đang chọn (tab, chip, mục menu, nút phụ, link); đỏ = nguy hiểm. Màu lớn để trung tính |
| Màu đang chọn | Mặc định **xanh dương** (thay xanh lá logo của LMS). Người dùng đổi được: Xanh lá logo, Teal, Chàm, Tím. |
| Nút chính | Mặc định xanh da trời phẳng `#008AEE`, chữ trắng đậm 700 (người dùng chọn 21-12-2026). Đổi được 11 màu phẳng theo phần mềm Vancor người dùng đang xài (`tokens.css`, `[data-primary]`) |
| Nút khác | Xanh dương, đỏ đạt 4.5:1 với chữ trắng. Xuất file, tải file dùng màu nút chính; **không có nút đen** (người dùng chốt 21-12-2026) |
| Rê chuột | **Mọi nút chỉ đậm lại, không đổi màu** |
| Tone phụ | 12 tone của LMS cho ô icon thẻ số liệu, nhãn, biểu đồ (theo ảnh dashboard người dùng thích): xanh dương, teal, xanh lá logo, tím, mint, hồng, chàm, cam, xanh trời, vàng, đỏ, slate |
| Cỡ chữ | Nền 15px, **không có chữ nào nhỏ hơn cỡ nền**; ô nhập trên màn cảm ứng từ 16px (dưới 16px điện thoại tự phóng to) |
| Control | **Không dùng control của hệ điều hành**: dropdown, chọn ngày, chọn file, ô tick, radio, tooltip đều tự vẽ theo kit |
| Ngôn ngữ | Tiếng Việt (mặc định) và English. Chữ giao diện lấy từ từ điển; ngày, số, tên tháng theo ngôn ngữ |

## Thang đo

| Nhóm | Giá trị |
|---|---|
| Chữ | 16 · 18 · 20 · 24 · 28 · 36px; Inter (số lớn đậm 800), JetBrains Mono cho ID |
| Khoảng cách | bước 4px: 4 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 |
| Bo góc | 8 (kbd) · 11 (nút, ô nhập) · 14 (ô icon thẻ số liệu) · 16 (thẻ, bảng) · tròn (pill, chip) |
| Control | 36 · 42 · 48px |
| Cỡ chữ gốc | 12–24px, mặc định 15 (`--fs-base`); mọi cỡ chữ, dòng, chiều cao nút / ô nhập / dòng bảng tính từ đó |
| Mật độ bảng | Gọn 40 · Vừa 48 · Thoáng 56px chiều cao dòng |

## Đối chiếu với AT UI kit

Rà soát 20-12-2026 trên toàn bộ class `at-*` của `at-ui.css`.

| AT UI kit | TestManagement | Ghi chú |
|---|---|---|
| `at-btn` + tone, `--soft`, `--outline`, `--ghost`, `--ghost-danger`, cỡ, `--pill`, `--block` | `.btn-*` | Có |
| `at-spinner`, nút đang tải | `.spinner`, `.btn.is-loading` | Có |
| `at-panel`, `at-section`, `at-label` | `.card`, `.section-card`, `.filter__label` | Có |
| `at-stat` + `__icon--{tone}`, `__more` | `.stat`, `.tone-*`, `.stat__more` | Có |
| `at-metrics` | `.metrics` | Có |
| `at-tabs`, `at-tabs--{tone}`, `at-tab` | `.seg`, `.seg-accent`, `.tabs` | Có |
| `at-pill`, `at-count`, `at-tag`, `at-code` | `.pill-*`, `.count`, `.tag`, `.code-chip`, `.code-inline` (trong câu) | Có |
| `at-ico` | `.ico-*` | Có |
| `at-input`, `at-field-*`, `at-search` | `.input`, `.field`, `.help`, `.error-text`, `.input-icon` | Có |
| `at-select2` | `select[data-tm-select]` | Có, có ô tìm từ 8 lựa chọn |
| flatpickr theo kit | `input[data-tm-date]` | Có, lịch tự vẽ, tuần bắt đầu thứ Hai; bấm tháng hoặc năm ở đầu lịch để chọn thẳng |
| `at-file` | `.file` | Có, kiểm loại file + dung lượng; thêm `.upload-list` cho evidence |
| `at-password` | `.password` | Có |
| `at-check`, `at-check-card`, radio | `.check`, `.tick`, `.select-card` | Có |
| `at-select-card(s)` | `.select-card` | Có (chọn agent) |
| `at-menu` | `[data-tm-menu]` + `.menu` | Có, đặt theo màn hình nên khung bảng không cắt |
| `at-modal`, `at-confirm` | `dialog.modal` | Có |
| `at-callout` 4 tone | `.callout-*` | Có |
| `at-empty` | `.empty` | Có |
| `at-page-head` | `.page-head` | Có |
| `at-filters`, `at-filter` | `.filterbar`, `.filterpanel` (nút Bộ lọc thu / mở) | Có |
| — | `.colmenu` (tuỳ chỉnh cột: ẩn, ghim, kéo thứ tự), `.table [data-pin]` | Có |
| — | `.tally` (cụm số liệu nhỏ trong thẻ dự án) | Chỉ trong app |
| `at-pager`, `at-page` | `.pager`, `.pager__page` | Có |
| `at-table`, `--stack`, `at-th-sorts`, `at-table__check`, `at-actions` | `.table`, `.table--stack`, `.sort`, `.tick`, `.row-actions` | Có |
| `at-bulkbar` | `.bulkbar` | Có |
| `at-timeline` | `.timeline` | Có |
| — | `.runlog` (nhật ký chạy của agent) | Có |
| — | `.codebox` (khung mã, nút Sao chép trong khung), `.hljs-*` (tô màu) | Có |
| `at-accordion` | `details.accordion` | Có |
| `at-progress`, `at-progress-list` | `.progress`, `.progress-list` | Có |
| `at-row`, `at-cell`, `at-dl`, `at-kv` | `.detail-grid`, `.cell-title`, `.cell-meta` | Có ở mức cơ bản |
| `at-hscroll` (thanh cuộn ngang nổi) | | **Để sau**: làm khi có bảng nhiều cột thật (giai đoạn 1) |
| `at-diff`, `at-diff-row` | | **Để sau**: so sánh phiên bản test case (giai đoạn 1) |
| `at-lightbox` (`data-at-zoom`) | | **Để sau**: xem ảnh evidence phóng to (giai đoạn 2) |
| `atTour`, `at-onboard`, `at-tour-*` | | **Để sau**: tour hướng dẫn khi có màn hình thật |
| `at-savebar`, `at-form-footer` | | **Để sau**: form dài (giai đoạn 1) |
| `at-strength`, `at-pwgen` | | **Để sau**: trang đăng nhập, đổi mật khẩu (giai đoạn 1) |
| `at-avatar-ring`, `at-profile`, `at-socials` | | **Để sau**: trang hồ sơ, nếu cần |
| `at-chart` (ApexCharts theo kit) | `--chart-*` | Có bảng màu; thư viện biểu đồ chọn ở giai đoạn 1 (Recharts) |
| `at-answer`, `at-qedit`, `at-qreview`, `at-verdict`, `at-emoji`, `at-fb-*`, `at-question-content` | | **Không cần**: riêng cho bài tập, chấm bài, bình luận của LMS |
| `at-drag`, `at-chips`, `at-swatch`, `at-grid`, `at-card` | | **Để sau**: khi có màn cần (sắp xếp, lưới thẻ) |

## Kiểm tra trước khi giao

Mọi thay đổi UI Kit hoặc màn hình phải qua bộ dò `tools/ui-scan.js` (xem rule `giao-dien`): không control thuần, không chữ nhỏ hơn cỡ gốc, không chữ dính, tương phản ≥ 4.5:1 (trừ chữ trên nút gradient, đo riêng), không phần tử bị cắt, không tràn ngang. Chạy ở 1829 · 1024 · 768 · 400 · 360 · 320px × sáng / tối × VI / EN, đủ 5 màu đang chọn và 10 màu sidebar. Kết quả 20-12-2026: sạch ở mọi tổ hợp.

## Đưa vào mã ở giai đoạn 1

- Token → theme của Tailwind (`bg-surface`, `text-muted`, `rounded-md`…) và biến của shadcn/ui.
- Component → React: dropdown = Select / Combobox, chọn ngày = Calendar + Popover, menu = DropdownMenu, hộp thoại = Dialog, tooltip = Tooltip (đều của shadcn/ui, dựng trên Radix).
- Từ điển trong `kit.js` → file ngôn ngữ của Laravel (`lang/vi`, `lang/en`) và thư viện i18n phía React.
- Cài đặt lưu theo tài khoản; server in sẵn `lang`, `data-theme`, `data-accent`, `data-density`, biến `--sb-*` lên `<html>` để trang không nháy màu khi tải.
- Ba mockup đầu dùng chữ 13px và token cũ: đưa về UI Kit trước khi làm các màn còn lại.
