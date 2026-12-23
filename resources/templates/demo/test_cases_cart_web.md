# Test Cases — Module Giỏ hàng và đặt hàng (`CART`) · Web

## Nhóm A — Giỏ hàng (Vòng 1)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_CART_TC_001 | REQ-CART-01 | CART | Critical | Thêm sản phẩm vào giỏ | Đang ở trang chi tiết sản phẩm còn hàng | 1. Chọn số lượng 2<br>2. Bấm `Thêm vào giỏ` | Số lượng: `2` | 1. —<br>2. Số trên biểu tượng giỏ tăng thêm 2 | Critical | Yes | UI | @Smoke, @Regression |
| {{CODE}}_CART_TC_002 | REQ-CART-02 | CART | High | Đổi số lượng thì tổng tiền cập nhật | Giỏ có 1 sản phẩm giá 100.000đ | 1. Sửa số lượng thành 3 | Số lượng: `3` | 1. Thành tiền và tổng tiền là 300.000đ | High | Yes | UI | @Regression |
| {{CODE}}_CART_TC_003 | REQ-CART-02 | CART | Medium | Không nhập quá số tồn kho | Sản phẩm còn 5 cái | 1. Nhập số lượng 6 | Số lượng: `6` | 1. Báo chỉ còn 5 sản phẩm, số lượng về 5 | Medium | Yes | UI | @Boundary, @Negative |
| {{CODE}}_CART_TC_004 | REQ-CART-03 | CART | High | Dùng mã giảm giá còn hạn | Giỏ có hàng, mã giảm 10% còn hạn | 1. Nhập mã<br>2. Bấm `Áp dụng` | Mã: `GIAM10` | 1. —<br>2. Tổng tiền giảm 10%, hiện tên mã đã dùng | High | Yes | UI | @Regression |
| {{CODE}}_CART_TC_005 | REQ-CART-03 | CART | Medium | Mã giảm giá hết hạn | Giỏ có hàng | 1. Nhập mã đã hết hạn<br>2. Bấm `Áp dụng` | Mã: `HETHAN` | 1. —<br>2. Báo `Mã giảm giá đã hết hạn`, tổng tiền không đổi | Medium | No | N/A | @Negative |

## Nhóm B — Đặt hàng (Vòng 2)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_CART_TC_006 | REQ-CART-04, REQ-CART-05 | CART | Critical | Đặt hàng thành công | Đã đăng nhập, giỏ có hàng | 1. Nhập địa chỉ<br>2. Chọn thanh toán khi nhận hàng<br>3. Bấm `Đặt hàng` | Địa chỉ: `12 Đường Mẫu, Quận 1` | 1. —<br>2. —<br>3. Hiện mã đơn, giỏ về trống, có email xác nhận | Critical | Yes | UI | @Smoke, @Regression |
| {{CODE}}_CART_TC_007 | REQ-CART-04 | CART | Critical | Bấm Đặt hàng hai lần chỉ tạo một đơn | Đã đăng nhập, giỏ có hàng | 1. Bấm nhanh `Đặt hàng` hai lần<br>2. Mở danh sách đơn | — | 1. —<br>2. Chỉ có một đơn mới | High | Partial | UI | @Regression |
| {{CODE}}_CART_TC_008 | REQ-CART-05 | CART | Medium | Email xác nhận có đủ thông tin | Vừa đặt một đơn | 1. Mở email xác nhận | — | 1. Có mã đơn, danh sách sản phẩm, tổng tiền | Medium | No | N/A | @Regression |
