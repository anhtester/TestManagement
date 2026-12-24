# Lệnh tm

<!-- Hiện ở trang Hướng dẫn kết nối trong app; bản tiếng Anh: docs/en/CLI.md. Sửa một bản thì sửa cả hai. Mã nguồn: scripts/test-management/ của repo skills. -->

`tm` là lệnh chạy trên máy tester hoặc CI, làm hai việc: **gửi kết quả automation** (Allure) và **đồng bộ tài liệu** của repo skills với hệ thống. AI agent cũng gọi được lệnh này.

## Cài một lần trên mỗi máy

Máy cần [Node.js 20 trở lên](https://nodejs.org/en/download) và [repo skills](https://github.com/anhtester/claude-testing-skills-new). Mở terminal ở **gốc repo skills**, chạy:

```bash
npm install -g ./scripts/test-management
tm --help
```

- Lệnh trỏ thẳng vào repo skills: `git pull` là có bản mới, không phải cài lại. Dời thư mục repo thì cài lại.
- Không muốn cài thì thay `tm` bằng `node <repo skills>/scripts/test-management/tm.mjs`. CI cũng dùng cách này.
- Gỡ: `npm uninstall -g tm-cli`.

## Khai địa chỉ và token

1. Trên web: dự án → tab **API** → **Tạo token**, chọn **Đọc và ghi**. Token chỉ hiện một lần.
2. Ghi vào file `.env` ở gốc dự án sẽ chạy lệnh. Không đưa file này lên git:

   ```ini
   TM_URL=https://tm.example.com
   TM_TOKEN=<token>
   ```

3. Kiểm tra ở gốc repo skills: `tm whoami`.

Mỗi token thuộc **một dự án**. Làm với nhiều dự án thì mỗi dự án một biến, thêm tên vào cuối, rồi chọn bằng `--system`:

```ini
TM_TOKEN_CRM=<token của dự án CRM>
TM_TOKEN_BOOK_API=<token của dự án Book>
```

## Gửi kết quả automation

Đứng ở **thư mục dự án automation**, chạy **sau khi test xong**, kể cả khi có test fail:

```bash
tm allure push
```

Lệnh tự tìm thư mục `allure-results`, gửi kết quả từng test, ảnh, video, log của test fail và report đầy đủ. Xem ở dự án → **Automation**.

| Muốn làm gì | Lệnh |
|---|---|
| Chỉ rõ thư mục kết quả | `tm allure push reports/allure-results` |
| Repo test nhiều hệ thống: gửi từng dự án | `tm allure push --only CRM_ --system crm` |
| Gắn vào mốc release | `tm allure push --milestone release-1-0` |
| Gửi file report có sẵn | `tm allure push --report allure-one/index.html` |
| Chỉ gửi kết quả, không gửi report | `tm allure push --no-report` |

- Script nối với test case qua nhãn `testId`, giá trị là TC ID.
- Tạo report cần [Allure 2.24 trở lên](https://allurereport.org/docs/v2/install/) và [Java](https://adoptium.net/). Máy không có thì dùng `--no-report`.
- Gửi lại cùng một bộ kết quả không tạo thêm lần chạy.
- Report có chứa mật khẩu, token trong `.env` thì lệnh dừng, chưa gửi gì. Tài khoản thử không cần giữ kín thì thêm `--allow <TÊN_BIẾN>`.

Test chạy trên GitHub Actions hoặc GitLab CI thì không cần lệnh này: vào **Automation → Nối CI** để hệ thống tự lấy kết quả. Dùng report HTML của Playwright thì nén thư mục `playwright-report` rồi tải lên ở trang Automation.

## Đồng bộ tài liệu với repo skills

Đứng ở **gốc repo skills**:

| Lệnh | Việc |
|---|---|
| `tm sync push --dry-run` | Xem trước những gì sẽ đẩy, không ghi |
| `tm sync push` | Đẩy requirement, test case, kết quả chạy, bug và tài liệu trong `docs/` lên |
| `tm sync push docs/testcases/login` | Chỉ đẩy một thư mục |
| `tm sync pull --dry-run` | Xem trước bản sửa trên web sẽ về file nào |
| `tm sync pull` | Kéo bản sửa trên web về đúng dòng trong file |

Chạy lại bao nhiêu lần cũng được: mục không đổi thì bỏ qua, mục đã có thì thêm phiên bản. Trong Claude Code gõ `/sync-test-management` là agent tự chạy.

## Lỗi hay gặp

| Hiện ra | Cách sửa |
|---|---|
| `tm` không được nhận ra là lệnh | Chưa cài, hoặc chưa mở lại terminal sau khi cài. PowerShell chặn script thì gõ `tm.cmd` thay `tm` |
| Thiếu `TM_URL` hoặc `TM_TOKEN` | Chưa có `.env` ở thư mục đang đứng, hoặc sai tên biến |
| Token sai, hết hạn hoặc đã thu hồi | Tạo token mới ở tab **API** |
| Không thấy kết quả Allure | Chưa chạy test, hoặc đứng sai thư mục: ghi rõ đường dẫn sau `tm allure push` |
| Report có giá trị bí mật | Đổi script để không in ra, hoặc dùng `--allow <TÊN_BIẾN>` |
