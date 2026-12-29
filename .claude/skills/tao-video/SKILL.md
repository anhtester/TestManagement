---
name: tao-video
description: Tạo video giới thiệu hoặc video hướng dẫn sử dụng (HDSD) TestManagement, có giọng đọc tiếng Việt, nhạc nền, thẻ chữ, quay app thật ở 4K. Quay được cả VS Code với terminal chạy lệnh tm và AI chạy test thật; mọi thao tác làm trên bản sao, không đụng dữ liệu thật. Dùng khi người dùng nói "tạo video", "quay video", "video giới thiệu", "video hướng dẫn", "HDSD bằng video", "sửa lại cảnh…", "đổi giọng đọc", "đổi nhạc", hoặc khi có tính năng mới cần video hướng dẫn.
argument-hint: "[giới thiệu | hướng dẫn] [chức năng cần quay]"
---

# Tạo video

Công cụ ở `tools/video/`, mỗi video là một kịch bản ở `tools/video/kich-ban/<tên>.cjs`.

| Loại | `type` | Mẫu để chép | Cách quay |
|---|---|---|---|
| Giới thiệu | `gioi-thieu` | `gioi-thieu.cjs` | Đi nhanh qua nhiều màn, mỗi cảnh một ý, nhãn chương ở góc |
| Hướng dẫn | `huong-dan` | `huong-dan-tm.cjs` | Một chức năng, từng bước, khoanh chỗ cần bấm kèm chú thích; nhãn tự đánh số `Bước 2/8` |

## Các bước

```bash
node tools/video/video.cjs                            # xem kịch bản và giọng đọc đang có
node tools/video/video.cjs up                         # dựng bản sao app (lần đầu khoảng 1 phút); --moi: chép lại mã và dữ liệu
node tools/video/video.cjs quay <video> [cảnh…]       # quay; ghi tên cảnh thì chỉ quay lại các cảnh đó
node tools/video/video.cjs giong <video>              # xem lời nào chưa đọc, hoặc đã đổi
node tools/video/video.cjs ghep <video> --nhe         # ghép ra dist/testmanagement-<video>.mp4, .srt và bản dưới 30 MB
node tools/video/video.cjs kiem <video>               # kiểm khổ hình, khung đen, độ to, viền
node tools/video/video.cjs down                       # dọn bản sao, giữ cảnh đã quay và giọng đọc
```

1. **Hỏi khi chưa rõ**: loại video, chức năng cần quay. Giọng đọc thì dùng mặc định, chỉ hỏi khi người dùng muốn đổi.
2. **Viết kịch bản**, đưa người dùng xem lời đọc trước khi tạo giọng nếu video dài hay nội dung mới.
3. `up`, rồi `quay` thử 2 đến 3 cảnh, xem ảnh, xong mới quay cả video. Quay và ghép cả video thì chạy nền: video 5 phút quay khoảng 8 phút, ghép 4K khoảng 4 phút. Sửa một cảnh rồi `ghep` lại thì chỉ vẽ lại cảnh đó. Báo người dùng trước: cửa sổ Chrome và VS Code sẽ tự mở, đừng đụng vào.
4. Tạo giọng, `ghep`, `kiem`. `kiem` không đạt thì sửa, không giao.
5. **Xem tận mắt** `kiem.png` (mỗi cảnh một ảnh): đúng màn hình, không có hộp lỗi, không lộ token hay tên thật. Lấy thêm vài khung 4K soi viền và chữ.
6. **Mở video cho người dùng xem** ngay khi đạt, và gửi bằng công cụ gửi file: bản 4K xem trên máy, bản `-nhe` cho điện thoại. Nói rõ phần chưa nghe được bằng tai (phát âm từ tiếng Anh, độ to của nhạc).
7. Người dùng muốn đưa lên Google Drive thì tự kéo file vào: connector và Claude in Chrome chỉ gửi được file nhỏ (10 MB), Computer Use không bấm được trong trình duyệt. Không bật Google Drive trên máy (người dùng bảo tháo, 29-12-2026). Mở sẵn thư mục chứa file cho họ.
8. `down`. File trong `dist/` không vào git; chỉ commit kịch bản và công cụ.

