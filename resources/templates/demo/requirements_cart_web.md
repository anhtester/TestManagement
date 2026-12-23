# Đặc tả Yêu cầu — Module Giỏ hàng và đặt hàng (`CART`) · Nền tảng **Web**

## 1. Giỏ hàng (STORY-CART-01)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-CART-01 | Thêm vào giỏ | Thêm sản phẩm từ trang chi tiết | Số trên biểu tượng giỏ tăng đúng số lượng vừa thêm | 🟢 | — | Tài liệu đặc tả |
| REQ-CART-02 | Đổi số lượng | Sửa số lượng ngay trong giỏ | Thành tiền và tổng tiền cập nhật ngay<br>Không nhập quá số tồn kho | 🟢 | — | Tài liệu đặc tả |
| REQ-CART-03 | Mã giảm giá | Nhập mã để giảm tiền | Mỗi đơn dùng một mã<br>Mã hết hạn thì báo `Mã giảm giá đã hết hạn` | 🟡 | Mỗi đơn chỉ dùng một mã | Trao đổi với PO |

## 2. Đặt hàng (STORY-CART-02)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-CART-04 | Đặt hàng | Nhập địa chỉ, chọn cách thanh toán và đặt hàng | Đặt xong hiện mã đơn và trừ tồn kho<br>Bấm nút hai lần chỉ tạo một đơn | 🟢 | — | Tài liệu đặc tả |
| REQ-CART-05 | Email xác nhận đơn | Gửi email sau khi đặt hàng | Email có mã đơn, danh sách sản phẩm và tổng tiền | 🟢 | — | Tài liệu đặc tả |
| REQ-CART-06 | Miễn phí vận chuyển | Đơn lớn được miễn phí vận chuyển | Tổng tiền từ 500.000đ trở lên thì phí vận chuyển bằng 0 | ⚪ | — | Trao đổi với PO |

## 3. Rủi ro

| Mã | Rủi ro | Mô tả | Mitigation |
|---|---|---|---|
| RISK-CART-01 | Tính sai tổng tiền | Ảnh hưởng trực tiếp tới doanh thu và niềm tin của khách | Kiểm đủ tổ hợp số lượng, mã giảm giá, phí vận chuyển |
