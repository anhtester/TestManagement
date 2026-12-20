# Kế hoạch xây dựng hệ thống quản lý test case tích hợp AI

> Trạng thái: bản nháp kế hoạch, chưa có mã nguồn.
> Ngày lập: 20-12-2026.

## 1. Mục tiêu

Xây một hệ thống quản lý test case tự host, làm **tầng quản lý phía trên** bộ skills kiểm thử `claude-testing-skills-new`:

- Skills vẫn là nơi AI sinh và sửa requirements, test case, execution report, bug.
- Hệ thống là nơi con người quản lý: phân công, chạy tay, duyệt, theo dõi tiến độ, báo cáo.
- Từ web có thể giao việc cho AI agent (Claude Code, Codex, Antigravity) chạy test và nhận kết quả về theo từng test case.
- **Song ngữ ngay từ đầu**: giao diện có tiếng Việt (mặc định) và English, mỗi người tự chọn. Mọi chữ trên giao diện, thông báo, email lấy từ file ngôn ngữ, không viết cứng (người dùng chốt 20-12-2026).

Ngoài phạm vi giai đoạn đầu: SaaS nhiều tổ chức, AI sinh test case ngay trong web, quản lý design review và user guide (chỉ lưu dạng đính kèm).

## 2. Nguyên tắc kế thừa từ repo skills

Repo skills có 44 workflow và 23 skill nền tảng, ghi mọi thứ ra Markdown trong `docs/`. Hệ thống phải giữ nguyên các hợp đồng sau:

| Hợp đồng | Ý nghĩa với hệ thống |
|---|---|
| Chuỗi truy vết `REQ ID → TC ID → run → BUG` | Là khoá ngoại chính của cơ sở dữ liệu |
| TC ID không bao giờ đổi hay đánh lại | Nhập lại là cập nhật theo TC ID, tạo phiên bản mới, không tạo bản ghi mới |
| Một nghiệp vụ một prefix trên mọi nền tảng | Module có đúng một prefix; dải ID chung cho web, mobile, api |
| Chỉ ba nền tảng `web` · `mobile` · `api` | Android và iOS phân biệt bằng tag `@Android` / `@iOS` |
| Namespace `_<hệ-thống>/` | Tương ứng một Project |
| TC bị gỡ gắn `@Deprecated`, không xoá | Xoá mềm, luôn giữ lịch sử |
| `testId` của script automation = TC ID | Kết quả CI nối về test case theo trường này |
| Không ghi bí mật thật vào tài liệu | Bước nhập phải quét và chặn giá trị trông như mật khẩu, token |

## 3. Kiến trúc tổng thể

```
┌──────────────── Máy tester / máy runner ────────────────┐      ┌────── Server (cPanel hoặc VPS) ──────┐
│                                                         │      │                                      │
│  Repo skills (docs/, .claude/skills, .agents/skills)    │      │   Web app (Laravel + React)          │
│        │                                                │      │   ├─ Giao diện quản lý               │
│        ├─ tm sync ───────── REST (JSON) ────────────────┼─────▶│   ├─ REST API                        │
│        │                                                │      │   ├─ MCP server (HTTP)               │
│  tm-runner ── hỏi job định kỳ ──────────────────────────┼─────▶│   ├─ Hàng đợi job                    │
│        │                                                │      │   └─ MySQL + kho evidence            │
│        ▼                                                │      │                                      │
│  Agent CLI (claude -p · codex exec · antigravity)       │      └──────────────▲───────────────────────┘
│        │  đăng nhập bằng tài khoản của chính tester     │                     │
│        ├─ Playwright MCP / Appium MCP → chạy test       │                     │
│        └─ MCP của hệ thống → ghi kết quả từng TC ───────┼─────────────────────┤
└─────────────────────────────────────────────────────────┘                     │
                                                                                │
   CI (GitHub Actions) ── kết quả JUnit / Playwright JSON / Allure ─────────────┘
```

Ba điểm then chốt:

