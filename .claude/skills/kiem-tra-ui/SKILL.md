---
name: kiem-tra-ui
description: Rà lỗi UI/UX của TestManagement theo chuẩn chung (Nielsen, WCAG 2.2) bằng bộ dò tự động và danh sách kiểm tay, rồi sửa lỗi tìm thấy. Bắt được bấm đúp gửi hai lần, bấm ra ngoài hay Esc mất nội dung đang nhập, rời trang mất form, nút và nhãn sát nhau, vùng bấm nhỏ, thiếu trạng thái đang gửi, mã dịch lộ ra, cột bị bóp hẹp khi thu gọn, chữ bẻ dọc, cuộn chậm. Dùng khi người dùng nói "check UI", "rà UI/UX", "còn lỗi giao diện nào không", "bị sát", "bấm đúp", "mất dialog", "bị gì rồi", "kì vậy", "lag", khi vừa thêm màn hình, form hay hộp thoại mới, trước khi giao bản mới.
argument-hint: "[trang hoặc tính năng cần rà, để trống là cả app]"
---

# Kiểm tra UI/UX

Hai lớp: **bộ dò** bắt những gì đo được, **danh sách kiểm tay** cho những gì phải nhìn. Bộ dò sạch chưa có nghĩa là xong.

## 1. Chạy bộ dò

```bash
npm run build                                          # bộ dò xem bản đã dựng
node tools/test.cjs hanh-vi                            # cả app, trên dự án mẫu dựng riêng, khoảng 3 phút
TM_ONLY="tickets|members" node tools/test.cjs hanh-vi  # chỉ vài trang, dùng khi đang sửa (đừng bắt đầu bằng /: Git Bash đổi thành đường dẫn)
```

- Mọi lệnh ghi bị chặn ở trình duyệt, app thử dựng riêng nên không đụng dữ liệu của ai. **Không trỏ vào cổng 8000.**
- Mở cửa sổ Chrome thật (5 luồng, mỗi luồng một profile), không chạy ẩn. Báo người dùng trước khi mở.
- Chạy một mình. Chạy cùng lúc với `smoke` thì máy quá tải, báo hỏng giả (gặp 26-12-2026).
- Mỗi trang được dò ở 400px và 1313px. Trang có nút thu gọn cột (`fold-…`, `tree-toggle`) thì dò thêm **mọi tổ hợp thu gọn** ở 1030, 1313, 1500, 1700px.
- Dòng "chưa thử được" có `Timeout` hay `không thấy lại nút` thường do máy đang bận: chạy lại riêng trang đó bằng `TM_ONLY` rồi mới kết luận. Lần nào cũng đúng những nút đó thì một nút bấm trước đã nhớ trạng thái lên trình duyệt và che chúng đi (thu gọn cột Kanban, 27-12-2026): thêm nút đó vào `TOGGLE` trong `tools/ui-behavior.js`.
- Thêm màn hình thì thêm địa chỉ vào `urls` / `inP` trong `tools/ui-behavior.js`. Nút và hộp thoại trên trang được tự tìm.

| Loại | Nghĩa | Chuẩn |
|---|---|---|
| `outside` · `escape` · `close` | Đang nhập mà bấm ra ngoài, Esc, nút X thì mất nội dung | Nielsen 5 (ngăn lỗi), WCAG 3.3.4 |
| `nag` | Chưa nhập gì mà đóng vẫn bị hỏi | Nielsen 3 (tự do thao tác) |
| `leave` | Form cả trang đang nhập, sang trang khác thì mất | Nielsen 5 |
| `double` | Bấm đúp thì gửi hai lần | Nielsen 5 |
| `busy` | Đang gửi mà nút không khoá, không báo gì | Nielsen 1 (thấy trạng thái) |
| `focus` | Mở hộp thoại mà bàn phím không vào trong | WCAG 2.4.3 |
| `scan` → `near`, `touch`, `stuck` | Nút, nhãn, chữ sát nhau hoặc sát mép khung | Luật gần nhau (Gestalt) |
| `scan` → `target` | Vùng bấm dưới 24px mà nằm sát vùng bấm khác | WCAG 2.5.8 |
| `scan` → `name` | Nút, ô nhập không có tên cho trình đọc màn hình | WCAG 4.1.2 |
| `scan` → `contrast` | Chữ dưới 4.5:1 | WCAG 1.4.3 |
| `scan` → `row`, `offCenter`, `spacing` | Lệch hàng, lệch tâm, nhãn xa ô | Rule `giao-dien` |
| `scan` → `column` | Phần chính (chi tiết, nội dung) hẹp hơn cột bên cạnh | Rule `giao-dien` |
| `scan` → `squeezed` | Một mã, một từ bị bẻ dọc thành nhiều dòng vì cột quá hẹp | Rule `giao-dien` |
| `scan` → `uneven` | Thẻ cùng hàng mà hàng nút cuối thẻ không ngang nhau | Rule `giao-dien` |
| `scan` → `key`, `cut`, `overlap`, `overflowX` | Mã dịch lộ ra, chữ bị cắt, đè, tràn ngang | Rule `giao-dien` |

