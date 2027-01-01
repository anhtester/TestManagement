# Cài TestManagement trên Windows

Dùng trên máy cá nhân: lấy gói về, chạy một file. Không cần cài gì trước, không cần quyền Admin của Windows.

## Cài

1. Đặt phần mềm vào một thư mục **không có dấu tiếng Việt** và nằm **ngoài** Program Files, ví dụ `D:\TestManagement`:

   - **Có file zip** `testmanagement-windows-mac-….zip`: bấm chuột phải vào file, chọn **Extract All**, rồi chép thư mục `TestManagement` bên trong ra chỗ trên. Bấm `install.bat` khi còn nằm trong file zip thì không chạy được.
   - **Có quyền vào repo** và máy đã có [Git](https://git-scm.com/downloads):

     ```powershell
     git clone https://github.com/anhtester/TestManagement.git D:\TestManagement
     ```

2. Bấm đúp **`install.bat`**. Lần đầu mất khoảng 5 phút hoặc lâu hơn tuỳ tốc độ mạng, cần có mạng.
3. Trình duyệt tự mở trang cài đặt: nhập họ tên, email, mật khẩu của **Admin** rồi bấm **Cài đặt**. Tích **Cài kèm dữ liệu mẫu** nếu muốn có sẵn một dự án để xem thử.

## Dùng hằng ngày

| File | Việc |
|---|---|
| `start.bat` | Bật TestManagement và mở trình duyệt. Chạy lại sau mỗi lần khởi động máy |
| `stop.bat` | Tắt. Dữ liệu giữ nguyên |
| `install.bat` | Cài lần đầu; chạy lại để **cập nhật** sau khi `git pull`, hoặc sau khi chép đè bản zip mới lên thư mục cũ. Dữ liệu giữ nguyên |

`start.bat` bật hai tiến trình PHP chạy ẩn: web và **việc chạy nền** (gửi thông báo, lấy kết quả GitHub, dọn thùng rác); `stop.bat` tắt cả hai. Trang **Quản trị → Chạy nền** cho biết việc nền có đang chạy không.

Địa chỉ thường là `http://127.0.0.1:8000`. Cổng đã có phần mềm khác dùng thì bộ cài tự chọn cổng kế tiếp và in ra màn hình.

## Dữ liệu mẫu và bắt đầu lại từ đầu

Cả hai nằm ở **Quản trị → Dọn dẹp dữ liệu**, chỉ Admin dùng được:

- **Dữ liệu mẫu**: tạo hoặc xoá dự án mẫu `DEMO`. Xoá dự án mẫu không đụng dự án khác.
- **Xoá sạch dữ liệu**: xoá hẳn mọi dự án, giữ tài khoản, vai trò, cài đặt và nhật ký. Hệ thống tự sao lưu cơ sở dữ liệu trước; bản sao lưu **không gồm** file đính kèm, ảnh, video, cần giữ thì chép thư mục `storage\app` trước.

## Bộ cài kiểm tra và tự cài những gì

| Thành phần | Máy đã có | Máy chưa có |
|---|---|---|
| PHP 8.4+ đủ extension | Dùng luôn (PATH, WAMP, XAMPP, Laragon, Herd) | Tải từ php.net, khoảng 34 MB |
| MySQL 8 / MariaDB 10.6+ | Đang chạy ở cổng 3306 và vào được bằng `root` không mật khẩu (mặc định của WAMP, XAMPP, Laragon): tạo một database **mới** trên đó | Tải **MariaDB** từ mariadb.org, khoảng 97 MB, chạy ở cổng riêng |
| Composer | Dùng luôn | Tải từ getcomposer.org |
| Node.js 22.18+, 24.11+ hoặc 26+ | Dùng luôn | Tải từ nodejs.org, khoảng 35 MB |

**MariaDB** là phần mềm cơ sở dữ liệu miễn phí, do người sáng lập MySQL phát triển tiếp từ MySQL. TestManagement dùng MariaDB hay MySQL đều như nhau.

- File tải về được đối chiếu mã SHA-256 của nhà phát hành; không khớp thì bỏ và dừng.
- Mọi thứ tải về nằm trong `.runtime/` của thư mục cài. Không sửa PATH, không tạo dịch vụ Windows, không đụng WAMP hay database có sẵn.
- Phần mềm và cơ sở dữ liệu chỉ mở cho chính máy này (`127.0.0.1`), máy khác trong mạng không vào được. Cả nhóm dùng chung thì cài trên [hosting cPanel](INSTALL.md) hoặc VPS.
- Muốn dùng bản riêng dù máy đã có PHP, MySQL: chạy `install.bat -Portable`.

> **Dữ liệu** của cơ sở dữ liệu riêng nằm ở `.runtime\data`, file đính kèm ở `storage\app`. Xoá thư mục cài hay chạy `git clean -fdx` là **mất dữ liệu**. Sao lưu và khôi phục ở **Quản trị → Sao lưu dữ liệu**; nhớ tải bản sao lưu ra chỗ khác vì chúng cũng nằm trong `storage\app`. Chuyển sang máy khác thì mang theo cả `APP_KEY` trong `.env` ([INSTALL.md](INSTALL.md), mục Khôi phục bản sao lưu).

## Khi bộ cài dừng lại

Màn hình ghi rõ thiếu gì và cách tự cài. Xử lý xong thì chạy lại `install.bat`, bộ cài làm tiếp từ chỗ dở.

| Thông báo | Cách xử lý |
|---|---|
| Windows thiếu thư viện Visual C++ | Cài [Visual C++ Redistributable x64](https://aka.ms/vs/17/release/vc_redist.x64.exe) của Microsoft |
| Không tự cài được PHP | Cài [PHP 8.4](https://windows.php.net/download/) hoặc [WAMP](https://www.wampserver.com/en/), thêm thư mục chứa `php.exe` vào PATH |
| Không tự cài được cơ sở dữ liệu | Làm theo mục "Tự cài bằng tay" bên dưới |
| Không tải được, không khớp mã kiểm tra | Kiểm tra mạng, tường lửa, proxy của công ty |
| Chưa kết nối được MySQL | Bản cài đang dùng MySQL của WAMP, XAMPP, Laragon: bật nó lên trước |
| Windows chặn file `.bat` | Bấm `More info` → `Run anyway` (file tải từ mạng chưa có chữ ký số) |

## Tự cài bằng tay

Khi bộ cài không dựng được cơ sở dữ liệu, hoặc muốn tự chọn phiên bản:

1. Cài và bật [MySQL 8](https://dev.mysql.com/downloads/installer/) hoặc [MariaDB 10.6+](https://mariadb.org/download/), tạo một database trống.
2. Cài [PHP 8.4](https://windows.php.net/download/), [Composer](https://getcomposer.org/download/) và [Node.js bản LTS](https://nodejs.org/en/download).
3. Chép `.env.install` thành `.env`, điền `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, đặt `APP_URL=http://127.0.0.1:8000`.
4. Mở cửa sổ lệnh ở thư mục phần mềm, chạy lần lượt `composer install --no-dev`, `php artisan key:generate`, `npm ci`, `npm run build`, `php artisan serve`, rồi mở `http://127.0.0.1:8000/install`.

## Gỡ

Chạy `stop.bat` rồi xoá thư mục cài. Bản cài dùng MySQL có sẵn thì xoá thêm database ghi ở `DB_DATABASE` trong `.env`.
