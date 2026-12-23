# Chat AI

<!-- Hiện ở trang Hướng dẫn kết nối trong app; bản tiếng Anh: docs/en/AI-CHAT.md. Sửa một bản thì sửa cả hai. Thiết kế: mục 6.5 của docs/PLAN.md. -->

Ra lệnh cho Claude Code làm trên repo skills ngay từ hệ thống: viết, sửa test case, rà requirement, viết bug report. Agent **không chạy trên server**: nó chạy trên GitHub Actions của repo skills, bằng khoá AI nằm trong GitHub Secrets.

## Cách chạy

| Bước | Ở đâu | Việc |
|---|---|---|
| 1 | Hệ thống | Bạn gõ lệnh ở dự án → **Chat AI**. Tin đầu mở một issue, các tin sau thành comment, đều có `@claude` ở đầu |
| 2 | GitHub Actions | Workflow `claude.yml` chạy Claude Code: đọc repo, sửa `docs/`, đẩy nhánh `claude/…`, trả lời bằng comment |
| 3 | GitHub Actions | Có secret `TM_URL` thì workflow chạy `tm sync push` trên nhánh đó: kết quả về hệ thống thành một lô nhập |
| 4 | Hệ thống | Trang Chat AI tự đọc comment mới; nút **Tạo PR** / **Mở PR** dẫn sang GitHub để review và merge |
| 5 | Hệ thống | Agent xong thì **báo người đã gửi lệnh** qua chuông và email, Telegram, Slack; không cần mở sẵn trang |

Lô do agent đẩy về hiện ở **Nhập dữ liệu**, hoàn tác được cả lô như mọi lô khác. PR là chỗ duyệt nội dung trước khi vào nhánh chính; merge xong thì workflow `tm-sync.yml` đẩy lại `docs/` của nhánh chính (nội dung đã có thì báo "không đổi").

## Báo khi agent xong

Việc nền `chat:poll` mỗi phút đọc các hội thoại đang chờ. Mỗi lần gửi lệnh được báo một lần, thuộc một trong ba loại: đã làm xong, báo lỗi, quá 90 phút chưa trả lời (lý do ghi ở **Nhật ký hoạt động**).

- Chọn kênh ở **Cài đặt → Thông báo**, dòng **Chat AI trả lời**. Email, Telegram, Slack chỉ gửi khi Admin đã bật kênh đó.
- Máy chủ có **cron** thì báo cả ngày. Không có cron thì chỉ chạy khi có người đang mở hệ thống: ra lệnh từ điện thoại rồi tắt trang thì nên thêm cron (**Quản trị → Chạy nền** có hướng dẫn).

## Chuẩn bị repo trên GitHub

1. Đưa repo skills lên GitHub, **nên để private**: issue chứa lệnh và câu trả lời của agent.
2. Cài Claude GitHub App cho repo: chạy `/install-github-app` trong Claude Code, hoặc cài ở `https://github.com/apps/claude`.
3. Repo skills đã có sẵn hai workflow trong `.github/workflows/`: `claude.yml` và `tm-sync.yml`. Repo khác thì chép từ mục **Workflow mẫu** bên dưới.
4. Vào **Settings → Secrets and variables → Actions** của repo, thêm secret:

| Secret | Bắt buộc | Nội dung |
|---|---|---|
| `CLAUDE_CODE_OAUTH_TOKEN` | Một trong hai | Tạo bằng `claude setup-token` trên máy đã đăng nhập Claude Code |
| `ANTHROPIC_API_KEY` | Một trong hai | Khoá API ở Claude Console, nếu không dùng gói Claude |
| `TM_URL` | Không | Địa chỉ hệ thống, ví dụ `https://tm.example.com`. Phải mở được từ Internet; thiếu thì bỏ qua bước đẩy về |
| `TM_TOKEN` | Theo `TM_URL` | Token dự án (dự án → **API**) cho thư mục `docs/` gốc |
| `TM_TOKEN_BOOK_API` | Không | Token cho hệ thống `docs/_book-api/`; hệ thống khác thêm secret và dòng tương ứng trong workflow |

## Nối dự án với repo

Project Manager mở dự án → **Chat AI**, điền:

