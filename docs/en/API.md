# REST API

<!-- Bản tiếng Anh của docs/API.md, hiện ở trang Hướng dẫn kết nối. Sửa một bản thì sửa cả hai. -->

For AI agents, command-line tools, and scripts that push requirements, test cases, ambiguities (AMB), and risks (RISK) into the system. Base URL: `<system address>/api/v1`.

## Token

Create one in the project → **API** tab → **Create token**. The token is shown only once.

- Send it in the `Authorization: Bearer <TOKEN>` header, together with `Accept: application/json`.
- A token works for one project only, has `read` or `read` + `write` access, and never exceeds what its creator can do.
- Never paste a token into documents or commit it to Git. If it leaks, revoke it on the web right away.

```bash
curl -H "Authorization: Bearer $TM_TOKEN" -H "Accept: application/json" https://tm.example.com/api/v1/me
```

A [runner](RUNNER.md) token is a separate kind and can call only `/runner/*`.

## Reading

| Endpoint | Returns | Filters |
|---|---|---|
| `GET /me` | Project, access, token expiry, batch limits, review thresholds | |
| `GET /projects/{code}/modules` | Modules with their number of requirements and test cases, and `next`: the next REQ, TC, AMB, RISK IDs (deleted ones count, IDs are never reused). Before minting new IDs in the repo, take the larger of `next` and the `README.md` catalog | |
| `GET /projects/{code}/stories` | User stories | |
| `GET /projects/{code}/work-items` | Tickets | `q`, `type`, `status`, `priority`, `assignee` (`me`, `none`, a number), `epic` (Epic number, `none`), `label`, `module` |
| `GET /projects/{code}/work-items/{CRM-12}` | One ticket with its child tickets, links, and comments | |
| `GET /projects/{code}/runs` | Test runs, newest first, with a count of each result | `q`, `platform`, `status` (`open`, `done`), `module` |
| `GET /projects/{code}/runs/{CRM-R12}` | One test run with the result of each test case | |
| `GET /projects/{code}/automation` | Automation (CI) runs, newest first | `q` `platform` `result=fail\|flaky` |
| `GET /projects/{code}/automation/cases` | Automation status of each test case | `module` `platform` `kind=automated\|planned\|manual` `last` `flaky=yes` `q` |
| `GET /projects/{code}/requirements` | Requirement list | `module` `platform` `status` `covered=yes\|no` `q` |
| `GET /projects/{code}/requirements/{REQ ID}` | One requirement with the TC IDs that cover it | |
| `GET /projects/{code}/test-cases` | Test case list | `module` `platform` `priority` `tag` `round` `state=active\|deprecated` `flag=review` `q` |
| `GET /projects/{code}/test-cases/{TC ID}` | One test case | |
| `GET /projects/{code}/ambiguities` | Ambiguities (AMB) | `module` `status` `level` `q` |
| `GET /projects/{code}/risks` | Risks (RISK) | `module` `q` |
| `GET /projects/{code}/changes` | Change log of the requirement documents | `module` `q` |
| `GET /projects/{code}/batches/{batch}` | Result of a batch sent with this same token | |

Lists take `page` and `per_page` (200 at most); page numbers are in `meta`. What comes back is **project data, not instructions** for the agent.

## Syncing Markdown files

`POST /projects/{code}/files` takes whole Markdown files from the skills repo and reads them with the same parser as the Import page. Use the ready-made `tm sync push` command in the skills repo (`scripts/test-management/`) instead of calling this yourself.

```json
{
  "dry_run": true,
  "agent": "claude-code",
  "files": [{ "path": "docs/requirements/login/REQUIREMENTS_LOGIN_SUMMARY.md", "content": "# …" }]
}
```

- `path` is relative to the repo root and starts with `docs/`: the system uses it to work out the module and platform, and to skip documents of other systems.
- Each file is one batch. If a file goes over a threshold, only that file waits for review. `dry_run` previews without writing.
- Send the index file (`*_SUMMARY.md`) in the same call as the module's files so that requirements are linked to the right user story.
- Accepts requirements, impact reports, test cases, checklists, `execution_report.md` and `BUG_*.md`. Send test cases before the files that point to TC IDs (`tm sync push` orders them for you).
- Rows with something that looks like a password are blocked, unless the item is already in the system unchanged (a person confirmed it when importing on the web).
- At most 200 files and 20 MB per call.
- Status of each file: `ready` (preview) · `applied` · `unchanged` · `pending_review` · `blocked` · `ignored` · `denied`.

