---
name: sua-het-cho-tuong-tu
description: Người dùng nêu một lỗi thì rà và sửa luôn mọi chỗ tương tự trong app, không đợi nhắc lại
metadata:
  type: feedback
---

Người dùng dặn ngày 22-12-2026: "Bất kỳ lỗi nào tôi nêu mà còn sót chỗ nào tương tự là bạn fix luôn không đợi tôi nhắc lại".

**Why:** Họ phát hiện lỗi qua ảnh chụp từng màn, nên mỗi ảnh là một ví dụ của một loại lỗi, không phải lỗi duy nhất. Phải nhắc lại từng chỗ thì mất thời gian của họ.

**How to apply:**
- Nhận một lỗi thì gọi tên **loại lỗi** trước (thông báo chung chung, link xanh gạch chân, viền focus dính…), rồi tìm cả app bằng grep và bằng trình duyệt, sửa ở lớp dùng chung nếu được.
- Thêm test hoặc phép đo để loại lỗi đó không quay lại, và ghi quy ước vào rule `giao-dien`.
- Báo lại đã rà những đâu, sửa thêm những chỗ nào. Việc đổi hành vi lớn hay đụng hợp đồng dữ liệu thì vẫn hỏi trước.

Liên quan: [[huong-giao-dien]], [[kiem-tra-giao-dien]].
