---
name: giai-doan-6
description: Automation, kế hoạch release, change request, truy vết và báo cáo (giai đoạn 6) - quyết định của Claude chờ người dùng góp ý, cách dựng app thử với dữ liệu thật
metadata:
  type: project
---

Làm ngày 22-12-2026, người dùng chỉ nói "Làm tiếp giai đoạn 6 đi" nên các điểm sau **Claude tự quyết, chưa được góp ý**:

- **Automation tách khỏi lần chạy tay** (`automation_runs`, mã `CRM-A12`), không cộng vào pass rate. **Why:** hợp đồng báo cáo của repo skills cấm gộp hai loại số.
- **Flaky** = fail rồi pass khi chạy lại, hoặc lật từ 2 lần trong 10 lần chạy gần nhất.
- **Mốc release và test plan chung một bảng** `milestones` (plan gốc tách `test_plans`). **Why:** mỗi mốc chỉ có một plan.
- Hai quyền mới: `plan.manage` (PM, QA) và `release.decide` (chỉ PM: quyết định go / no-go, duyệt ngoại lệ tiêu chí). Khuyến nghị của hệ thống chặt: còn tiêu chí chưa đạt mà chưa có ngoại lệ là NO-GO.
- RTM dùng **6 mức độ phủ** của repo skills hiện hành, không phải 4 mức ghi ở lộ trình cũ.
- Test case bị change request đánh dấu thì người đánh dấu xong bằng tay; có phiên bản mới chỉ là gợi ý, không tự đóng.

**Hai việc còn lại đã làm 22-12-2026** (người dùng: "Kiểm tra GĐ6 hôm qua còn chỗ nào chưa xong làm luôn"): xuất báo cáo go / no-go ra Markdown theo khung Báo cáo tổng hợp của `skills-test-summary-reporter` (nút Xuất báo cáo ở trang mốc), và trang Báo cáo → Chọn test theo đúng thang điểm `qi.py select` (Bắt buộc / Smoke / Theo điểm, quỹ phút, mặc định 4 phút / TC), tạo lần chạy từ danh sách. Claude tự chọn: file báo cáo viết tiếng Việt như tài liệu của repo skills bất kể ngôn ngữ giao diện; bug "đã fix chờ retest" = đang ở cột Testing hoặc kết luận fixed.

**Cách dựng app thử có dữ liệu thật:** app riêng trên SQLite tạm bằng `php -S` như [[runner-va-job]], seed rồi gọi `IngestService::apply` với các file `docs/{requirements,testcases,executions,bugs,checklists}` của repo skills (bỏ `_book-api`): ra 3 module, 180 test case, 6 bug, 2 checklist, 3 change request.

Liên quan: [[chay-app]], [[kiem-tra-giao-dien]].

**Playwright HTML report và trace (25-12-2026)**, người dùng yêu cầu "xem trực tiếp giống Allure". Chọn thay người dùng, chờ góp ý: trace lưu cùng lần chạy dù có mật khẩu đã gõ (trang có dòng nhắc; chép sang bug vì người dùng muốn bug có đủ evidence, nhưng chỉ người xem được lần chạy mở được); trình xem đặt trong app thay vì gửi sang trace.playwright.dev. Repo automation của người dùng cố ý bỏ trace khỏi Allure, nên lần chạy gửi bằng `tm allure push` từ đó không có trace.
