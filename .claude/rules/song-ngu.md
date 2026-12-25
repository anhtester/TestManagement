# Song ngữ Việt / English

Người dùng chốt 20-12-2026: phần mềm có **tiếng Việt (mặc định)** và **English**, mỗi người tự chọn trong Cài đặt giao diện.

- Mọi chữ hiển thị (menu, nút, nhãn, tiêu đề cột, thông báo, lỗi validate, email, xuất file) lấy từ file ngôn ngữ, **không viết cứng** trong view hay component.
  - UI Kit: từ điển trong `design/ui-kit/kit.js`, đánh dấu `data-i18n`, `data-i18n-ph`, `data-i18n-label`, `data-i18n-tip`, `data-i18n-opt`.
  - App: `lang/vi.json`, `lang/en.json` (chữ giao diện React, đọc qua `useT()`; `__()` phía server cũng đọc được) và `lang/vi/*.php`, `lang/en/*.php` của Laravel và thư viện i18n phía React; khoá giống nhau giữa hai ngôn ngữ.
- Chữ giao diện React là file riêng do Vite đóng gói (`resources/js/lib/words.ts`, từ 26-12-2026), không gửi theo trang: sửa `lang/*.json` xong phải `npm run build` mới thấy. Trang chỉ gửi `roleLabels` (tên vai trò Admin tự tạo).
- Thêm chữ mới là thêm cả hai bản. Thiếu bản English thì hiện bản tiếng Việt, không hiện khoá.
- Ngày, số, tiền theo ngôn ngữ: VI `20/12/2026`, `1.040`; EN `12/20/2026`, `1,040`. Lưu và truyền dữ liệu luôn ở dạng chuẩn (ISO `yyyy-mm-dd`, số không định dạng).
- **Không dịch dữ liệu**: TC ID, REQ ID, tag (`@Smoke`), prefix module, nội dung test case từ repo skills giữ nguyên.
- Bản tiếng Việt gọi Project là **Dự án** (người dùng chốt 21-12-2026); tên vai trò **Project Manager** giữ nguyên ở cả hai bản.
- Thuật ngữ kiểm thử dùng chung hai bản: test case, test run, runner, evidence, Pass / Fail / Blocked / Skipped.
- Giao diện phải chịu được chữ English dài hơn: kiểm tra bằng bộ dò ở cả hai ngôn ngữ (rule `giao-dien`).
- Tài liệu trong repo (plan, rule, README) vẫn viết tiếng Việt; chỉ giao diện phần mềm mới song ngữ.