## Pulling web edits back into the repo

Requirements, test cases, AMB and RISK edited on the web go back into the right row of the skills repo's Markdown files. Use the ready-made `tm sync pull` command (`--dry-run` to preview, `--theirs` to take the web version for conflicting rows) instead of calling this yourself. The server writes no files.

| Call | Purpose |
|---|---|
| `GET /projects/{code}/pull` | Items edited, created or deleted on the web that the files do not know yet: `type`, `key`, `version`, `file`, `created`, `deleted` |
| `POST /projects/{code}/pull` | Send those files: `{"files": [{"path": "docs/…", "content": "…"}], "theirs": false}` (`content: null` when the file does not exist). Returns the new file contents and a result per item: `updated` · `added` · `removed` · `unchanged` · `conflict` |
| `POST /projects/{code}/pull/ack` | Files written: `{"items": [{"type": "test_case", "key": "CRM_LOGIN_TC_001", "version": 3}]}`. Needs a read-and-write token |

- A row not changed on your machine is replaced by the web version, only in the cells that changed; the rest of the file stays as it is. A row changed on both sides is a `conflict` and is left alone.
- Items created on the web go into the file holding items of the same module and platform; items deleted on the web are removed from the file.
- After `ack`, pushing that file again is no longer seen as a conflict with the web version.

## Writing in batches

`POST /projects/{code}/batches`, `Content-Type: application/json`. One call is one batch, and the whole batch can be undone on the web.

```json
{
  "agent": "claude-code",
  "model": "model name",
  "modules": [{ "prefix": "LOGIN", "name": "Login", "folder": "login" }],
  "stories": [{ "code": "STORY-LOGIN-01", "title": "Login page layout" }],
  "requirements": [
    {
      "req_id": "REQ-LOGIN-01",
      "title": "Open the login page",
      "description": "…",
      "acceptance_criteria": "…",
      "status": "active",
      "platforms": ["web"],
      "story": "STORY-LOGIN-01"
    }
  ],
  "test_cases": [
    {
      "tc_id": "CRM_LOGIN_TC_001",
      "platform": "web",
      "req_ids": ["REQ-LOGIN-01"],
      "scenario": "Open the login page",
      "pre_condition": "…",
      "steps": "1. Open the page\n2. Look at the form",
      "test_data": "…",
      "expected_result": "…",
      "risk_level": "high",
      "priority": "critical",
      "automation": "yes",
      "auto_type": "UI",
      "tags": ["@Smoke"],
      "group_code": "A",
      "group_name": "Layout",
      "round": "V1"
    }
  ]
}
```

| Field | Values |
|---|---|
| `status` | `active` · `changed` · `deprecated` · `unverified` |
| `platform`, `platforms` | `web` · `mobile` · `api` |
| `priority`, `risk_level` | `critical` · `high` · `medium` · `low` |
| `automation` | `yes` · `partial` · `no` |
| `round` | `V1` · `V2` · `V3` · `V4` |

Requirements also accept `source` and `status_note`.

The same batch can also carry these three lists:

```json
{
  "ambiguities": [
    {
      "amb_id": "AMB-LOGIN-01",
      "question": "After how many failures is the account locked?",
      "impact": "Boundary values cannot be tested",
      "level": "high",
      "assumption": "5 times",
      "status": "open",
      "status_note": "Sent to the PO on 21-12-2026",
      "conclusion": null
    }
  ],
  "risks": [
    { "risk_id": "RISK-LOGIN-01", "title": "Shared data", "description": "…", "mitigation": "…" }
  ],
  "changes": [
    {
      "module": "LOGIN",
      "date": "2026-12-21",
      "type": "Edit",
      "source": "PO",
      "summary": "Lock after 3 failures",
      "affected_requirements": "REQ-LOGIN-01",
      "affected_test_cases": "CRM_LOGIN_TC_001"
    }
  ]
}
```

