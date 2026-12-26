---
name: sso
description: Đăng nhập SSO Google / GitHub / GitLab / Microsoft (22–26-12-2026): người dùng muốn bật tắt riêng từng nhà cung cấp, menu tên "Đăng nhập SSO"; GitHub đã chạy thật, Google và Microsoft chưa
metadata:
  type: project
---

Người dùng chốt 22-12-2026 "Đăng nhập bằng Google, GitHub có cần đấy", dặn "phải có chỗ bật tắt chức năng này trong config", và đặt tên menu là **Đăng nhập SSO** (23-12-2026). Thiết kế ở `docs/PLAN.md` (khối "Đăng nhập bằng Google / GitHub"), mã ở `app/Auth/Sso.php`.

- Chạy thật 23-12-2026 với OAuth App GitHub của người dùng (callback `http://127.0.0.1:8000/auth/github/callback`): email GitHub không trùng `admin@example.com` nên lần đầu bị từ chối đúng thiết kế; người dùng nối trong Cài đặt → Bảo mật rồi vào được. Google chưa thử thật.
- Lúc thử lộ ra lỗi: lý do từ chối không hiện ra (Inertia `<Form>` không đọc lỗi của trang). Giờ lỗi SSO để ở `errors.sso`, trang đăng nhập hiện khung đỏ; mỗi lần từ chối ghi `login_failed` kèm `via`, `reason`.

- **Microsoft** thêm 26-12-2026 theo yêu cầu người dùng: bắt buộc Tenant ID của tổ chức, không nhận `common` vì tenant lạ tự đặt được email của người khác; khách mời của tenant (`#EXT#`) không được khớp theo email. Mới thử giả lập.
- **reCAPTCHA**: người dùng hỏi góp ý rồi yêu cầu "làm luôn đi để khi cần thì bật lên" (26-12-2026). Làm v2 dạng ô tick, mặc định tắt, thẻ riêng ở trang Đăng nhập SSO (`app/Auth/Recaptcha.php`). Claude tự chọn, chờ góp ý: phải tick thử mới bật được; Google hỏng thì vẫn cho đăng nhập; `RECAPTCHA_OFF=true` để cứu khi bị khoá ngoài. Trang Quên mật khẩu cũng có (người dùng yêu cầu 26-12-2026), bật tắt chung một công tắc với trang đăng nhập. Mới chạy với khoá thử công khai của Google.

**Why:** người dùng muốn tự quyết nhà cung cấp nào được dùng; người lạ có tài khoản Google / GitHub không được tự vào.

**How to apply:** thêm nhà cung cấp mới thì thêm vào `Sso::PROVIDERS`, route `whereIn`, logo trong `components/sso-buttons.tsx`, chữ `sso.provider.*`. Liên quan: [[tour-di-kem]].
