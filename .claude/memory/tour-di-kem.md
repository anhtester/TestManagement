---
name: tour-di-kem
description: Thêm chức năng hay trang mới thì làm luôn tour hướng dẫn đi kèm, không đợi nhắc
metadata:
  type: feedback
---

Người dùng dặn 22-12-2026: "Thêm chức năng thì cần làm luôn tour đi kèm".

**Why:** tour (nút (i) trên mỗi trang) là cách người mới hiểu trang; chức năng mới không có tour thì người dùng không biết nó ở đâu, làm gì.

**How to apply:** trang mới thì thêm tên trang vào `PAGES` trong `resources/js/lib/tours.ts` và chữ `tour.page.<trang>.title/text`; phần mới trên trang cũ thì thêm bước `{ el: '[data-tour="…"]', … }` và gắn `data-tour` vào phần tử. Đủ hai bản `lang/vi.json`, `lang/en.json`. Thử tour hiện đúng trên trình duyệt trước khi báo xong. Liên quan: [[sua-het-cho-tuong-tu]].

**Khung phải trọn phần tử (25-12-2026):** người dùng gửi ảnh khung cắt ngang hàng thẻ thứ hai: "Chỗ này khung chưa đủ nè, sẵn rà lại, kẻo sai sót theo kích thước màn hình". `tour.tsx` nay cuộn cho đủ chỗ trước, chỉ khoanh phần đầu khi phần tử cao hơn màn hình và dừng ở khe giữa hai hàng. Sửa phần đặt khung thì đo lại ở nhiều kích thước, kể cả điện thoại xoay ngang (844x390).