1. **Agent không chạy trên server.** Chạy test cần trình duyệt, Appium, thiết bị và file `.env` của dự án. Server chỉ giữ dữ liệu và hàng đợi.
2. **Không "liên kết tài khoản AI" trên server.** Điều khoản của Anthropic không cho sản phẩm bên thứ ba cung cấp đăng nhập claude.ai hay thu, lưu, trung chuyển credential. Mỗi tester tự đăng nhập agent trên máy mình; hệ thống chỉ cấp token cho runner.
3. **Runner chỉ gọi ra ngoài bằng HTTP**, nên server chạy được cả trên shared hosting không có websocket hay worker nền.

## 4. Hạng mục chức năng

| # | Hạng mục | Nội dung chính |
|---|---|---|
| 1 | Nền tảng | Project (hệ thống), module + prefix, nền tảng, thành viên, phân quyền theo project, audit log, cài đặt cá nhân (ngôn ngữ VI / EN, sáng / tối, màu đang chọn, màu sidebar, mật độ) |
| 2 | Requirements | REQ, Story, Acceptance Criteria, trạng thái và Deprecated, AMB và RISK, nhật ký thay đổi |
| 3 | Test case | Đủ 13 cột của repo, cây module → nhóm, lọc theo tag, priority, vòng V1–V4, lịch sử phiên bản từng TC, trạng thái review |
| 4 | Import / Export | Nhập `test_cases_*.md`, `requirements_*.md`, `execution_report.md`, `BUG_*.md`; xuất lại đúng định dạng Markdown, Excel, CSV |
| 5 | Kế hoạch | Mốc release, test plan và tiêu chí exit, bộ regression, checklist (snapshot, mã `CL-…`) |
| 6 | Thực thi | Test run theo nền tảng, phân công, chạy tay từng bước, PASS / FAIL / BLOCKED / SKIPPED, ảnh và video evidence, retest |
| 7 | Bug | Bug gắn TC + REQ + run, severity, priority, lịch sử retest, đẩy Jira (tuỳ chọn) |
| 8 | Runner & Job | Đăng ký runner, hàng đợi job, chọn agent, theo dõi tiến độ trực tiếp, huỷ job, nhật ký chạy |
| 9 | Automation | Nhận kết quả từ CI, trạng thái automate của từng TC, phát hiện flaky qua nhiều lần chạy |
| 10 | Truy vết & báo cáo | RTM tính trực tiếp (🔴 🟡 🟣 ⚪), dashboard tiến độ, báo cáo tổng hợp go/no-go, rủi ro release, xu hướng lỗi |
| 11 | Cổng AI | MCP server, token theo phạm vi, hàng chờ duyệt cho nội dung AI ghi vào, nhật ký hoạt động của agent |
| 12 | Vận hành | Trình cài đặt web cho cPanel, sao lưu, cấu hình lưu trữ, thông báo email / Telegram |

## 5. Mô hình dữ liệu chính

| Khái niệm trong repo skills | Thực thể | Ghi chú |
|---|---|---|
| Hệ thống / namespace `_<hệ-thống>` | `projects` | Mã hệ thống dùng trong ID |
| Thư mục module + prefix | `modules` | Prefix duy nhất trong project |
| `REQ-<MODULE>-<nn>` | `requirements` | Kèm story, AC, nguồn, trạng thái |
| `AMB-…`, `RISK-…` | `ambiguities`, `risks` | Đánh số riêng từng module |
| Dòng bảng test case | `test_cases` + `test_case_versions` | Nhiều-nhiều với requirements; lưu nền tảng, nhóm, vòng, tags |
| Checklist | `checklists` + `checklist_items` | Snapshot, không sửa tại chỗ |
| Mốc release, test plan | `milestones`, `test_plans` | Tiêu chí exit có cấu trúc |
| `run_<timestamp>` | `test_runs` + `test_results` | Mỗi run một nền tảng; lưu agent, model, runner, người sở hữu |
| `evidence/`, `video/` | `attachments` | Gắn vào kết quả từng TC |
| `BUG_<module>_<ts>_<TC_ID>` | `bugs` + `bug_retests` | Evidence chỉ liên kết, không nhân bản |
| Kết quả automation | `automation_results` | Nối theo `testId` |
| Ticket, impact, delta | `change_requests` | Đánh dấu TC cần xem lại |
| — | `runners`, `jobs` | Hàng đợi giao việc cho agent |
| — | `api_tokens`, `audit_logs` | Bảo mật và truy vết thao tác |

