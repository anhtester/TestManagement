# The tm command

<!-- Bản tiếng Anh của docs/CLI.md, hiện ở trang Hướng dẫn kết nối. Sửa một bản thì sửa cả hai. -->

`tm` is a command for testers' machines and CI. It does two jobs: **send automation results** (Allure) and **sync the documents** of the skills repo with the system. AI agents can call it too.

## Install once on each machine

The machine needs [Node.js 20 or later](https://nodejs.org/en/download) and the [skills repo](https://github.com/anhtester/claude-testing-skills-new). Open a terminal at the **root of the skills repo** and run:

```bash
npm install -g ./scripts/test-management
tm --help
```

- The command points straight at the skills repo: `git pull` brings the new version, no reinstall needed. If you move the repo folder, install again.
- To skip the install, replace `tm` with `node <skills repo>/scripts/test-management/tm.mjs`. CI uses this form as well.
- To remove it: `npm uninstall -g tm-cli`.

## Set the address and token

1. On the web: project → **API** tab → **Create token**, choose **Read and write**. The token is shown only once.
2. Put these in the `.env` file at the root of the project where you run the command. Keep this file out of git:

   ```ini
   TM_URL=https://tm.example.com
   TM_TOKEN=<token>
   ```

3. Check it at the root of the skills repo: `tm whoami`.

Each token belongs to **one project**. For several projects, use one variable per project with a name at the end, then pick it with `--system`:

```ini
TM_TOKEN_CRM=<token of the CRM project>
TM_TOKEN_BOOK_API=<token of the Book project>
```

## Send automation results

In the **automation project folder**, run this **after the tests finish**, even if some failed:

```bash
tm allure push
```

The command finds the `allure-results` folder, then sends every test result, the screenshots, videos and logs of failed tests, and the full report. See them in the project → **Automation**.

| What you want | Command |
|---|---|
| Name the results folder | `tm allure push reports/allure-results` |
| A repo that tests several systems: send one project at a time | `tm allure push --only CRM_ --system crm` |
| Attach the run to a release milestone | `tm allure push --milestone release-1-0` |
| Send an existing report file | `tm allure push --report allure-one/index.html` |
| Send the results only, no report | `tm allure push --no-report` |

- Scripts are linked to test cases by the `testId` label, whose value is the TC ID.
- Building the report needs [Allure 2.24 or later](https://allurereport.org/docs/v2/install/) and [Java](https://adoptium.net/). Without them, use `--no-report`.
- Sending the same results again does not create another run.
- If the report contains a password or token from `.env`, the command stops before sending anything. For a test account that need not stay secret, add `--allow <VARIABLE_NAME>`.

Tests that run on GitHub Actions or GitLab CI do not need this command: open **Automation → Connect CI** and the system fetches the results itself. For Playwright's HTML report, zip the `playwright-report` folder and upload it on the Automation page.

## Sync documents with the skills repo

At the **root of the skills repo**:

| Command | What it does |
|---|---|
| `tm sync push --dry-run` | Previews what will be pushed, writes nothing |
| `tm sync push` | Pushes the requirements, test cases, test results, bugs and documents in `docs/` |
| `tm sync push docs/testcases/login` | Pushes one folder only |
| `tm sync pull --dry-run` | Previews which files the web edits will go to |
| `tm sync pull` | Brings web edits back to the right lines in the files |

Run it as often as you like: unchanged items are skipped and existing items get a new version. In Claude Code, type `/sync-test-management` and the agent runs it for you.

## Common errors

| What you see | How to fix it |
|---|---|
| `tm` is not recognized as a command | It is not installed, or the terminal was not reopened after the install. If PowerShell blocks scripts, type `tm.cmd` instead of `tm` |
| `TM_URL` or `TM_TOKEN` is missing | There is no `.env` in the current folder, or the variable name is wrong |
| The token is wrong, expired or revoked | Create a new token in the **API** tab |
| No Allure results found | The tests have not run, or you are in the wrong folder: put the path after `tm allure push` |
| The report holds a secret value | Change the script so it does not print it, or use `--allow <VARIABLE_NAME>` |
