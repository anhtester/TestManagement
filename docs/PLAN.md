# Kế hoạch xây dựng hệ thống quản lý test case tích hợp AI

> Trạng thái: đã xong phần chính của giai đoạn 1 đến 6 (22-12-2026); đang làm giai đoạn 7 và 8. Tiến độ từng việc: [roadmap.html](roadmap.html).
> Ngày lập: 20-12-2026. **Lập lại 21-12-2026**: thêm mảng quản lý công việc (ticket, Kanban), Story là gốc truy vết, audit log làm trước, bộ vai trò mới (Admin hệ thống; Project Manager, QA, Developer, BA theo project), thùng rác 30 ngày, requirement / test case vào hệ thống bằng đường nhập, **cổng AI đẩy dữ liệu tự động liên tục là thành phần lõi**.

## 1. Mục tiêu

Xây một hệ thống tự host gồm **hai mảng dùng chung một dữ liệu**:

**A. Quản lý kiểm thử**, làm **tầng quản lý phía trên** bộ skills kiểm thử `claude-testing-skills-new`:

- Skills vẫn là nơi AI sinh và sửa requirements, test case, execution report, bug.
- Hệ thống là nơi con người quản lý: phân công, chạy tay, duyệt, theo dõi tiến độ, báo cáo.
- Từ web có thể giao việc cho AI agent (Claude Code, Codex, Antigravity) chạy test và nhận kết quả về theo từng test case.

**B. Quản lý công việc kiểu Jira** (người dùng chốt 21-12-2026: hệ thống tự có, **chạy đủ mà không cần Jira**; đội đang dùng Jira, GitLab thì nối thêm, mục 6.7):

- Ticket gồm **Epic, User Story, Task, Subtask, Bug**; có comment, người phụ trách, trạng thái, backlog và Kanban.
- **User Story là gốc**: REQ và test case gắn vào Story. Bug sinh từ lần chạy test là ticket loại Bug, đi chung Kanban với bug tạo tay.

Hai mảng có **đường vào dữ liệu khác nhau** (người dùng chốt 21-12-2026):

| Dữ liệu | Đường vào chính | Vai trò của web |
|---|---|---|
| Requirement, test case | **Tải file Markdown** (chính), Excel (phụ); **AI đẩy tự động, liên tục** qua MCP hoặc REST API | Xem, lọc, tìm, so sánh phiên bản, review, gắn vào Story. **Tạo, sửa, Deprecated, xoá ngay trên web** (người dùng yêu cầu 22-12-2026): đi qua cùng cổng nhập (`app/Ingest/AssetEditor.php`), mã do server cấp (`IdAllocator`: số kế tiếp của module, tính cả mục đã xoá, không bao giờ cấp lại); xuất Markdown rồi nhập lại vẫn không đổi |
| Ticket (Epic, Story, Task, Subtask, Bug) | **Tạo và làm việc trên web** (backlog, Kanban, comment) | Là luồng chính. AI tạo được qua MCP / API |

**Cổng AI là thành phần lõi, bắt buộc có** (người dùng chốt 21-12-2026): agent đẩy dữ liệu lên tự động và liên tục, không chỉ thỉnh thoảng. Cổng làm ngay sau phần nền, không để giai đoạn cuối. Chi tiết ở mục 6.2.

**Song ngữ ngay từ đầu**: giao diện có tiếng Việt (mặc định) và English, mỗi người tự chọn. Mọi chữ trên giao diện, thông báo, email lấy từ file ngôn ngữ, không viết cứng (người dùng chốt 20-12-2026).

Ngoài phạm vi giai đoạn đầu: SaaS nhiều tổ chức, AI sinh test case ngay trong web, quy trình riêng cho design review và user guide (chỉ lưu, xem ở kho Tài liệu), luật chuyển trạng thái (workflow). **Sprint, story point, time tracking không làm** (người dùng chốt 23-12-2026). Cột Kanban riêng từng dự án đã làm 22-12-2026. Đồng bộ issue với Jira, GitLab, GitHub là **phần tuỳ chọn** (mục 6.7, người dùng yêu cầu 24-12-2026); Xray không nằm trong lộ trình.

## 2. Nguyên tắc kế thừa từ repo skills

Repo skills có 44 workflow và 23 skill nền tảng, ghi mọi thứ ra Markdown trong `docs/`. Hệ thống phải giữ nguyên các hợp đồng sau:

| Hợp đồng | Ý nghĩa với hệ thống |
|---|---|
| Chuỗi truy vết `REQ ID → TC ID → run → BUG` | Là khoá ngoại chính của cơ sở dữ liệu. Hệ thống nối thêm phía trước: **`Epic → Story → REQ → TC → run → Bug`** (mục 2.1) |
| TC ID không bao giờ đổi hay đánh lại | Nhập lại là cập nhật theo TC ID, tạo phiên bản mới, không tạo bản ghi mới |
| Một nghiệp vụ một prefix trên mọi nền tảng | Module có đúng một prefix; dải ID chung cho web, mobile, api |
| Chỉ ba nền tảng `web` · `mobile` · `api` | Android và iOS phân biệt bằng tag `@Android` / `@iOS` |
| Namespace `_<hệ-thống>/` | Tương ứng một Project |
| TC bị gỡ gắn `@Deprecated`, không xoá | Xoá mềm, luôn giữ lịch sử |
| `testId` của script automation = TC ID | Kết quả CI nối về test case theo trường này |
| Không ghi bí mật thật vào tài liệu | Bước nhập phải quét và chặn giá trị trông như mật khẩu, token |

### 2.1. Story là gốc truy vết

Trong repo skills, `STORY-<MODULE>-<nn>` là **lớp nhóm việc**: mọi REQ thuộc đúng một Story; Story được đổi tên, gộp, tách mà **không ảnh hưởng REQ ID hay TC ID**. Hệ thống giữ đúng tính chất đó:

| Điểm | Quy ước |
|---|---|
| Story của repo skills | Nhập thành **ticket loại User Story**. Mã `STORY-LOGIN-01` lưu ở `external_code`, là khoá để nhập lại cập nhật đúng ticket đó, không tạo trùng |
| Nguồn Story khi nhập | Tiêu đề `### … (STORY-LOGIN-01)` trong `requirements_*.md` và bảng "Phân rã Epic / Story" trong `REQUIREMENTS_<MODULE>_SUMMARY.md` |
| REQ ↔ Story | Một REQ thuộc **tối đa một** Story. Đổi Story của REQ không tạo REQ ID mới |
| TC ↔ Story | Suy ra qua REQ. TC chưa có REQ được gắn thẳng vào Story |
| Epic | Repo skills không có mã Epic. Epic tạo trên web; "hạng mục cấp Epic" của module (AMB / RISK mức module) gắn vào Epic của module đó |
| Xoá Story | REQ và TC **không bị xoá theo**, chỉ mất liên kết. REQ ID, TC ID giữ nguyên |
| Mã ticket `<PROJECT>-<số>` | Là mã của hệ thống, **không thay** REQ ID / TC ID / mã bug của repo skills, và cũng không bao giờ cấp lại |

### 2.2. Định dạng nhập

Requirement và test case vào hệ thống bằng ba đường, **cùng một bộ luật**: cập nhật theo REQ ID / TC ID, có thay đổi thì tạo phiên bản mới, không đổi thì bỏ qua, quét và chặn bí mật, ghi audit log. Mỗi lần nhập, dù bằng file hay API, là **một lô** có mã và hoàn tác được.

| Đường | Định dạng | Ghi chú |
|---|---|---|
| Tải file Markdown - **định dạng chính** | `test_cases_*.md`, `requirements_*.md`, `REQUIREMENTS_<MODULE>_SUMMARY.md` đúng như repo skills sinh ra | Tối đa 10 MB / file. Làm trước |
| Tải file Excel - phụ | `.xlsx` theo mẫu tải được từ hệ thống. Không nhận `.xls`, `.xlsm` (macro) | Tối đa 10 MB / file. Làm sau Markdown |
| AI / CLI đẩy | JSON theo lô qua REST API (`tm sync push`) hoặc MCP | Ghi thẳng, hoàn tác được theo lô; thao tác nguy hiểm chờ duyệt (mục 6.2) |

**Quy tắc khi nhập Markdown** (mã ở `app/Ingest/`):

- `execution_report.md` và `BUG_*.md` nhập cùng màn này: run nhận ra bằng Run ID, kết quả bằng TC ID, bug bằng mã `BUG_…`. Giờ trong báo cáo hiểu là giờ `APP_LOCAL_TIMEZONE`. Bug đã có thì chỉ nội dung theo file; trạng thái, priority, người phụ trách do người làm giữ, trừ khi file có thêm dòng retest.
- Ảnh và video không nằm trong Markdown: tải ở màn lần chạy ("Tải nhiều evidence" ghép theo mã TC trong tên file).
- Nhận theo **cột của bảng**, không theo tên file: requirement còn nằm ở `stories/story_*.md` và file index, test case còn nằm ở `parts/part_*.md`. Chọn cả thư mục `docs/` thì chỉ lấy phần có namespace của project.
- **Nhập cả dự án** (23-12-2026): nút cạnh Xuất cả dự án nhận thẳng file `.zip` vừa xuất. Trình duyệt tự giải nén (`resources/js/lib/unzip.ts`) rồi gửi chữ như khi chọn từng file, nên không vướng `upload_max_filesize` và server không phải mở file nén lạ. Dự án nhận phải **cùng mã** với gói, vì mã nằm trong TC ID. Epic, Task, Subtask, thành viên, mốc release, bộ test, comment, tệp đính kèm không có trong gói nhập. Lần chạy còn mở về đúng là còn mở, kèm các test case chưa chạy; bug giữ kết luận lúc đóng (24-12-2026).
- Tên Story lấy từ bảng "Phân rã Epic / Story"; tên ở tiêu đề mục chỉ dùng khi chưa có Story đó, vì mỗi nền tảng đặt tiêu đề một kiểu.
- Module chưa có thì tạo theo prefix, nếu người nhập có quyền quản lý module.
- Mỗi file là một lô. Nhập lại mà không có gì đổi thì không tạo lô.
- Token, khoá: luôn chặn. Chuỗi trông như mật khẩu: chặn, trừ khi người tải file xác nhận là dữ liệu thử (test case đăng nhập cố ý ghi mật khẩu sai). API và MCP không có bước xác nhận này.
- Mục ở thùng rác vì có người xoá thì bị chặn; ở thùng rác vì lô tạo ra nó bị hoàn tác thì nhập lại được.
- Risk Level nhận thêm `Critical`, vì tài liệu thật có dùng.

**Định dạng tài liệu đổi thì hệ thống vẫn đọc được** (23-12-2026). Cột, tên đồng nghĩa và giá trị khai báo ở `config/formats.php`, không nằm trong mã:

| Tài liệu đổi | Hệ thống làm |
|---|---|
| Đổi tên cột sang tên đồng nghĩa đã khai báo | Nhận như cột cũ |
| Thiếu cột **cốt lõi** (test case: TC ID, Test Scenario, Test Steps, Expected Result; requirement: REQ ID, tên) | Báo lỗi cả bảng, không đoán |
| Thiếu cột phụ | Nhập phần còn lại, mục đã có giữ giá trị cũ, có nhắc nhở |
| Thêm cột chưa biết | Giữ nguyên văn ở `extra` (tối đa 20 cột), hiện ở chi tiết, xuất ra và kéo về đủ cột |
| Giá trị chưa biết trong cột cố định (`Priority: Urgent`) | Vẫn nhập dòng đó, trường đó giữ như cũ, có nhắc nhở |
| Bảng giống dữ liệu mà không nhận ra | Nhắc nhở, kèm tên các cột, không lặng lẽ bỏ qua |

**Kho Tài liệu** (23-12-2026): file Markdown không phải bảng dữ liệu (test plan, hướng dẫn sử dụng, báo cáo phân tích, design review, bản đồ khám phá, ma trận truy vết) được giữ **nguyên văn**, theo module nhận ra từ tên thư mục. Đường dẫn trong repo là mã của tài liệu; đẩy lại là phiên bản mới. Đi cùng cổng nhập nên có lô, hoàn tác, thùng rác, quét bí mật; quyền dùng chung với requirement. Nhờ vậy repo skills thêm loại tài liệu mới thì hệ thống vẫn nhận. Các nhánh chỉ chứa tài liệu khai báo ở `config/formats.php`.

**Mẫu Excel dùng đúng cột của file Markdown: cùng tên, cùng thứ tự** (người dùng chốt 21-12-2026). Cột thêm chỉ có khi tài liệu nguồn có, đứng sau các cột của mẫu.

| Sheet | Cột |
|---|---|
| `TestCases` (13 cột) | TC ID · REQ ID · Module · Risk Level · Test Scenario · Pre-Condition · Test Steps · Test Data · Expected Result · Priority · Automation · Auto Type · Tags |
| `Requirements` (7 cột) | REQ ID · Tên yêu cầu · Mô tả · Acceptance Criteria · Trạng thái · Cập nhật lần cuối · Nguồn |

Thông tin Markdown mang ngoài bảng (nền tảng ở tên file, nhóm "Nhóm A - …", Story ở tiêu đề mục) thì Excel không có cột: **nền tảng chọn ở màn tải lên; nhóm và Story gắn trên web sau khi nhập**, hoặc nhập bằng Markdown để có đủ. Test case đã có thì nhập Excel giữ nguyên nền tảng, nhóm, vòng, Story đang có. Xuất Excel dùng đúng mẫu này để nhập lại được; mỗi nền tảng một file, tên file nói nền tảng.

## 3. Kiến trúc tổng thể

