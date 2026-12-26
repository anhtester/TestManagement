# Danh sách lỗi đã biết

Nguồn duy nhất cho lỗi của chính hệ thống TestManagement tìm được khi rà. Tiến độ sửa ghi ở cột **Trạng thái**; việc tổng ở [trang lộ trình](roadmap.html).

- Mã `L-01`… cố định, không đánh lại. Lỗi mới thêm vào cuối, sửa xong thì đổi trạng thái kèm ngày và commit, không xoá dòng.
- **Tái hiện**: đã viết test chạy ra đúng lỗi. **Đọc mã**: đường chạy trong mã rõ ràng nhưng chưa chạy thử, vì cần GitHub, hosting hay máy cài riêng.

## Đợt rà 24-12-2026

Phạm vi: toàn bộ test PHP trên SQLite (465 đạt) và trên MySQL 8.4 tạm, smoke giao diện (54 bước đạt), PHPStan, TypeScript, lint, lỗ hổng thư viện, đọc mã backend và một phần giao diện. Chưa rà: đa số màn hình ticket, lần chạy, báo cáo ở mức mã giao diện; một phần công cụ MCP; hiệu năng với dự án rất lớn.

**Đã sửa cả 23 lỗi ngày 24-12-2026.** Mỗi lỗi ở phần server có test riêng (`tests/Feature/Projects/KnownBugsTest.php` và file test của từng phần); chạy trên mã cũ thì hỏng, trên mã mới thì đạt. Sau khi sửa: 489 test đạt trên cả SQLite lẫn MySQL 8.4, giao diện 54 bước đạt. L-13 thử bằng một bản cài tạm; L-04 (file rất lớn) và L-05 (hosting khoá `proc_open`) mới thử giả lập.

### Nặng: mất dữ liệu, mất quyền quản trị, tính năng ngừng hẳn

| Mã | Lỗi | Khi nào gặp | Chỗ sai | Hướng sửa | Kiểm chứng | Trạng thái |
|---|---|---|---|---|---|---|
| L-01 | **Nhập zip đè lên lần chạy / bug không liên quan** có cùng số. Tên và kết quả bị thay, xem trước chỉ ghi "cập nhật" | Dự án cùng mã ở hai máy chủ, hoặc xoá sạch rồi tạo lại; bên nhận đã có lần chạy `R1` tạo trên web | `app/Ingest/ExecutionIngest.php:64`, `:161` | Khớp thêm thời điểm tạo ghi trong mã file; không khớp thì tạo mới | Tái hiện (lần chạy) | Đã sửa 24-12-2026 |
| L-02 | **Xuất Markdown và zip mất cả module** khi hai module dùng chung thư mục: file sau đè file trước, không báo | Hai module cùng `folder`, hoặc một file nhập chứa hai prefix | `app/Export/MarkdownExport.php:67`, `:101`, `:110` | Gộp chung file hoặc đặt tên theo prefix khi trùng thư mục | Tái hiện | Đã sửa 24-12-2026 |
| L-03 | **Admin duy nhất tự xoá được tài khoản**, hệ thống không còn Admin. Project Manager cuối của dự án cũng vậy | Cài đặt → Hồ sơ → Xoá tài khoản | `app/Http/Controllers/Settings/ProfileController.php:51` | Chặn như `Admin\UserController` đang làm khi khoá, gỡ Admin | Tái hiện (Admin) | Đã sửa 24-12-2026 |
| L-04 | **Một artifact quá lớn hoặc tải quá 300 giây chặn mọi kết quả GitHub sau đó**: file zip bị đọc lại vào RAM, lượt hỏng không được ghi nhận nên thử lại mãi | Artifact lớn hơn `memory_limit`, hoặc mạng chậm | `app/AiChat/GitHub.php:131`, `app/Automation/GitHubFetcher.php:185` | Tải chỉ kiểm mã trả về; hỏng vài lần thì ghi `failed` và đi tiếp | Đọc mã | Đã sửa 24-12-2026 |
| L-05 | **Thêm cron xong thì mọi việc nền ngừng** (email, Telegram, Chat AI, thùng rác) nếu hosting khoá `proc_open`; trang Chạy nền vẫn báo "cron" | cPanel có `proc_open` trong `disable_functions` | `routes/console.php:13`, `app/Background/BackgroundTasks.php` | Chạy việc ngay trong tiến trình cron bằng `Artisan::call` | Đọc mã | Đã sửa 24-12-2026 |
| L-06 | **Hai thư viện có lỗ hổng làm cạn bộ nhớ** (DoS): `openspout/openspout` 5.16.0 (mức cao, file `.xlsx` cố ý), `league/commonmark` 2.10.15 (mức vừa, Markdown cố ý) | Người có quyền nhập file gửi file độc | `composer.lock` | Lên `openspout` trên 5.16.0 và `commonmark` từ 2.11.1 | `composer audit` | Đã sửa 24-12-2026 |
| L-07 | **Chuyển dự án bằng zip làm sai dữ liệu**: bug mất liên kết tới lần chạy tạo trên web; mọi bug đã đóng thành `fixed` (kể cả "không phải lỗi"); lần chạy đang dở thành đã xong, mất test case chưa chấm | Xuất cả dự án rồi nhập vào dự án trống | `app/Export/BugMarkdown.php:49`, `:87`, `app/Export/RunMarkdown.php:39`, `app/Ingest/ExecutionIngest.php:93`, `:213` | Ghi mã lần chạy, kết luận, trạng thái và mục chưa chấm vào file. Giữ dấu vết retest cũ | Tái hiện | Đã sửa 24-12-2026 |

