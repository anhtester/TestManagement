---
paths:
  - "design/**"
  - "docs/**/*.html"
  - "resources/js/**"
  - "resources/css/**"
  - "resources/views/**"
---

# Giao diện

Chi tiết ở mục 7.3 của `docs/PLAN.md` và `design/ui-kit/README.md` (có bảng đối chiếu với AT UI kit).

## Nguồn chuẩn

- **UI Kit trước, màn hình sau.** UI Kit ở `design/ui-kit/`: `tokens.css` là nguồn duy nhất cho token, `components.css` cho component, `theme.js` cho cài đặt cá nhân, `kit.js` cho hành vi component và từ điển VI / EN. Không viết giá trị cứng (mã màu, `px` lẻ) trong màn hình; thiếu thì thêm vào UI Kit trước, kèm mẫu trên `index.html`.
- **Cùng hệ AT UI kit của AnhTester LMS** (`C:\wamp64\www\anhtester_lms\public\build\css\at-ui.css`, tài liệu `.claude/plans/06-ui-general.md` mục "AT UI kit" của repo đó). Khi cần một thành phần mới, xem LMS đã có chưa và làm cùng kiểu.
- Biến màu trong `design/mockup/*.dc.html` là bản cũ (chữ 13px, chàm), không lấy làm chuẩn.

## Màu và tương tác