```
┌──────────────── Máy tester / máy runner ────────────────┐      ┌────── Server (cPanel hoặc VPS) ──────┐
│                                                         │      │                                      │
│  Repo skills (docs/, .claude/skills, .agents/skills)    │      │   Web app (Laravel + React)          │
│        │                                                │      │   ├─ Giao diện quản lý               │
│        ├─ tm sync ───────── REST (JSON) ────────────────┼─────▶│   ├─ REST API, nhập Markdown / Excel │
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
| 1 | Nền tảng | Project (hệ thống), module + prefix, nền tảng, thành viên, **quản lý người dùng** (chỉ Admin tạo tài khoản, gửi email mời đặt mật khẩu, chỉ định Project Manager; không có đăng ký công khai), phân quyền theo project (Project Manager, QA, Developer, BA; PM bật / tắt từng quyền cho từng thành viên), **Admin toàn hệ thống**, **audit log (làm trước mọi tính năng)**, **thùng rác 30 ngày**, cài đặt cá nhân (ngôn ngữ VI / EN, sáng / tối, màu đang chọn, màu sidebar, mật độ) |
| 2 | Requirements | REQ, Acceptance Criteria, trạng thái và Deprecated, AMB và RISK, nhật ký thay đổi. **Mỗi REQ gắn vào một User Story** (ticket). Dữ liệu vào bằng đường nhập; web để **xem, lọc, tìm, so sánh phiên bản, gắn Story**; sửa tay là phụ |
| 3 | Test case | Đủ 13 cột của repo, cây module → nhóm, lọc theo tag, priority, vòng V1–V4, lịch sử và **so sánh phiên bản** từng TC, trạng thái review. Thấy được Story và REQ của từng TC. Dữ liệu vào bằng đường nhập; sửa tay là phụ |
| 4 | Import / Export | **Đường vào chính của REQ và TC.** Nhập **Markdown trước** (`test_cases_*.md`, `requirements_*.md` kèm Story), sau đó Excel `.xlsx` đúng cột của Markdown (mục 2.2), `execution_report.md`, `BUG_*.md`; màn xem trước kết quả nhập (tạo mới / cập nhật / không đổi / bị chặn); lịch sử các lần nhập; xuất lại đúng định dạng Markdown, Excel, CSV **Xuất ngược đầy đủ** (người dùng yêu cầu 22-12-2026): requirement, test case ra Markdown / Excel / CSV; ticket ra Excel / CSV; bug ra `BUG_*.md`, lần chạy ra `execution_report.md`, checklist ra `checklist_*.md`, báo cáo go / no-go ra Markdown. Mọi file Markdown xuất ra nhập lại báo "không đổi", kể cả mục tạo trên web (dòng `Ticket` / `Lần chạy` trong file để khớp đúng mục). |
| 5 | Kế hoạch | Mốc release, test plan và tiêu chí exit, bộ regression, checklist (snapshot, mã `CL-…`) |
| 6 | Thực thi | Test run theo nền tảng, phân công, chạy tay từng bước, PASS / FAIL / BLOCKED / SKIPPED, ảnh và video evidence, retest |
| 7 | Bug | **Bug là ticket loại Bug** (hạng mục 13), dùng chung trạng thái, comment, Kanban. Phần riêng của bug: gắn TC + REQ + run + kết quả FAIL, severity, môi trường, bước tái hiện, expected / actual, lịch sử retest. FAIL trong test run → người xác nhận → thành ticket Bug |
| 8 | Runner & Job | Đăng ký runner, hàng đợi job, chọn agent, theo dõi tiến độ trực tiếp, huỷ job, nhật ký chạy |
| 9 | Automation | Nhận kết quả từ CI, trạng thái automate của từng TC, phát hiện flaky qua nhiều lần chạy, lưu và mở report Allure (mục 4.2) |
| 10 | Truy vết & báo cáo | Chuỗi `Epic → Story → REQ → TC → run → Bug`, RTM tính trực tiếp (6 mức của repo skills: 🔴 chưa có TC · 🟠 chỉ checklist · 🟡 thủ công · 🟣 automate một phần · ✅ đã automate · ⏭️ loại trừ), dashboard tiến độ (mỗi người tự sắp bố cục nhiều hàng 1 đến 4 cột, chọn widget, biểu đồ, lịch và thẻ số liệu), báo cáo tổng hợp go/no-go, rủi ro release, xu hướng lỗi |
| 11 | Cổng AI | **Thành phần lõi.** REST API và MCP server nhận dữ liệu AI đẩy **tự động, liên tục**: ghi theo lô, idempotent theo TC ID / REQ ID, kết quả từng dòng, quét bí mật. Token theo phạm vi, token "tin cậy". **Ghi thẳng + hoàn tác theo lô**; thao tác nguy hiểm vào hàng chờ duyệt. Màn danh sách lô, nhật ký hoạt động của agent |
| 12 | Vận hành | Trình cài đặt web cho cPanel, nâng cấp trên web, sao lưu và khôi phục, dọn dẹp dữ liệu (mục 4.2), cấu hình lưu trữ, thông báo email / Telegram / Slack |
| 13 | Quản lý công việc | Ticket Epic / User Story / Task / Subtask / Bug, comment, backlog, Kanban. Chi tiết ở mục 4.1 |

### 4.1. Quản lý công việc

| Phần | Nội dung |
|---|---|
| Loại ticket | **Epic**, **User Story**, **Task**, **Subtask**, **Bug**. Dự án tự thêm loại khác (tên, icon, màu, tối đa 20; người dùng yêu cầu 25-12-2026, bảng `ticket_types`): lưu là Task kèm `custom_type` nên quyền, phân cấp, báo cáo chạy như Task. API, MCP, Jira gửi loại lạ thì khớp theo tên, chưa có thì tự thêm khi người ghi quản lý được module, không thì thành Task kèm lời báo |
| Phân cấp | Epic không có cha. Story / Task / Bug thuộc tối đa một Epic. Subtask bắt buộc có cha là Story, Task hoặc Bug. Không lồng sâu hơn |
| Mã ticket | `<PROJECT>-<số>`, ví dụ `CRM-123`. Số tăng dần trong project, chung cho mọi loại, **không cấp lại** kể cả khi đã xoá vĩnh viễn |
| Trường | Tiêu đề, mô tả (Markdown), loại, trạng thái, priority, người phụ trách (assignee), người tạo (reporter), nhãn, hạn (due date), module (tuỳ chọn), Epic / ticket cha |
| Trạng thái | Bộ mặc định: **To Do → In Progress → In Review → Testing → Done**, thêm **Blocked**. Chuyển tự do giữa các trạng thái. **Mỗi dự án tự đổi** (người dùng yêu cầu 22-12-2026, bảng `ticket_statuses`): đổi tên, màu, thứ tự, thêm, xoá cột ngay trên Kanban, người có quyền quản lý module. Mỗi cột thuộc một nhóm **Chưa làm / Đang làm / Xong**; luôn còn ít nhất một cột Chưa làm (ticket mới vào đó) và một cột Xong. Nghiệp vụ theo nhóm: cột nhóm Xong là ticket xong, bug đã đóng, có `resolved_at`. Xoá cột còn ticket thì chọn cột nhận. API / MCP / file nhập vẫn nhận 6 khoá mặc định, khoá đã bị xoá quy về cột đầu tiên cùng nhóm |
| Comment | Markdown, `@mention` thành viên của project, sửa / xoá comment của mình (có dấu "đã sửa"), đính kèm file |
| Đính kèm | Theo đúng luật tải lên hiện có (mục 9): 100 MB / file (Admin chỉnh được), chặn file chạy được, URL ký có hạn. File `.html` mở trong khung cách ly |
| Liên kết ticket | `blocks` / `is blocked by`, `relates to`, `duplicates` |
| Theo dõi | Người theo dõi (watcher); thông báo **trong app** khi được giao, bị `@mention`, ticket đang theo dõi đổi trạng thái hoặc có comment mới; từ giai đoạn 7 thêm **email, Telegram, Slack** (xem dưới) |
| Lịch sử thay đổi | Mọi thay đổi trường, hiện ngay trong ticket; đọc từ audit log, không lưu bản thứ hai |
| Backlog | Danh sách ticket chưa xong, sắp thứ tự bằng kéo thả, gom theo Epic, tạo nhanh một dòng. Epic chỉ là tên nhóm, khi tìm hoặc lọc loại Epic mới hiện thành một dòng |
| Kanban | Mỗi trạng thái một cột, kéo thả bằng **dnd-kit** (đã có trong stack) để đổi trạng thái và thứ tự; dùng được bằng bàn phím; lọc theo người phụ trách, loại, priority, nhãn, Epic, module. Epic không phải việc để kéo nên ẩn đi, khi tìm hoặc lọc loại Epic mới hiện. Cột dài thì cuộn bên trong cột; thu gọn cột, ẩn ticket đã xong (nhớ trên trình duyệt), chuyển cột trái / phải từ menu của cột. Lọc nhanh theo ảnh người, lưu bộ lọc riêng từng người (bảng `saved_filters`, 25-12-2026) |
| Tìm | Theo mã, tiêu đề, mô tả; có trong Ctrl+K |
| Liên kết kiểm thử | Trong Story: danh sách REQ, TC, độ phủ và kết quả chạy gần nhất. Trong Bug: TC, run, evidence gốc |
| Thùng rác | Xoá ticket = vào thùng rác 30 ngày; người xoá, Project Manager của project, Admin phục hồi được (mục 9.3) |
| Không làm | Sprint, story point, time tracking (người dùng bỏ 23-12-2026: muốn đơn giản hơn Jira; lên kế hoạch theo đợt dùng mốc release + Kanban + backlog). Luật chuyển trạng thái (workflow) để sau |

**Đăng nhập bằng Google / GitHub** (người dùng chốt 22-12-2026):

| Điểm | Cách làm |
|---|---|
| Bật tắt | Quản trị → **Đăng nhập SSO**: bật / tắt **riêng từng nhà cung cấp**, mặc định tắt cả hai. Trang đăng nhập chỉ hiện nút của nhà cung cấp đang bật và đã có đủ Client ID / Secret |
| Khoá | Client ID / Secret của OAuth app do Admin nhập trên web; Secret mã hoá, chỉ hiện đuôi. Trang hiện sẵn địa chỉ callback để dán vào Google Cloud / GitHub |
| Ai vào được | Người đã có tài khoản: khớp **email đã xác minh** hoặc tài khoản đã nối trước. Email thuộc tên miền Admin cho phép thì tự tạo tài khoản (không quyền Admin, chưa vào dự án). Tài khoản bị khoá không vào được |
| 2FA | Người bật 2FA vẫn phải nhập mã sau khi qua Google / GitHub |
| reCAPTCHA | Tuỳ chọn, mặc định tắt (người dùng yêu cầu 26-12-2026): reCAPTCHA v2 ở form đăng nhập bằng mật khẩu và form Quên mật khẩu, một công tắc bật tắt cả hai. Muốn bật phải tick thử với đúng khoá. Google không trả lời thì vẫn cho qua, vì đã có giới hạn số lần sai; `RECAPTCHA_OFF=true` trong `.env` tắt hẳn. Chỉ hai trang đó và trang cấu hình được nạp script của Google |
| Mỗi người | Cài đặt → Bảo mật: nối, gỡ tài khoản Google / GitHub. Mỗi tài khoản Google / GitHub chỉ nối với một người |
| Nhật ký | Đăng nhập ghi kèm nhà cung cấp; nối, gỡ, tự tạo tài khoản, đổi cấu hình đều có dòng audit |

**Thông báo ngoài app** (người dùng giao 22-12-2026, thêm Slack):

| Điểm | Cách làm |
|---|---|
| Kênh | Email, Telegram, Slack, cùng một nguồn với chuông trong app: thông báo vào chuông thì đưa tiếp ra các kênh người nhận đã bật |
| Admin | Quản trị → **Kênh thông báo**: bật / tắt từng kênh cho cả hệ thống, nhập token Telegram bot (kiểm bằng `getMe`, mã hoá), gửi email thử. Máy chủ SMTP nhập ngay trên trang (mật khẩu mã hoá, đổi máy chủ / tài khoản phải nhập lại); chưa nhập thì dùng `.env` |
| Mỗi người | Cài đặt → **Thông báo**: bật / tắt từng kênh và chọn loại thông báo cho từng kênh (bảng loại × kênh). Email mặc định chỉ gửi việc giao cho mình, bị nhắc tên, job xong |
| Nối Telegram | Không cần webhook: mở `t.me/<bot>?start=<mã>`, bấm Start; hệ thống đọc `getUpdates` khi trang hỏi lại hoặc cron mỗi phút. Mã dùng một lần, hết hạn 15 phút |
| Nối Slack | Mỗi người dán Incoming Webhook của mình (`https://hooks.slack.com/…`); hệ thống gửi thử trước khi lưu |
| Gửi | Hàng đợi `database`, cron mỗi phút chạy `queue:work --stop-when-empty` (shared hosting không có worker). Kênh lỗi chỉ ghi log, không chặn kênh khác |
| Bảo mật | Token bot, chat id, webhook mã hoá bằng `APP_KEY`, không trả ra trình duyệt; chỉ gửi tới `api.telegram.org` và `hooks.slack.com` |

### 4.2. Report automation và dung lượng lưu trữ

Người dùng giao 23-12-2026. Hệ thống lưu hai thứ tách nhau cho mỗi lần chạy automation:

| Phần | Lưu gì | Giữ bao lâu |
|---|---|---|
| Kết quả từng test | TC ID, bộ dữ liệu, kết quả, loại lỗi (`failed` sai kết quả / `broken` hỏng script), bước hỏng, đầu stack trace, thời lượng | Luôn giữ; là nguồn của báo cáo, flaky, go / no-go |
| Report Allure | Một file HTML (`allure generate --single-file`) có đủ từng bước, ảnh, video | 20 lần chạy gần nhất mỗi dự án (Admin đổi được); lần chạy gắn mốc release giữ luôn |
| Report Playwright | `playwright-report` ghép thành một file HTML, ảnh và video nằm trong file (tối đa 50 MB) | Như trên |
| Evidence của test fail | Ảnh, video, log, trace đính trong kết quả Allure, Playwright | Như trên |

- **Trace Playwright** mở bằng trình xem của Playwright đặt sẵn trong app (`public/trace-viewer/`), không gửi gì ra ngoài. Trình xem cần service worker nên không để trong khung cách ly được; bù lại `TraceViewerController` chỉ cho mở trace của hệ thống và CSP chặn tải từ nơi khác. Trace có mật khẩu đã gõ nên chép sang bug rồi vẫn chỉ người có quyền xem lần chạy mở được.
- **Xem nhiều lần**: Automation → Nhiều lần chạy đặt 10–50 lần cạnh nhau (biểu đồ từng lần, tỉ lệ Pass cộng dồn, bảng test case × lần chạy), lọc theo nhánh, mốc release, nền tảng, module. Report Allure là file riêng của từng lần nên không gộp được; trang xem report có ô đổi sang lần khác.
- **Đường vào**: nút tải lên ở trang lần chạy, `tm allure push` ở dự án automation, hoặc REST API trên CI. Report nằm ở nơi khác (GitHub Pages) thì chỉ lưu link.
- **Mở an toàn**: report là HTML có script nên chỉ chạy trong khung cách ly (`CSP: sandbox`, không `allow-same-origin`), không đọc được cookie hay phiên đăng nhập. Tải lên thường (evidence, đính kèm) vẫn cấm HTML.
- **Bí mật**: `tm` dò giá trị trong `.env` ở cả phần base64 của report, thấy thì dừng trước khi gửi.
- **Dọn dẹp dữ liệu** (Quản trị, chỉ Admin): dung lượng theo nhóm (report, ảnh, video, evidence khác, đính kèm của ticket đã đóng, thùng rác, file rác, nhật ký lỗi phần mềm), lọc theo dự án và tuổi file, hỏi lại rồi **xoá hẳn**. Chỉ xoá file; dữ liệu, lịch sử, nhật ký hoạt động còn nguyên. Luôn giữ evidence của bug đang mở và đính kèm của ticket chưa đóng. Mỗi lần dọn ghi một dòng nhật ký.
- **Dữ liệu mẫu** (chỉ Admin): một dự án cửa hàng nhỏ để xem thử, tạo lúc cài đặt hoặc bằng nút ở trang Dọn dẹp dữ liệu, xoá bằng một nút. Không tạo tài khoản.
- **Xoá sạch dữ liệu** (chỉ Admin, chỉ trên web): xoá hẳn mọi dự án cùng file, token, runner, **không qua thùng rác**. Phải gõ câu xác nhận; hệ thống sao lưu cơ sở dữ liệu trước, không sao lưu được thì không xoá. Giữ tài khoản, vai trò, cài đặt hệ thống, nhật ký hoạt động và các bản sao lưu.
- **Khôi phục bản sao lưu** (chỉ Admin, chỉ trên web, 24-12-2026): đưa cả cơ sở dữ liệu về một bản trong danh sách, phải gõ câu xác nhận. Đọc thử cả file trước, file lạ, thiếu phần cuối hay của phiên bản mới hơn thì từ chối. Tự sao lưu dữ liệu hiện tại; nạp lỗi thì nạp lại bản đó; hosting cắt ngang thì yêu cầu kế tiếp làm tiếp từ bảng đang dở. Mọi người đăng nhập lại. Nhật ký hoạt động cũng trở về lúc sao lưu; phần sau đó còn trong bản sao lưu an toàn.
- **Nâng cấp trên web** (24-12-2026): chép mã mới lên mà cơ sở dữ liệu còn thiếu migration thì mọi trang về `/upgrade`, API và MCP trả 503, việc nền đứng yên. Admin bấm một nút: sao lưu, chạy migration, lỗi thì trả dữ liệu về như cũ.