## 6. Tích hợp AI

### 6.1. Ba kênh

| Kênh | Dùng cho | Ghi chú |
|---|---|---|
| CLI `tm sync` (Node, đặt trong repo skills) | Đẩy hàng loạt `docs/` lên hệ thống, kéo về lại | Parse Markdown ở máy, gửi JSON. Không tốn token của model cho việc chép hàng trăm TC |
| MCP server (HTTP, ngay trong app) | Agent hỏi và ghi từng việc | Thêm một mục vào cấu hình MCP của agent, xác thực bằng token |
| REST API + webhook | CI đẩy kết quả automation | Map theo `testId` = TC ID |

### 6.2. Công cụ MCP dự kiến

| Công cụ | Quyền | Mô tả |
|---|---|---|
| `tm_list_modules`, `tm_search_testcases`, `tm_get_testcase` | Đọc | Tra cứu theo module, nền tảng, tag, REQ |
| `tm_get_traceability` | Đọc | Độ phủ REQ → TC → automation của một module |
| `tm_propose_testcases` | Ghi nháp | Thêm hoặc sửa TC, vào hàng chờ duyệt |
| `tm_create_run`, `tm_report_result` | Ghi | Tạo run, ghi kết quả từng TC kèm bước fail và ghi chú |
| `tm_request_upload` | Ghi | Xin URL tải evidence lên, không gửi file qua MCP |
| `tm_create_bug` | Ghi nháp | Mở bug gắn TC, REQ, run; chờ người xác nhận |
| `tm_next_job`, `tm_update_job` | Runner | Nhận việc và báo tiến độ |

Không có công cụ xoá. Mọi nội dung do AI ghi đều mang cờ nguồn gốc và người sở hữu token.

### 6.3. Runner

Luồng khi bấm "Chạy" trên web:

1. Tester chọn test case, chọn runner và agent, bấm chạy.
2. Server tạo job trong hàng đợi.
3. Runner lấy job, gọi agent CLI ở chế độ không tương tác trong thư mục repo skills, với workflow nằm trong danh sách cho phép (ví dụ `/execute-test-cases`).
4. Agent chạy test bằng Playwright MCP hoặc Appium MCP như hiện tại, ghi kết quả từng TC về hệ thống qua MCP.
5. Web hiện tiến độ, ảnh và video; các TC FAIL chờ người xác nhận trước khi thành bug.

| Agent | Chạy không tương tác | Cấu hình MCP | Skills |
|---|---|---|---|
| Claude Code | `claude -p` | `.mcp.json` | `.claude/skills/` |
| Codex CLI | `codex exec` | `config.toml` | `.agents/skills/` |
| Antigravity | Có tài liệu headless cho CLI, cần xác minh cú pháp | `.agents/mcp_config.json` | `.agents/skills/` |

### 6.4. Việc cần làm ở repo skills

- Thêm skill nền tảng `skills-test-management-sync` và workflow `/sync-test-management`.
- Thêm `AGENTS.md` trỏ về `CLAUDE.md`, đưa skills sang `.agents/skills/` (hoặc sinh bản sao tự động) để Codex và Antigravity dùng chung nội dung.
- Thêm mục MCP của hệ thống vào `.mcp.json`.
- Các workflow hiện có không phải sửa.

## 7. Công nghệ

Yêu cầu chạy được trên cPanel quyết định phần lớn lựa chọn: shared hosting chỉ chắc chắn có PHP, MySQL và cron.

