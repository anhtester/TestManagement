/* Chạy trong terminal của VS Code khi quay (vscode.cjs gọi). Chữ gõ và dấu nhắc là diễn lại; lệnh và kết quả là thật. */
const { spawnSync } = require('node:child_process');
const { existsSync, readFileSync, writeFileSync } = require('node:fs');
const { join } = require('node:path');

const home = process.argv[2];
const { commands, prompt, cwd, url } = JSON.parse(readFileSync(join(home, 'steps.json'), 'utf8'));
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const mark = `\x1b[34mPS\x1b[0m ${prompt}> `;
// npm install -g trong cảnh quay cài vào thư mục riêng, không đụng máy người dùng
const env = Object.fromEntries(Object.entries({ ...process.env, TM_URL: url, npm_config_prefix: join(home, 'npm'), npm_config_update_notifier: 'false', NODE_NO_WARNINGS: '1' }).filter(([k]) => !/^(CLAUDE|ANTHROPIC)/.test(k)));

(async () => {
  process.stdout.write(`\x1b[2J\x1b[H${mark}`);
  while (!existsSync(join(home, 'go'))) await sleep(100);
  await sleep(1200);

  for (const { cmd, ms, wait = 2200 } of commands) {
    for (const c of cmd) {
      process.stdout.write(`\x1b[33m${c}\x1b[0m`);
      await sleep(42);
    }
    await sleep(350);
    process.stdout.write('\n');
    const [bin, ...args] = cmd.split(' ');
    // ms: lệnh chạy mãi (runner) thì dừng sau chừng ấy, và cảnh kết thúc ngay ở đó
    spawnSync(bin === 'tm' ? 'node' : bin, bin === 'tm' ? ['scripts/test-management/tm.mjs', ...args] : args, { cwd, env, stdio: 'inherit', timeout: ms, shell: bin === 'npm' });
    if (ms) break;
    process.stdout.write(`\n${mark}`);
    await sleep(wait);
  }

  writeFileSync(join(home, 'done'), '1');
  await sleep(3600e3);
})();