### 4.3. Duyệt lại, phân loại bug, người trả lời

Thêm ngày 23-12-2026 sau đợt rà tính năng, để người và AI làm cùng nhau mà không bỏ sót việc.

| Việc | Cách làm |
|---|---|
| Duyệt test case | Lưu người duyệt, giờ duyệt, phiên bản được duyệt. Đổi requirement, kịch bản, pre-condition, bước, dữ liệu hay kết quả mong đợi của test case **đã duyệt** thì nó tự về **Đang review**; đổi tag, priority, nhóm, vòng thì không. Hoàn tác về đúng bản đã duyệt thì lại là Đã duyệt |
| Trả về nháp | Kèm lý do; AI đọc được qua `review_note` |
| Bug do AI mở | **Xác nhận** hoặc **Không phải lỗi** (đóng, kết luận `not_a_bug`, lý do ghi thành comment). Xu hướng lỗi không tính bug này |
| Mốc release của ticket | Một ticket một mốc. Bug mở từ kết quả của lần chạy thuộc mốc nào thì vào luôn mốc đó |
| Điểm chưa rõ (AMB) | Chọn **người trả lời**, người đó nhận thông báo. Không phải nội dung nên không tạo phiên bản |
| Lô chờ duyệt | Báo cho người có quyền duyệt; mỗi dự án chỉ một thông báo chưa đọc, số lô đếm lúc xem |
| Agent tránh mở bug trùng | `tm_search_work_items` lọc theo `tc_id`, `state`; `tm_view_attachment` xem ảnh và log |

### 4.4. Tự lấy kết quả từ CI: GitHub Actions, GitLab CI

GitLab CI (24-12-2026) dùng chung phần này: khai địa chỉ máy chủ nếu tự dựng, token phạm vi `read_api`, job có mục `artifacts`. Các đoạn dưới viết theo GitHub, GitLab làm tương tự.

Người dùng chốt 23-12-2026: nối repo một lần, sau đó kết quả tự về, không thêm lệnh nào vào CI. Trang Automation → Tự lấy từ GitHub, riêng từng dự án.

- **Hệ thống chỉ gọi ra ngoài.** Cron (`automation:fetch`, mỗi 5 phút) hỏi GitHub có lượt chạy nào vừa xong, nên dùng được cả khi máy chủ không có địa chỉ Internet. Máy chủ tắt thì bật lên lấy bù (tối đa 90 ngày, bằng hạn giữ artifact của GitHub).
- **Tải artifact**, tìm Allure → report HTML của Playwright → Playwright JSON → JUnit (lấy một loại, gộp khi CI chia máy), kèm report Allure một file nếu có. Ghi qua `AutomationService` như khi CI gửi tới: vẫn là một lô, hoàn tác được.
- **Repo dùng chung nhiều dự án**: chỉ giữ test có `testId` mang mã của dự án, số test bỏ đi hiện trên bảng.
- **Mỗi lượt chạy xét một lần**, kể cả chạy lại (mã `<run id>-<attempt>`). CI hoặc `tm allure push` đã gửi rồi thì không lấy lại. Lượt không lấy được có lý do trên bảng.
- **Token** fine-grained, quyền Actions: Read-only (repo public vẫn cần, vì GitHub không cho tải artifact khi chưa đăng nhập), mã hoá, không trả ra trình duyệt. Kết quả ghi dưới tên người nối repo; người đó mất quyền thì ngừng lấy và báo lỗi.
- **Có test fail** thì báo người quản lý lần chạy qua chuông, email, Telegram, Slack (tuỳ người bật); mỗi lần chạy báo một lần.

## 5. Mô hình dữ liệu chính

| Khái niệm trong repo skills | Thực thể | Ghi chú |
|---|---|---|
| Hệ thống / namespace `_<hệ-thống>` | `projects` | Mã hệ thống dùng trong ID và mã ticket |
| Thư mục module + prefix | `modules` | Prefix duy nhất trong project |
| `STORY-<MODULE>-<nn>` | `work_items` (`type = story`) | Mã gốc lưu ở `external_code` |
| `REQ-<MODULE>-<nn>` | `requirements` + `requirement_versions` | Kèm AC, nguồn, trạng thái; `story_id` trỏ `work_items` |
| `AMB-…`, `RISK-…` | `module_notes` (`kind` = `ambiguity` · `risk`) + `module_note_versions` | Đánh số riêng từng module, mã không cấp lại; gắn Story hoặc Epic ở giai đoạn 3 |
| Bảng "Nhật ký Thay đổi" của module | `requirement_changes` | Dòng không có mã: nhận ra bằng ngày, nguồn, REQ ảnh hưởng, loại |
| Dòng bảng test case | `test_cases` + `test_case_versions` | Nhiều-nhiều với requirements; lưu nền tảng, nhóm, vòng, tags |
| Checklist | `checklists` + `checklist_items`, `checklist_runs` + `checklist_results` | Mã `CL-…`, snapshot, không sửa tại chỗ. Mỗi lần rà một `checklist_runs`; mục chưa rà thì mượn kết quả test case liên quan. Nhập được `checklist_*.md` và execution report của checklist |
| Mốc release, test plan | `milestones` | Một mốc một plan nên chung một bảng (đổi 22-12-2026): phạm vi module × nền tảng, tiêu chí exit có ngưỡng, ngoại lệ, quyết định go / no-go kèm số liệu lúc quyết định. `slug` là mã mốc của repo skills. `test_runs.milestone_id` gắn lần chạy vào mốc |
| Bộ test chạy lại | `test_suites` + `test_case_test_suite` | Mỗi bộ một nền tảng, dùng để tạo lần chạy |
| `run_<timestamp>` | `test_runs` + `test_results` | Mỗi run một nền tảng, mã hiển thị `<PROJECT>-R<số>`, mã gốc ở `external_code`. Lịch sử chấm nằm ở audit log của run |
| `evidence/`, `video/` | `attachments` | Đa hình: gắn vào kết quả từng TC, ticket, comment |
| `BUG_<module>_<ts>_<TC_ID>` | `work_items` (`type = bug`) + `bug_details` + `bug_retests` | Mã gốc lưu ở `external_code`. Evidence chỉ liên kết, không nhân bản |
| Kết quả automation | `automation_runs` + `automation_results` | Mã hiển thị `<PROJECT>-A<số>`; nối về TC theo mã (`tc_key` = `testId`), không theo id, nên TC nhập sau vẫn khớp. Tách khỏi `test_runs`: số automation không cộng vào số chạy tay |
| Nối GitHub Actions, GitLab CI | `automation_sources` + `automation_fetches` | Mỗi dự án một repo (`provider` · `base_url` cho GitLab tự dựng), token mã hoá; `automation_fetches` ghi từng lượt chạy đã xét và lý do bỏ qua (mục 4.4) |
| Ticket, impact, delta | `change_requests` + `change_request_requirements`, `change_request_cases` | Mỗi module một dòng như `impact_<TICKET>.md`. Test case bị ảnh hưởng tính từ requirement đổi hoặc lấy từ impact report; việc còn mở thì test case hiện cờ "Cần xem lại". Nối theo REQ ID, TC ID |
| RTM, báo cáo | - | Tính trực tiếp, không lưu (`app/Reports/`): truy vết và mức độ phủ (một phạm vi cho mọi trang: requirement đã gỡ hay chưa kiểm chứng mà chưa có test case thì không tính, có test case thì tính; người dùng chốt 03-01-2027 theo cách của Báo cáo), go / no-go theo mốc, rủi ro release, xu hướng lỗi. Thang và ngưỡng lấy đúng `skills-coverage-traceability`, `skills-test-summary-reporter`, `skills-quality-insights` |
| - | `work_items`, `work_item_comments`, `work_item_links`, `work_item_watchers`, `labels` | Quản lý công việc (mục 5.1) |
| - | `ingest_batches` + `ingest_batch_items` | Lô ghi: mỗi lần tải file, gọi REST hay MCP là một lô. Cũng là **hàng chờ duyệt** (lô ở trạng thái `pending_review`). Mục 5.4 |
| - | `runners`, `agent_jobs`, `agent_job_events` | Hàng đợi giao việc cho agent, mã job `<PROJECT>-J<số>`; nhật ký chạy giữ 90 ngày (`jobs` là bảng hàng đợi của Laravel) |
| - | `api_tokens`, `activity_log` | Bảo mật và audit log (spatie/laravel-activitylog) |
| - | `roles`, `permissions`, `model_has_roles`, `model_has_permissions` (spatie, team = project), `member_permission_denials` | Vai trò theo project là bộ quyền mặc định; quyền bật thêm và tắt bớt theo từng người (mục 9.1) |
| - | `notifications` | Thông báo trong app (bảng chuẩn của Laravel) |
| - | `system_settings`, `user_channels` | Kênh thông báo Admin bật cho hệ thống, máy chủ SMTP, token Telegram bot (mật khẩu, token mã hoá); chat Telegram, Slack webhook của từng người (mã hoá) |

### 5.1. Bảng của mảng quản lý công việc

**`work_items`** - một bảng cho cả năm loại ticket:

| Cột | Kiểu | Ghi chú |
|---|---|---|
| `id` | bigint | |
| `project_id` | FK `projects` | |
| `number` | unsigned int | Số trong project. `unique(project_id, number)`. Mã hiển thị = `projects.code` + `-` + `number` |
| `type` | string(10) | `epic` · `story` · `task` · `subtask` · `bug` |
| `parent_id` | FK `work_items`, null | Epic của Story / Task / Bug; cha của Subtask. Ràng buộc phân cấp kiểm ở tầng ứng dụng |
| `module_id` | FK `modules`, null | Story nhập từ repo skills luôn có module |
| `external_code` | string(120), null | `STORY-LOGIN-01`, `BUG_login_1787226514_TC016`. `unique(project_id, external_code)` |
| `title` | string(500) | |
| `description` | mediumText, null | Markdown |
| `status` | string(20) | `todo` · `in_progress` · `in_review` · `testing` · `done` · `blocked` |
| `priority` | string(10), null | `critical` · `high` · `medium` · `low` (dùng chung enum `Priority`) |
| `assignee_id`, `reporter_id` | FK `users`, null | |
| `due_date` | date, null | |
| `sort_order` | unsigned int | Thứ tự trong cột Kanban và backlog; cấp cách quãng, kéo thả chỉ sửa một dòng |
| `source` | string(10) | `web` · `import` · `api` · `ai` (cờ nguồn gốc) |
| `ingest_batch_id` | FK `ingest_batches`, null | Lô đã tạo ticket |
| `resolved_at` | timestamp, null | Lúc vào `done` |
| `created_by`, `updated_by`, `deleted_by` | FK `users`, null | Xoá qua API / MCP: `deleted_by` = người sở hữu token |
| `deleted_with_id` | FK `work_items`, null | Subtask vào thùng rác cùng ticket cha nào, để phục hồi cùng lúc |
| `created_at`, `updated_at`, `deleted_at`, `purged_at` | timestamp | Thùng rác và xoá vĩnh viễn như `requirements` |

Chỉ mục: `(project_id, status, sort_order)` cho Kanban, `(project_id, type)`, `(assignee_id, status)`, `parent_id`; FULLTEXT `(title, description)`.

| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `projects` (thêm cột) | `next_work_item_number` | Cấp số trong transaction có khoá dòng; chỉ tăng, không lùi |
| `bug_details` | `work_item_id` (PK, FK), `severity`, `test_case_id`, `test_run_id`, `test_result_id`, `platform`, `environment`, `steps`, `expected`, `actual`, `resolution` | 1-1 với ticket loại Bug. Bug tạo tay để trống các FK kiểm thử. Tạo ở giai đoạn 4 cùng `test_runs` |
| `bug_retests` | `work_item_id`, `test_result_id`, `result`, `note`, `retested_by`, `created_at` | Lịch sử retest |
| `work_item_test_case` | `work_item_id`, `test_case_id` | TC gắn thẳng vào Story (TC chưa có REQ); TC liên quan thêm của Bug |
| `work_item_comments` | `id`, `work_item_id`, `user_id`, `body` (Markdown), `source`, `edited_at`, timestamps, `deleted_at` | Xoá comment là xoá mềm, nội dung cũ còn trong audit log |
| `work_item_links` | `id`, `source_id`, `target_id`, `type` (`blocks` · `relates` · `duplicates`), `created_by`, `created_at` | `unique(source_id, target_id, type)`; chiều ngược suy ra khi hiển thị |
| `work_item_watchers` | `work_item_id`, `user_id` | Khoá chính kép |
| `labels` | `id`, `project_id`, `name`, `color` | `unique(project_id, name)` |
| `work_item_label` | `work_item_id`, `label_id` | Khoá chính kép |
| `attachments` | `id`, `attachable_type`, `attachable_id`, `disk`, `path`, `original_name`, `mime`, `size`, `uploaded_by`, timestamps | Dùng chung cho ticket, comment, evidence |

`@mention` không cần bảng riêng: `@` + họ tên thành viên, phân tích khi lưu comment hoặc mô tả, sinh `notifications`. Lịch sử thay đổi của ticket đọc từ `activity_log` theo `subject`.

### 5.2. Quan hệ truy vết

| Quan hệ | Cách lưu |
|---|---|
| Epic → Story | `work_items.parent_id` |
| Story → REQ | `requirements.story_id` → `work_items.id` (null được, `nullOnDelete`) |
| REQ ↔ TC | `requirement_test_case` (đã có) |
| Story → TC | Suy ra qua REQ; cộng `work_item_test_case` cho TC gắn thẳng |
| TC → run | `test_results.test_case_id`, `test_results.test_run_id` |
| Kết quả FAIL → Bug | `bug_details.test_result_id`, `test_case_id`, `test_run_id` |
| Bug → REQ, Story | Suy ra qua TC; không lưu lặp |

### 5.3. Schema đang viết dở cần đổi

Migration `2026_12_21_000020_create_projects_and_test_assets_tables.php` chưa commit, **sửa thẳng trong file, không viết migration vá**:

| Chỗ | Hiện tại | Đổi thành |
|---|---|---|
| Bảng `stories` | Bảng riêng `module_id`, `code`, `title` | **Bỏ.** Story là `work_items` `type = story`; `code` chuyển thành `external_code`, `module_id` giữ ở `work_items` |
| `requirements.story_id` | FK tới `stories` | FK tới `work_items` (`constrained('work_items')->nullOnDelete()`). Giữ tên cột; tầng ứng dụng kiểm `type = story` |
| Thứ tự tạo bảng | `stories` trước `requirements` | Tạo `work_items` sau `modules`, `ingest_batches`, trước `requirements` |
| `projects` | Chưa có bộ đếm | Thêm `next_work_item_number` (mặc định 1) |
| Bảng `imports` | Chỉ cho nhập file: `kind`, `file_name`, `status`, `stats`, `messages` | **Đổi tên thành `ingest_batches`** và mở rộng theo mục 5.4, dùng chung cho tải file, REST, MCP. Model `Import` → `IngestBatch` |
| `*_versions.import_id` | FK `imports` | Đổi thành `ingest_batch_id` FK `ingest_batches`; thêm chỉ mục để hoàn tác theo lô |
| `*_versions.change_source` | `import` · `web` · `ai` | `upload` · `api` · `mcp` · `web` · `revert` (khớp `ingest_batches.source`; AI hay người thì xem ở lô) |
| `requirements`, `test_cases` | `deleted_by` | Thêm `deleted_via_token_id` (null) để biết mục do AI xoá và ai là chủ token; `work_items` cũng có cột này |
| `api_tokens` (chưa có) | - | Bảng token của Sanctum thêm `project_id`, `is_trusted`, `trusted_by`, `trusted_at`, `agent` |
| Quyền phục hồi | Chỉ Super Admin (ghi chú trong `HasTrash`, migration) | Theo mục 9.3: người đã xoá, chủ token, Project Manager của project, Admin. Kiểm ở policy `restore` |
| `users.is_super_admin` | Cờ "Super Admin" | Đổi tên thành `users.is_admin`: **Admin** là tên chính thức của quyền cao nhất toàn hệ thống. Sửa `Gate::before` trong `AuditServiceProvider` |
| Model `Story` | `App\Models\Story` | Bỏ, thay bằng `WorkItem` (scope `stories()`); `Requirement::story()` trỏ `WorkItem` |
| `HasTrash::purge()` | Dựa vào `VERSIONED_FIELDS` và `versions()` | Tách phần xoá phiên bản để dùng được cho `WorkItem` (không có bảng phiên bản; khi xoá vĩnh viễn xoá luôn comment và đính kèm) |
| `PurgeTrash` | Chỉ `Requirement`, `TestCase` | Thêm `WorkItem` |
| `ProjectRole` | Chỉ quyền `requirement.*`, `test_case.*` | Thêm nhóm quyền `work_item.*`, `comment.*`, `trash.restore_any`, `batch.*`, `token.*` (mục 9.1); đổi bộ vai trò thành `project_manager` · `qa` · `developer` · `ba` và gán quyền theo ma trận mục 9.1 |
| `AuditServiceProvider` | Mới ghi sự kiện đăng nhập, bảo mật tài khoản | Thêm ghi thay đổi của mọi model nghiệp vụ (trait dùng chung), kèm `project_id` và kênh |
| Ghi đè quyền theo người | Chưa có | Bật thêm: `model_has_permissions` kèm `project_id` (spatie có sẵn). Tắt bớt: bảng mới `member_permission_denials` (`project_id`, `user_id`, `permission_id`, `created_by`, `created_at`; khoá chính ba cột đầu), kiểm trong `Gate::before` sau bước kiểm Admin |
| `users` | Chưa có trạng thái tài khoản | Thêm `created_by`, `invited_at`, `invitation_accepted_at`, `disabled_at` (khoá tài khoản thay cho xoá); `password` cho phép rỗng tới khi nhận lời mời. Mã mời lưu băm ở bảng `user_invitations` (`user_id`, `token_hash`, `expires_at`, `used_at`, `sent_by`) |
| Trang Register của starter kit | Đang bật | Tắt tính năng `registration` của Fortify, bỏ route và trang |
| `composer.json` | `"php": "^8.3"` | `^8.4` nếu chốt PHP 8.4 (mục 11) |

Giữ nguyên: `projects`, `modules`, `test_cases`, `requirement_test_case`, cấu trúc hai bảng `*_versions` (trừ cột nêu trên), bảng của spatie permission (team = project) và `activity_log`.

### 5.4. Lô ghi và hàng chờ duyệt

**`ingest_batches`** - mỗi lần tải file, gọi REST hoặc MCP để ghi là một dòng:

| Cột | Ghi chú |
|---|---|
| `id`, `code` | `code` là mã lô (ULID), trả về cho bên gọi, hiện trên giao diện |
| `project_id`, `module_id` (null) | |
| `source` | `upload_md` · `upload_xlsx` · `api` · `mcp` |
| `kind` | `requirements` · `test_cases` · `stories` · `notes` · `work_items` · `bugs` · `execution_report` · `results` |
| `token_id` (null), `user_id` | Token đã dùng và **người sở hữu token**; tải file thì chỉ có `user_id` |
| `agent`, `model` (null) | Bên gọi tự khai: `claude-code`, `codex`, `antigravity`, tên model. Là cờ nguồn gốc, không dùng để phân quyền |
| `idempotency_key` (null) | `unique(token_id, idempotency_key)`. Gửi lại cùng khoá trả về kết quả của lô cũ, không ghi lần hai |
| `payload_hash` | Băm nội dung đã chuẩn hoá |
| `file_name`, `platform` (null) | Cho lô tải file |
| `row_count`, `stats` | `stats` = số dòng `created` · `updated` · `unchanged` · `blocked` |
| `messages` | Lỗi, cảnh báo, giá trị bí mật bị chặn (đã che) |
| `payload` (null) | Nội dung lô đang `pending_review`, đã bỏ dòng bị chặn; duyệt hoặc từ chối xong thì xoá ngay |
| `status` | `applied` · `pending_review` · `rejected` · `reverted` · `blocked` · `failed` |
| `review_reason` (null) | Vì sao vào hàng chờ: `delete` · `bulk_deprecate` · `over_threshold` |
| `reviewed_by`, `reviewed_at` | Người duyệt hoặc từ chối |
| `reverted_by`, `reverted_at` | Người hoàn tác |
| timestamps | |

**`ingest_batch_items`** - từng dòng của lô:

| Cột | Ghi chú |
|---|---|
| `ingest_batch_id`, `row_no` | |
| `entity_type`, `entity_key` | `test_case` + `CRM_LOGIN_TC_001`, `requirement` + `REQ-LOGIN-01`, `work_item` + `STORY-LOGIN-01`… |
| `action` | `upsert` · `deprecate` · `delete` |
| `result` | `created` · `updated` · `unchanged` · `blocked` · `pending` · `reverted` · `revert_skipped` |
| `version_before`, `version_after` (null) | Phiên bản trước và sau của bản ghi; là căn cứ để hoàn tác |
| `message` (null) | Lý do bị chặn hoặc không hoàn tác được |

Hàng chờ duyệt không có bảng riêng: đó là các lô `pending_review`. Lô lớn hơn một request của shared hosting thì bên gọi tự chia nhiều lô.

## 6. Tích hợp AI

### 6.1. Ba kênh

| Kênh | Dùng cho | Ghi chú |
|---|---|---|
| CLI `tm sync` (Node, đặt trong repo skills) | Đẩy hàng loạt `docs/` lên hệ thống, kéo về lại | Gửi nguyên file Markdown tới `POST /projects/{mã}/files`; **server đọc bằng cùng bộ đọc với màn Nhập** (đổi 21-12-2026, trước định đọc ở máy: hai bộ đọc sẽ lệch nhau). Không tốn token của model cho việc chép hàng trăm TC |
| MCP server (HTTP, ngay trong app) | Agent hỏi và ghi từng việc: requirement, test case, ticket, kết quả chạy | Thêm một mục vào cấu hình MCP của agent, xác thực bằng token. Ghi qua cổng ở mục 6.2 |
| REST API + webhook | `tm sync`, script của người dùng, agent đẩy tự động, CI đẩy kết quả automation | Cùng cổng và cùng bộ luật nhập với tải file (mục 2.2). Map kết quả CI theo `testId` = TC ID |

### 6.2. Cổng AI đẩy dữ liệu tự động, liên tục

**Bắt buộc có, là thành phần lõi** (người dùng chốt 21-12-2026). Làm ở giai đoạn 2, ngay sau phần nền.

| Điểm | Quy ước |
|---|---|
| Kênh | REST API và MCP, **cùng một tầng xử lý** với nhập file. Chỉ HTTP, không trạng thái, không websocket, không worker nền: chạy được trên shared hosting |
| Xác thực | Token chỉ lưu bản băm, **phạm vi theo project** và theo quyền (đọc / ghi / runner), có hạn dùng, thu hồi được, hiện lần dùng cuối |
| Ghi theo lô | Một lần gọi = một lô (`ingest_batches`) có mã. Giới hạn số dòng và dung lượng mỗi lô theo cấu hình; lớn hơn thì bên gọi chia lô |
| Idempotent | Khoá là TC ID / REQ ID / `external_code`. **Gửi lại cùng nội dung thì không tạo phiên bản mới** (`unchanged`). Header `Idempotency-Key`: gửi lại cùng khoá trả về kết quả lô cũ |
| Kết quả | Trả về mã lô và **kết quả từng dòng**: `created` · `updated` · `unchanged` · `blocked` (kèm lý do) · `pending` (chờ duyệt). Một dòng lỗi không làm hỏng cả lô |
| Quét bí mật | Như đường nhập file: dòng có giá trị trông như mật khẩu, token bị `blocked`, giá trị không được lưu |
| Giới hạn tần suất | **Không giới hạn** (người dùng chốt 24-12-2026: hệ thống riêng, không để bị 429) |
| Nguồn gốc | Mọi lần ghi mang: kênh, agent, model, token, **người sở hữu token**; có phiên bản và vào audit log |
| TC ID, REQ ID | Cổng không tự cấp, không đổi, không đánh lại ID; ID đã xoá vĩnh viễn bị từ chối |

**Ghi thẳng hay chờ duyệt** (người dùng chốt 21-12-2026, thay cho "mọi nội dung AI ghi đều qua hàng chờ duyệt"):

| Thao tác | Token thường | Token "tin cậy" |
|---|---|---|
| Ghi thường: tạo / sửa REQ, TC, ticket, comment, kết quả chạy | **Ghi thẳng**, hoàn tác được theo lô | Ghi thẳng, hoàn tác được theo lô |
| Thao tác nguy hiểm: xoá (vào thùng rác), chuyển Deprecated hàng loạt, thay đổi lớn vượt ngưỡng số dòng | Vào **hàng chờ duyệt** (lô `pending_review`), Project Manager duyệt hoặc từ chối cả lô | **Ghi thẳng**, vẫn hoàn tác được theo lô |

- Token "tin cậy": chỉ **Project Manager của project hoặc Admin** đánh dấu và gỡ; có ghi audit log; hiện rõ trên danh sách token.
- **Hoàn tác theo lô**: Project Manager, hoặc người sở hữu token của lô đó, bấm hoàn tác. Bản ghi lô đã sửa trở về nội dung phiên bản trước bằng cách **tạo phiên bản mới** (nguồn `revert`), không xoá lịch sử. Bản ghi lô đã tạo mới thì vào thùng rác. Bản ghi đã bị sửa tiếp sau lô đó thì **bỏ qua và báo từng dòng** (`revert_skipped`), không ghi đè thay đổi mới hơn.
- **API / MCP không bao giờ xoá vĩnh viễn**: xoá qua cổng chỉ là đưa vào thùng rác 30 ngày; người sở hữu token phục hồi được trên web (mục 9.3). Phục hồi không đi qua cổng.
- Ngưỡng "thay đổi lớn" và danh sách thao tác nguy hiểm đặt trong cấu hình, chỉnh theo project (ngưỡng mặc định: mục 11).

Màn hình đi kèm: danh sách lô (lọc theo token, agent, trạng thái), chi tiết từng dòng, nút hoàn tác, hàng chờ duyệt, quản lý token.

### 6.3. Công cụ MCP

Đã có phần requirement, test case, AMB / RISK và lô (hướng dẫn kết nối: [MCP.md](MCP.md)). Phần ticket, run và bug đã có. Ngày 22-12-2026 thêm phần kế hoạch (bộ test, mốc release, checklist, change request), báo cáo, lịch sử và gửi file Markdown, sau khi rà các quy trình của repo skills.

| Công cụ | Quyền | Mô tả |
|---|---|---|
| `tm_list_modules`, `tm_search_requirements`, `tm_get_requirement`, `tm_search_testcases`, `tm_get_testcase`, `tm_search_notes` | Đọc | Tra cứu theo module, nền tảng, tag, REQ |
| `tm_search_automation` | Đọc | Trạng thái automate từng TC theo kết quả CI, test không ổn định |
| `tm_get_traceability` | Đọc | Truy vết REQ → TC → kết quả → bug và mức độ phủ, tính trên dữ liệu hiện tại |
| `tm_get_release_report` | Đọc | Số liệu go / no-go và rủi ro của một mốc release |
| `tm_get_report` | Đọc | Xu hướng lỗi, tổng hợp bug, so sánh hai run, chọn test hồi quy theo thay đổi (`select-regression-tests`) |
| `tm_get_suite`, `tm_get_checklist`, `tm_get_change_request` | Đọc | Bộ test kèm kết quả gần nhất; checklist `CL-…` và trạng thái từng mục; change request và việc với từng TC |
| `tm_get_history` | Đọc | Lịch sử một mục từ audit log, không kèm IP, email |
| `tm_list_stories`, `tm_get_work_item`, `tm_search_work_items` | Đọc | Tra Story, ticket theo project, module, trạng thái |
| `tm_push_requirements` | Ghi | Thêm hoặc sửa REQ theo lô (kèm Story); trả kết quả từng dòng |
| `tm_push_testcases` | Ghi | Thêm hoặc sửa TC theo lô; trả kết quả từng dòng. Thay cho `tm_propose_testcases` của plan gốc |
| `tm_push_notes` | Ghi | AMB, RISK, nhật ký thay đổi |
| `tm_create_work_item`, `tm_update_work_item`, `tm_add_comment` | Ghi | Tạo (tối đa 50 mỗi lô), sửa ticket, comment vào ticket. Đúng quyền của người sở hữu token |
| `tm_deprecate_testcases` | Ghi | Chuyển Deprecated; đủ số mục theo ngưỡng thì chờ duyệt |
| `tm_trash_items` | Ghi nguy hiểm | Đưa vào thùng rác. Token thường: luôn chờ duyệt, dù chỉ một mục |
| `tm_get_batch` | Đọc | Xem trạng thái và kết quả từng dòng của một lô |
| `tm_create_run`, `tm_report_result` | Ghi | Tạo run (theo TC ID, bộ test hoặc bộ lọc; gắn mốc release), ghi kết quả từng TC kèm bước fail và ghi chú |
| `tm_save_suite`, `tm_save_milestone` | Ghi | Tạo, sửa bộ test và mốc release theo lô, hoàn tác được; quyền `plan.manage`. Không chấm tiêu chí, không quyết định go / no-go |
| `tm_push_files` | Ghi | Tối đa 20 file Markdown của repo skills (checklist, `execution_report.md`, impact report, bug), cùng bộ đọc với `POST /files`. Thay cho tạo checklist, ghi kết quả rà, nhập change request bằng công cụ riêng |
| `tm_request_upload` | Ghi | Xin URL tải evidence lên, không gửi file qua MCP |
| `tm_create_bug`, `tm_retest_bug` | Ghi | Mở ticket loại Bug gắn TC, run; ghi kết quả retest |
| `tm_search_runs`, `tm_get_run` | Đọc | Danh sách lần chạy, kết quả từng TC |

Nhận job và báo tiến độ **không phải công cụ MCP** (đổi 22-12-2026, plan gốc có `tm_next_job`, `tm_update_job`): việc đó do chương trình runner làm qua REST, không phải model. Agent chạy job chỉ thấy các công cụ ghi mà workflow cần.

Mọi công cụ ghi đi qua cổng ở mục 6.2. **Không có công cụ phục hồi, xoá vĩnh viễn, hoàn tác lô, duyệt lô, quản lý token hay thành viên, quyết định go / no-go.** Kết quả automation giữ ở REST (`POST /automation`): CI gửi file, không qua model. Plan gốc ghi "MCP không có công cụ xoá": nay có `tm_trash_items` nhưng chỉ đưa vào thùng rác và mặc định chờ duyệt.