| Tầng | Lựa chọn | Lý do |
|---|---|---|
| Backend | Laravel (bản ổn định mới nhất, PHP 8.3+) | Chạy trên mọi cPanel lẫn VPS; có sẵn auth, queue, policy, migration |
| Cơ sở dữ liệu | MySQL 8 / MariaDB 10.6+ | Có trên mọi hosting; đổi sang PostgreSQL trên VPS khi cần |
| Frontend | Inertia + React + TypeScript + Tailwind + shadcn/ui | Trùng stack của `scripts/testcases-viewer`, tái dùng được component; build sẵn nên hosting không cần Node |
| Hàng đợi | Driver `database` + cron (cPanel), Redis + worker (VPS) | Cùng mã nguồn, đổi bằng `.env` |
| Lưu evidence | Đĩa cục bộ ngoài webroot (cPanel), S3-compatible (VPS) | Video nặng, cần tải lên chia khúc |
| MCP | Gói MCP chính thức của Laravel, HTTP không trạng thái | Chạy được trên shared hosting |
| Tìm kiếm | MySQL FULLTEXT, sau này Meilisearch trên VPS | Đủ cho vài chục nghìn TC |
| CLI và runner | Node.js + TypeScript | Cùng ngôn ngữ với parser Markdown của viewer; tester đã có Node để chạy Playwright |

Đã cân nhắc và loại: Next.js / NestJS, Go, Django. Nhanh hơn về lý thuyết nhưng cPanel hỗ trợ không ổn định.

### 7.1. Thư viện backend

| Việc | Thư viện |
|---|---|
| Framework | Laravel |
| Đăng nhập, 2FA | Laravel Fortify |
| Token cho API, CLI, runner | Laravel Sanctum |
| Vai trò và quyền theo project | spatie/laravel-permission |
| Audit log | spatie/laravel-activitylog |
| MCP server | laravel/mcp |
| Lưu evidence | Flysystem (có sẵn trong Laravel) |
| Hàng đợi job | Queue của Laravel |

### 7.2. Thư viện frontend

Laravel và React nối với nhau bằng Inertia.js: trang viết bằng React, còn routing, đăng nhập và phân quyền do Laravel lo.

| Việc | Thư viện |
|---|---|
| Nền | React 19, TypeScript, Vite |
| Style | Tailwind CSS |
| Bộ component | shadcn/ui (dựng trên Radix UI) |
| Icon | lucide-react |
| Bảng test case hàng nghìn dòng | TanStack Table + TanStack Virtual |
| Biểu đồ dashboard | Recharts |
| Bảng lệnh nhanh Ctrl+K | cmdk |
| Form và kiểm tra dữ liệu | react-hook-form + zod |
| Kéo thả | dnd-kit |
| Hiển thị nội dung TC dạng Markdown | react-markdown + rehype-sanitize |
| Thông báo, chuyển động nhẹ | sonner, Motion |

Chọn shadcn/ui thay vì bộ admin dựng sẵn (Filament) vì giao diện là ưu tiên: component nằm trong mã nguồn của mình nên chỉnh được đến từng chi tiết.

### 7.3. Nguyên tắc giao diện