### Vừa: sai số liệu, sai quyền, thao tác khó chịu

| Mã | Lỗi | Khi nào gặp | Chỗ sai | Hướng sửa | Kiểm chứng | Trạng thái |
|---|---|---|---|---|---|---|
| L-08 | **Sửa ghi chú của kết quả cũ biến nó thành kết quả mới nhất**: Fail cũ thay Pass mới ở Tổng quan, báo cáo, go / no-go; người chấm cũng bị đổi | Sửa chính tả ghi chú ở lần chạy cũ còn mở | `app/TestRuns/TestRunService.php:173` | Chỉ đóng dấu lại giờ, người, phiên bản khi kết quả đổi | Tái hiện | Đã sửa 24-12-2026 |
| L-09 | **Hoàn tác lô đè bản sửa mới hơn** của Story và change request, trái quy ước `revert_skipped` | Nhập đổi tên Story, người sửa lại, rồi hoàn tác lô | `app/Ingest/IngestService.php:783`, `app/Changes/ChangeService.php:166` | So với bản lô đã ghi trước khi trả về | Tái hiện (Story) | Đã sửa 24-12-2026 |
| L-10 | **Người đã rời dự án vẫn phục hồi được** mục mình từng xoá | Bị gỡ khỏi dự án, gọi lại nút Hoàn tác ở tab cũ | `app/Policies/TrashPolicy.php:31`, `app/Http/Controllers/Projects/TrashController.php:80`, `:179` | Kiểm tra còn là thành viên | Tái hiện | Đã sửa 24-12-2026 |
| L-11 | **Requirement tạo trên web về nhầm file Markdown** khi đồng bộ về repo skills. Chỉ xảy ra trên MySQL | Module có file requirement không theo tên mặc định | `app/Ingest/PullService.php:196` | So cột JSON bằng `CAST(? AS JSON)` hoặc lọc trong PHP | Tái hiện trên MySQL | Đã sửa 24-12-2026 |
| L-12 | **Trang Chat AI ngừng tự cập nhật** khi AI còn đang làm; phải tải lại trang. Chuông vẫn báo | Bấm nút làm mới, hoặc một lần mất mạng | `resources/js/pages/projects/chat.tsx:193` | Hẹn lần hỏi sau trong `finally`, như `agents/job.tsx` | Đọc mã | Đã sửa 24-12-2026 |
| L-13 | **Bản cài Windows đứng cả trang khi chạy việc nền**: `php -S` chỉ phục vụ một yêu cầu mỗi lúc | Đang lấy artifact GitHub hoặc hỏi Chat AI | `tools/windows/tm.ps1:477`, `app/Background/BackgroundTasks.php` | `start.bat` bật thêm `schedule:work` chạy ẩn, `stop.bat` tắt | Đọc mã | Đã sửa 24-12-2026 |
| L-14 | **Tạo được bug ở trạng thái đã đóng mà không có quyền `bug.close`** | Developer hoặc BA, hay agent dùng token của họ, gửi `status: done` lúc tạo | `app/Http/Controllers/Projects/TicketController.php:164`, `app/Ingest/TicketPushService.php:55` | Kiểm `bug.close` cả lúc tạo | Tái hiện (web) | Đã sửa 24-12-2026 |
| L-15 | **Tên Story không được quét bí mật**: token nằm trong tên được lưu lại | Nhập file có token trong tên Story | `app/Ingest/IngestService.php:410` | Quét như các loại khác | Tái hiện | Đã sửa 24-12-2026 |
| L-16 | **Ngày giờ theo UTC, lệch 7 tiếng**: ngày retest, ngày xuất và ngày quyết định ở báo cáo go / no-go, giờ trong Excel / CSV ticket, tháng của bug ở Xu hướng lỗi, tên file xuất | Thao tác từ 00:00 đến 06:59 | `app/WorkItems/WorkItemService.php:372`, `app/Export/ReleaseReportMarkdown.php:40`, `:49`, `app/Export/TicketExporter.php:68`, `app/Reports/DefectTrends.php:73`, `app/Queries/WorkItemQuery.php:153` | Đổi qua `app.local_timezone`; biểu đồ và bộ lọc sửa cùng lúc | Tái hiện (retest, tháng) | Đã sửa 24-12-2026 |
| L-17 | **Danh sách ticket hiện trống dù còn ticket** | Đang ở trang cuối, xoá hoặc đóng hàng loạt hết mục của trang đó | `app/Http/Controllers/Projects/TicketController.php:103`, `RunController.php:58` | Dùng `ListPage::clamp` như các danh sách khác | Tái hiện | Đã sửa 24-12-2026 |

