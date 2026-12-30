# Đặc tả Yêu cầu - Module Module mẫu (`SAMPLE`) · Nền tảng **Web**

> File mẫu để nhập requirement vào TestManagement. Thay các dòng ví dụ bằng dữ liệu của bạn rồi bấm "Nhập từ file" ở trang Requirement.
>
> **Cách điền**
>
> - Dòng tiêu đề đầu file: đổi `Module mẫu` thành tên module, `SAMPLE` thành prefix của module (chữ in hoa, ví dụ `LOGIN`), và chọn nền tảng `Web`, `Mobile` hoặc `API`.
> - Giữ nguyên tên 7 cột. Mỗi requirement là một dòng của bảng.
> - `REQ ID` dạng `REQ-<PREFIX>-01`, không trùng và không đổi về sau. Nhập lại cùng mã là cập nhật, hệ thống giữ lịch sử.
> - Tiêu đề mục có mã Story trong ngoặc, như `(STORY-SAMPLE-01)`, thì các requirement bên dưới tự gắn vào User Story đó. Không có Story thì bỏ phần trong ngoặc.
> - `Trạng thái`: 🟢 đang dùng · 🟡 đã thay đổi · 🔴 deprecated · ⚪ chưa xác minh.
> - Xuống dòng trong ô bằng `<br>`. Dấu gạch đứng trong ô viết là `\|`. Ô không có gì thì ghi `-`.
> - Ba bảng cuối (điểm chưa rõ, rủi ro, nhật ký thay đổi) không bắt buộc, không dùng thì xoá đi.
> - Không ghi mật khẩu, token thật: hệ thống sẽ chặn dòng đó.

## 1. Danh sách sản phẩm (STORY-SAMPLE-01)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-SAMPLE-01 | Mở trang danh sách sản phẩm | Người dùng đã đăng nhập mở được trang danh sách | Trang hiện bảng có cột `Tên`, `Giá`, `Trạng thái`<br>Mỗi trang 25 dòng | 🟢 | - | Tài liệu đặc tả |
| REQ-SAMPLE-02 | Tìm sản phẩm theo tên | Gõ vào ô tìm thì bảng chỉ còn sản phẩm khớp tên | Gõ `áo` thì chỉ còn dòng có chữ `áo`<br>Không có kết quả thì hiện `Không tìm thấy sản phẩm` | 🟢 | - | UI thực tế |

## 2. Thêm sản phẩm (STORY-SAMPLE-02)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-SAMPLE-03 | Bắt buộc nhập tên sản phẩm | Để trống tên thì không lưu được | Bấm `Lưu` khi ô `Tên` trống thì hiện lỗi dưới ô, dữ liệu không được lưu | 🟡 | 21-12-2026 · đổi câu báo lỗi | Tài liệu đặc tả |

## 3. Điểm chưa rõ

`Mức độ`: 🔴 cao · 🟠 khá cao · 🟡 trung bình · 🟢 thấp. `Trạng thái`: ❓ chờ trả lời · ✅ đã trả lời · ⏭️ bỏ qua.

| Mã | Câu hỏi | Nguy cơ | Mức độ | Assumption tạm | Trạng thái | Kết luận |
|---|---|---|---|---|---|---|
| AMB-SAMPLE-01 | Tìm theo tên có phân biệt chữ có dấu và không dấu không? | Viết sai kết quả mong đợi cho test case tìm kiếm | 🔴 | Gõ không dấu vẫn ra kết quả | ❓ Chờ trả lời | - |
| AMB-SAMPLE-02 | Mỗi trang hiện bao nhiêu dòng? | Không test được phân trang | 🟡 | 25 dòng | ✅ Đã trả lời 21-12-2026 | 25 dòng, người dùng không đổi được |

## 4. Rủi ro

| Mã | Rủi ro | Mô tả | Mitigation |
|---|---|---|---|
| RISK-SAMPLE-01 | Dữ liệu test dùng chung | Nhiều người cùng sửa một sản phẩm làm kết quả test sai lệch | Mỗi lần chạy tạo sản phẩm riêng, chạy xong thì xoá |

## 5. Nhật ký thay đổi

| Ngày | Nguồn | REQ ảnh hưởng | Loại | Tóm tắt thay đổi | TC cần xử lý |
|---|---|---|---|---|---|
| 21-12-2026 | Trao đổi với PO | REQ-SAMPLE-03 | 🟡 Sửa | Đổi câu báo lỗi khi để trống tên | {{CODE}}_SAMPLE_TC_003 |
