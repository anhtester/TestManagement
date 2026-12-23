# Đặc tả Yêu cầu — Module Đăng nhập (`LOGIN`) · Nền tảng **Web**

## 1. Khách hàng đăng nhập (STORY-LOGIN-01)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-LOGIN-01 | Đăng nhập bằng email | Khách hàng có tài khoản đăng nhập được bằng email và mật khẩu | Đúng thông tin thì về trang chủ, góc phải hiện tên khách hàng<br>Email không phân biệt chữ hoa, chữ thường | 🟢 | — | Tài liệu đặc tả |
| REQ-LOGIN-02 | Báo lỗi khi sai thông tin | Sai email hoặc mật khẩu thì không vào được | Hiện `Email hoặc mật khẩu không đúng`, không nói rõ sai ô nào | 🟢 | — | Tài liệu đặc tả |
| REQ-LOGIN-03 | Khoá tạm khi sai nhiều lần | Chặn dò mật khẩu | Sai 5 lần liên tiếp thì khoá 15 phút<br>Hiện số phút còn lại | 🟡 | Đổi từ 10 phút thành 15 phút | Trao đổi với PO |

## 2. Quên mật khẩu (STORY-LOGIN-02)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-LOGIN-04 | Đặt lại mật khẩu qua email | Khách hàng nhận link đặt lại mật khẩu | Link có hạn 60 phút và chỉ dùng một lần<br>Email chưa đăng ký vẫn hiện cùng một câu thông báo | 🟢 | — | Tài liệu đặc tả |

## 3. Điểm chưa rõ

| Mã | Câu hỏi | Nguy cơ | Mức độ | Assumption tạm | Trạng thái | Kết luận |
|---|---|---|---|---|---|---|
| AMB-LOGIN-01 | Đang bị khoá tạm thì có đặt lại mật khẩu được không? | Viết sai kết quả mong đợi | 🟠 | Vẫn đặt lại được, mở khoá ngay | ❓ Chờ trả lời | — |

## 4. Rủi ro

| Mã | Rủi ro | Mô tả | Mitigation |
|---|---|---|---|
| RISK-LOGIN-01 | Email gửi chậm ở môi trường staging | Test case đặt lại mật khẩu dễ bị Blocked | Dùng hộp thư giả lập, không gửi ra ngoài |
