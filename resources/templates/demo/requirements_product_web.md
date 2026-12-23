# Đặc tả Yêu cầu — Module Sản phẩm (`PRODUCT`) · Nền tảng **Web**

## 1. Tìm và lọc sản phẩm (STORY-PRODUCT-01)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-PRODUCT-01 | Danh sách sản phẩm | Khách hàng xem danh sách sản phẩm đang bán | Mỗi trang 24 sản phẩm, có ảnh, tên, giá<br>Sản phẩm ngừng bán không hiện | 🟢 | — | Tài liệu đặc tả |
| REQ-PRODUCT-02 | Tìm theo tên | Gõ từ khoá để tìm sản phẩm | Tìm được cả khi gõ không dấu<br>Không có kết quả thì hiện `Không tìm thấy sản phẩm` | 🟢 | — | Tài liệu đặc tả |
| REQ-PRODUCT-03 | Lọc theo giá | Giới hạn khoảng giá | Chỉ hiện sản phẩm trong khoảng đã chọn, tính cả hai đầu | 🟢 | — | UI thực tế |

## 2. Chi tiết sản phẩm (STORY-PRODUCT-02)

| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái | Cập nhật lần cuối | Nguồn |
|---|---|---|---|---|---|---|
| REQ-PRODUCT-04 | Trang chi tiết | Xem ảnh, mô tả, giá, tồn kho | Hết hàng thì hiện nhãn `Hết hàng` và ẩn nút `Thêm vào giỏ` | 🟢 | — | Tài liệu đặc tả |
| REQ-PRODUCT-05 | Sản phẩm gợi ý | Gợi ý sản phẩm cùng danh mục | Tối đa 4 sản phẩm, không gồm sản phẩm đang xem | ⚪ | — | UI thực tế |
