---
name: huong-giao-dien
description: Diễn biến và lý do các quyết định giao diện ngày 20-12-2026: theo AT UI kit của LMS, xanh dương là màu đang chọn, cam LMS cho nút chính, không control thuần, song ngữ; việc còn chờ
metadata:
  type: project
---

Ngày 20-12-2026, theo thứ tự:

1. Duyệt 3 mockup (kho test case, chạy test, tổng quan): "đúng ý". Yêu cầu: chuyển sáng / tối, màu sidebar tuỳ biến, UI Kit đồng nhất từ đầu.
2. Chọn chữ nền 16px cho cả phần mềm (xem [[co-chu-trang-html]]).
3. Muốn tone hợp AI và Testing, có Teal, Xanh lá, Xanh dương, Cam → rồi chỉ sang repo `C:\wamp64\www\anhtester_lms` (AT UI kit) làm chuẩn tham khảo, kèm ảnh dashboard LMS với bộ tone icon họ "thấy ưng mắt".
4. Chọn: theo vai trò màu của AT (cam = hành động chính, màu "đang chọn" cho tab / lọc / menu) nhưng vẫn cho đổi màu đang chọn; nút có chữ phải đạt 4.5:1.
5. "Màu chính đừng chọn xanh lá nữa, chọn xanh dương" → **xanh dương là màu đang chọn mặc định** (gửi ảnh ô icon xanh dương gradient làm mẫu).
6. Nút cam bản đậm (`#C24E05 → #A84300`) bị chê "tối sẫm quá" → dùng đúng cam LMS `#FB8A2E → #E06004`, chữ đậm + bóng chữ (chấp nhận tương phản thấp hơn 4.5 riêng cho nút cam).
7. "Bất kỳ button nào khi rê chuột thì sẫm lại chứ không đổi màu".
8. Phát hiện dropdown còn là HTML thuần ("Dropdown sao dùng html thuần kìa"), gửi ảnh dropdown của LMS làm mẫu; nhắc thêm Datepicker và Upload file; yêu cầu **"rà soát hết lại để không bị sót ngay từ đầu"** và "chú ý mấy text bị dính".
9. Phần mềm phải có tiếng Việt (mặc định) và English (xem rule `song-ngu`).
10. Tour hướng dẫn: "nếu cần thì design luôn, còn không thì sau này" → Claude để sau, vì cần màn hình thật để trỏ vào. Đã làm 22-12-2026 (xem cuối file).

**Why:** Người dùng muốn TestManagement và AnhTester LMS cùng một hệ nhận diện, và rất để ý chi tiết (control thuần, chữ dính, màu khi rê chuột). Họ phát hiện lỗi qua ảnh chụp, nên Claude phải tự rà toàn bộ trước khi báo xong.

**How to apply:** Trước khi giao bất kỳ thay đổi UI nào: đối chiếu với AT UI kit, chạy `tools/ui-scan.js` đủ các khổ / chế độ / ngôn ngữ theo rule `giao-dien`, thử thao tác thật và tự xem ảnh chụp. UI Kit đã được duyệt cùng ngày ("Duyệt UI Kit này. Giờ tiến hành code thôi"), bản xem <https://claude.ai/artifact/GfhEmjgLXQLRgTzePzhWXg> (slug `7ee023ee-b361-4771-90ef-5022f6cef457`). Còn chờ người dùng: xác nhận giả định "cài đặt giao diện lưu theo tài khoản". Không làm lại mockup nữa: màn hình dựng thẳng trong app theo UI Kit (22-12-2026). Xem [[kiem-tra-giao-dien]], [[mockup-canvas]].

**Góp ý khi dùng app thật (21-12-2026):** bỏ vạch gradient đầu trang; thanh trên cùng đứng yên khi cuộn; mọi trang con có nút Quay lại "theo hướng app chuyên nghiệp"; thẻ Test run màu xanh lá, Bug màu đỏ; menu tài khoản chữ màu thường (không màu link), đủ rộng để email không rớt dòng, avatar thẳng cột icon khi thu gọn sidebar; hồ sơ phải đủ thông tin và có ảnh đại diện. Toast của Sonner mặc định 13px, đã nâng lên 16px; bộ dò không bắt được vì lúc dò không có toast, nên phải dò cả lúc toast đang hiện.

**Đổi màu nút chính (21-12-2026):** gửi ảnh nút Đăng nhập xanh da trời: "Cho màu nút chính màu xanh này đi. Và cho chọn màu button chính trong Giao diện luôn" → mặc định `#008AEE` phẳng (chữ trắng khoảng 3,6:1, chấp nhận như nút cam trước đây), chọn được 11 màu lấy từ mục "Màu chủ đạo" của Vancor (ảnh người dùng gửi). Cũng yêu cầu thao tác nguy hiểm trong Audit log phải có màu riêng và dropdown dài phải có ô tìm.

