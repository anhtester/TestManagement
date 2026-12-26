/*
  Chạy một script thử giao diện bằng Chrome thật: cửa sổ hiện ra và phóng to trên màn hình để người dùng xem trực tiếp.
  Tuyệt đối không chạy ẩn (người dùng chốt 27-12-2026).
    node tools/browser.cjs <file.js>
  File viết như cho browser_run_code_unsafe của Playwright MCP: `async (page) => { … return kết quả }`.
  Cần Chrome và Playwright cài toàn máy (npm i -g playwright); không thêm vào package.json vì app không dùng.
*/
const { execSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');

const { chromium } = require(join(execSync('npm root -g', { encoding: 'utf8' }).trim(), 'playwright'));

/** --start-maximized không có tác dụng khi trang có viewport riêng: phóng to qua CDP */
async function maximize(page) {
  const cdp = await page.context().newCDPSession(page);
  const { windowId } = await cdp.send('Browser.getWindowForTarget');
  await cdp.send('Browser.setWindowBounds', { windowId, bounds: { windowState: 'maximized' } });
  const { bounds } = await cdp.send('Browser.getWindowForTarget');
  await cdp.detach();
  if (bounds.windowState !== 'maximized') throw new Error(`Cửa sổ Chrome chưa phóng to (${bounds.windowState}): dừng, không thử giao diện ở cửa sổ nhỏ.`);

  return bounds;
}

(async () => {
  const run = (0, eval)(`(${readFileSync(process.argv[2], 'utf8').replace(/^\s*\/\*[\s\S]*?\*\//, '').trim().replace(/;$/, '')})`);
  const browser = await chromium.launch({
    headless: false,
    channel: 'chrome',
    ignoreDefaultArgs: ['--hide-scrollbars'], // thấy thanh cuộn như trên máy người dùng
  });

  // ngữ cảnh script tự mở thêm (điện thoại, người dùng khác) là một cửa sổ khác: cũng phóng to
  const open = browser.newContext.bind(browser);
  browser.newContext = async (options) => {
    const context = await open(options);
    if (browser.contexts().length > 1) context.once('page', (page) => maximize(page).catch(() => {}));

    return context;
  };

  try {
    if (process.env.TM_BASE) globalThis.TM_BASE = process.env.TM_BASE; // địa chỉ app, tools/test.cjs đặt
    if (process.env.TM_SHOTS) globalThis.TM_SHOTS = process.env.TM_SHOTS; // thư mục chụp màn hình của smoke-ui.js, bỏ trống là không chụp
    const page = await (await browser.newContext({ viewport: { width: 1500, height: 950 }, bypassCSP: true })).newPage();
    const { width, height } = await maximize(page);
    // trang lấp đầy cửa sổ như khi người dùng mở; trừ viền và thanh địa chỉ của Chrome
    const frame = await page.evaluate(() => ({ x: outerWidth - innerWidth, y: outerHeight - innerHeight }));
    await page.setViewportSize({ width: width - Math.max(0, Math.min(frame.x, 40)), height: height - Math.max(90, Math.min(frame.y, 160)) });
    console.log(JSON.stringify(await run(page), null, 1));
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error.message);
  process.exit(1);
});
