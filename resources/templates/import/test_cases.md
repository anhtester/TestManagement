# Test Cases - Module Module mẫu (`SAMPLE`) · Web

> File mẫu để nhập test case vào TestManagement. Thay các dòng ví dụ bằng dữ liệu của bạn rồi bấm "Nhập từ file" ở trang Test case.
>
> **Cách điền**
>
> - Dòng tiêu đề đầu file: đổi `Module mẫu` thành tên module, `SAMPLE` thành prefix của module (chữ in hoa, ví dụ `LOGIN`), và chọn nền tảng `Web`, `Mobile` hoặc `API`.
> - Giữ nguyên tên cột. Hai cột `Automation`, `Auto Type` bỏ được nếu chỉ test tay; cột riêng của bạn (ví dụ `Note`) thêm vào cuối, hệ thống giữ nguyên. Mỗi test case là một dòng của bảng.
> - `TC ID` dạng `{{CODE}}_<PREFIX>_TC_001`, trong đó `{{CODE}}` là mã dự án này. Không trùng và không đổi về sau. Nhập lại cùng mã là cập nhật, hệ thống giữ lịch sử.
> - `REQ ID`: requirement mà test case kiểm. Nhiều mã thì cách nhau bằng dấu phẩy. Mã khác (dòng checklist, ticket) được giữ ở mục `Mã tham chiếu`.
> - `Risk Level` và `Priority`: `Critical`, `High`, `Medium` hoặc `Low`.
> - `Automation`: `Yes`, `Partial` hoặc `No`. `Auto Type`: `UI`, `API` hoặc `N/A`.
> - `Tags`: mỗi tag bắt đầu bằng `@`, ví dụ `@Smoke, @Regression`. Test case không dùng nữa thì thêm `@Deprecated`, đừng xoá dòng.
> - Mỗi `## Nhóm A - …` là một nhóm test case. Ghi thêm `(Vòng 1)` đến `(Vòng 4)` nếu có chia vòng.
> - Xuống dòng trong ô bằng `<br>`. Dấu gạch đứng trong ô viết là `\|`. Ô không có gì thì ghi `-`.
> - Không ghi mật khẩu, token thật: hệ thống sẽ chặn dòng đó.

## Nhóm A - Danh sách sản phẩm (Vòng 1)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_SAMPLE_TC_001 | REQ-SAMPLE-01 | SAMPLE | High | Mở trang danh sách sản phẩm | Đã đăng nhập | 1. Bấm menu `Sản phẩm`<br>2. Nhìn bảng danh sách | - | 1. Trang danh sách mở ra<br>2. Bảng có cột `Tên`, `Giá`, `Trạng thái` | Critical | Yes | UI | @Smoke, @Regression |
| {{CODE}}_SAMPLE_TC_002 | REQ-SAMPLE-02 | SAMPLE | Medium | Tìm sản phẩm theo tên | Đang ở trang danh sách, có sản phẩm tên `Áo thun` | 1. Gõ `áo` vào ô tìm<br>2. Đợi bảng tải lại | Từ khoá: `áo` | 1. Ô tìm hiện `áo`<br>2. Bảng chỉ còn sản phẩm có chữ `áo` | High | Yes | UI | @Regression |

## Nhóm B - Thêm sản phẩm (Vòng 3)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_SAMPLE_TC_003 | REQ-SAMPLE-03, REQ-SAMPLE-01 | SAMPLE | Medium | Để trống tên thì không lưu được sản phẩm | Đang ở biểu mẫu thêm sản phẩm | 1. Để trống ô `Tên`<br>2. Nhập giá<br>3. Bấm `Lưu` | Giá: `100000` | 1. -<br>2. -<br>3. Hiện lỗi dưới ô `Tên`, sản phẩm không được lưu | Medium | No | N/A | @Negative |