Dòng "chưa thử được" không phải lỗi, nhưng phải tự mở nút đó thử tay và nói rõ trong báo cáo.

## 2. Kiểm tay

Mở bằng Playwright MCP, cửa sổ maximize (rule `giao-dien`), **trên dữ liệu thật ở cổng 8000**, chỉ xem, không ghi. Xem ở cỡ cửa sổ thật và 400px, VI và EN, sáng và tối.

**Form và hộp thoại**
- [ ] Lỗi hiện ngay dưới ô, nói nhập thế nào mới đúng; gửi lỗi thì chữ đã nhập còn nguyên, cuộn tới ô sai.
- [ ] Enter trong ô một dòng thì gửi; trong ô nhiều dòng thì xuống dòng.
- [ ] Hộp thoại dài: tiêu đề và nút cuối luôn thấy, cuộn được trên điện thoại.
- [ ] Đang mở dropdown hay lịch trong hộp thoại: Esc chỉ đóng danh sách, không đóng hộp thoại.
- [ ] Xoá, thu hồi, gửi ra ngoài: có hỏi lại, nêu rõ tên thứ bị ảnh hưởng, nút đỏ nằm bên phải.

**Phản hồi**
- [ ] Mọi thao tác có kết quả thấy được: thông báo, đổi trạng thái, hoặc mục mới hiện ra.
- [ ] Tải quá một giây thì có dấu hiệu đang tải. Mất mạng thì báo, bấm lại được.
- [ ] Đổi từng bộ lọc rồi so **mọi con số trên trang** (thẻ đếm, chip, số trên nút) với danh sách: phải cùng phạm vi. Tải lại cả trang mà số đổi là lỗi.
- [ ] Cây, dropdown lọc không có lựa chọn nào dẫn tới danh sách trống; thử với một module chưa có dữ liệu.
- [ ] Danh sách trống nói vì sao trống và làm gì tiếp; lọc không ra thì có nút bỏ lọc.
- [ ] Nút bị khoá thì người dùng đoán được vì sao, hoặc có gợi ý.