### 6.4. Runner

Cài đặt, bảo mật từng lớp, giao thức: [RUNNER.md](RUNNER.md). Luồng khi giao từ web:

1. QA mở lần chạy test, bấm **Chạy bằng AI** (cả lần chạy, một test case, hoặc nhóm test case ở trang Test case), chọn runner, agent và các lựa chọn có sẵn.
2. Server tạo job trong hàng đợi.
3. Runner lấy job, **tự dựng câu lệnh** và gọi agent CLI ở chế độ không tương tác trong thư mục repo skills. Workflow phải có trong danh sách ở cả server lẫn runner; hiện có `/execute-test-cases` và `/retest-fixed-bugs` (giao từ trang bug) cho `web`, `mobile`; `/review-testcases` (giao từ trang Test case, theo module) cho cả ba nền tảng, chỉ báo cáo, không sửa test case.
4. Agent chạy test bằng Playwright MCP hoặc Appium MCP như hiện tại, ghi kết quả từng TC về hệ thống qua MCP bằng **token riêng của job**: mang quyền người giao, chỉ ghi vào lần chạy đó, hết hạn cùng job.
5. Web hiện tiến độ, ảnh và video; TC FAIL do agent báo thành ticket Bug mang cờ nguồn gốc AI, mang dấu "Chưa xác nhận" tới khi có người xác nhận.

| Agent | Chạy không tương tác | Cấu hình MCP | Skills |
|---|---|---|---|
| Claude Code | `claude -p` | `.mcp.json` | `.claude/skills/` |
| Codex CLI | `codex exec` | `config.toml` | `.agents/skills/` |
| Antigravity | `agy -p` | `.agents/mcp_config.json` | `.agents/skills/` |

**Runner là của từng người** (22-12-2026): mặc định chỉ chủ máy giao job được, vì agent chạy bằng tài khoản AI của họ. Chủ máy bật dùng chung được khi agent dùng API key của tổ chức.

**Chế độ tài khoản** (người dùng yêu cầu 29-12-2026): Project Manager chọn cho cả dự án: cả hai (mặc định), tài khoản cá nhân của mỗi người, hoặc tài khoản chung (`projects.runner_mode`). **Hết hạn mức thì tự chuyển** phần còn lại sang tài khoản kế tiếp thành job mới (`agent_jobs.previous_id`): agent khác trên cùng máy, máy khác của người giao, máy dùng chung chạy API key. Không xoay vòng nhiều gói cá nhân của cùng một agent, vì có thể trái điều khoản của nhà cung cấp. Runner chỉ báo kiểu đăng nhập (gói cá nhân hay API key), không gửi email hay khoá.

### 6.5. Chat AI qua GitHub Actions

Người dùng chốt 22-12-2026. Hướng dẫn cài đặt: [AI-CHAT.md](AI-CHAT.md).

- Trang **Chat AI** của dự án ra lệnh cho Claude Code làm trên repo skills. Tin đầu mở **issue** `@claude`, tin sau thành comment; workflow `claude.yml` (claude-code-action `@v1`) trong repo skills chạy agent, đẩy nhánh `claude/…`, rồi `tm sync push` đưa kết quả về hệ thống. Merge PR thì `tm-sync.yml` đẩy lại `docs/` của nhánh chính.
- **Agent không chạy trên server, server không giữ khoá AI**: khoá nằm ở GitHub Secrets. Server chỉ giữ fine-grained token GitHub của dự án (Issues: đọc / ghi), mã hoá bằng `APP_KEY`, bảng riêng `ai_chat_settings` để token không lọt vào activity log của project.
- Trả lời về bằng cách trình duyệt hỏi định kỳ, server đọc comment qua REST của GitHub (không cần webhook hay websocket, chạy được trên shared hosting). Trạng thái tính từ comment theo dõi của agent: chờ nhận, đang làm, đã trả lời, lỗi, chưa thấy trả lời.
- **Tự báo khi agent xong** (người dùng giao 23-12-2026): việc nền `chat:poll` mỗi phút chỉ hỏi GitHub về hội thoại đang chờ (`ai_chats.waiting_since`), xong / lỗi / quá 90 phút thì báo một lần cho những người đã gửi lệnh, qua mọi kênh thông báo.
- **Repo code** (người dùng giao 23-12-2026): mỗi dự án một repo skills và nhiều repo code, mỗi repo một token. Workflow mẫu cho repo code có ba job: Claude sửa mã → `checks` chạy lại test (chỉ quyền đọc, không secret, vì chạy mã do agent viết) → `report` mở PR khi đạt, gửi đoạn cuối log về issue khi hỏng. Hệ thống đọc kết quả từ dấu `<!-- tm-checks:running|pass|fail -->` ở đầu comment của `github-actions[bot]`, không tin lời agent. Hệ thống không tự cài workflow vào repo của người dùng.
- **Tự đưa bản sửa trên web về repo skills** (người dùng giao 23-12-2026): việc nền `repo:sync-web` mỗi 5 phút, có mục chờ và người dùng đã ngừng sửa thì gọi `workflow_dispatch` của `tm-pull.yml`; workflow kéo, commit, push rồi mới `tm sync ack`. Server không ghi vào repo. Cùng một bộ mục gọi tối đa 3 lần rồi dừng và cảnh báo. Repo nối từ trước mặc định tắt, nối mới thì bật sẵn.
- **Ngoại lệ có chủ đích** của quy tắc "không nhận prompt tự do từ web" (mục 9): lệnh tự do chỉ đi tới GitHub, không tới runner trên máy tester. Bù lại: quyền riêng `ai.chat`, audit log ghi nội dung lệnh, chặn bí mật trước khi gửi, kết quả vào hệ thống thành lô hoàn tác được và nội dung vào repo qua PR.

### 6.6. Việc cần làm ở repo skills

- Đã có (21-12-2026): skill nền tảng `skills-test-management-sync`, workflow `/sync-test-management`, lệnh `scripts/test-management/tm.mjs`.
- Đã có (22-12-2026): `tm-runner`; `AGENTS.md` trỏ về `CLAUDE.md`; `.agents/skills/` gồm 45 file ngắn **trỏ về** `.claude/skills/`, sinh bằng `scripts/agent-skills/build.mjs`. Không chép nội dung để hai bản không lệch nhau, không dùng symlink vì Antigravity bỏ qua junction của Windows.
- MCP của hệ thống khai riêng từng máy bằng `claude mcp add` (màn tạo token đưa sẵn lệnh), không khai trong `.mcp.json` của repo: ai không dùng TestManagement sẽ gặp lỗi kết nối mỗi lần mở phiên.
- Các workflow hiện có không phải sửa.
- Các skill Jira của repo skills (`fetch-jira-requirements`, `skills-jira-integration`, `import-test-results-xray`) **không dùng với hệ thống này**: ticket nằm ngay trong hệ thống, agent đọc qua MCP (`tm_get_work_item`). Repo skills giữ nguyên các skill đó cho ai vẫn dùng Jira.

### 6.7. Đồng bộ issue với Jira, GitLab, GitHub

Người dùng yêu cầu 24-12-2026: tiện kết nối nhiều bên, dễ dùng. Phần này **tuỳ chọn**: không nối thì hệ thống vẫn dùng bình thường. Mỗi dự án nối tối đa một project ở mỗi nơi, ở trang **Kết nối** (`/projects/{mã}/integrations`, quyền `project.manage`). Mã ở `app/Integrations/`, lệnh `issues:sync` chạy cùng việc nền mỗi 5 phút; hệ thống chỉ gọi ra ngoài, không cần webhook.

| Việc | Cách làm |
|---|---|
| Bug mới | Tự tạo issue ở bên kia (bật tắt được); chỉ bug tạo **từ lúc bật**. Bug do AI mở chờ người xác nhận đúng là lỗi rồi mới gửi |
| Issue mới bên kia | Tự nhập về thành ticket (bật tắt được, lọc bằng JQL hoặc nhãn); lần đầu lấy tối đa 200 issue đang mở |
| Trạng thái | Hai chiều, theo nhóm **chưa làm · đang làm · xong** vì tên cột mỗi nơi một khác; GitLab, GitHub chỉ có mở và đóng. Hai bên cùng đổi thì theo hệ thống này |
| Dev đóng issue | Bug về cột **Testing** chờ retest, không tự Done. Retest không đạt thì issue mở lại |
| Tiêu đề, mô tả, priority | Chép một lần lúc tạo. Jira nhận priority vào đúng trường, GitLab và GitHub ghi trong mô tả |
| Comment, tệp đính kèm | Không đồng bộ |
| Nối tay | Ở trang ticket: tạo issue, nối issue có sẵn, đồng bộ lại, gỡ. Ticket đã gỡ hoặc ở thùng rác không nhập lại; bug đã gỡ cũng không tự gửi đi lần nữa |
| Bên kia đổi tên project, repo | Nhận ra bằng id nên liên kết giữ nguyên, tự theo tên mới |
| Bên kia từ chối một bug | Các bug khác vẫn gửi; lý do ở Lịch sử của bug, sửa bug hoặc lưu lại kết nối thì gửi lại |
| Đứt mạng lúc đang tạo issue | Không tự gửi lại, để không thành hai issue; người dùng quyết định |

Bảng: `issue_trackers` (kết nối, token mã hoá), `issue_links` (ticket ↔ issue, trạng thái lần đồng bộ trước của hai bên), `issue_link_archives` (liên kết của kết nối đã gỡ: nối lại đúng nơi đó thì khớp như cũ, không tạo ticket trùng, 03-01-2027).

## 7. Công nghệ

Yêu cầu chạy được trên cPanel quyết định phần lớn lựa chọn: shared hosting chỉ chắc chắn có PHP, MySQL và cron.

| Tầng | Lựa chọn | Lý do |
|---|---|---|
| Backend | Laravel 13, **PHP 8.4+** (chốt 21-12-2026: Symfony 8 của Laravel 13 cần 8.4) | Chạy trên mọi cPanel lẫn VPS; có sẵn auth, queue, policy, migration |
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
| Đăng nhập bằng Google / GitHub | Laravel Socialite (giai đoạn 7, người dùng chốt 22-12-2026) |
| Token cho API, CLI, runner | Laravel Sanctum |
| Vai trò và quyền theo project | spatie/laravel-permission |
| Audit log | spatie/laravel-activitylog |
| MCP server | laravel/mcp |
| Lưu evidence | Flysystem (có sẵn trong Laravel) |
| Hàng đợi job | Queue của Laravel |
| Đọc / ghi Excel `.xlsx` | `openspout/openspout` 5 |

### 7.2. Thư viện frontend

Laravel và React nối với nhau bằng Inertia.js: trang viết bằng React, còn routing, đăng nhập và phân quyền do Laravel lo.

| Việc | Thư viện |
|---|---|
| Nền | React 19, TypeScript, Vite |
| Style | Tailwind CSS |
| Bộ component | shadcn/ui (dựng trên Radix UI) |
| Icon | lucide-react |
| Tra cứu và gọi thử REST API | Scalar (`@scalar/api-reference-react`), nạp riêng cho trang Gọi thử API; tắt AI, đo lường, chia sẻ ra ngoài |
| Soạn nội dung dài | Tiptap, đọc và ghi Markdown (`resources/js/components/editor/`) |
| Tô màu mã | highlight.js, chỉ nạp ngôn ngữ cần dùng (`resources/js/lib/highlight.ts`) |
| Bảng test case hàng nghìn dòng | TanStack Table + TanStack Virtual (chưa cần tới: danh sách phân trang ở server) |
| Biểu đồ dashboard | Recharts |
| Bảng lệnh nhanh Ctrl+K | cmdk |
| Form và kiểm tra dữ liệu | react-hook-form + zod |
| Kéo thả (Kanban, backlog) | dnd-kit |
| Hiển thị nội dung TC, mô tả ticket, comment dạng Markdown | react-markdown + rehype-sanitize |
| Thông báo, chuyển động nhẹ | sonner, Motion |

Chọn shadcn/ui thay vì bộ admin dựng sẵn (Filament) vì giao diện là ưu tiên: component nằm trong mã nguồn của mình nên chỉnh được đến từng chi tiết.

### 7.3. Nguyên tắc giao diện

- Bố cục hai ngăn: danh sách bên trái, chi tiết bên phải, không nhảy trang khi bấm vào một dòng.
- Bàn phím là chính: Ctrl+K tìm mọi thứ, phím tắt P / F / B / S chấm kết quả khi chạy test.
- **UI Kit làm nền từ đầu**: mọi màu, cỡ chữ, khoảng cách, bo góc, đổ bóng và kích thước control (nút, ô nhập, dòng bảng, badge, icon) lấy từ một bộ design token duy nhất. Màn hình chỉ ghép component của UI Kit, không đặt giá trị cứng, để tone màu và kích cỡ đồng nhất trên mọi trang.
- **Chuyển sáng / tối**: người dùng tự chọn sáng, tối hoặc theo hệ thống; lưu theo tài khoản. Hai chế độ dùng chung bộ token.
- **Cùng hệ AT UI kit của AnhTester LMS**: **nút chính** xanh da trời `#0078CF` = hành động chính (mỗi màn hình 1 nút; người dùng đổi được màu, thay cam LMS từ 21-12-2026), **xanh dương** = đang chọn (tab, chip, mục menu, nút phụ, link), đỏ = nguy hiểm. Màu đậm chỉ cho điểm nhấn nhỏ; mảng lớn để trung tính.
- **Màu đang chọn đổi được**: Xanh dương (mặc định), Xanh lá logo, Teal, Chàm, Tím. Màu nút chính chọn riêng: Xanh da trời (mặc định) và 10 màu khác; màu kết quả Pass / Fail / Blocked / Skip cố định.
- **Rê chuột: mọi nút chỉ đậm lại, không đổi màu.**
- **Không dùng control của hệ điều hành**: dropdown, chọn ngày, chọn file, ô tick, radio, tooltip đều tự vẽ theo UI Kit và dùng được bằng bàn phím.
- **Tuỳ biến màu sidebar trái**: người dùng chọn màu nền sidebar (bộ màu có sẵn và màu tự chọn). Màu chữ, icon và mục đang chọn trong sidebar tự tính theo nền để luôn đủ tương phản, ở cả sáng lẫn tối.
- Mật độ thông tin chỉnh được; cỡ chữ gốc chọn 12–24px, cả app to nhỏ theo; độ đậm chữ chọn Đậm, Vừa, Nhẹ.
- **Thói quen xem danh sách** lưu theo tài khoản: số dòng mỗi trang (25, 50, 100), trang ticket mở đầu (Kanban, Backlog, Danh sách).
- **Cài đặt chung** (Quản trị, chỉ Admin): tên và logo hệ thống (logo ngang có thể ẩn tên, icon vuông riêng cho menu thu gọn và thẻ trình duyệt), **trang đăng nhập** (nền mặc định, màu thương hiệu, 6 hình mẫu chủ đề AI và kiểm thử hoặc ảnh tải lên; bố cục giữa trang hoặc chia đôi kèm câu giới thiệu; có khung xem trước; 01-01-2027), múi giờ, dung lượng tối đa mỗi tệp, giao diện mặc định cho người mới. Giá trị lưu trong cơ sở dữ liệu, đè lên `.env`; chưa lưu thì dùng `.env`.
- **Mặc định khi mở bug** (mỗi dự án): priority ban đầu, người nhận theo module, hoặc tự chọn người được giao nhiều bug của module nhất trong 180 ngày. Áp dụng cho mọi đường mở bug: web, REST, MCP, nhập báo cáo. Bug ghi rõ người nhận hay priority thì theo bug.
- Phản hồi tức thì: khung chờ thay vì vòng xoay, sửa tại chỗ thay vì mở form.
- Trạng thái Pass / Fail / Blocked / Skip luôn đi kèm icon và chữ, không chỉ dựa vào màu.