- Bố cục hai ngăn: danh sách bên trái, chi tiết bên phải, không nhảy trang khi bấm vào một dòng.
- Bàn phím là chính: Ctrl+K tìm mọi thứ, phím tắt P / F / B / S chấm kết quả khi chạy test.
- **UI Kit làm nền từ đầu**: mọi màu, cỡ chữ, khoảng cách, bo góc, đổ bóng và kích thước control (nút, ô nhập, dòng bảng, badge, icon) lấy từ một bộ design token duy nhất. Màn hình chỉ ghép component của UI Kit, không đặt giá trị cứng, để tone màu và kích cỡ đồng nhất trên mọi trang.
- **Chuyển sáng / tối**: người dùng tự chọn sáng, tối hoặc theo hệ thống; lưu theo tài khoản. Hai chế độ dùng chung bộ token.
- **Cùng hệ AT UI kit của AnhTester LMS**: **cam** = hành động chính (mỗi màn hình 1 nút), **xanh dương** = đang chọn (tab, chip, mục menu, nút phụ, link), đỏ = nguy hiểm, slate = xuất file. Màu đậm chỉ cho điểm nhấn nhỏ; mảng lớn để trung tính.
- **Màu đang chọn đổi được**: Xanh dương (mặc định), Xanh lá logo, Teal, Chàm, Tím. Cam luôn giữ cho hành động chính; màu kết quả Pass / Fail / Blocked / Skip cố định.
- **Rê chuột: mọi nút chỉ đậm lại, không đổi màu.**
- **Không dùng control của hệ điều hành**: dropdown, chọn ngày, chọn file, ô tick, radio, tooltip đều tự vẽ theo UI Kit và dùng được bằng bàn phím.
- **Tuỳ biến màu sidebar trái**: người dùng chọn màu nền sidebar (bộ màu có sẵn và màu tự chọn). Màu chữ, icon và mục đang chọn trong sidebar tự tính theo nền để luôn đủ tương phản, ở cả sáng lẫn tối.
- Mật độ thông tin chỉnh được.
- Phản hồi tức thì: khung chờ thay vì vòng xoay, sửa tại chỗ thay vì mở form.
- Trạng thái Pass / Fail / Blocked / Skip luôn đi kèm icon và chữ, không chỉ dựa vào màu.

- **Chữ từ 16px trở lên ở mọi nơi**, kể cả badge, nhãn cột, ô nhập: ô nhập dưới 16px bị điện thoại tự phóng to khi bấm vào.

Mockup 3 màn hình chính (kho test case, chạy test, tổng quan): xem [design/mockup/](../design/mockup/README.md). Người dùng đã duyệt hướng giao diện này ngày 20-12-2026.

UI Kit (token, component, cài đặt giao diện): xem [design/ui-kit/](../design/ui-kit/README.md).

## 8. Môi trường chạy

| Môi trường | Cách triển khai | Giới hạn |
|---|---|---|
| Local (Windows) | Laragon / XAMPP hoặc Docker; SQLite cho demo | — |
| cPanel shared | Tải gói zip đã kèm `vendor/` và asset, trỏ document root vào `public/`, chạy trình cài đặt web, một cron mỗi phút | Giới hạn kích thước tải lên, không realtime (web hỏi định kỳ), job dài phải chia nhỏ |
| VPS | Docker Compose: Caddy (HTTPS tự động) + PHP + MySQL + Redis + worker | Đầy đủ tính năng; nên dùng khi team trên 10 người hoặc nhiều video |
| Runner | Máy tester (Windows / macOS / Linux) hoặc VPS riêng có trình duyệt | Cần Node, agent CLI đã đăng nhập, repo skills |

## 9. Bảo mật

- **Đăng nhập**: băm mật khẩu Argon2id, 2FA TOTP, giới hạn số lần thử, cookie phiên `HttpOnly` / `Secure` / `SameSite`. "Ghi nhớ đăng nhập" giữ **30 ngày** (`AUTH_REMEMBER_MINUTES`).
- **Phân quyền**: theo project và vai trò (Admin, Lead, Tester, Viewer); kiểm tra ở tầng policy cho cả web, REST và MCP.
- **Token**: chỉ lưu bản băm, có phạm vi (project, quyền đọc / ghi / runner), có hạn dùng, thu hồi được, hiện lần dùng cuối.
- **Runner**: token riêng, chỉ nhận job của project mình; job chỉ chọn workflow trong danh sách cho phép, không nhận prompt tự do từ web.
- **Nội dung gửi cho agent là dữ liệu, không phải lệnh**: trả về có đánh dấu nguồn; nội dung AI ghi vào đi qua hàng chờ duyệt.
- **Tệp tải lên** (`config/uploads.php`, luật `App\Rules\SafeFile`, lưu bằng `App\Support\SecureUpload`, áp cho mọi chỗ nhận file):
  - **Tối đa 10 MB / file**; ảnh hồ sơ 2 MB.
  - **Chặn file chạy được**: chương trình và bộ cài (exe, msi, bat, ps1, dll, apk…), script (js, php, sh, py…), trang web và SVG, macro Office. Chặn theo đuôi file (xét mọi đoạn: `a.pdf.exe`, `a.php.jpg`), theo loại nội dung thật đọc từ file, và theo dấu hiệu mã chạy được trong file (`MZ`, `#!`, `<?php`, `<script`).
  - Lưu ngoài webroot, tên file ngẫu nhiên, đuôi theo nội dung thật; chỉ phục vụ qua URL ký có hạn, kèm CSP `sandbox`. Ảnh được vẽ lại để bỏ siêu dữ liệu.
  - Mọi phản hồi có header `X-Content-Type-Options: nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`.
