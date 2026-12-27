# Chat AI

<!-- Hiện ở trang Hướng dẫn kết nối trong app; bản tiếng Anh: docs/en/AI-CHAT.md. Sửa một bản thì sửa cả hai. Thiết kế: mục 6.5 của docs/PLAN.md. -->

Ra lệnh cho Claude Code làm trên repo GitHub ngay từ hệ thống. Agent **không chạy trên server**: nó chạy trên GitHub Actions của repo, bằng khoá AI nằm trong GitHub Secrets. Mỗi dự án nối được:

- **Một repo skills**: viết, sửa test case, rà requirement, viết bug report; kết quả về hệ thống, và bản sửa trên web tự về lại repo.
- **Nhiều repo code** (ứng dụng, automation): sửa bug, viết script; test chạy đạt mới mở PR.

## Cách chạy

| Bước | Ở đâu | Việc |
|---|---|---|
| 1 | Hệ thống | Bạn gõ lệnh ở dự án → **Chat AI**; có nhiều repo thì chọn repo nhận việc. Tin đầu mở một issue, các tin sau thành comment, đều có `@claude` ở đầu |
| 2 | GitHub Actions | Workflow `claude.yml` chạy Claude Code: đọc repo, đẩy nhánh `claude/…`, trả lời bằng comment |
| 3 | GitHub Actions | Repo skills có secret `TM_URL` thì workflow chạy `tm sync push` trên nhánh đó: kết quả về hệ thống thành một lô nhập |
| 4 | Hệ thống | Trang Chat AI tự đọc comment mới; nút **Tạo PR** / **Mở PR** dẫn sang GitHub để review và merge |
| 5 | Hệ thống | Agent xong thì **báo người đã gửi lệnh** qua chuông và email, Telegram, Slack; không cần mở sẵn trang |

Lô do agent đẩy về hiện ở **Nhập dữ liệu**, hoàn tác được cả lô như mọi lô khác. PR là chỗ duyệt nội dung trước khi vào nhánh chính; merge xong thì workflow `tm-sync.yml` đẩy lại `docs/` của nhánh chính (nội dung đã có thì báo "không đổi").

## Báo khi agent xong

Việc nền `chat:poll` mỗi phút đọc các hội thoại đang chờ. Mỗi lần gửi lệnh được báo một lần, thuộc một trong bốn loại: đã làm xong, làm xong nhưng test chưa đạt (repo code), báo lỗi, quá 90 phút chưa trả lời (lý do ghi ở **Nhật ký hoạt động**).

- Chọn kênh ở **Cài đặt → Thông báo**, dòng **Chat AI trả lời**. Email, Telegram, Slack chỉ gửi khi Admin đã bật kênh đó.
- Máy chủ có **cron** thì báo cả ngày. Không có cron thì chỉ chạy khi có người đang mở hệ thống: ra lệnh từ điện thoại rồi tắt trang thì nên thêm cron (**Quản trị → Chạy nền** có hướng dẫn).

## Chuẩn bị repo trên GitHub