### Nhẹ

| Mã | Lỗi | Khi nào gặp | Chỗ sai | Hướng sửa | Kiểm chứng | Trạng thái |
|---|---|---|---|---|---|---|
| L-18 | Nhân bản lần chạy giao việc cho người đã rời dự án, không báo người được giao, chép cả test case Deprecated | Nhân bản lần chạy cũ | `app/TestRuns/TestRunService.php:245` | Bỏ người không còn trong dự án, gửi thông báo, bỏ Deprecated | Tái hiện (người đã rời) | Đã sửa 24-12-2026 |
| L-19 | Gửi lại mốc release không đổi vẫn ghi là đã sửa, vì MySQL xếp lại khoá JSON | Agent gửi lại `tm_save_milestone` có phạm vi | `app/Ingest/PlanPushService.php:149` | So sánh không phụ thuộc thứ tự khoá | Tái hiện trên MySQL | Đã sửa 24-12-2026 |
| L-20 | Xoá vĩnh viễn ticket, lần chạy để lại đính kèm "ma" trong thùng rác thêm 30 ngày, không phục hồi được | `trash:purge` chạy với mục có đính kèm | `app/Models/WorkItem.php:306`, `app/Models/TestRun.php:148` | `forceDelete()` | Tái hiện (ticket) | Đã sửa 24-12-2026 |
| L-21 | Thỉnh thoảng không báo "AI đã xong" cho tin nhắn tiếp theo | Hai mốc giờ của một lần gửi rơi vào hai giây khác nhau | `app/AiChat/ChatService.php:189` | Dùng chung một mốc giờ | Đọc mã | Đã sửa 24-12-2026 |
| L-22 | Job runner mất kết nối có thể bị kết thúc hai lần, báo hai lần | Hai nơi cùng dọn đúng lúc job quá hạn | `app/Runners/JobService.php:248` | Khoá dòng, kiểm lại trạng thái như `cancel()` | Đọc mã | Đã sửa 24-12-2026 |
| L-23 | Bộ test chỉ chạy trên SQLite nên không bắt được lỗi riêng của MySQL (L-11, L-19). Chạy trên MySQL có 7 test hỏng vì test viết theo SQLite: thứ tự khoá JSON, `id` ghi cứng là 1, câu lệnh SQLite | Chạy bộ test trên MySQL | `tests/`, `.github/workflows/tests.yml` | Sửa 7 test, thêm lượt chạy MySQL vào GitHub Actions | Tái hiện | Đã sửa 24-12-2026 |