## Kịch bản

```js
{
  id: 'tao-token',                    // a-z, 0-9, dấu -
  chapter: 'Làm việc với AI',         // chỉ video giới thiệu
  title: 'Tạo token cho dự án', sub: 'Dự án → tab API → Tạo token',
  say: 'Mở dự án trên web, vào tab API và bấm Tạo token.',
  url: '/projects/CRM',               // hoặc hàm async (h) => đường dẫn
  run: async (h) => { await h.step(h.link('API'), 'Mở tab API'); },
}
```

- Cảnh web: `url`, `run`, thêm `before` (chuẩn bị, chưa quay), `dark`, `guest` (chưa đăng nhập).
- Cảnh terminal: `terminal: { open: 'file:dòng', commands: [{ cmd, wait, ms }] }` thay cho `url` và `run`. `ms` cho lệnh chạy mãi như runner. Lệnh `tm` chạy thật trên bản sao repo skills.
- Tay quay `h`: `click`, `type`, `move`, `scroll`, `text`, `button`, `link`, `mark` (khoanh, chú thích), `step` (khoanh, chờ đọc, rồi bấm), `php` (hỏi bản sao app). Toạ độ theo khung 1600×780. Ưu tiên chọn theo `data-test` và chữ, tránh toạ độ.
- Lời đọc: 1 đến 3 câu mỗi cảnh, nói điều người xem đang thấy. Cảnh tự co giãn 0,9 đến 1,3 lần cho khớp lời; lời quá dài thì đứng hình ở cuối, nên chia cảnh.
- Tinh thần chung của mọi video: hệ thống để **làm việc với AI liên tục**, đồng bộ hai chiều với repo skills (memory `muc-dich-hai-chieu`).

## Giọng đọc

Khai ở `tools/video/giong-doc.json`, mặc định **Đức Huy của SaydiVoice**. Người dùng có thể đổi nhà cung cấp (29-12-2026), nên không viết cứng một nơi nào vào công cụ hay kịch bản.

| `kieu` | Dùng cho | Cách làm |
|---|---|---|
| `file` | SaydiVoice qua MCP, trang web bất kỳ, tự thu âm | `giong <video>` in lời cần đọc và tham số; tạo xong thì `giong <video> --nhap <file hoặc link>`. Một file dài tự tách theo quãng nghỉ |
| `lenh` | Nhà cung cấp có CLI hoặc script gọi API | Khai lệnh với `{van-ban}`, `{ra}`; công cụ tự đọc hết. Khoá API để ở biến môi trường, không ghi vào file |
| `khong` | Video chỉ có nhạc và chữ | Không cần làm gì |

- Chọn giọng: `--giong <tên>` ở lệnh `giong` và `ghep`, hoặc `voice: '<tên>'` trong kịch bản. Mỗi giọng một thư mục riêng, đổi qua lại không mất bản cũ.
- Đổi một câu thì chỉ câu đó phải đọc lại. `--canh <cảnh>` để nhập riêng một đoạn.
- SaydiVoice tính theo ký tự: xem hạn mức còn lại trước khi tạo. Dựng nháp thì dùng `windows-an`, miễn phí.
- Từ viết tắt, tên tiếng Anh khai cách đọc ở `pronunciations`.

Nhạc nền do `lib/music.cjs` tự tạo nên không vướng bản quyền. Đổi bằng `music: '<file>'` trong kịch bản, tắt bằng `music: false`.

## Giữ hình nét

Người dùng chê bản 1080p đầu tiên (29-12-2026): "mờ các viền nét trên giao diện, nhiều chỗ mất các viền border". Chất lượng quan trọng hơn dung lượng. Vì vậy:

