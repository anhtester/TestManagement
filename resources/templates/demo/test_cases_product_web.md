# Test Cases - Module Sản phẩm (`PRODUCT`) · Web

## Nhóm A - Danh sách, tìm và lọc (Vòng 1)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_PRODUCT_TC_001 | REQ-PRODUCT-01 | PRODUCT | High | Mở danh sách sản phẩm | Có hơn 24 sản phẩm đang bán | 1. Mở trang `Sản phẩm`<br>2. Cuộn tới cuối trang | - | 1. Hiện 24 sản phẩm, đủ ảnh, tên, giá<br>2. Có nút sang trang 2 | Critical | Yes | UI | @Smoke, @Regression |
| {{CODE}}_PRODUCT_TC_002 | REQ-PRODUCT-02 | PRODUCT | Medium | Tìm sản phẩm bằng từ khoá không dấu | Có sản phẩm `Áo thun trắng` | 1. Gõ từ khoá vào ô tìm<br>2. Bấm Enter | Từ khoá: `ao thun` | 1. -<br>2. Kết quả có `Áo thun trắng` | High | Yes | UI | @Regression |
| {{CODE}}_PRODUCT_TC_003 | REQ-PRODUCT-02 | PRODUCT | Low | Tìm từ khoá không có kết quả | - | 1. Gõ từ khoá lạ<br>2. Bấm Enter | Từ khoá: `zzzz` | 1. -<br>2. Hiện `Không tìm thấy sản phẩm` | Low | Yes | UI | @Negative |
| {{CODE}}_PRODUCT_TC_004 | REQ-PRODUCT-03 | PRODUCT | Medium | Lọc giá tính cả hai đầu khoảng | Có sản phẩm giá đúng 100.000đ và 200.000đ | 1. Chọn khoảng giá<br>2. Xem kết quả | Từ `100000` đến `200000` | 1. -<br>2. Có cả sản phẩm 100.000đ và 200.000đ | Medium | Yes | UI | @Boundary |

## Nhóm B - Chi tiết sản phẩm (Vòng 2)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_PRODUCT_TC_005 | REQ-PRODUCT-04 | PRODUCT | High | Xem chi tiết sản phẩm còn hàng | Sản phẩm còn hàng | 1. Bấm vào một sản phẩm | - | 1. Hiện ảnh, mô tả, giá, nút `Thêm vào giỏ` | High | Yes | UI | @Smoke |
| {{CODE}}_PRODUCT_TC_006 | REQ-PRODUCT-04 | PRODUCT | High | Sản phẩm hết hàng không thêm vào giỏ được | Sản phẩm có tồn kho bằng 0 | 1. Mở trang chi tiết sản phẩm | - | 1. Hiện nhãn `Hết hàng`, không có nút `Thêm vào giỏ` | High | Partial | UI | @Regression |