- **Chữ nền 15px** (người dùng đổi từ 16 xuống 15 ngày 22-12-2026), không chữ nào nhỏ hơn, kể cả badge, nhãn cột. Ô nhập trên màn cảm ứng vẫn từ 16px: dưới 16px điện thoại tự phóng to khi bấm vào.

Mockup 3 màn hình chính (kho test case, chạy test, tổng quan): xem [design/mockup/](../design/mockup/README.md). Người dùng đã duyệt hướng giao diện này ngày 20-12-2026.

UI Kit (token, component, cài đặt giao diện): xem [design/ui-kit/](../design/ui-kit/README.md).

## 8. Môi trường chạy

| Môi trường | Cách triển khai | Giới hạn |
|---|---|---|
| Local (Windows) | Clone repo rồi chạy `install.bat`: dùng PHP, MySQL có sẵn, chưa có thì tự tải PHP, MariaDB, Node vào `.runtime/`; không làm được thì cảnh báo và chỉ cách tự cài. Hướng dẫn: [INSTALL-WINDOWS.md](INSTALL-WINDOWS.md) | Chỉ mở cho chính máy đó, hợp một người dùng |
| Local (macOS, Linux, Windows có Docker) | Cài Docker trước, lấy gói zip (`php artisan tm:package --desktop`) hoặc clone repo rồi `docker compose up -d --build`, Mac bấm đúp `install.command`: web (Apache + PHP), việc chạy nền, MariaDB; dữ liệu trong volume. Hướng dẫn: [INSTALL-DOCKER.md](INSTALL-DOCKER.md) | Chỉ mở cho chính máy đó |
| cPanel shared | Tải gói zip đã kèm `vendor/` và asset (`php artisan tm:package`), trỏ document root vào `public/`, chạy trình cài đặt web `/install`. Cron không bắt buộc. Hướng dẫn: [INSTALL.md](INSTALL.md) | Giới hạn kích thước tải lên, không realtime (web hỏi định kỳ), job dài phải chia nhỏ |
| VPS | Docker Compose: Caddy (HTTPS tự động) + PHP + MySQL + Redis + worker | Đầy đủ tính năng; nên dùng khi team trên 10 người hoặc nhiều video |
| Runner | Máy tester (Windows / macOS / Linux) hoặc VPS riêng có trình duyệt | Cần Node, agent CLI đã đăng nhập, repo skills |

**Việc chạy nền không cần cron** (người dùng yêu cầu 23-12-2026: người không chuyên khó gõ lệnh trên cPanel). Danh sách việc ở `App\Background\BackgroundTasks`:

- Không có cron: trình duyệt của người đang mở hệ thống gọi ngầm `POST /background/run` mỗi phút, việc nào tới hạn thì chạy trong lần gọi đó. Không ai mở thì tạm đứng, có người vào là chạy bù.
- Có cron (`schedule:run`): cron chạy cả ngày, trình duyệt tự đứng yên; cron ngừng 15 phút thì trình duyệt chạy thay.
- Lần gọi này không có phiên đăng nhập, chỉ chạy việc trong danh sách và đúng nhịp, một lần một lúc; nhật ký ghi là hệ thống làm.
- Trang **Quản trị → Chạy nền**: trạng thái, lần chạy gần nhất của từng việc, nút Chạy ngay, cách thêm cron.

## 9. Bảo mật

- **Đăng nhập**: băm mật khẩu Argon2id, 2FA TOTP, giới hạn số lần thử, cookie phiên `HttpOnly` / `Secure` / `SameSite`. "Ghi nhớ đăng nhập" giữ **30 ngày** (`AUTH_REMEMBER_MINUTES`).
- **Phân quyền**: **Admin** là quyền cao nhất toàn hệ thống; trong từng project có bốn vai trò **Project Manager, QA (Tester), Developer, BA** (người dùng chốt 21-12-2026, thay cho Admin / Lead / Tester / Viewer và "Super Admin"). Kiểm tra ở tầng policy cho cả web, REST và MCP. Ma trận quyền ở mục 9.1.
- **Token**: chỉ lưu bản băm, có phạm vi (project, quyền đọc / ghi / runner), có hạn dùng, thu hồi được, hiện lần dùng cuối.
- **Runner**: token riêng, chỉ nhận job của project mình; job chỉ chọn workflow trong danh sách cho phép, không nhận prompt tự do từ web.
- **Chat AI** (mục 6.5): lệnh tự do từ web chỉ tới GitHub Actions của repo đã nối (skills, code), không tới runner. Cần quyền `ai.chat`, ghi audit kèm nội dung lệnh, chặn bí mật; token GitHub của dự án mã hoá, không trả ra trình duyệt.
- **Kết nối Jira, GitLab, GitHub** (mục 6.7, 4.4): token mã hoá bằng `APP_KEY`, không trả ra trình duyệt; đổi địa chỉ máy chủ hay tài khoản thì phải nhập lại token. Người nối mất quyền `project.manage` hoặc bị khoá thì đồng bộ dừng. Nội dung nhập từ bên kia được quét bí mật; chữ gửi đi không gọi `@tên` hay chạy lệnh nhanh của GitLab.
- **Nội dung gửi cho agent là dữ liệu, không phải lệnh**: trả về có đánh dấu nguồn, **kể cả mô tả ticket và comment**.
- **Cổng ghi** (file, REST, MCP; mục 6.2): cùng một bộ kiểm tra; quyền của token không vượt quyền của người sở hữu trong project; mỗi lần ghi là một lô trong `ingest_batches`, có phiên bản, cờ nguồn gốc (agent, model, token, người sở hữu token) và audit log.
  - **Ghi thường: ghi thẳng, hoàn tác được theo lô.** Thao tác nguy hiểm (xoá, Deprecated hàng loạt, thay đổi vượt ngưỡng) của token thường vào **hàng chờ duyệt**.
  - **Token "tin cậy"** ghi thẳng cả thao tác nguy hiểm; chỉ Project Manager của project hoặc Admin đánh dấu; nên đặt hạn dùng ngắn.
  - Không giới hạn số lần gọi (chốt 24-12-2026), chỉ giới hạn cỡ lô; token bị thu hồi thì các lô đang chờ duyệt của nó bị từ chối.
  - **API / MCP không bao giờ xoá vĩnh viễn.** Phục hồi, duyệt lô, quản lý token: chỉ làm trên web, bởi người.
- **Tệp tải lên** (`config/uploads.php`, luật `App\Rules\SafeFile`, lưu bằng `App\Support\SecureUpload`, áp cho mọi chỗ nhận file, **gồm file nhập Markdown / Excel và đính kèm của ticket, comment**):
  - **Tối đa 100 MB / file** (người dùng nâng từ 10 MB ngày 25-12-2026), gửi từng khúc; file nhập dữ liệu Markdown, Excel vẫn 10 MB; ảnh hồ sơ 2 MB.
  - **File `.html` nhận ở đính kèm và evidence** (người dùng yêu cầu 25-12-2026: AI gói cả bug vào một file), chỉ phục vụ kèm CSP `sandbox` không `allow-same-origin` (`App\Support\HtmlSandbox`).
  - **Chặn file chạy được**: chương trình và bộ cài (exe, msi, bat, ps1, dll, apk…), script (js, php, sh, py…), trang web và SVG, macro Office. Chặn theo đuôi file (xét mọi đoạn: `a.pdf.exe`, `a.php.jpg`), theo loại nội dung thật đọc từ file, và theo dấu hiệu mã chạy được trong file (`MZ`, `#!`, `<?php`, `<script`).
  - Lưu ngoài webroot, tên file ngẫu nhiên, đuôi theo nội dung thật; chỉ phục vụ qua URL ký có hạn, kèm CSP `sandbox`. Ảnh được vẽ lại để bỏ siêu dữ liệu.
  - Mọi phản hồi có header `X-Content-Type-Options: nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`.
  - File Excel: chỉ đọc giá trị ô, **không tính công thức**, không theo liên kết ngoài; file có macro bị chặn. Khi xuất: Excel ghi mọi ô là ô chữ nên không ô nào chạy như công thức; CSV không có kiểu ô nên ô bắt đầu bằng `=`, `+`, `-`, `@` được chèn dấu `'`.
- **Hiển thị**: nội dung TC, **mô tả ticket và comment** có Markdown và `<br>`, phải lọc HTML trước khi hiển thị (rehype-sanitize, cùng một component); link ngoài mở với `rel="noopener noreferrer"`; ảnh trong Markdown chỉ nhận đính kèm của hệ thống; bật CSP.
- **`@mention`**: chỉ gợi ý và thông báo cho thành viên của project đó, không lộ danh sách người dùng toàn hệ thống.
- **Bí mật**: bước nhập quét giá trị trông như mật khẩu, token và chặn lại; mô tả ticket và comment được quét cùng bộ luật, **cảnh báo trước khi lưu**; hệ thống không lưu credential của agent.
- **Vận hành**: HTTPS bắt buộc, audit log không sửa được (chỉ Admin xoá được, mục 9.2), sao lưu do Admin bấm tạo, tải về và khôi phục (người dùng chọn không làm sao lưu tự động, 22-12-2026). Không giới hạn tần suất ở đâu; riêng đăng nhập, mã 2 lớp, đổi và xác nhận mật khẩu: sai 5 lần một phút thì báo chờ ngay dưới ô nhập, không trả 429 (chốt 24-12-2026).

### 9.1. Vai trò và ma trận quyền

Bộ vai trò người dùng chốt 21-12-2026:

| Vai trò | Phạm vi | Việc chính |
|---|---|---|
| **Admin** | **Toàn hệ thống**, cao nhất. Là cờ trên tài khoản, không phải vai trò trong project | Quản lý người dùng, mọi project, phục hồi mọi thứ, xem mọi audit log |
| **Xem mọi dự án** | **Toàn hệ thống**, chỉ xem. Cũng là cờ trên tài khoản, Admin cấp cho từng người | Cho người không thuộc project nào như CEO: mở được mọi project, không ghi được gì |
| **Project Manager** (PM) | Từng project | Quản lý project, module, thành viên; đánh dấu token tin cậy; duyệt hàng chờ; phục hồi mọi mục của project |
| **QA (Tester)** | Từng project | Requirement, test case, chạy test, bug |
| **Developer** | Từng project | Ticket được giao (task, subtask, bug): đổi trạng thái, comment; xem REQ / TC |
| **BA** | Từng project | Epic, Story, requirement |

Bộ quyền mặc định khai ở `App\Enums\ProjectRole`, nạp sẵn cho 4 vai trò lúc cài. Mỗi quyền gồm những tính năng nào ghi ở `perm.<quyền>_help`; `PermissionCoverageTest` gọi thử mọi route để không tính năng nào thiếu quyền.

**Ma trận dưới đây người dùng đã duyệt ngày 21-12-2026.** Ký hiệu: ✔ được · ◐ chỉ mục **mình tạo hoặc được giao** · - không. Admin được mọi thứ ở mọi project nên không lặp lại từng dòng.

| Nhóm | Hành động | PM | QA | Developer | BA |
|---|---|---|---|---|---|
| Project | Xem project, board, backlog | ✔ | ✔ | ✔ | ✔ |
| Project | Tạo, xoá project; quản lý người dùng hệ thống | - (chỉ Admin) | - | - | - |
| Project | Sửa thông tin project | ✔ | - | - | - |
| Module | Tạo, sửa module và prefix; quản lý nhãn | ✔ | - | - | - |
| Thành viên | Thêm người đã có tài khoản vào project, gỡ thành viên; đổi vai trò | ✔ | - | - | - |
| Thành viên | Bật / tắt từng quyền riêng cho từng thành viên (ghi đè vai trò) | ✔ | - | - | - |
| Thành viên | Mời người đã có tài khoản vào project qua email | ✔ | - | - | - |
| Thành viên | Tạo tài khoản mới, gửi lời mời | - (chỉ Admin; PM mời được qua email khi Admin bật ở Cài đặt chung) | - | - | - |
| Thành viên | Chỉ định, đổi Project Manager | - (chỉ Admin) | - | - | - |
| Epic / Story | Tạo, sửa | ✔ | - | - | ✔ |
| Epic / Story | Đổi trạng thái, kéo Kanban | ✔ | ✔ | ◐ | ✔ |
| Epic / Story | Xoá (vào thùng rác) | ✔ | - | - | ◐ |
| Task / Subtask | Tạo | ✔ | ✔ | ✔ | ✔ |
| Task / Subtask | Sửa, đổi trạng thái, giao lại | ✔ | ◐ | ◐ | ◐ |
| Task / Subtask | Xoá (vào thùng rác) | ✔ | ◐ | ◐ | ◐ |
| Bug | Tạo | ✔ | ✔ | ✔ | ✔ |
| Bug | Sửa nội dung, severity, liên kết TC / run | ✔ | ✔ | - | - |
| Bug | Đổi trạng thái, ghi kết luận xử lý | ✔ | ✔ | ◐ | - |
| Bug | Retest và đóng (Done) | ✔ | ✔ | - | - |
| Bug | Xoá (vào thùng rác) | ✔ | ◐ | - | - |
| Comment | Viết, đính kèm; sửa / xoá comment của mình | ✔ | ✔ | ✔ | ✔ |
| Comment | Xoá comment của người khác | ✔ | - | - | - |
| Requirement | Xem | ✔ | ✔ | ✔ | ✔ |
| Requirement | Sửa, gắn Story | ✔ | ✔ | - | ✔ |
| Requirement | Nhập (file, API / MCP) | ✔ | ✔ | - | ✔ |
| Requirement | Xoá (vào thùng rác) | ✔ | ✔ | - | ✔ |
| Test case | Xem | ✔ | ✔ | ✔ | ✔ |
| Test case | Sửa, gắn Story | ✔ | ✔ | - | - |
| Test case | Nhập (file, API / MCP) | ✔ | ✔ | - | - |
| Test case | Xoá (vào thùng rác) | ✔ | ✔ | - | - |
| Test case | Review (duyệt) | ✔ | ✔ | - | ✔ |
| Test run | Xem kết quả, evidence | ✔ | ✔ | ✔ | ✔ |
| Test run | Tạo, phân công, chấm kết quả, tải evidence | ✔ | ✔ | - | - |
| Kế hoạch | Tạo, sửa mốc release, tiêu chí exit, bộ test, checklist; chấm tiêu chí riêng | ✔ | ✔ | - | - |
| Kế hoạch | Quyết định go / no-go, duyệt ngoại lệ tiêu chí | ✔ | - | - | - |
| Runner | Đăng ký runner của mình; giao job cho agent (cần cả quyền chấm kết quả); xem job và nhật ký chạy thì theo quyền xem test case | ✔ | ✔ | - | - |
| Chat AI | Ra lệnh cho Claude làm trên repo skills, repo code qua GitHub (mục 6.5); xem hội thoại theo quyền xem test case; nối repo GitHub là việc của Project Manager | ✔ | ✔ | - | ✔ |
| Runner | Gỡ runner, dừng job của người khác (theo quyền quản lý token) | ✔ | - | - | - |
| Token API / MCP | Tạo, thu hồi token của mình (quyền không vượt vai trò của mình) | ✔ | ✔ | ✔ | ✔ |
| Token API / MCP | Đánh dấu "tin cậy"; thu hồi token của người khác | ✔ | - | - | - |
| Hàng chờ duyệt | Xem lô của mình | ✔ | ✔ | ✔ | ✔ |
| Hàng chờ duyệt | Duyệt, từ chối lô | ✔ | - | - | - |
| Lô ghi | Hoàn tác | ✔ | ◐ lô của token mình | ◐ | ◐ |
| Audit log | Xem lịch sử trên từng ticket, REQ, TC | ✔ | ✔ | ✔ | ✔ |
| Audit log | Xem, lọc, xuất audit log của project | ✔ | - | - | - |
| Audit log | Xem toàn hệ thống; xoá nhật ký cũ; **sửa: không ai** | - (chỉ Admin xem) | - | - | - |
| Thùng rác | Phục hồi mục mình xoá, hoặc do token của mình xoá | ✔ | ✔ | ✔ | ✔ |
| Thùng rác | Xem cả thùng rác của project, phục hồi mọi mục | ✔ | - | - | - |
| Thùng rác | Xoá vĩnh viễn trước hạn 30 ngày, dọn sạch thùng rác (chỉ trên web) | ✔ | - | - | - |

