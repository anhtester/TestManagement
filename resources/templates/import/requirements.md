# Đặc tả Yêu cầu — Module Module mẫu (`SAMPLE`) · Nền tảng **Web**

> File mẫu để nhập requirement vào TestManagement. Thay các dòng ví dụ bằng dữ liệu của bạn rồi nhập ở tab "Nhập dữ liệu".
>
> **Cách điền**
>
> - Dòng tiêu đề đầu file: đổi `Module mẫu` thành tên module, `SAMPLE` thành prefix của module (chữ in hoa, ví dụ `LOGIN`), và chọn nền tảng `Web`, `Mobile` hoặc `API`.
> - Giữ nguyên tên 7 cột. Mỗi requirement là một dòng của bảng.
> - `REQ ID` dạng `REQ-<PREFIX>-01`, không trùng và không đổi về sau. Nhập lại cùng mã là cập nhật, hệ thống giữ lịch sử.
> - Tiêu đề mục có mã Story trong ngoặc, như `(STORY-SAMPLE-01)`, thì các requirement bên dưới tự gắn vào User Story đó. Không có Story thì bỏ phần trong ngoặc.
> - `Trạng thái`: 🟢 đang dùng · 🟡 đã thay đổi · 🔴 deprecated · ⚪ chưa xác minh.
> - Xuống dòng trong ô bằng `<br>`. Dấu gạch đứng trong ô viết là `\|`. Ô không có gì thì ghi `—`.
> - Không ghi mật khẩu, token thật: hệ thống sẽ chặn dòng đó.

## 1. Danh sách sản phẩm (STORY-SAMPLE-01)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-SAMPLE-01 | Mở trang danh sách sản phẩm | Người dùng đã đăng nhập mở được trang danh sách | Trang hiện bảng có cột `Tên`, `Giá`, `Trạng thái`<br>Mỗi trang 25 dòng | 🟢 | — | Tài liệu đặc tả |
| REQ-SAMPLE-02 | Tìm sản phẩm theo tên | Gõ vào ô tìm thì bảng chỉ còn sản phẩm khớp tên | Gõ `áo` thì chỉ còn dòng có chữ `áo`<br>Không có kết quả thì hiện `Không tìm thấy sản phẩm` | 🟢 | — | UI thực tế |

## 2. Thêm sản phẩm (STORY-SAMPLE-02)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-SAMPLE-03 | Bắt buộc nhập tên sản phẩm | Để trống tên thì không lưu được | Bấm `Lưu` khi ô `Tên` trống thì hiện lỗi dưới ô, dữ liệu không được lưu | 🟡 | 21-12-2026 · đổi câu báo lỗi | Tài liệu đặc tả |