## Thanh tìm kiếm, 24-12-2026

Người dùng báo Kanban tìm không ra. Đã gõ thử mọi thanh tìm trên app tạm chạy MySQL với dữ liệu mẫu: không dấu, đảo thứ tự từ, theo mã, và gõ chữ không có thật. Test giữ lại ở `tests/Feature/Projects/KnownBugsTest.php`.

| Mã | Lỗi | Khi nào gặp | Chỗ sai | Hướng sửa | Kiểm chứng | Trạng thái |
|---|---|---|---|---|---|---|
| L-24 | **Kanban, Backlog tìm tên Epic không ra**, Danh sách thì ra | Tìm đúng tên hoặc mã của một Epic | `app/Http/Controllers/Projects/TicketController.php` (`visible`) | Chỉ ẩn Epic khi không tìm. Backlog chỉ có ticket chưa xong: không thấy thì có link tìm tiếp ở Danh sách | Tái hiện | Đã sửa 24-12-2026 |
| L-25 | Ba thanh tìm không theo luật chung: kết quả automation và nội dung tài liệu phải gõ đúng cả cụm, đúng thứ tự, "d" không ra "đ"; ô chọn test case ghi "tag" nhưng không tìm theo tag | Gõ "khau dang nhap", gõ `@Smoke` lúc chọn test case | `AutomationController::show`, `app/Queries/DocumentQuery.php`, `RunController::cases` | Dùng chung `Search`; cột dài thì `Search::inDatabase()` | Tái hiện | Đã sửa 24-12-2026 |
| L-26 | Nhật ký hoạt động không tìm được theo tên hiện trên dòng: mốc release, bộ test, checklist, change request, token, runner, lô nhập, vai trò; gõ hai từ thì phải liền nhau | Tìm tên mốc release, hoặc tên người kèm mã | `app/Support/AuditTrail.php` (`search`) | Tìm từng từ, trên mọi loại đối tượng có trong nhật ký | Tái hiện | Đã sửa 24-12-2026 |

## Rà cả hệ thống, 24-12-2026

Người dùng yêu cầu rà lại lần nữa trước khi thêm kết nối Jira, GitLab. Tìm bằng cách đọc mã từng phần. Test ở `tests/Feature/Projects/ReviewBugsTest.php`, `SsoTest`, `PasswordResetTest`, `PullApiTest`, `ReportNumbersTest`; mục ghi "Đọc mã" là đã sửa nhưng chưa có test riêng.

