# Cài TestManagement bằng Docker

Cách cài cho **macOS**, dùng được cả trên Windows và Linux. Máy chỉ cần Docker, không phải cài PHP, MySQL hay Node.

## Cài

1. **Cài Docker trước**: tải [Docker Desktop](https://www.docker.com/products/docker-desktop/), cài rồi **mở lên**, chờ tới khi báo đang chạy. Máy Mac thì chọn đúng loại chip: Apple silicon (M1 trở lên) hoặc Intel.

   Windows: chọn **All-users installation** và **WSL 2**, rồi khởi động lại máy khi được yêu cầu. Kiểu *Per-user* báo thiếu *Virtual Machine Platform* nếu máy chưa bật WSL 2; muốn dùng kiểu đó thì [cài WSL](https://learn.microsoft.com/windows/wsl/install) trước.

2. Lấy phần mềm về một thư mục sẽ giữ lâu dài:

   - **Có file zip** `testmanagement-windows-mac-….zip`: bấm đúp để giải nén, được thư mục `TestManagement`.
   - **Có quyền vào repo** và máy đã có [Git](https://git-scm.com/downloads):

     ```bash
     git clone https://github.com/anhtester/TestManagement.git
     cd TestManagement
     ```

3. Dựng và bật. Lần đầu mất vài phút, cần có mạng.

   - **Mac**: bấm đúp **`install.command`**. File tự mở Docker Desktop nếu chưa chạy, tự chọn cổng khác nếu cổng 8000 đang bận, xong thì mở trình duyệt.

     Lần đầu macOS có thể chặn file tải từ mạng: bấm **Done**, vào **System Settings → Privacy & Security**, kéo xuống cuối, bấm **Open Anyway** ([hướng dẫn của Apple](https://support.apple.com/guide/mac-help/mh40616/mac)). Chỉ phải cho phép `install.command`, hai file kia nó tự lo.

   - **Windows, Linux**, hoặc thích gõ lệnh: mở cửa sổ lệnh ở thư mục đó rồi chạy

     ```bash
     docker compose up -d --build
     ```

4. Mở `http://localhost:8000` (dùng `install.command` thì trang tự mở), nhập họ tên, email, mật khẩu của **Admin** rồi bấm **Cài đặt**. Tích **Cài kèm dữ liệu mẫu** nếu muốn có sẵn một dự án để xem thử. Trang chưa mở được thì chờ thêm một phút.

Docker Desktop miễn phí cho cá nhân, học tập và công ty nhỏ; công ty lớn phải mua gói, xem [điều khoản của Docker](https://www.docker.com/pricing/).

## Dùng hằng ngày

Lệnh chạy ở thư mục `TestManagement`; trên Mac thì bấm đúp file cũng được:

| Việc | Mac | Lệnh |
|---|---|---|
| Tắt | `stop.command` | `docker compose stop` |
| Bật lại | `start.command` | `docker compose start` |
| Cập nhật, dữ liệu giữ nguyên: lấy bản mới trước (`git pull`, hoặc giải nén zip mới ra thư mục nào cũng được) | `install.command` trong thư mục mới | `docker compose up -d --build` |
| Xem lỗi | - | `docker compose logs --tail 100` |
| Đổi cổng, khi cổng 8000 đã có phần mềm khác dùng | Tự đổi | `TM_PORT=8080 docker compose up -d` |

- Không tắt thì hệ thống tự chạy lại mỗi khi mở Docker Desktop.
- Gõ lệnh mà dùng cổng khác 8000 thì lần nào chạy `docker compose up` cũng phải ghi `TM_PORT`. PowerShell gõ `$env:TM_PORT=8080; docker compose up -d`.
- Đồng hồ trong Docker chạy giờ Việt Nam (GMT+7). Ở múi giờ khác thì đặt thêm `TM_TZ`, ví dụ `TM_TZ=Asia/Tokyo docker compose up -d`. Giờ hiện trong app chỉnh ở **Quản trị → Cài đặt chung**, không phụ thuộc biến này.
- Hệ thống chỉ mở cho chính máy này. Cả nhóm dùng chung thì cài trên [hosting cPanel](INSTALL.md) hoặc VPS.

## Dữ liệu nằm ở đâu

Trong các volume của Docker, không nằm trong thư mục mã nguồn:

| Volume | Nội dung |
|---|---|
| `testmanagement_database` | Cơ sở dữ liệu |
| `testmanagement_storage` | File đính kèm, evidence, report, bản sao lưu |
| `testmanagement_config` | File `.env`: khoá ứng dụng, cài đặt máy chủ |
| `testmanagement_secrets` | Mật khẩu cơ sở dữ liệu, tạo ngẫu nhiên lúc cài |

> `docker compose down` giữ dữ liệu. **`docker compose down -v` xoá hết dữ liệu**, mục Clean / Purge data trong Docker Desktop cũng vậy. Sao lưu ở **Quản trị → Sao lưu dữ liệu** và tải bản sao lưu ra chỗ khác. Chuyển sang máy khác thì mang theo cả `APP_KEY` trong `.env` ([INSTALL.md](INSTALL.md), mục Khôi phục bản sao lưu).

## Khi không chạy được

| Hiện ra | Cách xử lý |
|---|---|
| Mac không cho mở `install.command` | Cho phép ở **Privacy & Security** như bước 3 |
| `Cannot connect to the Docker daemon` | Docker Desktop chưa mở, hoặc chưa khởi động xong |
| `port is already allocated`, `address already in use` | Cổng 8000 đang bận: đổi cổng bằng `TM_PORT` như trên |
| Đang dựng thì báo lỗi mạng | Kiểm tra mạng, proxy của công ty rồi chạy lại lệnh, Docker làm tiếp từ chỗ dở |
| Mở trang báo lỗi | `docker compose ps -a` xem phần nào không chạy, `docker compose logs --tail 100` xem lý do |

Lệnh `tm` và runner vẫn cài trên máy như bình thường, trỏ `TM_URL` về `http://localhost:8000`: xem **Hướng dẫn kết nối** trong app.

## Gỡ

`docker compose down -v --rmi local` xoá cả phần mềm lẫn **dữ liệu**, rồi xoá thư mục mã nguồn.