- Trang được vẽ sẵn đúng số điểm ảnh của video, xuất 4K, đặt vào khung **1:1, không phóng thu**. Đừng đổi `SIZE` trong `lib/util.cjs` mà không giữ `css × dpr = frame`.
- Ảnh quay chất lượng 98, cả video chỉ nén một lần, đổi màu sang bt709.
- `kiem` đo phần độ đậm còn lại của các nét mảnh so với lúc quay, dưới 95% là không đạt. Chỉ một lần thu nhỏ đã tụt còn 90%.

## Dùng GPU

Người dùng yêu cầu ngày 30-12-2026: **mọi việc xử lý video phải dùng GPU, cả trên laptop**. Trước đó ghép bằng CPU làm máy chạy 100% suốt 10 phút.

- `lib/gpu.cjs` tự nhận GPU: nén bằng NVIDIA, Intel, AMD hoặc Mac, ghép khung bằng Vulkan. Dòng `GPU: …` đầu lệnh `ghep` cho biết đang dùng gì. Mới chạy thật trên NVIDIA (GTX 1650); máy khác thì đọc dòng đó trước.
- Báo "có khâu phải chạy bằng CPU" thì tìm cách sửa (driver, bản ffmpeg đầy đủ) và nói với người dùng, không lẳng lặng chạy tiếp.
- Lệnh `ffmpeg` viết tay ngoài công cụ cũng vậy: `-hwaccel auto`, bộ nén của GPU, không dùng `libx264`.
- CPU chỉ còn đọc ảnh, đổi màu, chữ hiện dần và âm thanh; mọi tiến trình chạy ưu tiên thấp để người dùng vẫn làm việc khác được.
- Giữ khung hình `yuv420p` trên GPU: card 4 GB hết bộ nhớ nếu dùng `rgba`, và bộ ghép Vulkan không nhận hai định dạng khác nhau.

## Bản sao để quay

- `up` lấy **mã đã commit** và chép dữ liệu của app thật sang database `tm_video`, chạy ở cổng 8020, thư mục `../tm-video`. Phần đang sửa dở không lọt vào video.
- Bản sao không gửi gì ra ngoài: Telegram, Slack, email đã gỡ, yêu cầu HTTPS của app bị chặn. Không quay cảnh ghi trên cổng 8000.
- Quay lại một cảnh có ghi dữ liệu (tạo token, sửa test case, `tm sync push`) mà cần trạng thái ban đầu thì `up --moi`, rồi quay lại cả nhóm cảnh nối nhau.
- Cảnh AI chạy test (`runner: 'start'`) dùng tài khoản Claude của máy, khoảng 90.000 token mỗi lần. Chỉ quay lại nhóm `vsrun` tới `aibug` khi cần.

## Lỗi hay gặp

| Hiện ra | Cách xử lý |
|---|---|
| Cảnh hỏng, có ảnh `loi-<cảnh>.png` | Xem ảnh, thường là nút đổi tên hay `data-test`; sửa kịch bản, quay lại đúng cảnh đó |
| Cảnh đầu dài bất thường | App vừa dựng chưa có bộ đệm: quay lại cảnh đó |
| Không tách được đoạn giọng đọc | Tạo lại với quãng nghỉ dài hơn (`pause_ms` từ 1300) |
| Ghép báo thiếu bộ nhớ (`OUT_OF_DEVICE_MEMORY`) | Đóng trình phát video, tab nặng; vẫn thiếu thì giảm số cảnh vẽ cùng lúc trong `lib/build.cjs` xuống 1 |
| Ghép báo không ghi được file | Trình phát (VLC…) đang mở video: đóng lại rồi chạy lại `ghep` |
| Cổng 8020 bận | Đặt `TM_VIDEO_PORT` |
| Không thấy repo skills, VS Code | Đặt `TM_SKILLS_REPO`, `TM_VSCODE` |