**Chữ và nút dễ hiểu** (góp ý của người dùng 26-12-2026)
- [ ] Từ nghiệp vụ trên nút (Duyệt, Mở lại, Chạy bằng AI…) có tooltip hoặc câu giải thích: bấm thì chuyện gì xảy ra. Người dùng phải hỏi "nghĩa là sao" là chưa đạt.
- [ ] Việc cần điều kiện (runner đang mở, quyền, đã nối dịch vụ) thì báo **trước khi bấm**, kèm nút đi tới chỗ làm điều kiện đó.
- [ ] Làm được cho một mục thì làm được cho nhiều mục đã chọn, ngay trên danh sách (duyệt, chạy, đổi trạng thái).
- [ ] Đi được tới việc tiếp theo ngay tại chỗ: thấy mục Fail thì lọc và chạy lại được luôn, ở mọi trang có kết quả đó.
- [ ] Hai nút hay phím ngược chiều nhau xếp theo chiều đi: lùi bên trái, tới bên phải (J lùi, K tới).
- [ ] Chữ do AI hay người dùng viết bằng Markdown thì hiện bằng `<Markdown rich>`, không hiện `**` và dấu `` ` `` thô (nhật ký chạy, tóm tắt job, comment).
- [ ] Gợi ý điền sẵn lấy từ dữ liệu thật phải được làm sạch: gộp trùng, bỏ câu mô tả dài, mỗi ô một loại thông tin.

**Đi lại**
- [ ] Từ mỗi mục bấm sang được mọi mục nó nhắc tới và quay ngược lại: Story, REQ, TC, lần chạy, bug. Không phải chép mã đi tìm. Mã không có trong dự án thì trang báo rõ, không để trống.
- [ ] Đang làm dở ở một mục (chấm lần chạy) mà cần sửa mục liên quan thì sửa được ngay tại chỗ.
- [ ] Nhật ký, lịch sử, danh sách có giờ, không chỉ có ngày.
- [ ] Nút Back của trình duyệt về đúng chỗ, bộ lọc và trang đang xem còn nguyên. Đang nhập dở (form hay hộp thoại) mà bấm Back thì phải hỏi, chữ còn nguyên.
- [ ] Tải lại trang (F5) vẫn ở đúng tab, đúng mục.
- [ ] Đi hết trang bằng Tab, thấy rõ đang đứng ở đâu.

**Bố cục**
- [ ] Khoảng cách trong một nhóm nhỏ hơn khoảng cách giữa hai nhóm. Nút cạnh nhau cách 8px, hàng nút chỉ có icon tối thiểu 4px.
- [ ] Cột bảng theo nội dung: cột ngắn ôm sát chữ, cột chữ dài nhận chỗ còn lại.
- [ ] Trang chia cột: thử thu gọn từng cột, rồi thu gọn nhiều cột cùng lúc, kéo cửa sổ từ rộng tới hẹp qua từng mốc. Phần chính luôn rộng nhất.
- [ ] Lăn chuột khi con trỏ nằm **ngoài** khung đang cuộn, lúc cột đang mở và lúc thu gọn: trang phải đi đủ quãng, không giật. Nội dung dài thật (test case nhiều bước) mới lộ.
- [ ] Thanh cuộn bình thường ẩn, rê chuột vào khung thì hiện, cả thanh ngang của Kanban và bảng rộng.
- [ ] Bảng trong file Markdown: cột mã nằm trọn một dòng, bảng rộng quá thì cuộn ngang trong bảng.
- [ ] Phân trang hiện số trang, trang đầu và trang cuối, bấm thẳng tới được; không chỉ có Trước / Sau.
- [ ] Mỗi màn hình một nút chính; tên dài, số lớn, 0 dòng, 1 dòng, nhiều trang đều không vỡ.

## 3. Sửa

Sửa ở **chỗ dùng chung** trước, để màn hình sau tự đúng:

| Lỗi | Chỗ sửa |
|---|---|
| Mất nội dung trong hộp thoại | `components/ui/dialog.tsx` (`guard`); cách so nội dung ở `lib/draft.ts` |
| Mất form khi rời trang | `components/leave-guard.tsx`; form không cần giữ thì thêm `data-no-guard` |
| Mất form khi bấm Back, F5 | `lib/back-guard.ts` (đăng ký trước `createInertiaApp`, nếu không Inertia đổi trang trước), hộp thoại trả lời qua sự kiện `tm:has-draft` |
| Cột bị bóp, thu gọn cột | `components.css` mục "Khung xem" và "Thu gọn cột bên": mỗi trạng thái một quy tắc có `:not(…)` rõ ràng, không trông vào thứ tự viết |
| Cuộn chậm, giật | `hooks/use-sticky-fit.ts` (`--fit-need`), biến CSS đổi khi cuộn khai `@property … inherits: false` |
| Gửi hai lần | `lib/duplicate-guard.ts` (Inertia), `lib/http.ts` (`postJson`) |
| Không có trạng thái đang gửi | `useForm().processing`; gọi thẳng `router` thì `hooks/use-sending.ts`, kèm `<Spinner />` |
| Khoảng cách, cỡ vùng bấm, màu | `design/ui-kit/components.css`, không vá riêng từng trang |

- Lỗi ở một chỗ thì tìm chỗ tương tự và sửa luôn (memory `sua-het-cho-tuong-tu`).
- Bộ dò báo sai thì sửa bộ dò, ghi lý do ngay tại dòng đó. Không nới ngưỡng cho qua.
- Lỗi người dùng thấy mà bộ dò không bắt được: thêm cách bắt vào bộ dò trước, **chạy nó trên bản còn lỗi để chắc nó báo**, rồi mới sửa. Dữ liệu mẫu ngắn có thể không lộ lỗi mà màn hình của người dùng lộ (gặp 26-12-2026).
- Sửa xong chạy lại bộ dò ở trang đó, rồi `node tools/test.cjs changed code`, cuối cùng `ui`. Đang sửa một bước của smoke thì chạy riêng: `TM_STEP="Back|Mời" node tools/test.cjs ui`.
- Lỗi đáng nhớ ghi vào `docs/BUGS.md`; quy tắc mới ghi vào `.claude/rules/giao-dien.md`.

## 4. Báo cáo

Tiếng Việt, ngắn: đã dò bao nhiêu trang, hộp thoại; lỗi nào đã sửa và người dùng sẽ thấy khác gì; mục nào chưa thử được. Phân biệt rõ phần bộ dò chạy với phần đã tự nhìn.