1. Đưa repo skills lên GitHub, **nên để private**: issue chứa lệnh và câu trả lời của agent.
2. Cài Claude GitHub App cho repo: chạy `/install-github-app` trong Claude Code, hoặc cài ở [trang của app trên GitHub](https://github.com/apps/claude).
3. Repo skills đã có sẵn ba workflow trong `.github/workflows/`: `claude.yml`, `tm-sync.yml` và `tm-pull.yml`. Repo khác thì chép từ mục **Workflow mẫu cho repo skills** bên dưới.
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
- **Token GitHub**: fine-grained token tạo ở GitHub → **Settings → Developer settings → Fine-grained tokens**, chỉ chọn repo này, quyền **Issues: Read and write** và **Contents: Read** (để hệ thống kiểm workflow). Muốn tự đưa bản sửa trên web về repo thì thêm **Actions: Read and write**.

Token phải của **người có quyền ghi** vào repo: claude-code-action chỉ nhận lệnh từ người có quyền ghi. Issue và comment hiện dưới tên GitHub của người đó; chân mỗi tin ghi tên người gửi thật trên hệ thống. Hệ thống mã hoá token, không bao giờ hiện lại; đổi token thì dán token mới, để trống là giữ token cũ.

## Tự đưa bản sửa trên web về repo

Bật ở **Chat AI → Cấu hình GitHub** của repo skills: **Tự đưa bản sửa trên web về repo này**. Từ đó web và repo tự khớp nhau theo cả hai chiều.

1. Bạn sửa, thêm, xoá requirement, test case, AMB, RISK trên web.
2. Việc nền xem mỗi 5 phút. Bạn ngừng sửa được một lượt thì hệ thống gọi workflow `tm-pull.yml` của repo.
3. Workflow chạy `tm sync pull`, commit và push vào nhánh chính, rồi mới báo hệ thống là đã về. Push hỏng thì lần sau kéo lại, không mất bản sửa nào.

- Dòng sửa ở **cả web lẫn repo** thì để nguyên, không ghi đè bên nào. Cùng những mục đó gọi 3 lần chưa về thì hệ thống dừng và hiện cảnh báo; gộp tay rồi `tm sync push`.
- **Đưa về ngay** gọi workflow liền, không chờ.
- Nhánh chính có luật bảo vệ (bắt buộc qua PR) thì workflow không push thẳng được: cho phép `github-actions` bỏ qua luật đó, hoặc kéo tay bằng `tm sync pull`.
- Cần secret `TM_URL`, `TM_TOKEN` như bảng trên, và việc nền phải chạy (cron, hoặc có người mở hệ thống).

## Nối repo code

1. Cài Claude GitHub App và thêm secret `CLAUDE_CODE_OAUTH_TOKEN` hoặc `ANTHROPIC_API_KEY` cho repo đó, như repo skills. Không cần `TM_URL`.
2. Chép mục **Workflow mẫu cho repo code** vào `.github/workflows/claude.yml` trên nhánh mặc định.
3. **Settings → Actions → General → Workflow permissions**: bật **Allow GitHub Actions to create and approve pull requests**. Không bật thì test đạt vẫn báo về kèm link để bạn tự tạo PR.
4. Trong hệ thống: **Chat AI → Thêm repo code** (dự án chưa nối repo nào thì chọn **Loại repo: Repo code** ngay trên trang), token quyền **Issues: Read and write** và **Contents: Read** cho repo đó.

Claude tự chạy test liên quan khi làm. Sau đó workflow **chạy lại test ở job riêng**, không dựa vào lời agent:

| Kết quả | Trong hội thoại |
|---|---|
| Test đạt | Mở PR, trạng thái **Đã trả lời**, nút **Mở PR** |
| Test chưa đạt | Không mở PR, trạng thái **Test chưa đạt**, kèm 60 dòng cuối của log; trả lời để Claude sửa tiếp |
| Claude chỉ trả lời, không sửa mã | Không chạy test |

Workflow tự nhận cách chạy: Playwright, `composer test`, Maven, Gradle, `npm test`. Repo chạy khác thì đặt biến `TM_TEST_COMMAND` ở **Settings → Secrets and variables → Actions → Variables**, ví dụ `npm ci && npx playwright test --grep @Smoke`. Cần phiên bản PHP, Java riêng hay database thì thêm bước vào job `checks`.

Job `checks` chạy mã do agent viết nên **chỉ có quyền đọc và không có secret nào**. Test cần tài khoản thì dùng tài khoản thử, không đưa secret thật vào job này.

## Quyền và an toàn

- Ai trong dự án xem được test case thì xem được hội thoại. Gửi lệnh cần quyền **Ra lệnh cho AI làm trên repo (Chat AI)**: mặc định Project Manager, QA, BA có; Admin chỉnh ở **Quản trị → Vai trò và quyền**.
- Mọi lần nối repo, gửi lệnh, đóng hội thoại đều vào **Nhật ký hoạt động**, kèm nội dung lệnh.
- Lệnh có giá trị trông như mật khẩu, token bị chặn trước khi gửi lên GitHub.
- Server không giữ khoá AI, không chạy agent; chỉ mở issue, đọc comment và gọi workflow `tm-pull.yml` bằng token GitHub của dự án.

## Workflow mẫu cho repo skills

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

## Workflow mẫu cho repo code

Đặt ở `.github/workflows/claude.yml` của repo code:

```yaml
name: Claude

on:
  issues:
    types: [opened]
  issue_comment:
    types: [created]

permissions: {}

jobs:
  # 1. Claude sửa mã trên nhánh riêng, tự chạy test liên quan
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
    outputs:
      branch: ${{ steps.pushed.outputs.branch }}
      sha: ${{ steps.pushed.outputs.sha }}
      comment: ${{ steps.pushed.outputs.comment }}
    steps:
      - uses: actions/checkout@v6
        with:
          fetch-depth: 1

      - id: claude
        uses: anthropics/claude-code-action@v1
        with:
          claude_code_oauth_token: ${{ secrets.CLAUDE_CODE_OAUTH_TOKEN }}
          anthropic_api_key: ${{ secrets.ANTHROPIC_API_KEY }}
          claude_args: >-
            --allowedTools "Bash(npm ci),Bash(npm install),Bash(npm test:*),Bash(npm run:*),Bash(npx playwright:*),Bash(composer install:*),Bash(composer test:*),Bash(php artisan test:*),Bash(vendor/bin/phpunit:*),Bash(mvn:*),Bash(./gradlew:*)"
            --append-system-prompt "Run the tests related to your change before you finish. State the exact command and its result; never claim a test passed without running it. Do not weaken or delete tests to make them pass. Do not open a pull request: the workflow runs the tests again and opens it when they pass."

      - id: pushed
        name: Announce the test run
        if: steps.claude.outputs.branch_name != ''
        env:
          GH_TOKEN: ${{ github.token }}
          BRANCH: ${{ steps.claude.outputs.branch_name }}
          ISSUE: ${{ github.event.issue.number }}
        run: |
          sha=$(git ls-remote --heads origin "refs/heads/$BRANCH" | cut -f1)
          if [ -z "$sha" ] || [ "$sha" = "$GITHUB_SHA" ]; then
            echo "Claude không sửa mã: không có gì để test."
            exit 0
          fi
          comment=$(gh api "repos/$GITHUB_REPOSITORY/issues/$ISSUE/comments" --jq .id \
            -f body="<!-- tm-checks:running --> Đang chạy test trên nhánh \`$BRANCH\`…")
          {
            echo "branch=$BRANCH"
            echo "sha=$sha"
            echo "comment=$comment"
          } >> "$GITHUB_OUTPUT"

  # 2. Chạy lại test ở job riêng: mã do agent viết chạy ở đây nên job chỉ có quyền đọc, không có secret nào
  checks:
    needs: claude
    if: needs.claude.outputs.sha != ''
    runs-on: ubuntu-latest
    timeout-minutes: 30
    permissions:
      contents: read
    steps:
      - uses: actions/checkout@v6
        with:
          ref: ${{ needs.claude.outputs.sha }}
          persist-credentials: false

      - uses: actions/setup-node@v7
        if: hashFiles('package.json') != ''
        with:
          node-version: lts/*

      - name: Run tests
        env:
          TEST_COMMAND: ${{ vars.TM_TEST_COMMAND }}
        run: |
          set -o pipefail
          (
            set -e
            if [ -n "$TEST_COMMAND" ]; then
              bash -eo pipefail -c "$TEST_COMMAND"
            elif ls playwright.config.* > /dev/null 2>&1; then
              npm ci
              npx playwright install --with-deps
              npx playwright test
            elif [ -f composer.json ]; then
              composer install --no-interaction --no-progress
              composer test
            elif [ -f pom.xml ]; then
              mvn -B test
            elif [ -f gradlew ]; then
              bash ./gradlew test
            elif [ -f package.json ]; then
              npm ci
              npm test
            else
              echo "Không nhận ra cách chạy test: đặt biến TM_TEST_COMMAND ở Settings → Secrets and variables → Actions → Variables."
              exit 1
            fi
          ) 2>&1 | tee "$RUNNER_TEMP/test.log"

      - uses: actions/upload-artifact@v7
        if: always()
        with:
          name: test-log
          path: ${{ runner.temp }}/test.log
          if-no-files-found: ignore
          retention-days: 7

  # 3. Test đạt thì mở PR; chưa đạt thì gửi đoạn cuối log về hội thoại
  report:
    needs: [claude, checks]
    if: always() && needs.claude.outputs.sha != ''
    runs-on: ubuntu-latest
    timeout-minutes: 5
    permissions:
      contents: read
      issues: write
      pull-requests: write
    steps:
      - uses: actions/download-artifact@v8
        continue-on-error: true
        with:
          name: test-log

      - name: Open the pull request or report the failure
        env:
          GH_TOKEN: ${{ github.token }}
          RESULT: ${{ needs.checks.result }}
          BRANCH: ${{ needs.claude.outputs.branch }}
          COMMENT: ${{ needs.claude.outputs.comment }}
          BASE: ${{ github.event.repository.default_branch }}
          TITLE: ${{ github.event.issue.title }}
          ISSUE: ${{ github.event.issue.number }}
        run: |
          run="$GITHUB_SERVER_URL/$GITHUB_REPOSITORY/actions/runs/$GITHUB_RUN_ID"
          if [ "$RESULT" = success ]; then
            if pr=$(gh pr create --repo "$GITHUB_REPOSITORY" --base "$BASE" --head "$BRANCH" --title "$TITLE" --body "Từ hội thoại #$ISSUE. Test đạt: $run"); then
              printf '<!-- tm-checks:pass --> **Test đạt**, đã mở PR: %s\n\n[Nhật ký chạy test](%s)\n' "$pr" "$run" > body.md
            else
              printf '<!-- tm-checks:pass --> **Test đạt**, nhưng workflow chưa được phép mở PR. [Tạo PR](%s/%s/compare/%s...%s?expand=1)\n\n[Nhật ký chạy test](%s)\n' "$GITHUB_SERVER_URL" "$GITHUB_REPOSITORY" "$BASE" "$BRANCH" "$run" > body.md
            fi
          else
            {
              printf '<!-- tm-checks:fail --> **Test chưa đạt**, chưa mở PR. [Nhật ký chạy test](%s)\n\n```text\n' "$run"
              # bỏ màu của terminal và dấu ` để log không thoát ra khỏi khung
              tail -n 60 test.log 2> /dev/null | sed 's/\x1b\[[0-9;]*[A-Za-z]//g' | tr -d '`' | tail -c 6000
              printf '\n```\n'
            } > body.md
          fi
          gh api -X PATCH "repos/$GITHUB_REPOSITORY/issues/comments/$COMMENT" -F body=@body.md > /dev/null
```

## Khi agent không trả lời

| Dấu hiệu | Cách sửa |
|---|---|
| Trạng thái **Chưa thấy trả lời** sau vài phút | Mở tab **Actions** của repo: workflow `Claude` có chạy không, lỗi ở bước nào |
| Workflow không chạy | Kiểm tra `claude.yml` nằm trên nhánh mặc định, Actions đang bật, tin có `@claude` |
| Bước Claude báo thiếu khoá | Thêm secret `CLAUDE_CODE_OAUTH_TOKEN` hoặc `ANTHROPIC_API_KEY` |
| Bước Claude báo không có quyền | Cài Claude GitHub App cho repo; người sở hữu token phải có quyền ghi |
| Bước đẩy về báo lỗi kết nối | `TM_URL` phải mở được từ Internet; máy chạy hệ thống ở `localhost` thì GitHub không gọi tới được |
| Bản sửa trên web không về repo | Đọc lý do ở dòng của repo trên trang Chat AI; hay gặp nhất là token thiếu quyền **Actions: Read and write** hoặc secret `TM_URL` trỏ địa chỉ cũ |
| Trang báo token GitHub sai | Token hết hạn hoặc bị thu hồi: Project Manager dán token mới ở **Cấu hình GitHub** |
