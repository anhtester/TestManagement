# Runner

<!-- Bản tiếng Anh của docs/RUNNER.md, hiện ở trang Hướng dẫn kết nối. Sửa một bản thì sửa cả hai. -->

Assigns work from the web (running tests, retesting bugs, reviewing test cases) to an AI agent (Claude Code, Codex, Antigravity) on a tester's machine. The runner lives in the skills repo, at `scripts/test-management/tm-runner.mjs`.

## Setup

The machine needs [Node.js 20 or later](https://nodejs.org/en/download), the [skills repo](https://github.com/anhtester/claude-testing-skills-new), and at least one agent that is **already signed in**: [Claude Code](https://code.claude.com/docs/en/setup), [Codex](https://developers.openai.com/codex/cli) or [Antigravity](https://antigravity.google/download).

1. On the web: project → **Agents** tab → **Runners** → **Add runner**. The token is shown only once.
2. Put these in `.env` at the root of the skills repo:

   ```ini
   TM_URL=https://tm.example.com
   TM_RUNNER_TOKEN=<token>
   ```

   For a system with its own folder, such as `_book-api`, use `TM_RUNNER_TOKEN_BOOK_API` and add `--system _book-api` when you start the runner.
3. Check the setup, then start the runner and leave the window open:

   ```bash
   node scripts/test-management/tm-runner.mjs --check
   node scripts/test-management/tm-runner.mjs
   ```

The agent runs on **the account signed in on this machine**. The web app has no Claude sign-in button: Anthropic's terms do not let other apps take or keep sign-in details. To change accounts, sign in to the agent again (`claude auth login`), then restart the runner. The Runner page shows whether each agent uses a personal plan or an API key; emails and keys are never sent.

Press `Ctrl+C` to stop. If a job is in progress, the agent is stopped and the job is marked as failed; results already recorded are kept.

A **Mac** goes to sleep when nobody is using it, so the runner loses its connection and the job is marked as failed. To keep the Mac and its display awake while the runner is open, start it with this command; once the runner stops, the Mac sleeps as usual. Closing the lid still puts it to sleep.

```bash
caffeinate -di node scripts/test-management/tm-runner.mjs
```

## Assigning a job

You need a runner that has connected at least once. Press **Run with AI** anywhere test cases are shown, then choose the runner, agent, model, and options:

| Where | What AI runs |
|---|---|
| Test cases page, one test case | Creates a new run with that test case and runs it |
| Test cases page, tick several rows → **Run** | Creates a new run; with several platforms or environments, one run per combination |
| **Run … failed again** on Test cases and Test runs | Test cases whose latest result is Fail or Blocked |
| Plans → Test suites | The whole suite |
| Inside a run, the open test case | Runs just that test case again and replaces its result in place. A closed run works too, without reopening it |
| Top of a run | Choose the scope: no result yet, Fail and Blocked, or the whole set |

The agent opens the browser (web) or the app (mobile), follows each step, records each result right after the test case, sends screenshots and videos, and opens bugs if allowed. AI cannot run API test cases yet: the run is still created so you can record results by hand. Running only the chosen test cases needs `tm-runner` 1.2.0 or later. Follow it in the **Agents** tab → **Jobs**; whoever assigned the job is notified when it finishes or fails.

| Situation | What the system does |
|---|---|
| The runner is off | The job waits and runs once the runner starts; it is dropped after 24 hours |
| Someone presses **Stop job** | The agent and the browser it opened are closed within seconds |
| The machine is off or offline for more than 5 minutes | The job is marked as failed; press **Run the rest** to assign it again |
| The agent is out of quota | The rest moves to the next account, see below. If there is none, the job is marked as failed |
| The agent is not signed in | The job is marked as failed, with what to do next |
| The agent finishes a retest without recording it | The job is marked as failed and the bug is unchanged; the agent's summary is still there |
| The agent finishes with test cases left | The job page shows how many are left, with a button to continue |

A runner does one job at a time; later jobs wait in line. A test case is never in two jobs at once.

**Switching accounts when the quota runs out**: **When the AI account hits its limit** is set to switch by default. The system creates a new job for the rest, in this order:

1. Another agent on the same machine, for example from Claude Code to Codex.
2. Another machine of the person who gave the job.
3. A shared machine whose agent uses an API key.

Only machines that are online and match the project's account mode count. **It never switches between several personal plans of the same agent**: Anthropic's terms forbid bypassing their protective measures, and nothing in them allows rotating accounts. To continue with the same agent, use your organization's API key or buy extra usage for that same account. The system needs `tm-runner` 1.3.0 or later to know which machines use an API key.

**Mobile devices**: the runner reads `capabilities.json` in the root of the skills repo and sends the system, version, device name, device type, and device cloud name (BrowserStack, Sauce Labs, LambdaTest, Applitools) so you can pick them when creating a run; device IDs and cloud accounts stay on the machine. Letting the runner itself run on a device cloud has not been tested.

## Three kinds of work

| Workflow | Where to assign it | What the agent does | Platforms |
|---|---|---|---|
| `/execute-test-cases` | **Run with AI** on Test cases, Test suites, or a test run | Runs the chosen test cases, sends evidence, and opens bugs if allowed | `web`, `mobile` |
| `/retest-fixed-bugs` | Bug page → **Retest with agent** | Repeats the steps of the bug, sends evidence, and records one retest. A fixed bug is closed; otherwise it is reopened | `web`, `mobile` |
| `/review-testcases` | Test cases → choose a module → **Agent review** | Checks quality and looks for unclear, duplicate, and missing cases. It **does not edit or approve** test cases; if something needs fixing it creates one task, when allowed | all three |

A bug needs a platform (or a linked test case) before it can be assigned for retest. The last two workflows need `tm-runner` 1.1.1 or later (1.1.0 can finish a retest without recording it): pull the skills repo and restart the runner.

## Who can use which runner

**The Project Manager chooses the AI account for the whole project**, at the top of the Runner page:

| Mode | Who can use which machine |
|---|---|
| Both (default) | Your own machine, and shared ones |
| Each person's own account | Only your own machine, even if others are shared |
| Shared account | Only shared machines |

Jobs waiting on a machine that no longer fits the mode are marked as failed; running jobs keep going.

- By default, **only the owner of the machine** can assign jobs to their runner: the agent runs on that person's AI account.
- The owner can **share** it with everyone who may assign jobs. Do this only when the agent uses an organization's API key: Anthropic's terms do not allow a personal plan to run work for other people.
- If `ANTHROPIC_API_KEY` is set, Claude Code always bills through the API, even when signed in to a plan. The runner reminds you of this at startup.

## Security

| Layer | How it works |
|---|---|
| Web → runner | Sends only the job key, the test run key (or bug key, or module prefix), and options from `config/runner.php`. **There is nowhere to type a prompt** |
| Runner | Builds the command itself from its own list of workflows and checks every field again; anything unknown rejects the whole job |
| Runner token | Can only ask for work and report progress; it cannot read project data or use MCP |
| Job token | Issued per job with the access of whoever assigned it, and expires with the job. It can write only to **that one test run, the chosen test cases, or that bug**, with the few tools the workflow needs; a review job can only create a task |
| Agent permissions | Read files in the repo, write in `docs/executions/`, use Playwright or Appium, and one single shell command to send evidence. Everything else is denied |
| MCP servers | Only the servers the job needs, taken from `.mcp.json`; the user's own servers are left out |
| Evidence | Only images, videos, and logs in the results folder; `.env` cannot be sent |
| Run log | Hides the secret values in `.env` and anything that looks like a token, on both ends; text typed into fields is not logged. Kept for 90 days |

Claude Code still adds the permission rules in the user's own settings (for example `~/.claude/settings.json`): whatever is allowed there is allowed for jobs too.

## The agents

| Agent | How it is called | Tested |
|---|---|---|
| Claude Code | `claude -p --output-format stream-json --strict-mcp-config --permission-mode dontAsk`, prompt through stdin | Run for real on 22-12-2026 on Windows |
| Codex | `codex exec - --json`, MCP and permissions passed with `-c` | **Not run for real yet**: written from the documentation and source of version 0.179, with tests for its arguments and events |
| Antigravity | `agy -p --output-format stream-json --settings <file>` | **Not run for real yet**, same as Codex. It takes no MCP setup per call, so the runner writes a temporary `.agents/mcp_config.json` (holding the job token) and then puts the original back |

Runner tests: `node --test scripts/test-management/tm-runner.test.mjs` in the skills repo.

## Protocol

REST, base URL `/api/v1/runner`, `POST`, with the headers `Authorization: Bearer <runner token>` and `X-Runner-Instance: <uuid>` (a new one each time the runner starts; when a second one starts, the first gets `409` and stops itself).

| Endpoint | What it does |
|---|---|
| `hello` | Reports the version, agents, and workflows on the machine. Any unfinished job of this runner is closed |
| `jobs/next` | Takes the next job, or `null` |
| `jobs/{number}/events` | Sends up to 200 log lines, numbered with `seq` so resending never duplicates; returns `stop: true` when it must stop. Also serves as the heartbeat |
| `jobs/{number}/finish` | Reports `done`, `failed` (with `error`), or `cancelled` |

## Server settings

In `.env`, all with defaults: `RUNNER_POLL_SECONDS` (10), `RUNNER_OFFLINE_SECONDS` (45), `RUNNER_LOST_MINUTES` (5), `RUNNER_QUEUE_HOURS` (24), `RUNNER_EVENT_DAYS` (90).

No websocket or background worker is needed. Stuck jobs are cleaned up whenever someone opens the page or a runner asks for work; the `jobs:sweep` cron command does it when nobody is around.

**Adding a workflow**: declare it in `config/runner.php` (`target`: whether the job works on a run, a bug, or a module; platforms, allowed write tools, options), add the `jobs.option.*` texts, then add the matching prompt to `WORKFLOWS` in `tm-runner.mjs`. If either side is missing, the job does not run.
