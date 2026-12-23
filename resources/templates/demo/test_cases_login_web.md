# Test Cases — Module Đăng nhập (`LOGIN`) · Web

## Nhóm A — Đăng nhập (Vòng 1)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_LOGIN_TC_001 | REQ-LOGIN-01 | LOGIN | Critical | Đăng nhập thành công | Có tài khoản đang hoạt động | 1. Mở trang đăng nhập<br>2. Nhập email và mật khẩu đúng<br>3. Bấm `Đăng nhập` | Email: `khach@example.com` | 1. Hiện biểu mẫu đăng nhập<br>2. Mật khẩu hiện dạng dấu chấm<br>3. Về trang chủ, góc phải hiện tên khách hàng | Critical | Yes | UI | @Smoke, @Regression |
| {{CODE}}_LOGIN_TC_002 | REQ-LOGIN-01 | LOGIN | Medium | Email viết hoa vẫn đăng nhập được | Có tài khoản đang hoạt động | 1. Nhập email viết hoa<br>2. Bấm `Đăng nhập` | Email: `KHACH@EXAMPLE.COM` | 1. —<br>2. Đăng nhập thành công | Medium | Yes | UI | @Regression |
| {{CODE}}_LOGIN_TC_003 | REQ-LOGIN-02 | LOGIN | High | Sai mật khẩu thì không vào được | Có tài khoản đang hoạt động | 1. Nhập email đúng, mật khẩu sai<br>2. Bấm `Đăng nhập` | Email: `khach@example.com` | 1. —<br>2. Hiện `Email hoặc mật khẩu không đúng`, vẫn ở trang đăng nhập | High | Yes | UI | @Smoke, @Negative |
| {{CODE}}_LOGIN_TC_004 | REQ-LOGIN-02 | LOGIN | Medium | Để trống email hoặc mật khẩu | Đang ở trang đăng nhập | 1. Để trống cả hai ô<br>2. Bấm `Đăng nhập` | — | 1. —<br>2. Mỗi ô hiện câu báo bắt buộc nhập | Medium | Yes | UI | @Negative |
| {{CODE}}_LOGIN_TC_005 | REQ-LOGIN-03 | LOGIN | High | Sai 5 lần liên tiếp thì khoá 15 phút | Tài khoản chưa bị khoá | 1. Nhập sai mật khẩu 5 lần<br>2. Nhập đúng mật khẩu ở lần thứ 6 | — | 1. Lần thứ 5 báo tài khoản bị khoá tạm<br>2. Vẫn bị từ chối, hiện số phút còn lại | High | Partial | UI | @Security, @Regression |

## Nhóm B — Quên mật khẩu (Vòng 2)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_LOGIN_TC_006 | REQ-LOGIN-04 | LOGIN | High | Đặt lại mật khẩu bằng link trong email | Có tài khoản, mở được hộp thư | 1. Bấm `Quên mật khẩu`, nhập email<br>2. Mở link trong email<br>3. Đặt mật khẩu mới | Email: `khach@example.com` | 1. Báo đã gửi email<br>2. Mở trang đặt mật khẩu mới<br>3. Đăng nhập được bằng mật khẩu mới | High | No | N/A | @Regression |
| {{CODE}}_LOGIN_TC_007 | REQ-LOGIN-04 | LOGIN | Medium | Link đặt lại mật khẩu chỉ dùng một lần | Đã dùng link để đổi mật khẩu | 1. Mở lại link vừa dùng | — | 1. Báo link không còn hiệu lực | Medium | No | N/A | @Negative, @Security |
