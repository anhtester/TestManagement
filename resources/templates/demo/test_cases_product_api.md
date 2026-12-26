# Test Cases - Module Sản phẩm (`PRODUCT`) · API

## Nhóm A - API sản phẩm (Vòng 1)

| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Automation | Auto Type | Tags |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| {{CODE}}_PRODUCT_TC_007 | REQ-PRODUCT-01 | PRODUCT | High | Lấy danh sách sản phẩm | - | 1. Gửi `GET /api/products` | - | 1. Trả `200`, tối đa 24 phần tử, có `id`, `name`, `price` | High | Yes | API | @Smoke, @API |
| {{CODE}}_PRODUCT_TC_008 | REQ-PRODUCT-02 | PRODUCT | Medium | Tìm sản phẩm qua API | Có sản phẩm `Áo thun trắng` | 1. Gửi `GET /api/products?q=ao+thun` | - | 1. Trả `200`, mọi phần tử có tên khớp từ khoá | Medium | Yes | API | @API |
| {{CODE}}_PRODUCT_TC_009 | REQ-PRODUCT-04 | PRODUCT | Medium | Sản phẩm không tồn tại | - | 1. Gửi `GET /api/products/0` | - | 1. Trả `404` và câu báo lỗi dạng JSON | Medium | Yes | API | @API, @Negative |