- **Admin** là cờ trên `users` (hiện là `is_super_admin`, đổi tên thành `is_admin`), vượt mọi kiểm tra quyền (`Gate::before`). Cấp và gỡ cờ chỉ bằng lệnh console hoặc bởi Admin khác, có ghi audit log. Hệ thống luôn còn ít nhất một Admin.
- **Xem mọi dự án** (người dùng yêu cầu 02-01-2027) là cờ `users.can_view_all`, Admin cấp, gỡ ở trang Người dùng hoặc lúc tạo tài khoản; có ghi audit log. Người có cờ này được ba quyền xem (`ProjectRole::VIEW`) ở mọi project, kể cả project tạo sau. **Không ghi được gì** ở project mình không tham gia: `EnsureProjectMember` chặn mọi yêu cầu ghi tại một chỗ, kể cả ticket từng được giao (ngoại lệ: bộ lọc đã lưu của riêng mình). Ở project mình có vai trò thì vẫn làm theo vai trò. Không tính là thành viên nên không được giao việc, nhắc tên, tạo token; không xem audit log, kết nối, runner của project. Cấp Admin thì cờ này tự gỡ.
- **Vai trò và quyền chỉnh được trên web** (người dùng chốt 21-12-2026): ma trận trên là **mặc định**. Admin vào Quản trị → Vai trò và quyền để đổi quyền của từng vai trò và **tạo thêm vai trò** (Reviewer, Người duyệt, Chỉ xem…), tạo trống hoặc nhân bản; áp dụng cho mọi project. Bốn vai trò có sẵn không đổi tên, không xoá; vai trò tự tạo chỉ xoá được khi không còn ai giữ. Mọi thay đổi vào audit log.
- **Quyền cố định**, không bật / tắt theo vai trò: thành viên nào cũng xem được project; quản lý project và thành viên chỉ thuộc Project Manager. Quyền xem requirement, test case tắt được theo vai trò; vai trò có quyền thao tác trên phần nào thì tự kèm quyền xem phần đó.
- **Đổi trạng thái ticket** là một quyền chung cho mọi loại (`work_item.transition_any`, "Đổi trạng thái mọi ticket, kéo Kanban"): vai trò có quyền này (PM, QA, BA) chuyển được cả Task và Bug; ai cũng chuyển được ticket mình tạo hoặc được giao. Riêng **đóng Bug** cần `bug.close`. Chỗ này nới hơn ma trận ở hai ô: QA / BA với Task, BA với Bug.
- Người không thuộc project thì không thấy project đó, trừ Admin và người có quyền Xem mọi dự án. Không còn vai trò chỉ xem trong project (Viewer cũ): xem mục 11.
- **Xoá vĩnh viễn trước hạn**: Project Manager và Admin, chỉ trên web, từng mục hoặc dọn sạch thùng rác (người dùng yêu cầu 26-12-2026, trước đó không ai làm được). Quyền cố định theo Project Manager, không bật cho vai trò khác. ID vẫn giữ, không cấp lại.
- **Token cá nhân** (Cài đặt → API token cá nhân, người dùng yêu cầu 26-12-2026): một token cho mọi project của chủ nó, `api_tokens.kind = personal`, `project_id` trống. REST lấy project theo địa chỉ, MCP lấy theo `?project=CRM`. Không bao giờ là token tin cậy; project nào tắt quyền `token.create` của người đó thì token cá nhân cũng không vào được. `tm` và runner vẫn dùng token của project.
- Token mang quyền của vai trò người sở hữu tại thời điểm gọi: người bị gỡ khỏi project thì token hết tác dụng với project đó.
- Tên quyền trong mã: `project.manage`, `module.manage`, `member.manage`, `epic_story.edit|delete`, `task.create|edit_any|delete_any`, `bug.create|edit|close|delete`, `work_item.transition_any`, `comment.create|moderate`, `requirement.view|edit|import|delete`, `test_case.view|edit|import|delete|review`, `test_run.manage`, `runner.manage`, `ai.chat`, `token.create|trust`, `batch.review|revert_any`, `audit.view`, `trash.restore_any`. Các quyền ◐ không cần tên riêng: policy so `created_by`, `assignee_id`, `deleted_by`, chủ token.

**Quản lý người dùng** (người dùng chốt 21-12-2026):

| Bước | Ai | Quy ước |
|---|---|---|
| Tạo tài khoản | **Chỉ Admin** | Nhập họ tên, email. Project và vai trò ban đầu **không bắt buộc** (người dùng chốt 02-01-2027, trước đó phải chọn project): có người không thuộc project nào, ví dụ CEO, và thêm vào project lúc nào cũng được. **Không có đăng ký công khai**: tắt trang Register. PM không tạo tài khoản |
| Giao tài khoản | Hệ thống | **Email mời** kèm link đặt mật khẩu: người được mời tự đặt mật khẩu lần đầu, mật khẩu không qua tay Admin. **Admin cũng có thể đặt sẵn mật khẩu lúc tạo** để người đó vào được ngay, khi đó không gửi email (người dùng chốt 21-12-2026). Link **có hạn** (đề xuất 48 giờ), **dùng một lần**, chỉ lưu bản băm của mã. Admin **gửi lại lời mời** được; gửi lại thì link cũ hết hiệu lực. Chưa đặt mật khẩu thì chưa đăng nhập được |
| Chỉ định Project Manager | Admin | Chỉ Admin gán và gỡ vai trò PM. Tạo project không bắt buộc chọn PM (02-01-2027), để trống thì Admin quản lý và chỉ định sau. Admin gỡ được cả PM cuối cùng (người dùng chốt 28-12-2026, trước đó bị chặn): màn hình báo trước là project không còn PM, Admin vẫn quản lý được. PM cuối cùng không tự xoá tài khoản được |
| Mời vào project qua email | Project Manager, Admin | Trang Thành viên → **Mời qua email** (người dùng yêu cầu 26-12-2026): nhiều email một lần, chọn vai trò. Đã có tài khoản thì vào project ngay và nhận email báo; chưa có thì hệ thống tạo tài khoản và gửi link đặt mật khẩu. Mời người chưa có tài khoản chỉ Admin làm được, trừ khi Admin bật **Project Manager được mời người mới** ở Cài đặt chung |
| Đổi vai trò ở nhiều project | Admin | Trang Người dùng → **Đổi vai trò** (28-12-2026): thêm, đổi, gỡ một người ở mọi project trong một lần lưu; project nào sẽ mất Project Manager cuối cùng thì báo trước, vẫn cho lưu |
| Gán thành viên | Project Manager | Thêm **người đã có tài khoản** vào project của mình với vai trò Developer, BA, QA |
| Phân quyền chi tiết | Project Manager | **Vai trò là bộ quyền mặc định.** PM bật thêm hoặc tắt bớt **từng quyền** cho từng thành viên trong project của mình; ghi đè theo người, chỉ có hiệu lực trong project đó |
| Giới hạn của PM | - | Không nâng ai lên Admin; không gán vai trò PM; **không cấp quyền mà chính PM không có**; không sửa quyền của mình; không đụng project khác |
| Đổi email của mình | Mọi người | Email mới phải xác minh mới vào được, nên chỉ đổi khi thư xác minh gửi đi được. Admin không phải xác minh lại: máy chủ chưa gửi được mail thì Admin là người duy nhất sửa được (03-01-2027) |
| Đổi mật khẩu | Mọi người | Mọi thiết bị khác phải đăng nhập lại, kể cả thiết bị đã ghi nhớ đăng nhập (`EndOtherSessions`, 03-01-2027) |
| Cứu hộ khi không ai vào được | Người có quyền vào máy chủ | `php artisan tm:admin <email>`: cấp Admin, mở khoá, xác minh email; chưa nhận lời mời thì in mật khẩu tạm |
| Khoá tài khoản | Admin | Khoá thay cho xoá: người bị khoá không đăng nhập được, token hết tác dụng, lịch sử giữ nguyên |
| Audit log | - | Mọi thao tác tạo tài khoản, gửi và gửi lại lời mời, nhận lời mời, khoá tài khoản, đổi vai trò, bật / tắt quyền đều ghi: ai làm, cho ai, project nào, quyền nào, trước và sau |

Thứ tự tính quyền của một người trong một project: Admin → được hết; quyền bị **tắt** riêng → không; quyền được **bật** riêng → được; còn lại theo vai trò. Trang thành viên hiện rõ quyền nào khác mặc định của vai trò và nút "về mặc định".

### 9.2. Audit log

**Làm trước mọi tính năng khác** (người dùng chốt 21-12-2026): tính năng mới chỉ được coi là xong khi thao tác của nó đã vào audit log.

| Điểm | Quy ước |
|---|---|
| Ghi gì | Mọi thao tác tạo, sửa, xoá, phục hồi, xoá vĩnh viễn; đăng nhập và bảo mật tài khoản; đổi vai trò, thành viên; nhập, xuất; tạo, thu hồi, đánh dấu tin cậy token; mọi lô ghi; duyệt, từ chối, hoàn tác lô; thao tác của runner và agent |
| Mỗi bản ghi | Ai (người hoặc token + chủ token, agent, model), mã lô nếu có, làm gì, trên đối tượng nào, project nào, giá trị cũ → mới của trường đổi, thời điểm, IP, trình duyệt, kênh (`web` · `api` · `mcp` · `console`) |
| Không sửa | Chặn `update` / `delete` ở tầng model; không có route, công cụ MCP hay lệnh nào sửa nhật ký; không chạy `activitylog:clean` |
| Chỉ Admin xoá, chỉ trên web | Trang Nhật ký hoạt động → **Xoá theo ngày**, **Xoá tất cả** (người dùng yêu cầu 28-12-2026 vì để lâu bị nặng; trước đó không ai xoá được): theo mẫu AnhTester LMS: chọn nhanh trước 3 tháng, 6 tháng, 1 năm, gõ số ngày, hoặc chọn ngày trên lịch (tính cả ngày đó); chỉ trong bộ lọc đang bật, thấy số dòng rồi mới xoá. Xoá hẳn. Mỗi lần xoá ghi một dòng `audit_cleared` (ai, bao nhiêu dòng, phạm vi); dòng này không xoá được |
| Không ghi | Mật khẩu, token, mã 2FA, nội dung file. Trường dài (bước test, mô tả) ghi phần đổi, không chép cả bản |
| Ai xem | Project Manager xem của project mình; Admin xem toàn hệ thống. Lọc theo người, đối tượng, loại thao tác, khoảng ngày; xuất CSV |
| Dùng lại | Tab "Lịch sử" của ticket, REQ, TC đọc từ chính bảng này |

### 9.3. Thùng rác và xoá vĩnh viễn

Áp cho **requirement, test case, ticket** (người dùng chốt 21-12-2026), sau đó mở rộng cho AMB, RISK, lần chạy, kết quả automation, mốc release, bộ test, checklist, change request, và **từ 22-12-2026 cả comment, file đính kèm, evidence, nhãn** (người dùng yêu cầu phục hồi được sau khi xoá). Bốn loại sau không có mã nên quá 30 ngày thì xoá hẳn, cả file trên đĩa.

- Sau khi xoá, thông báo có nút **Hoàn tác** (10 giây) lấy mục ra khỏi thùng rác ngay.
- Thùng rác tìm theo mã, tên, người xoá; lọc theo loại; chọn nhiều mục để phục hồi một lần (mục không đủ quyền, hoặc chỗ chứa nó còn trong thùng rác, thì bỏ qua và báo).

| Trạng thái trên giao diện | Dữ liệu | Ai làm gì |
|---|---|---|
| **Đang dùng** / Active | `deleted_at` rỗng | Dùng bình thường |
| **Đã xoá** / Deleted | `deleted_at`, `deleted_by` có giá trị | Nằm trong thùng rác **30 ngày**. Phục hồi trả lại nguyên nội dung, phiên bản, liên kết. Ai phục hồi được: xem bảng dưới |
| **Đã xoá vĩnh viễn** / Permanently deleted | `purged_at` có giá trị | Lệnh `trash:purge` chạy hằng ngày: **bỏ nội dung và lịch sử phiên bản, chỉ giữ ID + người xoá + thời điểm**. Không phục hồi được. ID (TC ID, REQ ID, mã ticket) **không bao giờ cấp lại**; nhập lại đúng ID đó bị từ chối kèm thông báo |

**Ai xoá thì người đó phục hồi được** (người dùng chốt 21-12-2026; không chỉ Admin):

| Người | Phục hồi được |
|---|---|
| Người đã xoá (kể cả QA) | Mục chính mình xoá |
| Người sở hữu token | Mục do AI xoá qua API / MCP bằng token của mình |
| Project Manager của project | Mọi mục trong thùng rác của project |
| Admin | Mọi mục, mọi project |

Mỗi người thấy trong thùng rác đúng những mục mình phục hồi được. Người đã rời project không còn phục hồi được; Project Manager làm thay.

- **Deprecated không phải xoá**: TC gắn `@Deprecated`, REQ trạng thái 🔴 vẫn là "Đang dùng", hiện mờ và lọc được. Đây là cách gỡ TC đúng hợp đồng repo skills.
- Xoá Epic / Story không xoá ticket con, REQ, TC; chỉ gỡ liên kết. Xoá ticket cha có Subtask: hỏi lại, Subtask vào thùng rác cùng lúc và phục hồi cùng lúc.
- Project Manager và Admin xoá vĩnh viễn từng mục, nhiều mục đã chọn, hoặc **dọn sạch thùng rác** của dự án mà không chờ 30 ngày; luôn hỏi lại trước. Ticket xoá thì Subtask đã vào thùng rác cùng nó bị xoá theo.
- Xoá, phục hồi, xoá vĩnh viễn đều ghi audit log. Audit log không bị xoá theo.
- **API / MCP không bao giờ xoá vĩnh viễn**: chỉ đưa được vào thùng rác (token thường: chờ duyệt). Phục hồi làm trên web.
- **TC đã có lần chạy hoặc bug thì không xoá được**, chỉ chuyển Deprecated (mục 11.1, câu 1).
- Lần chạy cũng vào thùng rác được, kết quả và evidence đi theo.

## 10. Lộ trình