- **Nút chính** = hành động chính, mỗi màn hình một nút: mặc định **xanh da trời phẳng `#008AEE`** (người dùng chọn 21-12-2026, thay cam LMS), đổi được trong trang Giao diện qua `data-primary` (11 màu, `Preferences::PRIMARIES`). **Xanh dương** = đang chọn (tab, chip, mục menu, nút phụ, link); người dùng đổi được sang Xanh lá logo, Teal, Chàm, Tím qua `data-accent`. Đỏ = nguy hiểm. Màn hình chỉ dùng `--accent`, `--accent-bg`, `--sel-1/2`… để đổi màu đang chọn là đổi cả app.
- **Màu nút theo ý nghĩa** (người dùng chốt 21-12-2026): Lưu / Tạo / Thêm / Xuất file / Tải file = nút chính (`default`); Duyệt / Xác nhận / Phục hồi = xanh lá (`success`, `ghost-success`); Xoá / Gỡ / Khoá = đỏ (`destructive`, `ghost-danger`); Huỷ / Đóng / Quay lại = xám viền nhẹ (`neutral`). **Không dùng nút đen / xám đậm** (người dùng bỏ 21-12-2026). Đổi màu nút chính chỉ ảnh hưởng nhóm đầu. Nút đặc dùng **màu phẳng** theo phần mềm người dùng đang xài: xanh da trời `#008AEE`, xanh lá `#009766`, đỏ `#E0222C`.
- Màu kết quả Pass / Fail / Blocked / Skip cố định, luôn kèm icon và chữ.
- **Nhãn trạng thái tốt dùng xanh lá `pill-green`** (người dùng chốt 22-12-2026): đã xác minh, đã bật, đã duyệt, đã trả lời, xong, đã áp dụng, đã tạo, đã sửa, trực tuyến. Xanh ngọc `pill-teal` chỉ dùng phân biệt loại mục (User Story, module, requirement…), không dùng cho trạng thái.
- **Tag (`.tag`) màu xám nhạt** (người dùng chốt 22-12-2026: "các tag màu xám được rồi, tránh loè mắt"): một dòng thường có nhiều tag, tô màu sẽ rối.
- **Thao tác nguy hiểm phải có màu riêng, kèm icon** (người dùng yêu cầu 21-12-2026): đỏ = xoá, gỡ, khoá, đăng nhập sai, tắt 2FA; vàng cam = đổi quyền, mật khẩu, xuất dữ liệu; xanh lá = tạo, phục hồi, đăng nhập; xám = đăng xuất. Bảng màu thao tác ở `components/audit-event.tsx`.
- Thông báo (toast) theo màu trạng thái như callout: thành công xanh lá, lỗi đỏ, cảnh báo vàng cam, thông tin xanh dương; nền nhạt + viền + icon đậm, chữ giữ màu thường (người dùng chốt 21-12-2026).
- Màu đậm chỉ cho điểm nhấn nhỏ và thứ bấm được; nền, khung, thanh để trung tính ("không lòe" như LMS).
- **Rê chuột: mọi nút chỉ đậm lại, không đổi màu** (filter brightness; nút chính dùng cặp màu `--primary-hover-*`).
- **Con trỏ chuột riêng** (người dùng yêu cầu 25-12-2026): to, màu gradient, khai ở `tokens.css`. CSS mới viết `cursor: var(--cur-pointer)` (`--cur-default`, `--cur-grab`, `--cur-grabbing`), không viết `cursor: pointer`; trong React dùng class `cursor-pointer` như thường.
- **Mọi nút đều có hiệu ứng khi rê chuột** (người dùng nhắc 24-12-2026 ở nút x của ô tìm và nút X của hộp thoại): bàn tay, đậm lên; nút chỉ có icon thì nổi nền, viền (`.dialog-close`). Nút trình duyệt tự vẽ (x của `input[type=search]`) cũng phải vẽ lại theo UI Kit. Tiêu đề hộp thoại dùng `.dialog-title` (`--fs-h2`).
- **Mọi ô tìm cùng một luật**: không dấu, không cần đúng thứ tự từ, tìm được mọi thứ ghi trong gợi ý của ô; bộ lọc ngầm của trang không được giấu mục đang tìm. Server dùng `App\Support\Search`, giao diện dùng `lib/search.ts`; không tự viết `LIKE`.
- **Lựa chọn có icon thì dropdown cũng hiện icon** (người dùng nhắc 25-12-2026 ở ô chọn loại ticket): loại, trạng thái, priority, severity, nền tảng dùng `useTypeOptions`, `statusIcon`, `levelIcon`, `severityIcon`, `platformIcon` qua `ComboboxOption.icon`.
- **Nút, ô nhập cao 38px ở cỡ chữ 15** (`--control-md`; người dùng chê bản 42px cao, 25-12-2026); màn cảm ứng giữ mức cũ để dễ bấm. Dòng của dropdown, menu dùng cùng chiều cao này.
- **Thanh lọc gọn** (người dùng yêu cầu 25-12-2026): ô tìm rộng tối đa 260px, nút lề trái phải 12px (nhỏ 10, lớn 18).
- **Mã ở đầu trang chi tiết dùng `components/copy-key.tsx`** (người dùng yêu cầu 25-12-2026, theo Jira): rê chuột vào mã mới hiện nút sao chép, bấm thì thành dấu tick kèm tooltip "Đã sao chép"; không đặt nút Sao chép có chữ cạnh mã.
- **Thêm nhanh ticket** (người dùng yêu cầu 25-12-2026, theo Jira): khung `.quick`, ô tiêu đề nhiều dòng, hàng icon chọn loại, Priority, hạn, người; `Combobox` và `DatePicker` nhận `trigger` để làm nút icon.
- **Danh sách tích chọn được thì thao tác nằm ở thanh nổi đáy màn hình** (`components/bulk-bar.tsx`, `bulk-actions.tsx`; người dùng yêu cầu 25-12-2026 theo Jira): thao tác hay dùng có nút riêng (`direct`), còn lại trong Sửa trường; Chọn tất cả lấy mã mọi trang từ prop `allKeys` (`Inertia::optional`).
- **Kanban cuộn trong từng cột** (25-12-2026), không để cột dài kéo cả trang.
- **Nút tải, xuất file phải có trạng thái đang tải** (người dùng báo 25-12-2026 ở nút Xuất cả dự án): dùng `components/download-button.tsx`, menu thì dùng `hooks/use-download.ts`; không đặt link tải thẳng. Ngoại lệ: file sao lưu `.sql`, vì file lớn mà server gửi ngay, trình duyệt tự hiện tiến độ.
- **Vòng focus mảnh** (người dùng chê dày 25-12-2026 ở ô tìm): dùng `--ring-field` (1px) cho ô nhập, `--ring` (2px) cho nút và link; không viết `box-shadow` focus riêng.
- Nút màu đặc có **bóng đổ nhẹ cùng màu nút** (`--glow-*` trong `tokens.css`: 24%, đổ xuống), theo mẫu người dùng gửi 21-12-2026. Không làm đậm hơn: quầng đậm trước đó bị chê "nổi quá". Nút xám / viền không có bóng.
- Sáng / tối / theo hệ thống; màu sidebar tuỳ biến, chữ trên sidebar tự tính để đạt 4.5:1.

