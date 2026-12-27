# AI chat

<!-- English version of docs/AI-CHAT.md, shown on the in-app Guides page. Change both together. -->

Give Claude Code work on a GitHub repo straight from the system. The agent **does not run on the server**: it runs on the repo's GitHub Actions, with an AI key kept in GitHub Secrets. Each project can connect:

- **One skills repo**: write or fix test cases, review requirements, write bug reports; results come into the system, and web edits go back to the repo by themselves.
- **Several code repos** (application, automation): fix bugs, write scripts; a PR is opened only when the tests pass.

## How it works

| Step | Where | What happens |
|---|---|---|
| 1 | System | You type a command in the project → **AI chat**; with several repos, pick the one to work on. The first message opens an issue, later ones become comments, all starting with `@claude` |
| 2 | GitHub Actions | The `claude.yml` workflow runs Claude Code: it reads the repo, pushes a `claude/…` branch and answers with a comment |
| 3 | GitHub Actions | On the skills repo with the `TM_URL` secret set, the workflow runs `tm sync push` on that branch: the result arrives in the system as one import batch |
| 4 | System | The AI chat page reads new comments by itself; **Create PR** / **Open PR** take you to GitHub to review and merge |
| 5 | System | When the agent is done, **the people who sent the command are told** on the bell and by email, Telegram, Slack; the page does not have to be open |

Batches pushed by the agent show up under **Import** and can be undone as a whole like any other batch. The PR is where content is reviewed before it reaches the main branch; once merged, the `tm-sync.yml` workflow pushes the main branch's `docs/` again (content already there reports "unchanged").

## Being told when the agent is done

The `chat:poll` background task reads waiting chats every minute. Each command is reported once, as one of four kinds: finished, finished but the tests do not pass (code repos), reported an error, or no answer after 90 minutes (the reason is in the **Activity log**).

- Pick the channels in **Settings → Notifications**, row **AI chat replies**. Email, Telegram and Slack are sent only when an Admin has turned that channel on.
- With **cron** on the server you are told around the clock. Without cron it only runs while someone has the system open: if you send commands from a phone and close the page, add cron (**Administration → Background tasks** shows how).

## Prepare the repo on GitHub