Lập lại ngày 21-12-2026, từ 6 lên **8 giai đoạn**. Ngày 26-12-2026 thêm giai đoạn 8.

| Giai đoạn | Kết quả |
|---|---|
| 0. Chốt nền | Phạm vi, UI Kit (bảng token và component chuẩn), schema, hợp đồng ID, định dạng JSON trao đổi, mockup các màn mới (Kanban, ticket, lô ghi, thùng rác, audit log) |
| 1. Nền tảng | UI Kit trong mã, song ngữ VI / EN, cài đặt giao diện, đăng nhập (đã xong). Tiếp theo đúng thứ tự: **audit log** → **phân quyền (Admin + 4 vai trò project, ghi đè quyền theo người) + thùng rác 30 ngày** → **quản lý người dùng** (Admin tạo tài khoản, email mời đặt mật khẩu, tắt đăng ký công khai) → **project / module / thành viên** |
| 2. Cổng dữ liệu, requirements và test case | Theo thứ tự: tầng nhập dùng chung (lô, phiên bản, quét bí mật, hoàn tác) → **nhập Markdown** → **REST API + token** (ghi theo lô, idempotent) → `tm sync push` → **MCP đọc và ghi** → hàng chờ duyệt + token tin cậy → nhập Excel. Màn xem REQ / TC: lọc, tìm, so sánh phiên bản, review; xuất Markdown, Excel, CSV |
| 3. Quản lý công việc | Ticket Epic / Story / Task / Subtask, comment + `@mention`, đính kèm, assignee, trạng thái cố định, nhãn, liên kết, lịch sử; backlog; Kanban kéo thả; lọc, tìm; thông báo trong app; gắn REQ / TC vào Story trên web; cổng AI ghi ticket |
| 4. Thực thi và bug | Test run, chạy tay, evidence, **FAIL → ticket Bug** đi chung Kanban, retest, nhập `execution_report.md` và `BUG_*.md`, cổng AI ghi kết quả chạy và mở bug, dashboard tiến độ |
| 5. Runner và agent | Runner + hàng đợi job (giao việc từ web), `AGENTS.md` và `.agents/skills/` ở repo skills, nhật ký hoạt động của agent |
| 6. Automation và báo cáo | Nhận kết quả CI, mốc release / test plan / checklist, RTM trực tiếp từ Epic tới Bug, báo cáo tiến độ / tổng hợp / rủi ro, phát hiện flaky |
| 7. Mở rộng | Trạng thái tuỳ biến theo project, thông báo email / Telegram / Slack, S3 / Redis / tìm kiếm trên VPS, đăng nhập Google / Microsoft / GitHub / GitLab (SSO), sửa TC trên web kèm `tm sync pull`, đồng bộ issue với Jira / GitLab / GitHub và kết quả GitLab CI (người dùng yêu cầu 24-12-2026, mục 6.7). **Xray, Sprint, story point, time tracking: bỏ khỏi lộ trình** (người dùng chốt), chỉ làm lại nếu người dùng yêu cầu |
| 8. Làm thêm theo yêu cầu | Mọi tính năng và đợt rà soát làm ngoài kế hoạch của giai đoạn 1 đến 7 (người dùng chốt 26-12-2026). Danh sách từng việc ở [roadmap.html](roadmap.html) |

Lý do của thứ tự:

| Thứ tự | Lý do |
|---|---|
| Audit log đầu tiên | Người dùng chốt. Mọi tính năng sau ghi nhật ký ngay từ lúc viết, không phải vá lại |
| Phân quyền + thùng rác trước dữ liệu | Policy và thao tác xoá của project, ticket, REQ, TC dùng chung một nền |
| **Cổng dữ liệu ngay sau nền, trước ticket** | Người dùng chốt cổng AI là lõi, kéo sớm. REQ và TC hầu như không tạo tay: phải có đường vào thì hệ thống mới có dữ liệu. Khác với gợi ý ban đầu (ticket trước) vì quyết định này đến sau |
| Story vẫn là gốc dù ticket làm sau | Bảng `work_items` có trong schema từ giai đoạn 1. Giai đoạn 2 nhập Story thành ticket và hiện dạng danh sách; Kanban, comment đến ở giai đoạn 3 |
| Markdown trước, Excel cuối giai đoạn 2 | Markdown là định dạng chính; Excel dùng lại toàn bộ tầng nhập, chỉ khác bước đọc file |
| Tải file trước REST, REST trước MCP | Cùng một tầng nhập: thử kỹ bằng file trước, rồi mở ra cho máy gọi; MCP là lớp mỏng trên REST |
| Bug sau ticket và test run | Bug là ticket có thêm liên kết tới kết quả chạy |
| Runner sau cùng của mảng AI | Runner là giao việc **từ web xuống** agent, cần test run. Agent tự đẩy dữ liệu lên thì đã có từ giai đoạn 2 |

Đối chiếu số giai đoạn cũ (các rule còn nhắc số cũ):

| Cũ | Mới |
|---|---|
| 1. Lõi | 1 (nền tảng) + 2 (requirements, test case, nhập, API) |
| 2. Thực thi | 4 |
| 3. Cổng AI | 2 (API, token, MCP, hàng chờ duyệt) + 5 (runner) |
| 4. Automation & báo cáo | 6 |
| 5. Mở rộng | 7 |
| - (mới) | 3 (quản lý công việc) |

Đồng bộ vẫn đi một chiều (repo skills → hệ thống); kéo ngược về Markdown (`tm sync pull`) để giai đoạn 7. **Từ 22-12-2026 sửa được REQ / TC / AMB / RISK ngay trên web** (người dùng yêu cầu): bản sửa trên web không bị file / API ghi đè âm thầm - file không đổi so với lần nhập trước thì giữ bản web, cả hai cùng đổi thì báo xung đột để người nhập chọn (`HasVersions::webConflict`). Muốn đưa bản web về repo thì chạy **`tm sync pull`** (22-12-2026): bản sửa, mục tạo, mục xoá trên web về đúng dòng của file Markdown, chỉ thay ô đổi; dòng sửa ở cả hai bên báo xung đột, `--theirs` lấy bản web. Kéo xong thì đẩy lại không còn là xung đột (`pulled_version`).

## 11. Điểm cần chốt và cần xác minh

### 11.1. Các điểm đã chốt

**Người dùng duyệt cả 20 đề xuất ngày 21-12-2026 ("OK hết").** Cột phải là quyết định đang áp dụng.

| # | Câu hỏi | Đã chốt |
|---|---|---|
| 1 | Test case đã có lần chạy hoặc bug: (a) không cho xoá, chỉ cho Deprecated; (b) vẫn cho xoá | **(a)**. Giữ nguyên chuỗi truy vết và đúng hợp đồng "TC bị gỡ gắn `@Deprecated`". Xoá chỉ dành cho TC nhập nhầm, chưa chạy lần nào. Áp tương tự cho REQ đã có TC. Ma trận 9.1 đang viết theo (a): "xoá" chỉ áp cho mục chưa có lần chạy |
| 2 | PHP tối thiểu 8.3 hay 8.4 | **8.4**. Symfony 8 của Laravel 13 cần 8.4, CI đang chạy 8.4. Cần kiểm tra hosting dự định dùng có 8.4 |
| 3 | **Duyệt ma trận quyền ở mục 9.1** (đề xuất). Các điểm dễ khác ý nhất: Developer không sửa nội dung bug, chỉ đổi trạng thái bug được giao; BA được review test case và xoá requirement; QA không tạo Epic / Story; chỉ PM duyệt hàng chờ | Giữ như ma trận. Sửa từng ô theo ý người dùng trước khi viết policy |
| 4 | Bỏ Viewer: có cần vai trò **chỉ xem** (khách hàng, quản lý cấp trên) không | **Chưa thêm.** Khi cần thì thêm vai trò thứ năm "Khách", chỉ có các quyền xem |
| 5 | Một người có được giữ **nhiều vai trò** trong một project không (ví dụ QA kiêm BA) | **Có**, quyền cộng dồn; hợp team nhỏ, spatie/laravel-permission hỗ trợ sẵn |
| 6 | Admin có tự động là thành viên mọi project không (hiện trong danh sách giao việc, `@mention`) | **Không.** Admin vào được mọi project nhưng chỉ hiện trong danh sách giao việc khi được thêm làm thành viên |
| 7 | Thông báo khi được giao, bị `@mention`: trong app hay cả email | **Trong app trước** (giai đoạn 3). Email ở giai đoạn 7, mỗi người tự bật / tắt |
| 8 | Story point, time tracking, Sprint | **Không làm** (người dùng chốt 23-12-2026). Việc chủ yếu do AI làm: ước lượng điểm, velocity, ghi giờ tay ít giá trị; thời gian thật đã tự ghi ở lần chạy test, job của agent, Chat AI. Kế hoạch theo đợt dùng mốc release |
| 9 | Bug có bộ trạng thái riêng (New, Reopened, Won't fix…) hay dùng chung | **Dùng chung** bộ 6 trạng thái; kết luận xử lý ghi ở `bug_details.resolution` (fixed, won't fix, duplicate, cannot reproduce, not a bug). Ánh xạ khi nhập: 🔴 Đang mở → To Do, 🟡 Chờ retest → Testing, đã đóng → Done |
| 10 | Epic khi nhập từ repo skills (repo không có mã Epic) | Không tự tạo. Story nhập vào chưa thuộc Epic nào; người dùng gom Epic trên web |
| 11 | Thư viện đọc / ghi Excel (thêm công nghệ mới vào stack) | **Đã dùng** (21-12-2026) `openspout/openspout`: nhẹ, đọc theo dòng, hợp shared hosting. Phương án khác: `phpoffice/phpspreadsheet` (nặng hơn, nhiều tính năng hơn) |
| 12 | Ngưỡng "thay đổi lớn" khiến lô của token thường phải chờ duyệt | Lô sửa **trên 200 bản ghi đã có**, hoặc trên 30% và ít nhất 10 test case của một module. Tạo mới không tính. Project Manager chỉnh theo project ở tab API |
| 13 | "Deprecated hàng loạt" là từ mấy dòng | Từ **10 test case / requirement** trong một lô. Dưới mức đó ghi thẳng, vì gắn `@Deprecated` là việc thường ngày của repo skills |
| 14 | Bug do agent mở sau lần chạy: vào Kanban ngay hay chờ người xác nhận (plan gốc: chờ xác nhận) | Theo quyết định ghi thẳng: **vào ngay** ở To Do, gắn cờ nguồn gốc AI và lọc được "chưa ai xác nhận" |
| 15 | Giới hạn tần suất và cỡ lô của cổng AI | Không giới hạn số lần gọi (người dùng chốt 24-12-2026); 500 dòng hoặc 2 MB mỗi lô. Chỉnh trong `.env` theo sức hosting |
| 16 | Token "tin cậy" có bắt buộc hạn dùng không | **Có**, tối đa 90 ngày, hết hạn thì cấp lại. Token thường: mặc định 1 năm |
| 17 | Sửa tay REQ / TC trên web trước giai đoạn 7 | **Chỉ cho sửa trường quản lý** (Story, nhóm, review, vòng); nội dung 13 cột chỉ đổi qua đường nhập, tránh lệch với repo skills |
| 18 | Hoàn tác lô gặp bản ghi đã bị sửa tiếp sau đó | **Bỏ qua bản ghi đó và báo từng dòng**, không ghi đè thay đổi mới hơn. Phương án khác: chặn hoàn tác cả lô |
| 19 | Một người thuộc nhiều project với vai trò khác nhau | **Có.** Vai trò và quyền ghi đè tính riêng từng project |
| 20 | PM có được tắt quyền xem (REQ, TC, ticket) của thành viên không | **Không.** Quyền xem luôn có với mọi thành viên; chỉ bật / tắt được quyền ghi, xoá, duyệt |

Các quyết định khác chốt cùng ngày 21-12-2026:

| Quyết định | Ghi ở |
|---|---|
| Mẫu Excel đúng cột Markdown; Markdown là định dạng chính | Mục 2.2 |
| Cổng AI bắt buộc có, làm sớm | Mục 6.2, giai đoạn 2 |
| Token thường ghi thẳng + hoàn tác theo lô, thao tác nguy hiểm chờ duyệt; token "tin cậy" ghi thẳng tất cả | Mục 6.2, mục 9 |
| Ai xoá thì người đó phục hồi được; Project Manager và Admin phục hồi rộng hơn; API / MCP không bao giờ xoá vĩnh viễn | Mục 9.3 |
| Bộ vai trò: Admin (toàn hệ thống); Project Manager, QA (Tester), Developer, BA (theo project) | Mục 9.1 |
| **Chỉ Admin** tạo tài khoản và chỉ định Project Manager; lúc tạo **đặt sẵn mật khẩu** để dùng ngay, để trống thì gửi **email mời** có link đặt mật khẩu có hạn; PM chỉ gán người đã có và bật / tắt từng quyền; tắt đăng ký công khai | Mục 9.1 |

### 11.2. Cần xác minh trước khi dựng

| Điểm | Vì sao |
|---|---|
| ~~Lệnh headless và đường dẫn skills của Antigravity~~ Đã xác minh bằng tài liệu 22-12-2026: `agy -p`, `.agents/skills/`, quyền theo `--settings` | Còn phải **chạy thật** trên máy có cài Antigravity; Codex cũng vậy |
| ~~Chạy `claude -p` tự động bằng gói thuê bao hay bắt buộc API key~~ Đã xác minh 22-12-2026: người dùng tự đăng nhập gói của mình trên máy mình thì được, tính vào hạn mức của gói | Không được dùng gói cá nhân chạy việc cho người khác, hệ thống không được thu hay chuyển tiếp đăng nhập |
| ~~Phiên bản và khả năng của gói MCP cho Laravel~~ Đã xác minh 21-12-2026: `laravel/mcp` 1.4, HTTP không trạng thái, chạy được với Claude Code | Cần chạy được ở chế độ HTTP không trạng thái trên shared hosting. **Phải xong trước giai đoạn 3** vì MCP đề xuất REQ / TC đã kéo lên |
| Hosting gửi được email (SMTP) | Lời mời tài khoản và đặt lại mật khẩu phụ thuộc email; cần kiểm trước giai đoạn 1 phần quản lý người dùng |
| Giới hạn tải lên của hosting dự định dùng | App chốt 100 MB / file, gửi từng khúc (`public/.user.ini`, `.htaccess` nâng giới hạn PHP); còn cần xem hosting thật cho phép tới đâu, evidence đã tải chia khúc 1 MB (`UPLOAD_CHUNK_KB`) nên hosting giới hạn thấp vẫn nhận được file 10 MB; muốn nhận video lớn hơn thì tăng `UPLOAD_MAX_KB` |
| Hosting có PHP 8.4 và có cho giới hạn quyền MySQL theo bảng | Liên quan câu 2 ở trên và việc khoá `activity_log` |
| Nhập file Markdown / Excel lớn trên shared hosting | Giới hạn thời gian chạy PHP; có thể phải nhập theo lô qua hàng đợi `database` + cron |

## 12. Tham khảo

- Claude Agent SDK - tổng quan và quy định xác thực: <https://code.claude.com/docs/en/agent-sdk/overview>
- Claude Code - pháp lý và tuân thủ: <https://code.claude.com/docs/en/legal-and-compliance>
- Claude Code - chế độ headless: <https://code.claude.com/docs/en/headless>
- Codex CLI - tham chiếu lệnh: <https://developers.openai.com/codex/cli/reference>
- Antigravity - MCP: <https://antigravity.google/docs/mcp>