## Không dùng control của hệ điều hành

- Dropdown = `select[data-tm-select]`, chọn ngày = `input[data-tm-date]`, chọn file = `.file`, ô tick / radio = `.check` / `.tick`, gợi ý = `[data-tip]` (không dùng thuộc tính `title`; trong app tooltip vẽ nổi trên cùng bằng `components/tip-layer.tsx` nên khung có overflow không cắt mất, sát mép tự lật), hộp xác nhận = `dialog.modal`. Không dùng `input[type=date|color]` hay `<select>` hiện ra.
- **Dropdown dài phải có ô tìm** (người dùng chốt 21-12-2026): từ 8 lựa chọn, hoặc danh sách tăng theo dữ liệu (người dùng, project, module). Trong app dùng `components/ui/combobox.tsx`; chọn ngày dùng `components/ui/date-picker.tsx`; chọn màu tuỳ ý dùng `components/ui/color-picker.tsx`.
- Popover (dropdown, lịch, menu) đặt theo toạ độ màn hình (`position: fixed`), đi theo ô khi trang cuộn, để khung có `overflow` (bảng cuộn ngang) không cắt mất. Phần tử cha không được có `transform` / `filter` — nếu có, popover sẽ bị đặt sai chỗ.
- **Thông báo lỗi phải nói nhập thế nào mới đúng** (người dùng yêu cầu 22-12-2026: "Thông báo như vậy sao biết như nào mới đúng"): nêu quy tắc kèm ví dụ, dùng đúng tên trường trên màn hình. Quy tắc `regex` mới thì thêm câu ở `custom`, trường mới thì thêm tên ở `attributes` trong `lang/vi/validation.php` và `lang/en/validation.php` (`ValidationMessageTest` bắt thiếu). Ô có định dạng riêng còn phải có dòng gợi ý `.help` ngay dưới.
- **Form luôn có `noValidate`** và hiện lỗi bằng `InputError` dưới ô: bong bóng của trình duyệt là control hệ điều hành và luôn theo ngôn ngữ của trình duyệt. Ô hiện chữ in hoa bằng CSS thì server cũng phải đổi sang in hoa trước khi kiểm.
- **Hướng dẫn trỏ tới trang ngoài thì gắn link mở tab mới** (người dùng yêu cầu 23-12-2026): Google Cloud, GitHub, @BotFather, Slack… dùng `components/external-link.tsx` (icon mũi tên ra ngoài, `target="_blank"`, không gửi Referer), đặt ngay sau câu hướng dẫn. Không bắt người dùng tự gõ đường dẫn theo chữ. **Bắt cài thêm phần mềm thì luôn kèm link tới trang tải chính thức** (nhắc lại 25-12-2026), cả ở tài liệu, giao diện lẫn thông báo của lệnh; trang Hướng dẫn tự mở link ngoài ở tab mới (`App\Support\Guide`).
- **Hướng dẫn cho người dùng xem ngay trong app** (người dùng yêu cầu 22-12-2026), ở trang Hướng dẫn kết nối (`/guides/*`, `App\Support\Guide`); giao diện không trỏ người dùng vào file trong repo. Nội dung là `docs/API.md`, `MCP.md`, `RUNNER.md` và bản English ở `docs/en/`: sửa một bản thì sửa cả hai (`GuideTest` bắt lệch).
- **Mã và lệnh hiện trong khung `.codebox`** (người dùng yêu cầu 22-12-2026): tô màu bằng highlight.js (`lib/highlight.ts`, màu `--code-*`), nút Sao chép nằm **trong** khung, không đặt rời bên dưới. Dùng `components/copy-box.tsx`.
- **Trang dài có mục lục thì mục đang đọc sáng theo khi cuộn** (`hooks/use-scroll-spy.ts`).
- **Thanh cuộn** mảnh, không mũi tên hai đầu (người dùng yêu cầu 22-12-2026), định nghĩa một chỗ trong `components.css`. Không khai `scrollbar-width` / `scrollbar-color` ở nơi khác (trừ `scrollbar-width: none`): có là Chrome vẽ lại thanh cuộn hệ thống.
- **Khung cuộn ngang dùng `components/h-scroll.tsx`** (người dùng yêu cầu 25-12-2026): thanh mỏng, nhẹ, luôn dính đáy màn hình. Bảng viết `<HScroll className="table-wrap">`, không đặt `div.table-wrap` trần.
- **Rê chuột vào vùng nào thì chỉ vùng đó cuộn** (người dùng báo 22-12-2026): khung có thanh cuộn riêng cuộn tới cuối thì dừng, không kéo cột bên cạnh hay cả trang theo. Quy tắc `overscroll-behavior: contain` đặt một chỗ trong `components.css`, **chỉ cho cột bên, danh sách nổi và hộp thoại**. Không đặt cho khung nằm trong một vùng cuộn khác (ô soạn thảo, danh sách trong hộp thoại): khung chưa đầy vẫn chặn, rê chuột lên ô nhập sẽ không cuộn được hộp thoại (đã gặp 22-12-2026). **Cột dính có thanh cuộn riêng** thì `max-height` tính từ biến `--fit-top` (chỗ cột đang đứng, `hooks/use-sticky-fit.ts`), không viết `calc(100vh - <số cố định>)`: trang chưa cuộn thì cột nằm thấp hơn mức dính, đáy cột lọt khỏi màn hình và không cuộn tới được (người dùng báo 22-12-2026 ở màn test case). Cột dính mới thì thêm selector vào hook.
- **Nội dung dài dùng trình soạn thảo đầy đủ** (người dùng yêu cầu 22-12-2026): mọi trường hiện bằng `<Markdown>` thì nhập bằng `components/editor/rich-text.tsx` (Tiptap, lưu Markdown sạch, `lib/editor-markdown.ts` có test Vitest: `npm test`), hiển thị bằng `<Markdown rich>`. Gõ thẳng Markdown cũng có nút chèn cú pháp (`lib/markdown-tools.ts`). Trường là cả một file đồng bộ với repo (kho Tài liệu) thì thêm `exact`: file mà trình soạn thảo sẽ viết lại khác đi được mở sẵn ở chế độ Markdown. Hộp thoại có trường này rộng `sm:max-w-6xl`, chia hai cột `.form-split`, hàng nút dính đáy `.dialog-foot`, bấm ra ngoài không đóng.
- **Ô chọn người** hiện ảnh, tên và dòng phụ vai trò · email (người dùng yêu cầu 22-12-2026: danh sách chỉ ghi "PM", "QA" trông như vai trò). Dùng `personOption()` ở `lib/people.ts`; server trả thành viên bằng `Mentions::options()`.
- Mọi control dùng được bằng bàn phím: mũi tên, Enter, Esc, Tab; nhãn `<label for>` trỏ đúng ô.