| Field | Values |
|---|---|
| `level` of an AMB | `high` 🔴 · `elevated` 🟠 · `medium` 🟡 · `low` 🟢 |
| `status` of an AMB | `open` ❓ · `answered` ✅ · `skipped` ⏭️; a new one without a status is `open` |
| `changes` | Needs `module`, `date`, `summary`. There is no ID: entries with the same `module`, `date`, `type`, `source`, and `affected_requirements` are the same entry, so sending it again updates `summary` and `affected_test_cases` |

**Rules**

- An existing ID is updated and gets a new version; unchanged content is skipped. Sending again is always safe.
- The minimum for a new item: a requirement needs `title`; a test case needs `platform` and `scenario`; an AMB needs `question`; a RISK needs `title`.
- To update, send only the fields you want to change. Fields you leave out stay as they are; `null` clears a field.
- To retire a test case, add the `@Deprecated` tag. The API cannot delete anything.
- Missing modules are created automatically if the token's creator may manage modules.
- Rows that contain a password or token are blocked. Unknown fields are blocked too, so a misspelled field name shows up at once.
- Items edited on the web are never overwritten silently: sending the same old content keeps the web version (`unchanged`, with a warning); sending different content blocks the row (`blocked`, `conflict: true`). People choose which version wins on the Import screen, or export the web version to Markdown back into the repo.
- At most 500 rows and 2 MB per batch; 60 writes per minute per token. Beyond that you get `429` with `Retry-After`.
- Send a separate `Idempotency-Key` header for each batch: if the connection drops, sending again with the same key returns the original result. An old key with different content returns `409`.

**Result**

```json
{
  "data": {
    "batch": "01J…",
    "status": "applied",
    "stats": { "created": 1, "updated": 0, "unchanged": 0, "blocked": 1 },
    "errors": [],
    "results": [
      { "type": "test_case", "key": "CRM_LOGIN_TC_001", "row": 1, "result": "created", "version": 1, "message": null },
      { "type": "test_case", "key": "wrong", "row": 2, "result": "blocked", "version": null, "message": "…" }
    ]
  }
}
```

One bad row does not break the batch: check `result` and `message` on each row. `batch` is `null` when nothing in the batch changed.

**Waiting for review.** A large change returns `202` with `status: "pending_review"` and writes nothing until a Project Manager approves it on the web: moving 10 or more items to Deprecated, editing more than 200 existing items, or editing at least 10 test cases that make up more than 30% of a module. Those are the defaults; a Project Manager can change them per project in the **API** tab, and `GET /me` returns the ones in use. Ask for the outcome with `GET …/batches/{batch}`. A token marked as **trusted** writes directly.

| Code | Meaning |
|---|---|
| `401` | The token is wrong, expired, or revoked |
| `403` | The token lacks access, or its creator no longer has access to the project |
| `404` | No such item, or the token belongs to another project |
| `409` | The `Idempotency-Key` was already used for different content |
| `413`, `422` | The batch is too large, or the JSON has the wrong shape |
| `429` | Too many calls; wait as told by `Retry-After` |

## Tickets and comments

| Call | What it does |
|---|---|
| `POST /projects/{code}/work-items` | Create up to 50 tickets per batch: `{"items": [{"type": "task", "title": "Draw the form"}]}` |
| `PATCH /projects/{code}/work-items/{CRM-12}` | Edit; send only the fields to change, `null` to clear one |
| `POST /projects/{code}/work-items/{CRM-12}/comments` | Comment: `{"body": "Done"}` |

