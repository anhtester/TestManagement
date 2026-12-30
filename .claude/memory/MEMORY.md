# Memory dự án

Mỗi dòng trỏ tới một file trong thư mục này. Cách ghi: xem mục "Memory dự án" trong `CLAUDE.md`.

- [Mục đích hai chiều](muc-dich-hai-chieu.md) - mục đích gốc: chạy test case ngay trên web bằng AI agent đã nối, và kết quả ở Local/Git đồng bộ lên; ưu tiên trước việc khác
- [Người dùng](nguoi-dung.md) - tester, chủ repo skills, làm việc bằng tiếng Việt
- [Ngữ cảnh đi theo repo](ngu-canh-di-theo-repo.md) - memory, rule, skill ghi trong repo, không ghi vào thư mục người dùng; xong việc là tự commit và push, không hỏi
- [Sửa hết chỗ tương tự](sua-het-cho-tuong-tu.md) - người dùng nêu một lỗi thì rà và sửa cả app, không đợi nhắc
- [Trang lộ trình](lo-trinh-html.md) - docs/roadmap.html (không cập nhật bản claude.ai nữa); làm đến đâu cập nhật đến đó
- [Hướng giao diện](huong-giao-dien.md) - diễn biến 20-12-2026: theo AT UI kit của LMS, xanh dương là màu đang chọn, nút chính xanh da trời `#0078CF` (đổi được), không control thuần, song ngữ; UI Kit chờ duyệt
- [Kiểm tra giao diện](kiem-tra-giao-dien.md) - mở app hay trang nào cũng bằng Playwright MCP, cửa sổ Chrome mới, không dùng khung trình duyệt của Claude desktop (nhắc lại 27-12-2026); tuyệt đối không chạy Chrome ẩn; cửa sổ hiện ra, maximize ngay, không có thanh AutomationControlled, xem lại trên dữ liệu thật ở cổng 8000; bộ dò tools/ui-scan.js, các lỗi đã bắt được
- [Cỡ chữ](co-chu-trang-html.md) - phần mềm mặc định 15px (đổi từ 16px ngày 22-12-2026), ô nhập cảm ứng từ 16px; trang đọc nội dung chính 18px
- [Canvas mockup](mockup-canvas.md) - link, riêng tư, dựng từ type, cần đăng nhập để xem
- [Chạy app](chay-app.md) - PATH PHP hỏng, database MySQL đã migrate, chạy thử bằng SQLite tạm, bộ dò cả app
- [Chạy test theo phạm vi](chay-test-theo-pham-vi.md) - chạy test của phần vừa sửa trước, rồi test liên quan; không chạy cả bộ mỗi lần
- [Tự bật môi trường](tu-bat-moi-truong.md) - Claude tự bật MySQL, chạy app, mở giao diện full maximize; không nhờ người dùng bật WAMP
- [Runner và job](runner-va-job.md) - giai đoạn 5: quyết định chờ góp ý, cách thử thật với agent, Codex / Antigravity chưa chạy thật
- [Giai đoạn 6](giai-doan-6.md) - automation, mốc release, checklist, change request, báo cáo: quyết định chờ góp ý, cách dựng app thử với dữ liệu thật
- [Quản lý công việc](quan-ly-cong-viec.md) - chạy đủ không cần Jira, muốn đơn giản hơn Jira (bỏ Sprint, story point, time tracking 23-12-2026); ticket Epic/Story/Task/Subtask/Bug + Kanban; Story là gốc; vai trò Admin / PM / QA / Dev / BA; thùng rác 30 ngày
- [Tích hợp repo skills](tich-hop-repo-skills.md) - dữ liệu và tính năng đi qua token, tm sync push / pull, REST, MCP; không ghi thẳng database; trang Chat AI chờ chốt
- [Thông báo ngoài app](thong-bao-ngoai-app.md) - email / Telegram / Slack có bật tắt hai tầng (Admin, từng người); Telegram, email đã chạy thật; Slack chưa thử; mẫu email mới 27-12-2026
- [Tour đi kèm](tour-di-kem.md) - thêm chức năng / trang mới thì làm luôn tour hướng dẫn, không đợi nhắc
- [Đăng nhập SSO](sso.md) - Google / Microsoft / GitHub / GitLab bật tắt riêng, menu "Đăng nhập SSO"; GitHub đã chạy thật, Google, Microsoft chưa; reCAPTCHA đã làm, mặc định tắt, chưa thử khoá thật
- [Lời mời, token cá nhân, dọn thùng rác](loi-moi-va-token-ca-nhan.md) - làm 26-12-2026 theo mẫu Jira; lựa chọn chờ góp ý
- [Rà tính năng 23-12](ra-tinh-nang-23-12.md) - quyết định chờ góp ý (report, đọc file linh động, kho Tài liệu), phần chưa chạy thật, việc chờ người dùng ở repo automation
- [Cài trên Windows](cai-dat-windows.md) - install.bat, không exe; thiếu PHP / MySQL thì tự cài, không ổn thì cảnh báo; cách thử lại, phần chưa thử
- [Cài bằng Docker, gói zip](cai-docker.md) - gói zip gửi người dùng Windows và Mac (27-12-2026), `install.command`; macOS dùng Docker (người dùng chọn 25-12-2026, bỏ Homebrew); cách thử bằng workflow, phần chưa thử; cổng 8000 (CRM, BK) là Docker từ 26-12-2026, bản DEMO 8080 đã xoá; sửa app xong thì tự cập nhật ở `D:\ANHTESTER\tm-docker` với `--env-file .env.crm`, không nhờ người dùng chạy lệnh
- [Không giới hạn tần suất](khong-gioi-han-tan-suat.md) - tuyệt đối không để 429; không thêm throttle, chỉ chống dò mật khẩu và báo ở form
- [Nâng cấp và khôi phục trên web](nang-cap-va-khoi-phuc.md) - làm 24-12-2026; dừng cả hệ thống khi còn migration, nhật ký trở về theo bản sao lưu: chờ góp ý; chưa thử trên cPanel thật
- [Kết nối Jira, GitLab](ket-noi-jira-gitlab.md) - làm 24-12-2026, tuỳ chọn; issue hai chiều và kết quả CI đã chạy thật với Jira Cloud, gitlab.com, GitHub; lựa chọn chờ góp ý, ý học từ Jira
- [Bố cục trang Tổng quan](bo-cuc-tong-quan.md) - làm 25-12-2026; nhiều hàng 1 đến 4 cột, khung gợi ý khi kéo, biểu đồ, lịch; thử kéo thả phải ở cỡ cửa sổ thật
- [Mật khẩu thử](mat-khau-thu.md) - mật khẩu thử trong tài liệu test thì tự xác nhận và nhập luôn, không hỏi (29-12-2026); bí mật thật vẫn dừng; cách nhập file bị `tm sync push` chặn
- [Video](video.md) - giới thiệu và hướng dẫn, skill `tao-video` (29-12-2026); giữ giọng và nội dung bản đã duyệt, hình phải nét viền, giọng đọc đổi được nhà cung cấp; mọi xử lý video phải dùng GPU, cả trên laptop
- [Làm hết trên một màn hình](mot-man-hinh.md) - 30-12-2026: tạo, nhập file, thêm module bằng hộp thoại ngay trên trang, không nhảy sang trang khác; nhập file dùng `ImportButton`