| Mã | Lỗi | Khi nào gặp | Chỗ sai | Kiểm chứng | Trạng thái |
|---|---|---|---|---|---|
| L-27 | **Đăng nhập Google / GitHub có thể vào nhầm tài khoản người khác**: ai cũng đổi được email trong Hồ sơ thành email người khác, chủ thật của email đăng nhập SSO sẽ vào tài khoản đó | Tài khoản có email chưa xác minh | `app/Auth/Sso.php` | Có test | Đã sửa 24-12-2026 |
| L-28 | **Link trong thư mời vẫn đặt lại được mật khẩu** sau khi người đó đã vào bằng SSO | Mở lại thư mời cũ | `app/Models/UserInvitation.php` | Có test | Đã sửa 24-12-2026 |
| L-29 | Người được mời bấm Quên mật khẩu, đặt xong vẫn không vào được | Chưa bấm link mời | `app/Actions/Fortify/ResetUserPassword.php` | Có test | Đã sửa 24-12-2026 |
| L-30 | **Trang bug báo lỗi 500** | Lần chạy dùng để retest đang ở thùng rác | `TicketController`, `WorkItemService` | Có test | Đã sửa 24-12-2026 |
| L-31 | **Kéo đổi thứ tự ở trang cũ làm ticket về lại cột cũ** | Người khác vừa chuyển cột ticket đó | `TicketController::move` | Có test | Đã sửa 24-12-2026 |
| L-32 | Ô chọn ticket, test case báo trống dù còn mục | 20 mục đầu đã gắn hết | `TicketController::candidates` | Có test | Đã sửa 24-12-2026 |
| L-33 | Nhãn ở thùng rác bị gỡ hẳn khỏi ticket khi sửa nhãn khác; thẻ còn chỉ tới Epic đã xoá; trả lời của comment đã xoá tách rời nhau | Có mục liên quan ở thùng rác | `WorkItemService::setLabels`, `TicketController` | Có test | Đã sửa 24-12-2026 |
| L-34 | Vai trò không được xem test case vẫn thấy TC ID ở bộ lọc bug và file xuất ticket | Admin bỏ quyền xem test case của một vai trò | `TicketController`, `TicketExporter` | Có test | Đã sửa 24-12-2026 |
| L-35 | Phục hồi nhiều mục dừng giữa chừng | Một mục đã bị xoá vĩnh viễn | `TrashController::restoreMany` | Có test | Đã sửa 24-12-2026 |
| L-36 | Bấm thông báo comment không tới được comment | Ticket có nhiều comment, comment đó đang ẩn | `NoticePresenter` | Đọc mã | Đã sửa 24-12-2026 |
| L-37 | **Tiêu chí exit mới nhận luôn kết luận của tiêu chí vừa xoá** | Xoá tiêu chí tự thêm rồi thêm tiêu chí khác | `ExitCriteria::normalize`, `MilestoneController` | Có test | Đã sửa 24-12-2026 |
| L-38 | Tỉ lệ Blocked làm tròn xuống nên lọt ngưỡng (5,04% qua mức 5%) | Báo cáo go / no-go | `ReleaseReport` | Có test | Đã sửa 24-12-2026 |
| L-39 | Nhân bản, retest lần chạy gắn vào mốc release đang ở thùng rác; đưa kết quả về chưa chạy vẫn giữ bước đã chấm | | `TestRunService` | Có test | Đã sửa 24-12-2026 |
| L-40 | Nhập checklist chỉ đổi tiêu đề, phạm vi thì bị coi là không đổi và không quét bí mật ở đó; hoàn tác lô cũ đè lên lô mới hơn | Nhập lại checklist | `ChecklistIngest` | Có test | Đã sửa 24-12-2026 |
| L-41 | Agent gửi chuỗi trống cho trường chọn, ngày thì bị từ chối (REST không bị) | MCP | `BatchWriter::object` | Có test | Đã sửa 24-12-2026 |
| L-42 | Hoàn tác kết quả test không trả lại phiên bản test case, thời gian chạy | Hoàn tác lô kết quả | `RunPushService` | Có test | Đã sửa 24-12-2026 |
| L-43 | **Bản sửa trên web bị file đè** sau khi hoàn tác; dự án có hơn 2.000 mục đổi từ file thì `tm sync pull` bỏ sót bản sửa trên web; agent không nhận được lời nhắc giữ bản web | Đồng bộ hai chiều | `HasVersions`, `PullService`, `IngestService`, `Payload` | Có test (hoàn tác); phần 2.000 mục: đọc mã | Đã sửa 24-12-2026 |
| L-44 | Sao lưu dữ liệu lớn hết bộ nhớ PHP | MySQL, bảng lớn, hosting giới hạn 128 MB | `DatabaseDump` | Chạy thật trên MySQL; chưa đo với bảng lớn | Đã sửa 24-12-2026 |
| L-45 | Giải nén lại gói cũ sau khi nâng cấp lỗi thì hệ thống vẫn đòi nâng cấp | File migration của bản mới còn nằm lại | `SqlFile`, `Package` | Có test | Đã sửa 24-12-2026 |
| L-46 | Số test case ở bảng Truy vết lệch với danh sách mở ra | Test case gắn requirement của module khác | `traceability.tsx`, `TestCaseQuery` | Có test | Đã sửa 24-12-2026 |
| L-47 | Mất comment đang viết dở | Bấm sang tab Lịch sử rồi quay lại | `tickets/show.tsx` | Đọc mã | Đã sửa 24-12-2026 |
| L-48 | Sửa bug ở trang chạy test ghi đè ô người khác vừa đổi; Pass vẫn báo còn thay đổi chưa lưu; trang Thông báo dừng chờ Telegram khi mất mạng; hai người cùng bấm rà checklist tạo hai lần rà | | `bug-block.tsx`, `run-item.tsx`, `notifications.tsx`, `ChecklistController` | Đọc mã | Đã sửa 24-12-2026 |
| L-49 | Duyệt lô mà không ghi được gì vẫn báo đã duyệt; mục có đường dẫn dài hơn 120 ký tự không vào thùng rác được; gỡ lần chạy khỏi bug bằng API (`run: null`) không có tác dụng; xem tệp không có quyền làm công cụ MCP lỗi; tiêu đề change request không được quét bí mật | REST API, MCP | `PushService`, `TicketPushService`, `ViewAttachment`, `ChangeService` | Đọc mã | Đã sửa 24-12-2026 |
| L-50 | **Không tạo được bảng khi MySQL đặt mặc định MyISAM** (lỗi 1071 khoá quá 1000 byte); bảng nào tạo được thì cũng không có khoá ngoại, transaction | Cài mới trên WAMP có `default_storage_engine=MYISAM` | `config/database.php` | Có test; migrate thật trên MySQL 8.4 của WAMP | Đã sửa 24-12-2026 |
| L-51 | **Lần hỏi nào cũng thêm một dòng "chạy lại lần N"** dù không ai chạy lại, có lúc nhập lại kết quả cũ; lần chạy ghi giờ tải về thay vì giờ pipeline chạy | Tự lấy từ GitLab CI thật: GitLab trả giờ có phần nghìn giây, database chỉ giữ tới giây | `CiFetcher` | Có test (`AutomationGitLabTest`); chạy thật với gitlab.com | Đã sửa 25-12-2026 |
| L-52 | **Dán link issue của repo khác thì nối nhầm** sang issue cùng số trong repo đang nối; nối số của pull request thì báo token thiếu quyền; issue đã bị xoá bên GitHub thì báo "sẽ tự thử lại" | Nối issue có sẵn ở trang ticket; xoá issue đã nối | `GitTracker`, `GitHubTracker`, `JiraTracker`, `IssueSync::link` | Có test (`IssueSyncTest`); chạy thật với GitHub | Đã sửa 25-12-2026 |
| L-53 | Dòng "Sửa lần cuối" của kết nối Jira, GitLab, GitHub hiện giờ tự đồng bộ, không phải giờ người dùng sửa cấu hình | Mở Cấu hình ở trang Kết nối sau khi hệ thống tự đồng bộ | `IssueSync` | Có test (`IssueSyncTest`) | Đã sửa 25-12-2026 |
| L-54 | **Bấm xuất, tải file không thấy gì xảy ra** cho tới khi file về, dễ bấm lại nhiều lần; server lỗi thì trang nhảy sang trang lỗi | Nút Xuất cả dự án, menu Xuất, tải file mẫu, báo cáo, nhật ký, tài liệu, checklist | `components/download-button.tsx`, `hooks/use-download.ts` | Có test (`download.test.ts`); thử trên trình duyệt | Đã sửa 25-12-2026 |
| L-55 | **Tìm nhanh không ra trang của dự án khi đứng ngoài dự án** (gõ `Test case` ở Tổng quan báo không thấy gì); không ra các trang Cài đặt, Hướng dẫn kết nối; không tìm được mốc release, bộ test, checklist, change request | Ctrl+K | `lib/pages.ts`, `command-palette.tsx`, `SearchController` | Có test (`pages.test.ts`, `SearchTest`, smoke) | Đã sửa 25-12-2026 |
| L-56 | **Ảnh lớn làm hết bộ nhớ, yêu cầu dừng với lỗi 500** trên máy chủ giới hạn 128 MB | Tải ảnh chụp cỡ lớn lên ticket, evidence, ảnh hồ sơ; agent xem ảnh lớn qua MCP | `Support/ImageOpener.php`, `SecureUpload`, `ViewAttachment`, `AvatarController` | Có test (`RunApiTest` ở mức 128 MB) | Đã sửa 25-12-2026 |
| L-57 | **Chọn cỡ chữ 16 không có tác dụng**, trang vẫn hiện cỡ 15; ghi chú và nút khôi phục ghi mặc định là 16px | Cài đặt giao diện → Cỡ chữ, nhập 16 | `preferences-boot.blade.php`, `lang/*.json` | Thử trên trình duyệt | Đã sửa 25-12-2026 |
| L-58 | **Agent retest xong nhưng không ghi kết quả**, job vẫn báo xong còn bug giữ nguyên | Giao agent retest bằng haiku: nó thử một lệnh shell khác, bị từ chối, rồi bỏ luôn bước gửi evidence và ghi kết quả | `tm-runner.mjs` (repo skills), `JobService` | Có test hai phía; chạy thật lại với haiku | Đã sửa 25-12-2026 |
| L-59 | **Bấm chạy lại job thì mất model đã chọn**, chạy bằng model mặc định của máy, có thể đắt hơn nhiều lần | Giao job bằng haiku, xong bấm chạy lại | `JobController::again` | Có test (`RunnerApiTest`); chạy thật | Đã sửa 25-12-2026 |
| L-60 | **Việc nền mỗi ngày không bao giờ chạy** (xoá hẳn thùng rác quá 30 ngày, dọn ảnh đại diện) | Có cron, máy hay tắt lúc 10 giờ sáng giờ Việt Nam (03:00 UTC), ví dụ Docker trên máy cá nhân: lỡ giờ là bỏ, không chạy bù | `BackgroundTasks` | Có test (`BackgroundTest`); chạy thật `schedule:run` | Đã sửa 25-12-2026 |
| L-61 | Bấm Chạy ngay báo "Đã chạy xong" dù có việc hỏng | Một việc nền lỗi, cột Kết quả hiện Chưa xong | `admin/background.tsx` | Thử trên trình duyệt | Đã sửa 25-12-2026 |
| L-62 | Menu trái khi thu gọn không cuộn được, đang cuộn dở thì kẹt, không lên được đầu | Nhiều mục hơn chiều cao màn hình, cuộn menu xuống rồi bấm thu gọn | `ui/sidebar.tsx` (`overflow-hidden` ở chế độ icon) | Có bước trong `tools/smoke-ui.js` | Đã sửa 25-12-2026 |
| L-63 | Trang Nhật ký hoạt động của Agent hiện mã dịch (`activity.type.checklist`…); trang lô nhập cũng vậy với comment | Agent ghi checklist, tài liệu, change request, kết quả automation, bộ test, mốc release | `lang/*.json` thiếu tên loại | Có test (`PreferencesTest`) | Đã sửa 25-12-2026 |
| L-64 | Header HTTP `Link` dài hơn 16KB ở trang ticket | Trang nạp nhiều file JS; hosting có nginx đứng trước có thể trả lỗi 502 | `bootstrap/app.php`, giới hạn 15 file | Có test (`PreferencesTest`) | Đã sửa 25-12-2026, chưa thử trên hosting thật |
| L-65 | Tour giật khi bấm Tiếp: hộp nhảy trên xuống dưới, khung đổi cao nhiều lần lúc trang đang cuộn | Bước sau nằm ngoài màn hình, ví dụ Quản trị → Kênh thông báo | `tour.tsx` đặt lại chỗ theo từng nấc cuộn | Có bước trong `tools/smoke-ui.js` | Đã sửa 26-12-2026 |
| L-66 | Trang hiện mã dịch (`nav.backups`) hoặc trắng vì JSON hỏng: một khúc giữa trang bị rơi khi tải về | Hiếm, gặp 2 lần 26-12-2026, đều ở máy chủ PHP có sẵn (`php -S`: cổng 8000, bộ thử) lúc máy đang tải nặng. Tải lại là hết. Docker (Apache) thử 4.450 lần không gặp | Chưa rõ vì sao rơi; trang nặng 370KB vì kèm cả 4.030 chữ giao diện. Đã tách chữ ra file riêng (`lib/words.ts`), trang còn 29KB, tải hỏng thì tự tải lại | Có bước đổi ngôn ngữ trong `tools/smoke-ui.js` | Đã sửa 26-12-2026 |
| L-67 | Chuyển bản sao lưu sang máy chủ khác múi giờ thì mọi mốc giờ lệch (gặp thật: lùi 7 tiếng) | Sao lưu ở máy MySQL chạy giờ Việt Nam, khôi phục ở Docker hay hosting chạy giờ UTC | `DatabaseDump`, `DatabaseRestore` đổi sang UTC theo giờ của MySQL, trong khi app ghi sẵn giờ UTC mà không báo múi giờ cho kết nối | Có test (`RestoreTest`, chạy trên MySQL ở CI); thử thật MySQL giờ Việt Nam sang MariaDB giờ UTC, 68 bảng khớp | Đã sửa 26-12-2026. File tạo trước đó vẫn chỉ đúng giờ trên máy chủ cùng múi giờ |
| L-68 | **Bước Cài đặt mất 30 đến 46 giây**, dễ vượt giới hạn 60 giây của hosting | Cài mới trên MySQL, MariaDB: 376 lệnh `ALTER TABLE`, mỗi khoá ngoại một lệnh | `Support/Database/MergedBlueprint.php` gộp vào lệnh tạo bảng | Có test (`MergedBlueprintTest`); đo thật MariaDB 31 xuống 7 giây; đối chiếu cấu trúc bảng trên MariaDB 11.4 và MySQL 8.4 giống hệt | Đã sửa 26-12-2026 |
| L-69 | **Trình xem trace lỗi 500 trên bản cài từ gói cPanel** | Mở trace của test fail trên hosting | `Package::INCLUDE` thiếu `resources/trace-viewer/` | Có test (`GuideTest`); cài thật gói zip trên Apache | Đã sửa 26-12-2026 |
| L-70 | Bấm `install.bat` ngay trong file zip chưa giải nén thì báo lỗi PowerShell khó hiểu; zip tải từ GitHub thiếu `README.md` | Tải zip từ GitHub | `install.bat`, `start.bat`, `stop.bat`, `.gitattributes` | Chạy thật | Đã sửa 26-12-2026 |
| L-71 | **Bấm đúp thì gửi hai lần**: miễn tiêu chí, chốt go / no-go, xử lý change request, xoá bộ test, mở lại lần chạy | Bấm nhanh hai lần vào nút gọi thẳng `router`, không khoá khi đang gửi | `lib/duplicate-guard.ts` chặn một chỗ cho cả app; `ConfirmDialog` khoá nút | Bộ dò `hanh-vi`, có test (`duplicate-guard.test.ts`) | Đã sửa 26-12-2026 |
| L-72 | **Mất nội dung đang nhập** khi lỡ bấm ra ngoài hộp thoại, Esc, nút X, hoặc sang trang khác | Đa số hộp thoại (chỉ 6 hộp chặn bấm ra ngoài, không hộp nào chặn Esc), mọi form cả trang trừ Vai trò và quyền | `ui/dialog.tsx`, `leave-guard.tsx` | Bộ dò `hanh-vi` | Đã sửa 26-12-2026. Chưa chặn nút Back của trình duyệt |
| L-73 | Tour của trang Tài liệu và Lịch sử chạy automation hiện mã dịch (`tour.page.projects.documents.title`) | Mở hai trang đó lần đầu | `lang/*.json` thiếu chữ | Có test (`tours.test.ts`) cho mọi trang | Đã sửa 26-12-2026 |