## Chữ và bố cục

- Font: **Inter** cho giao diện, JetBrains Mono cho mã (người dùng chốt 21-12-2026); luôn tải đủ bộ `latin` và `vietnamese` (`vite.config.ts`).
- **Cỡ chữ gốc do người dùng chọn** (yêu cầu 22-12-2026): 12–24px, **mặc định 15** (người dùng chốt 22-12-2026, trước đó 16), ở Cài đặt giao diện (`Preferences::TEXT_SIZE*`, biến `--fs-base`). Mọi cỡ chữ, dòng, icon, chiều cao nút / ô nhập / dòng bảng cộng trừ từ đó, nên **không viết `font-size`, `line-height` hay chiều cao khung chứa chữ bằng px cứng**: dùng `--fs-*`, `--lh-*`, `--control-*`, `--icon-*`. Bề rộng tối thiểu của bảng dùng `tableWidth()`, hàng thẻ số liệu dùng `.stats`; từ 20px trở lên trang có `data-text-large` để thu gọn thanh trên cùng. Màn mới thử thêm ở 24px.
- **Độ đậm chữ do người dùng chọn** (yêu cầu 25-12-2026): Đậm (mặc định), Vừa, Nhẹ, ngay dưới Cỡ chữ (`text_weight`, `data-weight` đổi các biến `--fw-*`). Không viết `font-weight` bằng số; dùng `--fw-*` hoặc `font-medium`, `font-semibold`, `font-bold`.
- **Logo và tên hệ thống đổi được** (25-12-2026): dùng `components/brand-mark.tsx`, không viết cứng "TestManagement" hay dấu tick. Danh sách phân trang lấy số dòng bằng `Preferences::perPage($request)`.
- **Không chữ nào nhỏ hơn cỡ gốc** (15px ở mặc định), kể cả badge, nhãn cột, chữ phụ. Ngoại lệ duy nhất: nhãn in hoa của thẻ số liệu (`--fs-caps`; người dùng yêu cầu nhỏ lại 25-12-2026). **Ô nhập trên màn cảm ứng luôn từ 16px** (một luật chung cho mọi ô nhập trong `components.css`, không cần thêm class): dưới 16px iPhone tự phóng to khi bấm vào. Phân cấp bằng màu, độ đậm, chữ in hoa. Trang HTML để đọc (lộ trình, báo cáo): nội dung chính 18px.
- Không cắt chữ bằng "…": chữ dài thì xuống dòng; ô nhập tên dài dùng `textarea[data-autosize]`.
- **Tên file, đường dẫn, lệnh, mã nằm trong câu phải tô nổi** (người dùng yêu cầu 22-12-2026): đặt giữa hai dấu `` ` `` trong `lang/*.json` và hiện bằng `components/code-text.tsx` (`.code-inline`). `Heading`, `ConfirmDialog`, `InputError` và toast đã tự làm; chỗ khác phải bọc `<CodeText>`, nếu không dấu sẽ lộ ra.
- Hai đoạn chữ cạnh nhau phải có khoảng cách (gap); không để nhãn và số dính nhau.
- Nhãn luôn sát ô của nó: khối lưới chứa nhãn – ô – gợi ý đặt `align-content: start`, vì thẻ cùng hàng bị kéo cao bằng nhau sẽ làm lưới chia khoảng trống thừa vào giữa (đã gặp 20-12-2026). Nút / icon trong ô (mắt, kính lúp, mũi tên, lịch) nằm giữa chiều cao ô.
- Popover có bề rộng riêng (lịch) thì không kéo theo bề rộng ô; canh mép trái ô.
- Tên class không trùng giữa CSS của trang và `components.css` (đã gặp: `.page` của phân trang trùng `<main class="page">`). Thêm class mới thì kiểm trùng.
- Thanh trên cùng cao khoảng 48px, nút theo `--control-topbar` (người dùng yêu cầu thấp lại 25-12-2026). Khung dính dưới thanh tính từ `--topbar-h`, không viết `80px`.
- Thanh trên cùng (`.topbar`) đứng yên khi cuộn; không có vạch gradient đầu trang (người dùng bỏ 21-12-2026).
- **Form báo lỗi ngay lúc nhập, không đợi bấm nút** (người dùng yêu cầu 25-12-2026): `components/live-validation.tsx` đặt ở layout, tự
  áp cho mọi ô nằm trong `.field` của form `noValidate`. Ô mới chỉ cần khai đúng luật của server: `required`, `type="email"` / `"url"`,
  `passwordrules`, `data-range="1-500"`; ô nhập lại mật khẩu đặt tên `…_confirmation`. Ô mật khẩu có dòng nói cần gì ngay từ đầu.
- **Nút hành động căn phải** ở form, thẻ, hộp thoại (`.form-actions`, `DialogFooter`): nút phụ (Huỷ, Quay lại) đứng trước, nút chính ngoài cùng bên phải, dòng "Đã lưu." đứng ngay trước nút. **Ngoại lệ**: nút nguy hiểm đứng một mình (Xoá tài khoản, Xoá ảnh, Tắt 2FA) giữ bên trái, tách khỏi nhóm nút thường; trang đăng nhập / đăng ký dùng nút rộng hết khung (người dùng chốt 21-12-2026).
- Trang con có nút Quay lại ở đầu trang (`components/back-button.tsx`): **luôn về trang cha**, không theo lịch sử tab (người dùng chốt 21-12-2026: ở project bấm Quay lại phải ra danh sách project). Trang con của dự án (Test case, Requirement, Ticket…) về **Tổng quan của dự án**, chỉ trang Tổng quan mới ra danh sách dự án (người dùng chốt 22-12-2026); `ProjectLayout` tự chọn. Trang không có trang cha (nằm sẵn trên menu trái: Tổng quan, Project, Cài đặt, các trang Quản trị) thì không có nút.
- **Bảng có bộ lọc** (người dùng chốt 22-12-2026, theo mẫu Vancor): trên bảng là một hàng gồm ô tìm có kính lúp (không nhãn), nút **Bộ lọc** thu / mở khung lọc và ghi số bộ lọc đang bật, Bỏ lọc; bên phải là nút **Tuỳ chỉnh cột** (ẩn / hiện, ghim trái / phải, kéo đổi thứ tự) rồi tới nút hành động. Dùng `components/filter-bar.tsx`, `column-menu.tsx`, `data-table.tsx` với `hooks/use-columns.ts`; không tự viết `<table>` và khung lọc riêng. Cột đầu là tên dòng, không ẩn được. Lựa chọn nhớ trên trình duyệt, riêng từng tài khoản.
- **Sắp xếp theo cột** (người dùng yêu cầu 23-12-2026): cột có thứ tự rõ thì bấm tiêu đề để sắp. Cột của `DataTable` khai `sort: true` (bảng phân trang: server sắp, mã cột phải có trong danh sách cho phép, `App\Support\Sort`) hoặc `sort: (row) => giá trị` (bảng nạp đủ dòng); bảng viết tay dùng `components/sort-th.tsx`. Cấp độ, ngày để `sortFirst: 'desc'`. Trang tự dựng lại địa chỉ khi đổi bộ lọc thì đem theo `useSort().params`.
- **Link không có dạng chữ xanh gạch chân** (người dùng chốt 22-12-2026): không gạch chân ở bất kỳ đâu, kể cả khi rê chuột. Tên và mã bấm được dùng `.text-link` (màu chữ thường, rê chuột mới lên màu đang chọn); link nằm giữa câu văn dùng `TextLink` / `.text-link--inline` (có màu). Thẻ số liệu bấm được thì **cả thẻ** là vùng bấm (`.stat--link`).
- **Con số trong báo cáo bấm được và khớp danh sách** (người dùng yêu cầu 23-12-2026): số nào cũng mở đúng danh sách tạo ra nó (`components/number-link.tsx`, `lib/list-url.ts`), số dòng của danh sách bằng đúng con số; danh sách chưa lọc được thì thêm bộ lọc (kèm ô chọn trên màn hình), dùng chung lớp đếm ở server. Số mới thì thêm vào `ReportNumbersTest`. Số gộp nhiều dự án (trang Tổng quan) dùng `components/split-link.tsx`: bấm ra menu chọn dự án rồi mới mở danh sách; dữ liệu đếm ở `App\Queries\OverviewQuery`. Tỉ lệ Pass ở mọi trang = Pass / (Pass + Fail + Blocked); phần trăm làm tròn xuống (`lib/percent.ts`).
- **Menu của dự án nằm dọc trong sidebar**, dưới mục "Dự án" (`components/nav-project.tsx`; người dùng chốt 22-12-2026, bỏ hàng tab ngang vì phải cuộn mới thấy hết). Tiêu đề trang là tên mục, dòng dưới là tên dự án. Thu gọn sidebar thì chỉ còn icon kèm tooltip.
- **Chân thẻ Kanban** (người dùng chốt 25-12-2026): icon loại (bấm chép link), mã (mở ticket), số comment (mở `#comments`), người phụ trách. Không hiện icon Severity, Priority trên thẻ.
- **Loại ticket luôn có nhãn màu kèm chữ** (`TypePill`): Bug đỏ, Epic tím, User Story xanh ngọc, Task xanh dương, Subtask chàm (người dùng yêu cầu 22-12-2026). Ngoại lệ: thẻ Kanban chỉ hiện icon màu kèm gợi ý cho gọn (người dùng yêu cầu 25-12-2026). Tên, icon, màu của loại lấy qua `useTicketType()` / `useTypeOptions()`, không gọi thẳng `t('tickets.type.…')`: dự án có loại tự thêm.
- **Thẻ số liệu tối đa 4 thẻ một hàng** (người dùng yêu cầu 23-12-2026), thẻ thừa xuống hàng dưới; `.stats` tự lo, không đặt số cột riêng.
- **Thẻ cùng hàng phải thẳng nhau** (người dùng yêu cầu 22-12-2026): dòng phụ, cụm số nằm sát đáy thẻ (`margin-top: auto`), để nhãn dài xuống dòng không đẩy lệch thẻ bên cạnh.
- Bố cục hai ngăn cho danh sách / chi tiết; bàn phím là chính (Ctrl+K, phím P / F / B / S khi chạy test); mật độ chỉnh được.

## Kiểm tra giao diện

- **Thử giao diện luôn bằng Playwright MCP, cửa sổ trình duyệt hiện ra** (người dùng chốt lại 22-12-2026: "Bạn chạy test phải bật browser với PW MCP. Luôn bật maximize browser"; trước đó cùng ngày từng chuyển sang chạy ẩn vì cửa sổ bật lên, nay bỏ cách đó). Không dùng `tools/headless.cjs` để tự thử nữa. Báo cho người dùng biết đang thử cái gì, trên dữ liệu nào.
- Dùng cửa sổ rời của Playwright MCP, không dùng khung trình duyệt tích hợp của Claude desktop.
- **Luôn maximize cửa sổ thật** ngay sau lần mở trang đầu tiên của phiên, và sau mỗi lần mở cửa sổ hay context mới, qua CDP bằng `browser_run_code_unsafe` (`Browser.getWindowForTarget` → `Browser.setWindowBounds` `windowState: 'maximized'`); cờ `--start-maximized` không có tác dụng trên máy này. `browser_resize` chỉ đổi viewport, không dùng để maximize. Thử bề rộng nhỏ trong tab riêng (`context().newPage()` + `setViewportSize`).
- Playwright chặn `file://`: chạy `python -m http.server 8765 --bind 127.0.0.1 --directory <repo>` ở chế độ nền rồi mở `http://127.0.0.1:8765/...`.
- **Chạy bộ dò `tools/ui-scan.js`** (cách dùng ở đầu file) sau khi tắt transition: phải sạch ở 1829 · 1024 · 768 · 400 · 360 · 320px × sáng / tối × VI / EN, đủ các màu đang chọn và màu sidebar. Bộ dò bắt: control thuần, chữ nhỏ hơn cỡ gốc, chữ dính, tương phản < 4.5:1, chữ bị cắt, tràn ngang, nhãn xa ô (> 16px), icon lệch tâm ô (> 2px), chữ gợi ý dài hơn ô, dòng chữ chồng nhau, chữ rơi về font hệ điều hành (font web thiếu bộ `vietnamese`), hai nút / ô có viền dính nhau < 3px (người dùng báo 23-12-2026: nút GitHub dính nút passkey ở trang đăng nhập). Gặp loại lỗi mới mà bộ dò chưa bắt được thì **thêm phép đo vào bộ dò** và thử nó trên đúng lỗi đó trước khi sửa.
- **Chỉ kiểm màn vừa làm và chỗ liên quan trực tiếp**, không dò lại cả app mỗi lần (người dùng dặn 21-12-2026, tránh mất thời gian).
- **Rà cả app thì tối đa 4 trình duyệt ẩn cùng lúc**: 8 cái làm trang sập giữa chừng và kết quả bị thiếu (gặp 22-12-2026). Bộ dò không thấy hết: vẫn phải chụp và xem từng màn.
- Thử thao tác thật: mở / chọn bằng chuột và bàn phím, rê chuột, mở menu trong bảng, hộp thoại; chụp ảnh từng trạng thái mở và tự xem trước khi báo xong.