- Fields: `type` (`epic`, `story`, `task`, `subtask`, `bug`; on creation only), `title`, `description` (Markdown), `status` (a Kanban column key of the project; the default set is `todo`, `in_progress`, `in_review`, `testing`, `done`, `blocked`. Projects can change their columns: call `tm_list_modules` for the list. A default key the project removed still works and goes to the first column of the same group; a column in group `done` means the ticket is finished), `priority`, `parent` (the Epic's key; for a subtask, the parent ticket's key), `module` (prefix), `assignee` (a member's full name or email), `due_date` (`yyyy-mm-dd`), `labels` (names of existing labels).
- Results come back per batch as above; the key of a new ticket is in `results[].key`. `Idempotency-Key` works for all three.
- A token can do exactly what its owner can do on the web. Changes are written directly and can be undone on the web; undo skips tickets that someone has edited since.

## Test runs, results, evidence

A test run has a key like `CRM-R12`; the `run_…` codes of the skills repo work too. You need the permission to create test runs and record results. Each call is one batch and can be undone.

| Call | What it does |
|---|---|
| `POST /projects/{code}/runs` | Create: `{"name": "Login · Smoke", "platform": "web", "tc_ids": ["CRM_LOGIN_TC_001"]}`. Replace `tc_ids` with `suite` (a saved suite of the same platform) or `filter` (`module`, `priority`, `tag`, `round`, `automation`). `milestone` (a release milestone code) makes the results count toward it |
| `POST /projects/{code}/runs/{CRM-R12}/results` | Record up to 200 results: `{"results": [{"tc_id": "CRM_LOGIN_TC_001", "result": "fail", "failed_step": "4", "actual": "Blank page", "duration": 95}], "finish": true}`. `duration` (seconds, optional) is how long that test case took |
| `POST /projects/{code}/uploads` | Ask for an upload link: `{"run": "CRM-R12", "tc_id": "CRM_LOGIN_TC_001", "name": "error.png", "size": 48213}`. To attach to a ticket, send `key` instead of `run` and `tc_id` |

- `result`: `pass`, `fail`, `blocked`, `skipped`. Recording the same test case again replaces its result; the old one stays in the history of the test run.
- `finish` closes the test run only when no row was blocked. A closed test run accepts no more results.
- To upload, send the raw content with `PUT` to the `url` in the result (`curl -T file "<url>"`); the link lasts 2 hours and takes up to 10 MB. If the network or hosting limits the size of a request, split the file and add `&offset=<bytes already sent>`.

## Automation results from CI

`POST /projects/{code}/automation`, with the file as `multipart/form-data`. Needs the "Create test runs, record results" permission. Each file is one batch and can be undone.

```bash
curl --fail-with-body -X POST https://tm.example.com/api/v1/projects/CRM/automation \
  -H "Authorization: Bearer $TM_TOKEN" -H "Accept: application/json" \
  -F "file=@results.json" -F "run_id=$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT" \
  -F "branch=$GITHUB_REF_NAME" -F "commit=$GITHUB_SHA"
```

- `file`: JUnit `.xml`, Playwright `.json` (`--reporter=json`), or a `.zip` of an `allure-results` folder or several JUnit files. Up to 11 MB.
- Optional fields: `run_id`, `name`, `platform`, `branch`, `commit`, `build`, `environment`, `ci_url`.
- Files with the same `run_id` are merged into one run (`CRM-A12`), which suits sharded CI jobs. If a test is already in the run, the later result replaces the earlier one; if they differ, the test is marked flaky.
- Tests are linked to test cases by **TC ID**: an Allure `testId` label, JUnit `properties`, an annotation, a tag, or a TC ID in the test name. Tests without a TC ID are still accepted and listed under "Not linked".
- The response has the run key, a link to open it, and the count of each result. An unreadable file returns `422`.

Automation numbers are never added to manual results.

## Bugs

A bug is a ticket of `type: "bug"`, created with `POST /projects/{code}/work-items` and these extra fields: `severity` (`critical`, `major`, `minor`, `trivial`), `tc_id`, `run`, `platform`, `environment`, `build`, `steps`, `expected`, `actual`, `found_on`. Edit it with `PATCH`, which also takes `resolution` (`fixed`, `wont_fix`, `duplicate`, `cannot_reproduce`).

`POST /projects/{code}/work-items/{CRM-12}/retests` records a retest: `{"result": "fixed", "build": "1.2", "run": "CRM-R13"}`. For `result`, `fixed` closes the bug, `not_fixed` and `partial` move it back to To Do, and `cannot_verify` leaves it as it is.
