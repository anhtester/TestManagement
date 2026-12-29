# TestManagement

Hệ thống quản lý test case tự host, làm tầng quản lý phía trên bộ skills kiểm thử `claude-testing-skills-new`. AI agent (Claude Code, Codex, Antigravity) chạy test trên máy tester và ghi kết quả về hệ thống qua MCP.

## Bắt đầu phiên làm việc

**Tuyệt đối luôn pull source mới nhất trước khi bắt đầu bất kỳ task nào**, kể cả task chỉ chạy app hay trả lời về mã: lệnh đầu tiên là `git pull --ff-only origin main`, trước cả khi đọc memory, rule hay bật server (người dùng nhắc lại 29-12-2026). Pull xong thì đọc lại rule, memory vừa đổi; có thư viện, migration hay giao diện mới thì cài, migrate, build lại. Chi tiết: rule `git-va-tien-do`.

Repo này mang theo toàn bộ ngữ cảnh để làm tiếp trên bất kỳ máy nào: pull về là đủ, không cần gì ở thư mục người dùng.

1. Đọc trang lộ trình [docs/roadmap.html](docs/roadmap.html) (dữ liệu nằm trong biến `ITEMS` và `LOG`): đã xong gì, đang làm gì, việc tiếp theo là gì.
2. Đọc memory dự án bên dưới: quyết định, sở thích của người dùng, những điều không suy ra được từ mã.
3. Khi cần chi tiết, đọc [docs/PLAN.md](docs/PLAN.md). Đây là nguồn sự thật cho phạm vi, kiến trúc, công nghệ và lộ trình.

Người dùng hỏi "đến đâu rồi" thì dùng skill `tien-do`. Trước khi rời máy thì dùng skill `chuyen-may`.

## Trạng thái

Đã xong phần chính của giai đoạn 1 đến 6 (tới automation, kế hoạch release và báo cáo) ngày 22-12-2026; đang làm giai đoạn 7 (mở rộng) và 8 (tính năng làm thêm theo yêu cầu). Kế hoạch lập lại ngày 21-12-2026 thêm mảng quản lý công việc kiểu Jira (chạy đủ mà không cần Jira; nối Jira, GitLab, GitHub là tuỳ chọn, từ 24-12-2026). Giai đoạn hiện tại và các việc tiếp theo ghi trong trang lộ trình, không ghi lặp ở đây. Cách chạy app và kiểm tra: memory `chay-app`.

## Bản đồ repo

