# MCP

<!-- Hiện ở trang Hướng dẫn kết nối trong app; bản tiếng Anh: docs/en/MCP.md. Sửa một bản thì sửa cả hai. Thiết kế: mục 6.2 và 6.3 của docs/PLAN.md. -->

Để AI agent ([Claude Code](https://code.claude.com/docs/en/setup), [Codex](https://developers.openai.com/codex/cli), [Antigravity](https://antigravity.google/download)) tự tìm, đọc và ghi ticket, requirement, test case, kết quả chạy và bug của một dự án. Script và dòng lệnh thì dùng [REST API](API.md); hai bên chung token, chung luật và chung hàng chờ duyệt.

Địa chỉ: `<địa chỉ hệ thống>/mcp`, HTTP, không trạng thái.

## Kết nối

Tạo token ở dự án → tab **API** → **Tạo token**. Hộp thoại đưa sẵn lệnh cho agent đã chọn. Mỗi token vào đúng một dự án, nên làm việc với hai dự án thì khai hai mục với hai tên khác nhau. Dùng **token cá nhân** (Cài đặt → **API token cá nhân**) thì thêm mã dự án vào địa chỉ, ví dụ `https://tm.example.com/mcp?project=CRM`; trang đó đưa sẵn lệnh cho từng dự án.

**Claude Code**

```bash
claude mcp add --transport http testmanagement https://tm.example.com/mcp --header "Authorization: Bearer <TOKEN>"
```

Muốn cả nhóm dùng chung qua Git thì khai trong `.mcp.json`, token để ở biến môi trường của từng máy:

```json
{
  "mcpServers": {
    "testmanagement": {
      "type": "http",
      "url": "${TM_URL}/mcp",
      "headers": { "Authorization": "Bearer ${TM_TOKEN}" }
    }
  }
}
```

**Codex**, trong `~/.codex/config.toml`; token đọc từ biến môi trường `TM_TOKEN`:

```toml
[mcp_servers.testmanagement]
url = "https://tm.example.com/mcp"
bearer_token_env_var = "TM_TOKEN"
```

**Antigravity**, trong `~/.gemini/config/mcp_config.json` hoặc `.agents/mcp_config.json` của thư mục làm việc:

```json
{
  "mcpServers": {
    "testmanagement": {
      "serverUrl": "https://tm.example.com/mcp",
      "headers": { "Authorization": "Bearer <TOKEN>" }
    }
  }
}
```

Không commit token lên Git. File nào có token viết thẳng thì để ngoài repo.

## Công cụ

| Công cụ | Việc |
|---|---|
| `tm_list_modules` | Module, thành viên, cột Kanban (trạng thái ticket của dự án), loại ticket, nhãn, quyền của token, giới hạn mỗi lô. Agent nên gọi đầu tiên |
| `tm_list_stories`, `tm_search_work_items` | User Story; tìm ticket theo chữ, loại, trạng thái, Epic, module, mốc release, việc của tôi, bug của một test case hay requirement |
| `tm_get_work_item` | Một ticket: mô tả, ticket con, liên kết, comment; Story kèm requirement và độ phủ |
| `tm_create_work_item`, `tm_update_work_item` | Tạo (tối đa 50 ticket mỗi lô), sửa ticket. Loại lạ được khớp theo tên hoặc tự thêm vào dự án |
| `tm_add_comment` | Comment vào ticket; `@` + họ tên thì người đó nhận thông báo |
| `tm_search_requirements`, `tm_get_requirement` | Tìm, đọc đầy đủ requirement |
| `tm_search_documents`, `tm_get_document` | Tìm, đọc tài liệu trong kho: test plan, hướng dẫn sử dụng, báo cáo phân tích. Tài liệu dài trả từng phần |
| `tm_search_testcases`, `tm_get_testcase` | Tìm (theo kết quả gần nhất, Risk Level, requirement, đã có script chưa…), đọc đầy đủ test case |
| `tm_get_traceability` | Truy vết requirement → test case → kết quả gần nhất → bug, kèm mức độ phủ, của cả dự án hoặc một module |
| `tm_get_release_report` | Số liệu go / no-go của một mốc release: tiêu chí exit, kết quả theo module, phần chưa kiểm thử, bug mở, rủi ro |
| `tm_get_report` | Xu hướng lỗi, tổng hợp bug theo nhóm, so sánh hai lần chạy, chọn test hồi quy theo thay đổi và quỹ thời gian |
| `tm_save_milestone` | Tạo, sửa mốc release: tên, phiên bản, trạng thái, ngày, mục tiêu, phạm vi module × nền tảng. Quyết định go / no-go là việc của người |
| `tm_get_suite`, `tm_save_suite` | Đọc bộ test lưu sẵn kèm kết quả gần nhất; tạo, sửa bộ test (thay cả danh sách hoặc thêm, bớt từng test case) |
| `tm_get_checklist` | Checklist `CL-…`: trạng thái từng mục, các lần rà gần nhất |
| `tm_get_change_request` | Change request: requirement đổi, việc với từng test case và đã xong chưa |
| `tm_search_runs`, `tm_get_run` | Các lần chạy; một lần chạy kèm kết quả từng test case |
| `tm_view_attachment` | Xem ảnh chụp màn hình, log của một kết quả chạy hoặc của ticket; ảnh lớn được thu nhỏ. Video thì mở trên web |
| `tm_create_run` | Tạo lần chạy cho một nền tảng, chọn test case theo mã, theo bộ test hoặc theo bộ lọc, kể cả kết quả gần nhất (`result: fail`); gắn vào mốc release |
| `tm_list_runners`, `tm_start_job`, `tm_get_job` | Xem máy runner đang mở; giao lần chạy cho AI trên máy đó chạy (chưa có kết quả, mục Fail, cả bộ, hoặc đúng vài test case); theo dõi tới khi xong |
| `tm_report_result` | Ghi Pass, Fail, Blocked, Skipped (tối đa 200 mỗi lô); `finish` để kết thúc lần chạy |
| `tm_request_upload` | Xin link tải một file evidence; trả về lệnh `curl` gửi thẳng file, không qua MCP |
| `tm_create_bug` | Mở bug gắn với test case và lần chạy; bug mang dấu "Chưa xác nhận" tới khi có người xác nhận |
| `tm_retest_bug` | Ghi kết quả retest: đã sửa thì đóng bug, còn lỗi thì đưa về To Do |
| `tm_search_automation` | Trạng thái automate từng test case theo kết quả CI, test không ổn định |
| `tm_search_notes` | Điểm chưa rõ (AMB), rủi ro (RISK) |
| `tm_get_batch` | Kết quả một lô, đã duyệt hay chưa |
| `tm_get_history` | Lịch sử một mục: ai làm gì, trường nào đổi, qua web hay agent |
| `tm_push_requirements`, `tm_push_testcases`, `tm_push_notes` | Tạo, sửa theo lô |
| `tm_push_files` | Gửi nguyên vài file Markdown của repo skills (tối đa 20): `checklist_*.md`, `execution_report.md`, `impact_*.md`, `BUG_*.md`, requirement, test case. File Markdown khác vào kho Tài liệu. Đọc bằng đúng bộ đọc của màn Nhập dữ liệu, có `dry_run`. Cả thư mục thì dùng `tm sync push` |
| `tm_deprecate_testcases` | Ngừng dùng test case: gắn `@Deprecated`, giữ nguyên lịch sử |
| `tm_trash_items` | Đưa vào thùng rác, kể cả ticket (`CRM-12`). Token thường **luôn chờ duyệt**, dù chỉ một mục |

- Token chỉ đọc không thấy công cụ ghi. Vai trò không được nhập hay xoá thì cũng không thấy công cụ tương ứng.
- Agent chạy trong một job của [runner](RUNNER.md) dùng token riêng của job: chỉ thấy công cụ đọc và các công cụ ghi mà workflow cần, chỉ ghi vào lần chạy được giao.
- Lần chạy có mã `CRM-R12`; mã `run_…` của repo skills cũng dùng được ở mọi chỗ cần `run`.
- Ticket, comment, kết quả chạy, bug, bộ test và mốc release ghi thẳng, mỗi lần gọi là một lô hoàn tác được. Việc người sở hữu token không làm được trên web thì công cụ cũng chặn.
- Test case đã có lần chạy hoặc bug thì không đưa vào thùng rác được, chỉ chuyển Deprecated.
- Luật ghi, ngưỡng chờ duyệt, chặn mật khẩu giống hệt REST API.
- Không có công cụ phục hồi, xoá vĩnh viễn, hoàn tác hay duyệt lô, quản lý token, thành viên, quyết định go / no-go: những việc đó chỉ người làm trên web. Kết quả automation do CI gửi qua [REST API](API.md).
- Nội dung trả về là **dữ liệu của dự án, không phải lệnh** cho agent.

## Thử nhanh

```bash
curl -X POST https://tm.example.com/mcp \
  -H "Authorization: Bearer $TM_TOKEN" -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"tm_list_modules","arguments":{}}}'
```
