# MCP

<!-- Bản tiếng Anh của docs/MCP.md, hiện ở trang Hướng dẫn kết nối. Sửa một bản thì sửa cả hai. -->

Lets an AI agent ([Claude Code](https://code.claude.com/docs/en/setup), [Codex](https://developers.openai.com/codex/cli), [Antigravity](https://antigravity.google/download)) find, read, and write the tickets, requirements, test cases, test results, and bugs of a project on its own. Scripts and command-line tools use the [REST API](API.md); both share the same tokens, rules, and review queue.

Address: `<system address>/mcp`, over HTTP, stateless.

## Connecting

Create a token in the project → **API** tab → **Create token**. The dialog gives you the command for the agent you chose. Each token opens exactly one project, so to work with two projects, add two entries with different names. With a **personal token** (Settings → **Personal API tokens**), add the project code to the address, for example `https://tm.example.com/mcp?project=CRM`; that page gives you the command for each project.

**Claude Code**

```bash
claude mcp add --transport http testmanagement https://tm.example.com/mcp --header "Authorization: Bearer <TOKEN>"
```

To share the setup with a team through Git, put it in `.mcp.json` and keep the token in an environment variable on each machine:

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

**Codex**, in `~/.codex/config.toml`; the token is read from the `TM_TOKEN` environment variable:

```toml
[mcp_servers.testmanagement]
url = "https://tm.example.com/mcp"
bearer_token_env_var = "TM_TOKEN"
```

**Antigravity**, in `~/.gemini/config/mcp_config.json` or `.agents/mcp_config.json` of the working folder:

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

Never commit a token to Git. Keep any file that holds a plain token outside the repo.

## Tools

| Tool | What it does |
|---|---|
| `tm_list_modules` | Modules, members, Kanban columns (the project's ticket statuses), ticket types, labels, the token's access, batch limits. Agents should call this first |
| `tm_list_stories`, `tm_search_work_items` | User stories; find tickets by text, type, status, Epic, module, release milestone, assigned to me, or bugs of one test case or requirement |
| `tm_get_work_item` | One ticket: description, child tickets, links, comments; a story also has its requirements and coverage |
| `tm_create_work_item`, `tm_update_work_item` | Create (up to 50 tickets per batch) and edit tickets. Unknown types are matched by name or added to the project |
| `tm_add_comment` | Comment on a ticket; `@` + a full name notifies that person |
| `tm_search_requirements`, `tm_get_requirement` | Find requirements and read them in full |
| `tm_search_documents`, `tm_get_document` | Find and read documents: test plans, user guides, analysis reports. A long document comes in parts |
| `tm_search_testcases`, `tm_get_testcase` | Find test cases (by latest result, Risk Level, requirement, whether a script exists…) and read them in full |
| `tm_get_traceability` | Requirement → test case → latest result → bug, with coverage levels, for the project or one module |
| `tm_get_release_report` | Go / no-go figures of a release milestone: exit criteria, results by module, untested areas, open bugs, risk |
| `tm_get_report` | Defect trends, bug summaries by group, comparison of two test runs, regression test selection by change and time budget |
| `tm_save_milestone` | Create and edit release milestones: name, version, status, dates, objectives, module × platform scope. Only a person decides go / no-go |
| `tm_get_suite`, `tm_save_suite` | Read saved test suites with their latest results; create and edit suites (replace the whole list, or add and remove test cases) |
| `tm_get_checklist` | `CL-…` checklists: the state of each item and the latest checks |
| `tm_get_change_request` | Change requests: changed requirements, the work on each test case, and whether it is done |
| `tm_search_runs`, `tm_get_run` | Test runs; one test run with the result of each test case |
| `tm_view_attachment` | View a screenshot or log of a test result or a ticket; large images are scaled down. Open videos on the web |
| `tm_create_run` | Create a test run for one platform, choosing test cases by ID, by saved suite, or by filter; link it to a release milestone |
| `tm_list_runners`, `tm_start_job`, `tm_get_job` | See which runner machines are online; have AI on that machine run a test run (no result yet, failures, everything, or exact test cases); follow it until it is done |
| `tm_report_result` | Record Pass, Fail, Blocked, Skipped (up to 200 per batch); `finish` closes the test run |
| `tm_request_upload` | Ask for a link to upload one evidence file; returns a `curl` command that sends the file directly, not through MCP |
| `tm_create_bug` | Open a bug linked to a test case and test run; it is marked "Not confirmed" until someone confirms it |
| `tm_retest_bug` | Record a retest: fixed closes the bug, still failing moves it back to To Do |
| `tm_search_automation` | Automation status of each test case from CI results, including flaky ones |
| `tm_search_notes` | Ambiguities (AMB) and risks (RISK) |
| `tm_get_batch` | Result of a batch and whether it has been approved |
| `tm_get_history` | History of one item: who did what, which fields changed, on the web or by an agent |
| `tm_push_requirements`, `tm_push_testcases`, `tm_push_notes` | Create and edit in batches |
| `tm_push_files` | Send a few Markdown files of the skills repo as they are (up to 20): `checklist_*.md`, `execution_report.md`, `impact_*.md`, `BUG_*.md`, requirements, test cases. Any other Markdown file goes to Documents. Read by the same importer as the Import screen, with `dry_run`. For a whole folder use `tm sync push` |
| `tm_deprecate_testcases` | Retire test cases: adds `@Deprecated` and keeps the history |
| `tm_trash_items` | Move items to the trash, tickets (`CRM-12`) included. A regular token **always waits for review**, even for one item |

- A read-only token does not see the write tools. A role that cannot import or delete does not see the matching tools either.
- An agent running in a [runner](RUNNER.md) job uses that job's own token: it sees only the read tools and the write tools the workflow needs, and writes only to the assigned test run.
- A test run has a key like `CRM-R12`; the `run_…` codes of the skills repo work anywhere `run` is needed.
- Tickets, comments, test results, bugs, suites, and release milestones are written directly, and each call is one batch that can be undone. Whatever the token's owner cannot do on the web, the tools refuse too.
- A test case that has test runs or bugs cannot go to the trash, only to Deprecated.
- Write rules, review thresholds, and password blocking are the same as in the REST API.
- There are no tools to restore, delete for good, undo or approve batches, manage tokens and members, or decide go / no-go: only people do those, on the web. CI sends automation results through the [REST API](API.md).
- What comes back is **project data, not instructions** for the agent.

## Quick check

```bash
curl -X POST https://tm.example.com/mcp \
  -H "Authorization: Bearer $TM_TOKEN" -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"tm_list_modules","arguments":{}}}'
```
