---
name: cai-dat-windows
description: Bộ cài Windows bằng install.bat (người dùng chọn 23-12-2026, không dùng exe) - thiếu PHP / MySQL thì tự cài, không được thì chỉ cảnh báo; cách thử lại, phần chưa thử
metadata:
  type: project
---

Người dùng chọn ngày 23-12-2026: "clone source repo về rồi chạy lệnh hoặc có file bat", **không dùng exe**. Quy tắc họ đặt: "Kiểm tra nếu máy chưa có PHP và MySQL thì cài luôn nếu ổn định, còn không thì hiện cảnh báo thôi để người dùng tự cài".

**Why:** người dùng muốn người không chuyên cài được trên máy mình mà không phải cài WAMP trước.

**Claude tự chọn, chờ góp ý:** máy chưa có MySQL thì dùng MariaDB (người dùng chưa biết MariaDB là gì, đã giải thích); chỉ mở cho `127.0.0.1`; mọi thứ tải về nằm trong `.runtime/`, không tạo dịch vụ Windows.

**How to apply:**
- Thử lại: clone ra `D:\ANHTESTER\<thư mục tạm có khoảng trắng>`, đặt `TM_NO_PAUSE=1`, chạy `install.bat -NoBrowser`; thêm `-Portable` để bỏ qua PHP, MySQL có sẵn. Muốn khỏi tải thì chép sẵn `.runtime/php`, `.runtime/mariadb`, `.runtime/cacert.pem` từ WAMP.
- MySQL có sẵn đã có database `testmanagement` thì bộ cài tạo `testmanagement_2`, không đụng cái cũ: thử xong nhớ xoá.
- `tools/windows/tm.ps1` phải giữ BOM UTF-8, nếu không PowerShell 5.1 đọc sai tiếng Việt.
- Bẫy đã gặp trên Windows: hai tiến trình `php -S` nghe chung một cổng mà không báo lỗi (phải xem đúng tiến trình giữ cổng); hai tiến trình PHP chung vùng opcache thì tiến trình sau tự thoát vì ASLR (mỗi bản cài một `opcache.cache_id`); `opcache.file_cache` tạo đường dẫn quá dài, khó xoá thư mục.
- **Đã thử tải thật** 23-12-2026 (người dùng đồng ý cho tải): giả máy trống bằng cách rút PATH còn thư mục Windows, `COMPOSER_HOME`, `npm_config_cache` riêng, `-Portable`; xong trong 305 giây, lâu nhất là MariaDB. Ngày 24-12-2026 cài lại bằng `-Portable` có tích ô dữ liệu mẫu: đạt, khoảng 4 phút. **Chưa thử:** máy Windows mới thật sự, máy thiếu Visual C++.
- Repo đang private: gửi cho người ngoài thì dùng gói zip `php artisan tm:package --desktop` (27-12-2026, xem [[cai-docker]]), có sẵn `install.bat`.

**Dữ liệu mẫu và nút Xoá sạch dữ liệu** đã làm 23-12-2026 theo yêu cầu người dùng. **Claude tự chọn, chờ góp ý:** ô dữ liệu mẫu mặc định không tích; nội dung mẫu chỉ có tiếng Việt, không tạo tài khoản; xoá sạch vẫn giữ tài khoản, vai trò, cài đặt, nhật ký; câu xác nhận `XOA SACH` / `ERASE ALL`.

Liên quan: [[chay-app]], [[tu-bat-moi-truong]].