1. Put the skills repo on GitHub, **preferably private**: issues hold the commands and the agent's answers.
2. Install the Claude GitHub App on the repo: run `/install-github-app` in Claude Code, or install it from [the app's GitHub page](https://github.com/apps/claude).
3. The skills repo already has three workflows in `.github/workflows/`: `claude.yml`, `tm-sync.yml` and `tm-pull.yml`. For another repo, copy them from **Workflow template for the skills repo** below.
4. In the repo's **Settings → Secrets and variables → Actions**, add these secrets:

| Secret | Required | Content |
|---|---|---|
| `CLAUDE_CODE_OAUTH_TOKEN` | One of the two | Created with `claude setup-token` on a machine signed in to Claude Code |
| `ANTHROPIC_API_KEY` | One of the two | An API key from the Claude Console, if you do not use a Claude plan |
| `TM_URL` | No | The system address, for example `https://tm.example.com`. It must be reachable from the Internet; without it the push-back step is skipped |
| `TM_TOKEN` | With `TM_URL` | A project token (project → **API**) for the root `docs/` folder |
| `TM_TOKEN_BOOK_API` | No | Token for the `docs/_book-api/` system; for other systems add a secret and a matching line in the workflow |

## Connect the project to the repo

A Project Manager opens the project → **AI chat** and fills in:

- **GitHub repo**: as `owner/repo-name`, or paste the repo address.
- **Base branch**: leave empty to use the default branch.
- **GitHub token**: a fine-grained token from GitHub → **Settings → Developer settings → Fine-grained tokens**, for this repo only, with **Issues: Read and write** and **Contents: Read** (so the system can check the workflow). To send web edits to the repo by themselves, add **Actions: Read and write**.

The token must belong to **someone with write access** to the repo: claude-code-action only takes commands from people with write access. Issues and comments appear under that person's GitHub name; the footer of each message names the real sender in the system. The token is encrypted and never shown again; to change it paste a new one, leave the field empty to keep the current one.

## Send web edits to the repo automatically

Turn it on in **AI chat → GitHub settings** of the skills repo: **Send web edits to this repo automatically**. From then on the web and the repo match in both directions.

1. You edit, add or delete requirements, test cases, AMB and RISK items on the web.
2. A background task looks every 5 minutes. Once you have stopped editing for one round, the system starts the repo's `tm-pull.yml` workflow.
3. The workflow runs `tm sync pull`, commits and pushes to the main branch, and only then tells the system the items have arrived. If the push fails they are pulled again next time; no edit is lost.

- Rows edited **both on the web and in the repo** are left alone; neither side is overwritten. When the same items have not arrived after 3 tries, the system stops and shows a warning; merge by hand, then `tm sync push`.
- **Send now** starts the workflow right away.
- If the main branch is protected (PR required), the workflow cannot push to it: allow `github-actions` to bypass that rule, or pull by hand with `tm sync pull`.
- It needs the `TM_URL` and `TM_TOKEN` secrets from the table above, and background tasks must run (cron, or someone with the system open).

## Connect a code repo

1. Install the Claude GitHub App and add the `CLAUDE_CODE_OAUTH_TOKEN` or `ANTHROPIC_API_KEY` secret on that repo, as for the skills repo. `TM_URL` is not needed.
2. Copy **Workflow template for code repos** into `.github/workflows/claude.yml` on the default branch.
3. **Settings → Actions → General → Workflow permissions**: turn on **Allow GitHub Actions to create and approve pull requests**. Without it, passing tests are still reported, with a link for you to create the PR.
4. In the system: **AI chat → Add code repo** (with no repo connected yet, pick **Repo type: Code repo** on that page), with a token that has **Issues: Read and write** and **Contents: Read** on that repo.

Claude runs the related tests while it works. The workflow then **runs the tests again in a separate job**, without relying on what the agent says:

| Result | In the conversation |
|---|---|
| Tests pass | The PR is opened, status **Answered**, button **Open PR** |
| Tests do not pass | No PR, status **Tests not passing**, with the last 60 lines of the log; reply to have Claude continue |
| Claude only answered, no code changed | No tests are run |

The workflow works out how to run them: Playwright, `composer test`, Maven, Gradle, `npm test`. If your repo differs, set the `TM_TEST_COMMAND` variable in **Settings → Secrets and variables → Actions → Variables**, for example `npm ci && npx playwright test --grep @Smoke`. If you need a specific PHP or Java version, or a database, add steps to the `checks` job.

The `checks` job runs code written by the agent, so it **is read-only and has no secrets**. Tests that need an account should use a test account; do not put real secrets in this job.

## Permissions and safety

- Anyone in the project who can see test cases can read the chats. Sending commands needs the **Give the AI work on a repo (AI chat)** permission: Project Manager, QA and BA have it by default; an Admin changes it in **Administration → Roles and permissions**.
- Connecting a repo, sending a command and closing a chat all go to the **Activity log**, with the command text.
- Commands with values that look like passwords or tokens are blocked before they reach GitHub.
- The server holds no AI key and runs no agent; it only opens issues, reads comments and starts the `tm-pull.yml` workflow with the project's GitHub token.

## Workflow template for the skills repo

Put this in `.github/workflows/claude.yml` of the skills repo:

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

## Workflow template for code repos

Put this in `.github/workflows/claude.yml` of the code repo:

```yaml
name: Claude

on:
  issues:
    types: [opened]
  issue_comment:
    types: [created]

permissions: {}

jobs:
  # 1. Claude changes the code on its own branch and runs the related tests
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
            echo "Claude did not change the code: nothing to test."
            exit 0
          fi
          comment=$(gh api "repos/$GITHUB_REPOSITORY/issues/$ISSUE/comments" --jq .id \
            -f body="<!-- tm-checks:running --> Running the tests on branch \`$BRANCH\`…")
          {
            echo "branch=$BRANCH"
            echo "sha=$sha"
            echo "comment=$comment"
          } >> "$GITHUB_OUTPUT"

  # 2. Run the tests again in a separate job: agent-written code runs here, so the job is read-only and has no secrets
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
              echo "Cannot tell how to run the tests: set the TM_TEST_COMMAND variable in Settings → Secrets and variables → Actions → Variables."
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

  # 3. Tests pass: open the PR. Tests fail: send the end of the log back to the conversation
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
            if pr=$(gh pr create --repo "$GITHUB_REPOSITORY" --base "$BASE" --head "$BRANCH" --title "$TITLE" --body "From conversation #$ISSUE. Tests pass: $run"); then
              printf '<!-- tm-checks:pass --> **Tests pass**, PR opened: %s\n\n[Test log](%s)\n' "$pr" "$run" > body.md
            else
              printf '<!-- tm-checks:pass --> **Tests pass**, but the workflow is not allowed to open a PR. [Create PR](%s/%s/compare/%s...%s?expand=1)\n\n[Test log](%s)\n' "$GITHUB_SERVER_URL" "$GITHUB_REPOSITORY" "$BASE" "$BRANCH" "$run" > body.md
            fi
          else
            {
              printf '<!-- tm-checks:fail --> **Tests not passing**, no PR opened. [Test log](%s)\n\n```text\n' "$run"
              # drop terminal colours and backticks so the log cannot break out of its block
              tail -n 60 test.log 2> /dev/null | sed 's/\x1b\[[0-9;]*[A-Za-z]//g' | tr -d '`' | tail -c 6000
              printf '\n```\n'
            } > body.md
          fi
          gh api -X PATCH "repos/$GITHUB_REPOSITORY/issues/comments/$COMMENT" -F body=@body.md > /dev/null
```

## When the agent does not answer

| Symptom | Fix |
|---|---|
| Status **No reply yet** after a few minutes | Open the repo's **Actions** tab: did the `Claude` workflow run, and which step failed |
| The workflow does not run | Check that `claude.yml` is on the default branch, Actions are enabled, and the message has `@claude` |
| The Claude step says a key is missing | Add the `CLAUDE_CODE_OAUTH_TOKEN` or `ANTHROPIC_API_KEY` secret |
| The Claude step says it has no permission | Install the Claude GitHub App on the repo; the token owner needs write access |
| The push-back step cannot connect | `TM_URL` must be reachable from the Internet; a system running on `localhost` cannot be reached from GitHub |
| Web edits do not reach the repo | Read the reason on the repo's line on the AI chat page; most often the token lacks **Actions: Read and write** or the `TM_URL` secret points to an old address |
| The page says the GitHub token is wrong | The token expired or was revoked: a Project Manager pastes a new one in **GitHub settings** |
