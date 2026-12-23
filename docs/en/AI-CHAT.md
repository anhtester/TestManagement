# AI chat

<!-- English version of docs/AI-CHAT.md, shown on the in-app Guides page. Change both together. -->

Give Claude Code work on the skills repo straight from the system: write or fix test cases, review requirements, write bug reports. The agent **does not run on the server**: it runs on the skills repo's GitHub Actions, with an AI key kept in GitHub Secrets.

## How it works

| Step | Where | What happens |
|---|---|---|
| 1 | System | You type a command in the project → **AI chat**. The first message opens an issue, later ones become comments, all starting with `@claude` |
| 2 | GitHub Actions | The `claude.yml` workflow runs Claude Code: it reads the repo, edits `docs/`, pushes a `claude/…` branch and answers with a comment |
| 3 | GitHub Actions | With the `TM_URL` secret set, the workflow runs `tm sync push` on that branch: the result arrives in the system as one import batch |
| 4 | System | The AI chat page reads new comments by itself; **Create PR** / **Open PR** take you to GitHub to review and merge |
| 5 | System | When the agent is done, **the people who sent the command are told** on the bell and by email, Telegram, Slack; the page does not have to be open |

Batches pushed by the agent show up under **Import** and can be undone as a whole like any other batch. The PR is where content is reviewed before it reaches the main branch; once merged, the `tm-sync.yml` workflow pushes the main branch's `docs/` again (content already there reports "unchanged").

## Being told when the agent is done

The `chat:poll` background task reads waiting chats every minute. Each command is reported once, as one of three kinds: finished, reported an error, or no answer after 90 minutes (the reason is in the **Activity log**).

- Pick the channels in **Settings → Notifications**, row **AI chat replies**. Email, Telegram and Slack are sent only when an Admin has turned that channel on.
- With **cron** on the server you are told around the clock. Without cron it only runs while someone has the system open: if you send commands from a phone and close the page, add cron (**Administration → Background tasks** shows how).

## Prepare the repo on GitHub

1. Put the skills repo on GitHub, **preferably private**: issues hold the commands and the agent's answers.
2. Install the Claude GitHub App on the repo: run `/install-github-app` in Claude Code, or install it from `https://github.com/apps/claude`.
3. The skills repo already has two workflows in `.github/workflows/`: `claude.yml` and `tm-sync.yml`. For another repo, copy them from **Workflow template** below.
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
- **GitHub token**: a fine-grained token from GitHub → **Settings → Developer settings → Fine-grained tokens**, for this repo only, with **Issues: Read and write** and **Contents: Read** (so the system can check the workflow).

The token must belong to **someone with write access** to the repo: claude-code-action only takes commands from people with write access. Issues and comments appear under that person's GitHub name; the footer of each message names the real sender in the system. The token is encrypted and never shown again; to change it paste a new one, leave the field empty to keep the current one.

## Permissions and safety

- Anyone in the project who can see test cases can read the chats. Sending commands needs the **Give the AI work on the skills repo** permission: Project Manager, QA and BA have it by default; an Admin changes it in **Administration → Roles and permissions**.
- Connecting a repo, sending a command and closing a chat all go to the **Activity log**, with the command text.
- Commands with values that look like passwords or tokens are blocked before they reach GitHub.
- The server holds no AI key and runs no agent; it only opens issues and reads comments with the project's GitHub token.

## Workflow template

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

## When the agent does not answer

| Symptom | Fix |
|---|---|
| Status **No reply yet** after a few minutes | Open the repo's **Actions** tab: did the `Claude` workflow run, and which step failed |
| The workflow does not run | Check that `claude.yml` is on the default branch, Actions are enabled, and the message has `@claude` |
| The Claude step says a key is missing | Add the `CLAUDE_CODE_OAUTH_TOKEN` or `ANTHROPIC_API_KEY` secret |
| The Claude step says it has no permission | Install the Claude GitHub App on the repo; the token owner needs write access |
| The push-back step cannot connect | `TM_URL` must be reachable from the Internet; a system running on `localhost` cannot be reached from GitHub |
| The page says the GitHub token is wrong | The token expired or was revoked: a Project Manager pastes a new one in **GitHub settings** |
