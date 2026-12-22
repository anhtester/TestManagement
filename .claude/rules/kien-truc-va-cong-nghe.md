# Kiến trúc và công nghệ đã chốt

Chi tiết ở mục 3, 7 và 8 của `docs/PLAN.md`.

## Ràng buộc kiến trúc

- **Agent không chạy trên server.** Server chỉ giữ dữ liệu và hàng đợi job; runner trên máy tester gọi agent CLI.
- **Không "liên kết tài khoản AI" trên server.** Không làm tính năng đăng nhập claude.ai hay thu, lưu, trung chuyển credential của agent. Mỗi tester tự đăng nhập agent trên máy mình; hệ thống chỉ cấp token cho runner.
- **Runner chỉ gọi ra ngoài bằng HTTP**, để server chạy được trên shared hosting không có websocket hay worker nền.
- Server phải chạy được trên cPanel shared hosting (chỉ chắc có PHP, MySQL, cron) lẫn VPS, cùng một mã nguồn, khác nhau ở `.env`.
- Đồng bộ một chiều trước: repo skills → hệ thống (Markdown là định dạng chính, cổng AI qua API / MCP ở giai đoạn 2). Đồng bộ hai chiều (sửa TC trên web rồi kéo về Markdown) để giai đoạn 7.

## Công nghệ

| Tầng | Chốt dùng |
|---|---|
| Backend | Laravel 13, PHP 8.4+, Fortify, Sanctum, Socialite (đăng nhập Google / GitHub), spatie/laravel-permission, spatie/laravel-activitylog, laravel/mcp, openspout (Excel) |
| Cơ sở dữ liệu | MySQL 8 / MariaDB 10.6+ |
| Frontend | Inertia + React 19 + TypeScript + Vite + Tailwind + shadcn/ui |
| Thư viện giao diện | lucide-react, TanStack Table + Virtual, Recharts, cmdk, react-hook-form + zod, dnd-kit, react-markdown + rehype-sanitize, highlight.js, Tiptap (soạn nội dung dài), sonner, Motion, Scalar (chỉ trang Gọi thử API, người dùng chọn 23-12-2026) |
| CLI và runner | Node.js + TypeScript |

Đã cân nhắc và loại: Next.js / NestJS, Go, Django, Filament. Không đổi hay thêm công nghệ chính mà không hỏi người dùng; nếu đổi thì cập nhật `docs/PLAN.md` cùng lúc.

Trước khi viết mã cho một phần còn nằm trong mục 11 của plan (Antigravity headless, xác thực `claude -p`, gói MCP cho Laravel, giới hạn tải lên của hosting), xác minh điểm đó trước bằng tài liệu chính thức.
