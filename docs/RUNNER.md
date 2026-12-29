# Runner

<!-- Hiện ở trang Hướng dẫn kết nối trong app; bản tiếng Anh: docs/en/RUNNER.md. Sửa một bản thì sửa cả hai. Thiết kế: mục 6.4 của docs/PLAN.md. -->

Giao việc từ web (chạy test, retest bug, review test case) cho AI agent (Claude Code, Codex, Antigravity) trên máy tester. Mã của runner nằm ở repo skills, `scripts/test-management/tm-runner.mjs`.

## Cài đặt

Máy cần [Node.js 20 trở lên](https://nodejs.org/en/download), [repo skills](https://github.com/anhtester/claude-testing-skills-new), và ít nhất một agent **đã đăng nhập sẵn**: [Claude Code](https://code.claude.com/docs/en/setup), [Codex](https://developers.openai.com/codex/cli) hoặc [Antigravity](https://antigravity.google/download).

1. Trên web: dự án → tab **Agent** → **Runner** → **Thêm runner**. Token chỉ hiện một lần.
2. Ghi vào `.env` ở gốc repo skills:

   ```ini
   TM_URL=https://tm.example.com
   TM_RUNNER_TOKEN=<token>
   ```

   Hệ thống có thư mục riêng như `_book-api` thì dùng `TM_RUNNER_TOKEN_BOOK_API` và thêm `--system _book-api` khi chạy.
3. Kiểm tra rồi mở runner, để cửa sổ mở:

   ```bash
   node scripts/test-management/tm-runner.mjs --check
   node scripts/test-management/tm-runner.mjs
   ```

Agent chạy bằng **tài khoản đang đăng nhập trên máy này**. Web không có nút đăng nhập Claude: điều khoản của Anthropic không cho ứng dụng khác nhận hay giữ thông tin đăng nhập. Đổi tài khoản thì đăng nhập lại agent (`claude auth login`), rồi mở lại runner. Trang Runner hiện agent đang dùng gói cá nhân hay API key; email và khoá không gửi lên.

`Ctrl+C` để tắt. Đang có job thì agent bị dừng và job báo hỏng; kết quả đã ghi vẫn giữ.

**Máy Mac** tự ngủ khi không ai dùng, runner sẽ mất kết nối và job báo hỏng. Để máy và màn hình thức trong lúc runner chạy, mở runner bằng lệnh này; tắt runner thì máy lại ngủ như cũ. Gập nắp máy vẫn ngủ.

```bash
caffeinate -di node scripts/test-management/tm-runner.mjs
```

## Giao job

Bắt buộc có runner đã kết nối ít nhất một lần. Bấm **Chạy bằng AI** ở bất cứ đâu có test case, chọn runner, agent, model, các lựa chọn:

| Bấm ở đâu | AI chạy gì |
|---|---|
| Trang Test case, một test case | Tạo lần chạy mới có đúng test case đó rồi chạy |
| Trang Test case, tích nhiều dòng → **Chạy** | Tạo lần chạy mới; nhiều nền tảng hoặc nhiều môi trường thì mỗi tổ hợp một lần chạy |
| **Chạy lại … mục Fail** ở trang Test case, Chạy test | Các test case có kết quả gần nhất là Fail, Blocked |
| Kế hoạch → Bộ test | Cả bộ test |
| Trong một lần chạy, test case đang mở | Chạy lại đúng test case đó, kết quả thay ngay tại chỗ. Lần chạy đã kết thúc vẫn chạy được, không phải mở lại |
| Đầu trang lần chạy | Chọn phạm vi: chưa có kết quả, Fail và Blocked, hoặc cả bộ |

Agent mở trình duyệt (web) hoặc ứng dụng (mobile), làm từng bước, ghi kết quả ngay sau từng test case, gửi ảnh và video, mở bug nếu được phép. Test case API chưa chạy bằng AI được: hệ thống vẫn tạo lần chạy để chấm tay. Chạy đúng test case được chọn cần `tm-runner` từ bản 1.2.0. Theo dõi ở tab **Agent** → **Job**; người giao nhận thông báo khi job xong hoặc hỏng.

| Tình huống | Hệ thống làm gì |
|---|---|
| Runner đang tắt | Job chờ, mở runner thì chạy; quá 24 giờ thì bỏ |
| Bấm **Dừng job** | Agent và trình duyệt nó mở bị tắt trong vài giây |
| Máy tắt, mất mạng quá 5 phút | Job báo hỏng, bấm **Chạy tiếp phần còn lại** để giao lại |
| Agent hết hạn mức | Tự chuyển phần còn lại sang tài khoản kế tiếp, xem mục dưới. Không còn tài khoản nào thì job báo hỏng |
| Agent chưa đăng nhập | Job báo hỏng kèm việc cần làm |
| Agent retest xong mà chưa ghi kết quả | Job báo hỏng, bug giữ nguyên; lời kết của agent vẫn xem được |
| Agent xong mà còn test case chưa chạy | Trang job báo số còn lại, có nút chạy tiếp |

Mỗi runner làm một job một lúc, các job sau xếp hàng. Một test case không nằm trong hai job cùng lúc.

**Hết hạn mức thì chuyển tài khoản**: ô **Khi tài khoản AI hết hạn mức** mặc định là tự chuyển. Hệ thống tạo job mới cho phần còn lại, theo thứ tự:

1. Agent khác trên cùng máy, ví dụ từ Claude Code sang Codex.
2. Máy khác của người giao.
3. Máy dùng chung có agent chạy bằng API key.

Chỉ tính máy đang mở và đúng chế độ tài khoản của dự án. **Không tự chuyển giữa nhiều gói cá nhân của cùng một agent**: điều khoản của Anthropic cấm lách các biện pháp bảo vệ của họ và không có câu nào cho phép xoay vòng tài khoản. Muốn chạy tiếp bằng cùng một agent thì dùng API key của tổ chức, hoặc mua thêm mức dùng cho chính tài khoản đó. Cần `tm-runner` từ bản 1.3.0 để hệ thống biết máy nào dùng API key.

**Thiết bị mobile**: runner đọc `capabilities.json` ở gốc repo skills rồi gửi hệ điều hành, phiên bản, tên máy, loại máy và tên device cloud (BrowserStack, Sauce Labs, LambdaTest, Applitools) lên để chọn khi tạo lần chạy; mã máy và tài khoản cloud ở lại máy. Runner tự chạy trên device cloud thì chưa thử.

## Ba loại việc

| Workflow | Giao từ đâu | Agent làm gì | Nền tảng |
|---|---|---|---|
| `/execute-test-cases` | **Chạy bằng AI** ở trang Test case, Bộ test, lần chạy test | Chạy các test case được chọn, gửi evidence, mở bug nếu được phép | `web`, `mobile` |
| `/retest-fixed-bugs` | Trang bug → **Giao agent retest** | Chạy lại các bước của bug, gửi evidence, ghi một kết quả retest. Đã sửa thì bug đóng, còn lỗi thì mở lại | `web`, `mobile` |
| `/review-testcases` | Test case → chọn module → **Agent review** | Chấm chất lượng, tìm chỗ mơ hồ, trùng, thiếu. **Không sửa, không duyệt** test case; có chỗ cần sửa thì tạo một task nếu người giao cho phép | cả ba |

Bug phải có nền tảng (hoặc gắn test case) thì mới giao retest được. Hai workflow sau cần `tm-runner` từ bản 1.1.1 (bản 1.1.0 có thể retest xong mà không ghi được kết quả): kéo repo skills về rồi mở lại runner.

## Ai dùng được runner nào

**Project Manager chọn tài khoản AI cho cả dự án**, ở đầu trang Runner:

| Chế độ | Ai giao được cho máy nào |
|---|---|
| Cả hai (mặc định) | Máy của mình, và máy được bật dùng chung |
| Tài khoản cá nhân của mỗi người | Chỉ máy của mình, kể cả khi máy khác đang bật dùng chung |
| Tài khoản chung | Chỉ máy được bật dùng chung |

Job đang chờ trên máy không còn hợp chế độ sẽ báo hỏng; job đang chạy vẫn chạy tiếp.

- Mặc định **chỉ chủ máy** giao job cho runner của mình: agent chạy bằng tài khoản AI của người đó.
- Chủ máy bật được **dùng chung** cho mọi người có quyền giao job. Chỉ bật khi agent dùng API key của tổ chức: điều khoản của Anthropic không cho dùng gói cá nhân để chạy việc cho người khác.
- Có `ANTHROPIC_API_KEY` trong môi trường thì Claude Code luôn tính tiền theo API, kể cả khi đã đăng nhập gói. Runner nhắc điều này lúc mở.

## Bảo mật

| Lớp | Cách làm |
|---|---|
| Web → runner | Chỉ gửi mã job, mã lần chạy (hoặc mã bug, prefix module) và lựa chọn trong `config/runner.php`. **Không có chỗ nhập câu lệnh** |
| Runner | Tự dựng câu lệnh theo danh sách workflow của chính nó, kiểm lại từng trường; lạ thì từ chối cả job |
| Token runner | Chỉ hỏi việc và báo tiến độ, không đọc được dữ liệu dự án, không dùng được MCP |
| Token của job | Cấp riêng từng job, mang quyền của người giao, hết hạn cùng job. Chỉ ghi được vào **đúng lần chạy, đúng test case được chọn hoặc đúng bug đó**, bằng vài công cụ workflow cần; job review chỉ tạo được task |
| Quyền của agent | Đọc file trong repo, ghi trong `docs/executions/`, dùng Playwright hoặc Appium, và một lệnh shell duy nhất để gửi evidence. Việc khác bị từ chối |
| MCP server | Chỉ server job cần, lấy từ `.mcp.json`; server riêng của người dùng không vào |
| Evidence | Chỉ ảnh, video, log nằm trong thư mục kết quả; không gửi được `.env` |
| Nhật ký chạy | Che giá trị bí mật của `.env` và chuỗi trông như token ở cả hai đầu; không ghi chữ gõ vào ô nhập. Giữ 90 ngày |

Quy tắc quyền trong cài đặt riêng của người dùng (ví dụ `~/.claude/settings.json`) vẫn được Claude Code cộng thêm: đã cho phép rộng ở đó thì job cũng được phép.

## Từng agent

| Agent | Cách gọi | Đã thử |
|---|---|---|
| Claude Code | `claude -p --output-format stream-json --strict-mcp-config --permission-mode dontAsk`, câu lệnh qua stdin | Chạy thật 22-12-2026 trên Windows |
| Codex | `codex exec - --json`, MCP và quyền đưa bằng `-c` | **Chưa chạy thật**: viết theo tài liệu và mã nguồn bản 0.179, có test phần tham số và đọc sự kiện |
| Antigravity | `agy -p --output-format stream-json --settings <file>` | **Chưa chạy thật**, như Codex. Không nhận MCP theo từng lần gọi nên runner ghi tạm `.agents/mcp_config.json` (có token của job) rồi trả lại như cũ |

Test của runner: `node --test scripts/test-management/tm-runner.test.mjs` trong repo skills.

## Giao thức

REST, địa chỉ gốc `/api/v1/runner`, `POST`, header `Authorization: Bearer <token runner>` và `X-Runner-Instance: <uuid>` (mỗi lần mở runner một mã; mở cái mới thì cái cũ nhận `409` và tự dừng).

| Địa chỉ | Việc |
|---|---|
| `hello` | Báo phiên bản, agent, workflow có trên máy. Job cũ đang dở của runner bị đóng |
| `jobs/next` | Nhận job kế tiếp hoặc `null` |
| `jobs/{số}/events` | Gửi tối đa 200 dòng nhật ký, đánh số `seq` nên gửi lại không lặp; trả `stop: true` khi phải dừng. Cũng là tín hiệu còn sống |
| `jobs/{số}/finish` | Báo `done`, `failed` (kèm `error`) hoặc `cancelled` |

## Cấu hình server

Trong `.env`, đều có mặc định: `RUNNER_POLL_SECONDS` (10), `RUNNER_OFFLINE_SECONDS` (45), `RUNNER_LOST_MINUTES` (5), `RUNNER_QUEUE_HOURS` (24), `RUNNER_EVENT_DAYS` (90).

Không cần websocket hay worker nền. Job treo được dọn mỗi khi có người mở trang hoặc runner hỏi việc; lệnh `jobs:sweep` theo cron làm việc đó khi không có ai.

**Thêm workflow**: khai ở `config/runner.php` (`target`: job làm trên lần chạy, bug hay module; nền tảng, công cụ ghi được dùng, lựa chọn), thêm chữ `jobs.option.*`, rồi thêm câu lệnh tương ứng vào `WORKFLOWS` của `tm-runner.mjs`. Thiếu một trong hai bên thì job không chạy.
