/*
  Chạy một script thử giao diện bằng Chrome ẩn, không bật cửa sổ nào lên màn hình của người dùng:
    node tools/headless.cjs <file.js>
  File viết như cho browser_run_code_unsafe của Playwright MCP: `async (page) => { … return kết quả }`.
  Cần Chrome và Playwright cài toàn máy (npm i -g playwright); không thêm vào package.json vì app không dùng.
  Bật cửa sổ thật (Playwright MCP) chỉ khi cần cho người dùng xem.
*/
const { execSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');

const { chromium } = require(join(execSync('npm root -g', { encoding: 'utf8' }).trim(), 'playwright'));

(async () => {
  const run = (0, eval)(`(${readFileSync(process.argv[2], 'utf8').replace(/^\s*\/\*[\s\S]*?\*\//, '').trim().replace(/;$/, '')})`);
  const browser = await chromium.launch({
    headless: true,
    channel: 'chrome',
    ignoreDefaultArgs: ['--hide-scrollbars'], // thấy thanh cuộn như trên máy người dùng
  });

  try {
    if (process.env.TM_BASE) globalThis.TM_BASE = process.env.TM_BASE; // địa chỉ app, tools/test.cjs đặt
    if (process.env.TM_SHOTS) globalThis.TM_SHOTS = process.env.TM_SHOTS; // thư mục chụp màn hình của smoke-ui.js, bỏ trống là không chụp
    const page = await (await browser.newContext({ viewport: { width: 1500, height: 950 }, bypassCSP: true })).newPage();
    console.log(JSON.stringify(await run(page), null, 1));
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error.message);
  process.exit(1);
});
