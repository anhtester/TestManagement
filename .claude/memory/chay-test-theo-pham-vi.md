---
name: chay-test-theo-pham-vi
description: Không chạy cả bộ test mỗi lần; chạy test của phần vừa sửa trước, rồi tới test liên quan trực tiếp
metadata:
  type: feedback
---

Người dùng dặn ngày 22-12-2026: "không phải lúc nào cũng chạy full bộ test như vậy, ưu tiên chạy cái trực tiếp sửa sau đó mới chạy cái liên quan".

**Why:** cả bộ PHP (~340 test) mất vài phút mỗi lần; phần lớn không đụng tới thay đổi vừa làm, chạy lại chỉ tốn thời gian.

**How to apply:**
- Sửa xong: chạy file test của chính phần đó (`php artisan test tests/Feature/.../XTest.php`), rồi các test đụng tới chỗ dùng chung vừa đổi (vd đổi `ProjectRole` → `MemberPermissionTest`, đổi `Guide` / `docs/*.md` → `GuideTest`, thêm khoá `lang` / quy tắc regex → `ValidationMessageTest`).
- Cả bộ chỉ chạy khi đổi phần nền dùng khắp nơi (middleware, layout, cổng nhập `app/Ingest/`, migration sửa bảng cũ) hoặc trước khi chốt một giai đoạn.
- Giao diện cũng vậy: chỉ dò màn vừa làm (xem [[kiem-tra-giao-dien]]). Cách chạy test: [[chay-app]].