| Đường dẫn | Nội dung |
|---|---|
| `docs/PLAN.md` | Kế hoạch đầy đủ: mục tiêu, hợp đồng dữ liệu, kiến trúc, chức năng, dữ liệu, AI, công nghệ, bảo mật, lộ trình |
| `docs/API.md` | Hướng dẫn gọi REST API: token, đọc, ghi theo lô, chờ duyệt, JSON mẫu |
| `docs/openapi.json` | Bản OpenAPI của REST API (nhập Postman, sinh mã), tải ở `/guides/openapi.json`. Thêm route hay đổi trường thì sửa cả bản `docs/en/`; `OpenApiTest` đối chiếu với API thật. Trang Gọi thử API (`/guides/reference`, Scalar) đọc file này; chữ tiếng Việt của Scalar ở `lang/vi/scalar.json`, màu ở `resources/css/scalar.css` |
| `docs/MCP.md` | Hướng dẫn nối AI agent qua MCP: cấu hình từng agent, danh sách công cụ |
| `docs/CLI.md` | Lệnh `tm` (mã ở repo skills, `scripts/test-management/`): cài, khai token, gửi kết quả Allure, đồng bộ tài liệu, lỗi hay gặp |
| `docs/RUNNER.md` | Runner: cài đặt, giao job, bảo mật, giao thức, thêm workflow |
| `docs/en/` | Bản English của API, CLI, MCP, RUNNER; cả hai bản hiện ở trang Hướng dẫn kết nối trong app (`app/Support/Guide.php`) |
| `docs/INSTALL-WINDOWS.md` | Cài trên Windows bằng `install.bat`, bật tắt bằng `start.bat`, `stop.bat`; mã ở `tools/windows/` (`tm.ps1` phải giữ BOM UTF-8) |
| `docs/INSTALL-DOCKER.md` | Cài bằng Docker (macOS, Linux, Windows): `Dockerfile`, `compose.yaml`, `docker/`; `docker/smoke.sh` thử từ đầu tới cuối, chạy ở workflow `docker` |
| `tools/mac/`, `*.command`, `deploy/desktop/` | File bấm đúp cho Mac (gọi Docker), thử bằng `bash tools/mac/test.sh`; `DOC-TRUOC.txt` của gói zip cho máy cá nhân (`php artisan tm:package --desktop`). File nào vào gói khai ở `Package::DESKTOP` |
| `docs/BUGS.md` | Danh sách lỗi đã biết của chính hệ thống: chỗ sai, cách gặp, hướng sửa, trạng thái |
| `docs/roadmap.html` | Trang lộ trình: tiến độ từng việc theo giai đoạn và theo hạng mục chức năng; nguồn tiến độ duy nhất |
| `app/`, `routes/`, `database/` | Backend Laravel 13 (Fortify, Inertia 3); cài đặt cá nhân ở `app/Support/Preferences.php` |
| `app/Ingest/` | Cổng nhập dùng chung cho file và API: đọc Markdown / Excel / JSON, quét bí mật, ghi theo lô, chờ duyệt, hoàn tác. Tên cột, giá trị đồng nghĩa và nhánh tài liệu khai ở `config/formats.php`; file không phải bảng dữ liệu vào kho Tài liệu |
| `app/Mcp/` | MCP server và công cụ `tm_*`; lớp mỏng gọi lại `app/Ingest/` và `app/Queries/` |
| `app/WorkItems/` | Nghiệp vụ ticket: tạo, sửa, kéo thả, comment, đính kèm, thông báo, quyền theo loại ticket; web, API và MCP cùng gọi vào đây |
| `app/TestRuns/` | Nghiệp vụ lần chạy test: tạo, phân công, chấm kết quả, tải evidence chia khúc; web, API, MCP và nhập báo cáo cùng gọi vào đây |
| `app/Runners/` | Runner và hàng đợi job giao cho agent; danh sách workflow, lựa chọn ở `config/runner.php`. Chương trình runner nằm ở repo skills |
| `app/Automation/` | Kết quả automation từ CI: đọc JUnit / Playwright (JSON, HTML report) / Allure, trạng thái automate, test không ổn định; `ReportStore` giữ report HTML, mở trong khung cách ly; `EvidenceStore` giữ ảnh, video, log, trace của test fail (trình xem trace ở `public/trace-viewer/`, đọc README ở đó); `FailurePoint` tách file, dòng và đoạn mã làm test hỏng từ thông báo lỗi; `RunHistory` đặt nhiều lần chạy cạnh nhau; `CiFetcher` tự lấy kết quả từ GitHub Actions, GitLab CI (cron `automation:fetch`) |
| `app/Integrations/` | Đồng bộ ticket hai chiều với issue của Jira, GitLab, GitHub (`IssueSync`, cron `issues:sync`, trang Kết nối); mỗi nơi một lớp trong `Trackers/`; `GitLab` là client dùng chung với phần lấy kết quả CI |
| `app/Settings/` | Cài đặt chung của hệ thống (trang Quản trị → Cài đặt chung): `GeneralSettings` đè cấu hình `.env` ở mỗi yêu cầu, lệnh nền và job |
| `app/Trash/` | Xoá vĩnh viễn mục trong thùng rác: `TrashPurger` dùng chung cho lệnh `trash:purge` hằng ngày và trang Thùng rác |
| `app/Cleanup/` | Trang Quản trị → Dọn dẹp dữ liệu: `DataCleaner` chỉ xoá file; `DataWiper` xoá sạch dữ liệu mọi dự án |
| `app/Demo/` | Dự án mẫu: tạo, tìm, xoá; nội dung ở `resources/templates/demo/`. Nhận ra bằng id trong cài đặt hệ thống, không bằng mã `DEMO` |
| `app/Planning/` | Tiêu chí exit của mốc release, checklist `CL-…` (tạo, rà, nhập) |
| `app/Changes/` | Change request: tính test case bị ảnh hưởng, nhập `impact_*.md` |
| `app/Reports/` | Truy vết (RTM), go / no-go, rủi ro release, xu hướng lỗi; tính trực tiếp, đúng thang của repo skills |
| `app/Background/` | Việc chạy nền (thông báo, GitHub, thùng rác…): cron chạy, hoặc trình duyệt đang mở gọi thay khi không có cron (trang Quản trị → Chạy nền). Thêm việc nền thì khai ở `BackgroundTasks::TASKS` |
| `app/Backup/` | Sao lưu cơ sở dữ liệu ra `.sql` bằng PHP thuần, khôi phục (trang Quản trị → Sao lưu dữ liệu) và nâng cấp trên web (`/upgrade`); `EnsureDatabaseReady` giữ mọi yêu cầu lại khi đang khôi phục hoặc còn migration chưa chạy |
| `app/Export/` | Xuất Markdown, Excel, CSV; file xuất ra phải nhập lại được mà không đổi gì |
| `app/Queries/` | Lọc, tìm, phân trang requirement và test case, dùng chung cho web và API; `RelatedItems` là mục Liên quan ở các trang chi tiết |
| `resources/js/lib/dashboard-layout.ts` | Bố cục trang Tổng quan của từng người: các hàng 1 đến 4 cột, danh sách widget, bố cục mặc định. Thêm widget: khai ở đây, dựng ở `pages/dashboard.tsx`, thêm chữ `dashboard.about.<mã>`. Màn sắp xếp ở `components/dashboard/layout-editor.tsx`, chỗ thả tính ở `drop-hint.ts`; số liệu tải riêng (lịch, lần chạy) ở `DashboardWidgetController` |
| `resources/views/vendor/` | Mẫu email dùng chung (`mail/`, `notifications/`); màu theo người nhận và logo nhúng ở `app/Notify/MailLook.php` |
| `resources/js/` | Frontend React 19 + TypeScript; component dùng class của UI Kit, chữ qua `useT()` |
| `lang/` | Ngôn ngữ: `vi.json` / `en.json` cho giao diện React, `vi/*.php` / `en/*.php` cho validate, email |
| `design/ui-kit/` | UI Kit cùng hệ AT UI kit của LMS: `tokens.css`, `components.css`, `theme.js`, `kit.js`, trang `index.html`; chuẩn cho mọi màn hình |
| `tools/test.cjs` | Chạy test theo nhóm: `smoke`, từng tính năng, `changed`, `all`, `code`; nhóm khai ở `tools/test-groups.json`, phần giao diện ở `tools/smoke-ui.js` |
| `tools/browser.cjs` | Chạy script thử giao diện bằng Chrome thật, cửa sổ hiện ra và phóng to; không bao giờ chạy ẩn |
| `tools/video/` | Tạo video giới thiệu, video hướng dẫn: quay app thật ở 4K trên bản sao riêng, giọng đọc chọn được, nhạc, thẻ chữ, tự soi viền. Kịch bản ở `kich-ban/`, giọng đọc ở `giong-doc.json`; cách dùng ở skill `tao-video` |
| `tools/ui-scan.js` | Bộ dò giao diện chạy qua Playwright: control thuần, chữ nhỏ, chữ dính, tương phản, tràn |
| `tools/ui-behavior.js` | Bộ dò hành vi: tự bấm mọi nút, thử bấm đúp, bấm ra ngoài, Esc, rời trang. Chạy bằng `node tools/test.cjs hanh-vi`; cách dùng ở skill `kiem-tra-ui` |
| `design/logo/` | Logo mẫu: `mark` (vuông) và `horizontal` (ngang), để tải lên ở Quản trị → Cài đặt chung |
| `design/mockup/` | Mã nguồn canvas mockup (`*.dc.html`), xem cách mở trong README của thư mục |
| `.claude/rules/` | Quy ước làm việc, Claude tự nạp |
| `.claude/skills/` | Quy trình lặp lại: `tien-do`, `mockup`, `chuyen-may`, `chay-test`, `kiem-tra-ui`, `tao-video` |
| `.claude/memory/` | Memory của dự án, đi theo repo |

## Memory dự án

Memory của dự án nằm trong repo, ở `.claude/memory/`, không nằm trong thư mục người dùng (`~/.claude/projects/...`). Mục đích: sang máy khác pull về là có đủ.

- Mỗi file một sự việc, có frontmatter `name`, `description`, `metadata.type` (`user` · `feedback` · `project` · `reference`).
- Thêm một dòng trỏ tới file mới vào `.claude/memory/MEMORY.md`.
- Sửa file cũ thay vì tạo bản trùng; xoá memory đã sai.
- Không ghi vào memory những gì repo đã có (mã, plan, lịch sử git) hay bí mật.
- Ngày tháng ghi tuyệt đối, dạng `dd-mm-yyyy`.

@.claude/memory/MEMORY.md