- **Repo trên GitHub**: dạng `owner/tên-repo`, hoặc dán địa chỉ repo.
- **Nhánh gốc**: để trống thì dùng nhánh mặc định.
- **Token GitHub**: fine-grained token tạo ở GitHub → **Settings → Developer settings → Fine-grained tokens**, chỉ chọn repo này, quyền **Issues: Read and write** và **Contents: Read** (để hệ thống kiểm workflow).

Token phải của **người có quyền ghi** vào repo: claude-code-action chỉ nhận lệnh từ người có quyền ghi. Issue và comment hiện dưới tên GitHub của người đó; chân mỗi tin ghi tên người gửi thật trên hệ thống. Hệ thống mã hoá token, không bao giờ hiện lại; đổi token thì dán token mới, để trống là giữ token cũ.

## Quyền và an toàn

- Ai trong dự án xem được test case thì xem được hội thoại. Gửi lệnh cần quyền **Ra lệnh cho AI làm trên repo skills**: mặc định Project Manager, QA, BA có; Admin chỉnh ở **Quản trị → Vai trò và quyền**.
- Mọi lần nối repo, gửi lệnh, đóng hội thoại đều vào **Nhật ký hoạt động**, kèm nội dung lệnh.
- Lệnh có giá trị trông như mật khẩu, token bị chặn trước khi gửi lên GitHub.
- Server không giữ khoá AI, không chạy agent; chỉ mở issue và đọc comment bằng token GitHub của dự án.

## Workflow mẫu

Đặt ở `.github/workflows/claude.yml` của repo skills:

```yaml
name: Claude

on:
  issues:
    types: [opened]
  issue_comment:
    types: [created]

jobs:
  claude:
    if: >-
      (github.event_name == 'issues' && contains(github.event.issue.body, '@claude')) ||
      (github.event_name == 'issue_comment' && !github.event.issue.pull_request && contains(github.event.comment.body, '@claude'))
    runs-on: ubuntu-latest
    timeout-minutes: 60
    concurrency:
      group: claude-issue-${{ github.event.issue.number }}
      cancel-in-progress: false
    permissions:
      contents: write
      pull-requests: write
      issues: write
      id-token: write
      actions: read
    env:
      TM_URL: ${{ secrets.TM_URL }}
    steps:
      - uses: actions/checkout@v6
        with:
          fetch-depth: 1

      - id: claude
        uses: anthropics/claude-code-action@v1
        with:
          claude_code_oauth_token: ${{ secrets.CLAUDE_CODE_OAUTH_TOKEN }}
          anthropic_api_key: ${{ secrets.ANTHROPIC_API_KEY }}

      - name: Push results to TestManagement
        if: steps.claude.outputs.branch_name != '' && env.TM_URL != ''
        env:
          BRANCH: ${{ steps.claude.outputs.branch_name }}
          TM_TOKEN: ${{ secrets.TM_TOKEN }}
          TM_TOKEN_BOOK_API: ${{ secrets.TM_TOKEN_BOOK_API }}
        run: |
          if ! git ls-remote --exit-code --heads origin "$BRANCH" > /dev/null; then
            exit 0
          fi
          git fetch --depth=1 origin "$BRANCH"
          git checkout --detach FETCH_HEAD
          node scripts/test-management/tm.mjs sync push
```

## Khi agent không trả lời

| Dấu hiệu | Cách sửa |
|---|---|
| Trạng thái **Chưa thấy trả lời** sau vài phút | Mở tab **Actions** của repo: workflow `Claude` có chạy không, lỗi ở bước nào |
| Workflow không chạy | Kiểm tra `claude.yml` nằm trên nhánh mặc định, Actions đang bật, tin có `@claude` |
| Bước Claude báo thiếu khoá | Thêm secret `CLAUDE_CODE_OAUTH_TOKEN` hoặc `ANTHROPIC_API_KEY` |
| Bước Claude báo không có quyền | Cài Claude GitHub App cho repo; người sở hữu token phải có quyền ghi |
| Bước đẩy về báo lỗi kết nối | `TM_URL` phải mở được từ Internet; máy chạy hệ thống ở `localhost` thì GitHub không gọi tới được |
| Trang báo token GitHub sai | Token hết hạn hoặc bị thu hồi: Project Manager dán token mới ở **Cấu hình GitHub** |
