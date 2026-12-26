---
name: lo-trinh-html
description: Trang lộ trình docs/roadmap.html là nơi duy nhất ghi tiến độ (bản trên claude.ai thôi cập nhật từ 21-12-2026); cập nhật ngay khi bắt đầu hoặc xong một việc
metadata:
  type: reference
---

Trang lộ trình: `docs/roadmap.html`. Bản trên claude.ai (riêng tư, ngày 20-12-2026): <https://claude.ai/artifact/VXg81Z2YLnGNiokg4h4yqA>, slug `e7084dfe-5bde-4669-97cf-2378500e2fe1`.

Người dùng yêu cầu ngày 20-12-2026: có trang HTML liệt kê tiến độ và chức năng cụ thể, "làm đến đâu cập nhật đến đó". Vì vậy mỗi lần bắt đầu hoặc xong một việc thì sửa `ITEMS` và `LOG` trong trang, kiểm tra bằng Playwright.

**Ngày 21-12-2026 người dùng bỏ việc cập nhật bản trên claude.ai** ("khỏi cập nhật chi mắc công lâu"): chỉ sửa `docs/roadmap.html` trong repo. Bản UI Kit trên claude.ai cũng không cập nhật nữa; nguồn chuẩn là `design/ui-kit/`. Quy trình đầy đủ ở skill `tien-do`.

**Ngày 21-12-2026 người dùng dặn: xong giai đoạn nào thì mở lại `docs/roadmap.html` cho xem đúng chỗ giai đoạn đó**, và luôn cập nhật giai đoạn vào trang này.

Hai việc là Claude tự xếp giai đoạn, plan chưa xếp (ghi "Tạm xếp" trên trang): gói cài đặt cPanel và sao lưu, đang đặt ở giai đoạn 1. Xem [[co-chu-trang-html]].

**Kế hoạch mới phải vào lộ trình ngay** (người dùng hỏi 22-12-2026: "Các đợt này bạn có ghi vào roadmap không" - lúc đó kế hoạch đợt 1–5 lập bằng Fable chỉ nằm trong cuộc trò chuyện). Lập kế hoạch xong là thêm từng việc vào `ITEMS` (s:'todo', ghi số đợt trong `n`) trước khi bắt tay làm, để máy khác mở repo vẫn thấy việc còn lại.

**Trang này để chia sẻ cho người khác dựng lại hệ thống từ đầu** (người dùng yêu cầu 26-12-2026): việc nào cũng có ghi chú, xếp theo đúng thứ tự đã build, tính năng ngoài kế hoạch giai đoạn 1–7 vào giai đoạn 8, trang mặc định thu gọn hết. Repo đang riêng tư nên nội dung phải đủ trong chính trang, không dựa vào link; không ghi thông tin riêng.