**Làm đậm màu nút chính (26-12-2026):** người dùng duyệt "Làm đậm cả 9 màu", lên mức tương phản 4,5 với chữ trắng; Tím và Chàm đã đạt nên giữ nguyên. Mặc định từ `#008AEE` thành `#0078CF`. Màu mới phải đạt 4,5 (`PreferencesTest` giữ).

**Màu nút theo ý nghĩa (21-12-2026):** "Save màu xanh dương thì Approve xanh lá chẳng hạn"; kèm ảnh phần mềm Vancor họ đang dùng làm bảng màu (nút phẳng, bo góc, xanh `#008AEE`, xanh lá `#009766`, đỏ `#FB2C36`). Quy ước ở rule `giao-dien`.

**Bóng nút (21-12-2026):** gửi ảnh Vancor: "Các button có đổ bóng nhẹ" → nút màu có bóng nhạt cùng màu, đổ xuống dưới; thay quy định cũ "chỉ bóng xám mảnh".

**Bỏ nút đen (21-12-2026):** gửi ảnh nút tải file mẫu nền đen: "Các màu button bạn đừng dùng màu đen này, thay màu khác" → Claude đổi sang chàm, người dùng chọn lại "dùng màu xanh dương chính luôn đi" → nút xuất / tải file dùng luôn màu nút chính, không có màu riêng. Không dùng nút đen hay xám đậm ở bất kỳ đâu.

**Màu phải chọn tuỳ ý được (21-12-2026):** "2 chỗ này phải cho click chọn màu tuỳ chọn chứ" (màu nhãn ticket, màu sidebar) → bảng chọn màu tự vẽ `components/ui/color-picker.tsx`; chỗ nào cho chọn màu thì có cả màu sẵn lẫn tuỳ ý.

**Bảng, link, thẻ (22-12-2026):** gửi 2 ảnh Vancor: "Bạn nên làm dạng này đối với các bảng có filter nhiều cột" → nút Bộ lọc thu / mở và menu Tuỳ chỉnh cột. Chụp nhãn thẻ số liệu xanh gạch chân: "Tất cả các chỗ có liên kết không dùng link dạng như này" → bỏ gạch chân toàn app. "Các số % nó phải nằm ngang hàng" → dòng phụ sát đáy thẻ. Số liệu trên thẻ dự án dạng nhãn – số: "Chỗ này cần làm cho đặc trưng lên" → 4 ô icon màu, số lớn (`.tally`). Quy ước ở rule `giao-dien`.

**Nhãn "Đang dùng" màu xanh lam (22-12-2026):** gửi ảnh trang Người dùng, nhãn trạng thái đang cùng màu xanh ngọc với vai trò QA: "cho màu khác, xanh lam" → `pill-blue` ở mọi nơi có nhãn này (người dùng, token, requirement).

**Nhãn vai trò QA (Tester) màu xanh lá (22-12-2026):** gửi ảnh trang Vai trò và quyền, chỉ vào nhãn xanh ngọc: "Chỗ màu này cho xanh lá đi" → `pill-green` trong `role-pill.tsx`, áp cho mọi nơi hiện vai trò.

**Tour hướng dẫn (22-12-2026):** người dùng: "Sau khi login xong thì hiện Tour từng bước luôn", "Ưu tiên nếu có Cài đặt hoặc Cấu hình thì tour trước mới đến tạo Project", "Gắn các icon thông tin ở các trang khi end tour còn click bật lại được", gửi ảnh tour và nút (i) của LMS: "Dạng như này. Các button cũng nhỏ gọn". Làm theo atTour của LMS (`.claude/plans/23-onboarding-tour.md` repo LMS): `components/tour/tour.tsx`, bước ở `lib/tours.ts` (tour riêng cho Tổng quan và Tổng quan dự án; mọi trang khác dùng tour chung: tiêu đề → nút chính → lọc → cây module → cột → bảng → xuất), tự bật một lần mỗi trang, lưu ở `users.onboarding`. Thêm trang mới thì thêm tên trang vào `PAGES` và chữ `tour.page.<tên>`.

**Cỡ chữ 15px (22-12-2026):** "Bạn chỉnh text size mặc định về 15px đi thay vì hiện tại 16px". Xem [[co-chu-trang-html]].

**Cài xong về trang Đăng nhập (22-12-2026):** "Cài đặt xong là phải đá về trang Login", kèm toast thành công; dòng cron chuyển sang khung nhắc ở Tổng quan cho Admin tới khi cron chạy.

