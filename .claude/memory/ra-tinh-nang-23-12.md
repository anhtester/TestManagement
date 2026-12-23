---
name: ra-tinh-nang-23-12
description: Đợt rà tính năng 23-12-2026 (21 việc, người dùng giao làm hết) — các quyết định Claude tự chọn, chờ góp ý; phần chưa chạy thật; việc còn chờ người dùng
metadata:
  type: project
---

Người dùng hỏi tính năng đã đủ so với kế hoạch gốc chưa ("tinh thần là tiện dụng khi dùng với AI", không mang hết Jira / Xray vào), rồi nói "Làm tất cả các đề xuất trên luôn". Danh sách việc và ngày xong ở trang lộ trình.

**Claude tự chọn, người dùng chưa góp ý:**
- Report Allure: giữ file HTML trên server, 20 bản gần nhất mỗi dự án, bản gắn mốc release giữ lâu dài. Dọn dẹp dữ liệu chỉ xoá file, không đụng bản ghi.
- Test case đã duyệt mà đổi nội dung thì tự về Đang review. Mỗi dự án chỉ giữ một thông báo "có lô chờ duyệt" chưa đọc. Bug tạo từ lần chạy lấy mốc của lần chạy.
- Đọc file: cột phụ thiếu, cột lạ, giá trị lạ thì **nhắc chứ không chặn**, giữ giá trị cũ; cột lạ giữ ở "Cột thêm". Tên đồng nghĩa khai ở `config/formats.php`.
- Kho Tài liệu: mã là đường dẫn file, giữ nguyên văn Markdown, dùng chung quyền với requirement, nằm trong Requirement → Tài liệu. `README.md` không vào kho. `sync pull` không kéo tài liệu về.
- Bản định dạng: repo skills khai `scripts/test-management/format.json`; `tm sync push` tự so với `GET /me` và nhắc, không chặn. Test `sync.test.mjs` hỏng khi mẫu của skill có cột chưa khai.
- Không làm: luật chuyển trạng thái, trường tuỳ biến kiểu Jira, S3 / Redis.

**Chưa chạy thật:** hai workflow runner mới (retest bug, review test case) với agent thật; Codex, Antigravity; lệnh gửi Allure trên một CI thật.

**Chờ người dùng (repo `playwright-typescript-framework-ai`):**
- Test CRM hỏng từ 19-12-2026 vì CRM demo lên Perfex 3.4.2: đã sửa 23-12-2026 theo giao diện mới (người dùng chọn), nằm ở checkout D:/AI_Testing_Automation_Course/playwright-typescript-framework-ai, đã commit, push 23-12-2026. Tài khoản khách hàng người dùng đã tạo lại cùng ngày, TC_019, TC_020 đạt. Không còn việc chờ ở repo này.
- ~~Artifact test-reports chứa report và trace có mật khẩu~~: người dùng chốt 23-12-2026 **không sửa** ("khỏi sửa cũng được vì repo này public mà"). Đây là repo **dạy học công khai** của người dùng, nên không cảnh báo hay đề xuất lại chuyện này.

**Tự lấy kết quả GitHub (cách A, người dùng chốt 23-12-2026: "Tôi muốn nó phải tự động integration")**: đã thử với artifact thật của repo dạy học qua máy chủ GitHub giả (hai lượt, 19 test CRM, bỏ 62 test dự án khác, có report). **Chờ người dùng** tạo token fine-grained (Actions: Read-only) và dán ở Automation → Tự lấy từ GitHub của CRM; Claude không tự nhập token. Lịch nền tự chạy khi có người mở app, không cần `schedule:work`.

**Không bắt người dùng gõ lệnh** (23-12-2026: "không nhấn chạy trên UI được sao, đưa lên cpanel khó chạy cho người không chuyên"): tính năng mới phải dùng được chỉ bằng giao diện, kể cả trên cPanel; lệnh chỉ là lựa chọn thêm.

**Người dùng muốn được chỉ từng bước** ("Cách làm là sao phải nói từng bước tôi mới biết làm sau này"): tính năng cần người dùng cấu hình thì ghi rõ từng bước, kèm link và tên nút.

**Mail báo Actions hỏng**: chỉ tắt được ở github.com → Settings → Notifications → System → Actions, không có API.

Liên quan: [[giai-doan-6]], [[runner-va-job]], [[tich-hop-repo-skills]].