- **Hiển thị**: nội dung TC có Markdown và `<br>`, phải lọc HTML trước khi hiển thị; bật CSP.
- **Bí mật**: bước nhập quét giá trị trông như mật khẩu, token và chặn lại; hệ thống không lưu credential của agent.
- **Vận hành**: HTTPS bắt buộc, audit log không sửa được, sao lưu định kỳ có thử khôi phục, giới hạn tần suất gọi API.

## 10. Lộ trình

| Giai đoạn | Kết quả |
|---|---|
| 0. Chốt nền | Phạm vi, UI Kit (bảng token và component chuẩn), schema, hợp đồng ID, định dạng JSON trao đổi giữa CLI và server |
| 1. Lõi | UI Kit (design token + component), song ngữ VI / EN, cài đặt giao diện cá nhân, đăng nhập, phân quyền, project / module, requirements và test case, nhập / xuất Markdown, REST API + token, `tm sync push` |
| 2. Thực thi | Test run, chạy tay, evidence, bug, dashboard tiến độ |
| 3. Cổng AI | MCP server, runner + hàng đợi job, `AGENTS.md` và `.agents/skills/` ở repo skills, hàng chờ duyệt |
| 4. Automation & báo cáo | Nhận kết quả CI, mốc release / test plan / checklist, RTM trực tiếp, báo cáo tiến độ / tổng hợp / rủi ro, phát hiện flaky |
| 5. Mở rộng | Jira / Xray, thông báo, S3 / Redis / tìm kiếm trên VPS, SSO, sửa TC trên web kèm `tm sync pull` |

Giai đoạn 1 đi một chiều (repo skills → hệ thống). Sửa test case trực tiếp trên web và đồng bộ ngược về Markdown để sang giai đoạn 5, vì đồng bộ hai chiều cần cơ chế phát hiện xung đột.

## 11. Điểm cần xác minh trước khi dựng

| Điểm | Vì sao |
|---|---|
| Lệnh headless và đường dẫn skills của Antigravity | Các nguồn hiện có mâu thuẫn nhau |
| Chạy `claude -p` tự động bằng gói thuê bao hay bắt buộc API key | Tài liệu chính thức và hướng dẫn cộng đồng nói khác nhau; runner nên hỗ trợ cả hai |
| Phiên bản và khả năng của gói MCP cho Laravel | Cần chạy được ở chế độ HTTP không trạng thái trên shared hosting |
| Giới hạn tải lên của hosting dự định dùng | App chốt 10 MB / file (`public/.user.ini`, `.htaccess` nâng giới hạn PHP); còn cần xem hosting thật cho phép tới đâu, và video evidence lớn hơn 10 MB thì tải chia khúc hay lưu ngoài |

## 12. Tham khảo

- Claude Agent SDK — tổng quan và quy định xác thực: <https://code.claude.com/docs/en/agent-sdk/overview>
- Claude Code — pháp lý và tuân thủ: <https://code.claude.com/docs/en/legal-and-compliance>
- Claude Code — chế độ headless: <https://code.claude.com/docs/en/headless>
- Codex CLI — tham chiếu lệnh: <https://developers.openai.com/codex/cli/reference>
- Antigravity — MCP: <https://antigravity.google/docs/mcp>
