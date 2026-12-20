# Mockup giao diện

Ba màn hình chính, dựng trên canvas thiết kế của Claude.

| File | Màn hình |
|---|---|
| `Main.dc.html` | Kho test case: cây module, bảng test case, chi tiết TC đang chọn |
| `Run.dc.html` | Chạy test: hàng đợi, từng bước kèm mong đợi và thực tế, bằng chứng, hoạt động của agent, xác nhận kết quả |
| `Dashboard.dc.html` | Tổng quan: chỉ số chính, các lần chạy gần đây, bug đang mở, độ phủ theo module |
| `canvas.json` | Vị trí các màn hình trên canvas |

## Cách xem

Bản xem được: <https://claude.ai/artifact/Fvn9csxjwzFWnKyJysLwLQ> (riêng tư, chỉ chủ tài khoản mở được).

Các file `.dc.html` ở đây là mã nguồn của canvas đó. Chúng cần trình chạy của canvas (`support.js`) nên mở trực tiếp bằng trình duyệt sẽ không hiển thị; dùng chúng để tham chiếu bố cục, bộ biến màu và nội dung khi dựng giao diện thật bằng React.

## Bộ biến màu

Khai báo ở đầu mỗi file, lớp `.app` (sáng) và `.app.dark` (tối): nền, bề mặt, viền, chữ, màu nhấn chàm, và bốn trạng thái Pass / Fail / Blocked / Skip.

## Dữ liệu trong mockup

Lấy từ repo `claude-testing-skills-new` (hệ thống Perfex CRM): 51 TC đăng nhập, 129 TC khách hàng, 5 lần chạy, 5 bug đang mở.

Phần minh hoạ, không có thật: tên runner `may-tester-01`, nhãn "Phiên bản 3", kết quả gần nhất của TC_006 đến TC_009, các dòng nhật ký của agent.
