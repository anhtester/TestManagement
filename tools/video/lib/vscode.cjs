/*
  Cảnh terminal: VS Code thật với hồ sơ riêng (không đụng cấu hình của người dùng), mở bản sao repo skills. Terminal trong đó
  chạy terminal.cjs: hiện dấu nhắc, gõ từng chữ, rồi chạy đúng lệnh ấy thật.
*/
const { execFileSync, spawn } = require('node:child_process');
const { BASE, SIZE, SKILLS, WORK, cleanEnv, dirname, fs, join, playwright, sleep } = require('./util.cjs');

const HOME = join(WORK, 'vscode');
const SETTINGS = {
  'workbench.colorTheme': 'Light Modern', 'window.autoDetectColorScheme': false, 'workbench.startupEditor': 'none', 'telemetry.telemetryLevel': 'off', 'update.mode': 'none',
  'extensions.autoUpdate': 'off', 'extensions.autoCheckUpdates': false, 'extensions.ignoreRecommendations': true, 'task.allowAutomaticTasks': 'on', 'chat.disableAIFeatures': true,
  'workbench.secondarySideBar.defaultVisibility': 'hidden', 'window.commandCenter': false, 'workbench.layoutControl.enabled': false, 'editor.minimap.enabled': false,
  'editor.fontSize': 14, 'terminal.integrated.fontSize': 15, 'terminal.integrated.lineHeight': 1.25, 'terminal.integrated.stickyScroll.enabled': false, 'terminal.integrated.gpuAcceleration': 'off',
  'terminal.integrated.tabs.enabled': false, 'terminal.integrated.shellIntegration.enabled': false, 'files.exclude': { '**/.vscode': true, '**/.git': true }, 'git.openRepositoryInParentFolders': 'never',
  'git.autofetch': false, 'workbench.tips.enabled': false, 'window.restoreWindows': 'none', 'security.workspace.trust.enabled': false,
};

function code() {
  const found = [process.env.TM_VSCODE, `${process.env.LOCALAPPDATA}/Programs/Microsoft VS Code/Code.exe`, 'C:/Program Files/Microsoft VS Code/Code.exe', '/Applications/Visual Studio Code.app/Contents/MacOS/Electron', '/usr/share/code/code'].find((f) => f && fs.existsSync(f));
  if (!found) throw new Error('Không thấy VS Code. Đặt biến TM_VSCODE trỏ tới Code.exe.');

  return found;
}

async function terminal({ open = 'README.md:1', commands, prompt = 'D:\\claude-testing-skills-new' }, film) {
  if (!fs.existsSync(SKILLS)) throw new Error('Chưa có bản sao repo skills: đặt TM_SKILLS_REPO rồi chạy lại "up --moi"');
  for (const d of ['data/User', 'ext']) fs.mkdirSync(join(HOME, d), { recursive: true });
  for (const f of ['go', 'done']) fs.rmSync(join(HOME, f), { force: true });
  fs.rmSync(join(HOME, 'npm'), { recursive: true, force: true }); // cảnh npm install luôn là cài lần đầu
  fs.rmSync(join(HOME, 'data/User/workspaceStorage'), { recursive: true, force: true });
  fs.writeFileSync(join(HOME, 'data/User/settings.json'), JSON.stringify(SETTINGS));
  fs.writeFileSync(join(HOME, 'steps.json'), JSON.stringify({ commands, prompt, cwd: SKILLS, url: BASE }));
  fs.mkdirSync(join(SKILLS, '.vscode'), { recursive: true });
  fs.writeFileSync(join(SKILLS, '.vscode/tasks.json'), JSON.stringify({ version: '2.0.0', tasks: [{ label: 'tm', type: 'process', command: process.execPath, args: [join(__dirname, 'terminal.cjs'), HOME], problemMatcher: [], runOptions: { runOn: 'folderOpen' }, presentation: { echo: false, reveal: 'always', focus: true, panel: 'dedicated', showReuseMessage: false } }] }));

  const port = 9345;
  const app = spawn(code(), [`--remote-debugging-port=${port}`, `--user-data-dir=${join(HOME, 'data')}`, `--extensions-dir=${join(HOME, 'ext')}`, '--disable-workspace-trust', '--skip-welcome', '--skip-release-notes', '--disable-backgrounding-occluded-windows', '--disable-renderer-backgrounding', '--disable-features=CalculateNativeWinOcclusion', SKILLS, '--goto', `${SKILLS}/${open}`], { cwd: dirname(SKILLS), env: cleanEnv(), stdio: 'ignore' });

  try {
    const { chromium } = playwright();
    let browser = null;
    for (let i = 0; i < 60 && !browser?.contexts()[0]?.pages().length; i++) {
      browser = await chromium.connectOverCDP(`http://127.0.0.1:${port}`).catch(() => null);
      if (!browser?.contexts()[0]?.pages().length) await sleep(500);
    }
    if (!browser) throw new Error('VS Code không mở được');
    const page = browser.contexts()[0].pages()[0];
    const cdp = await browser.contexts()[0].newCDPSession(page);
    await page.locator('.terminal-wrapper').first().waitFor({ timeout: 25000 });
    await cdp.send('Emulation.setDeviceMetricsOverride', { width: SIZE.css.width, height: SIZE.css.height, deviceScaleFactor: SIZE.dpr, mobile: false });
    await page.evaluate(() => window.dispatchEvent(new Event('resize')));
    await sleep(1800);
    // đổi khổ xong thì VS Code không tự cuộn lại: nhích con trỏ để dòng cần xem hiện ra, rồi trả tiêu điểm cho terminal
    await page.keyboard.press('Control+1');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowUp');
    await page.locator('.terminal-wrapper').first().click();
    await sleep(900);
    const reel = film(cdp);
    await reel.start();
    fs.writeFileSync(join(HOME, 'go'), '1');
    for (let i = 0; i < 900 && !fs.existsSync(join(HOME, 'done')); i++) await sleep(100);
    if (!fs.existsSync(join(HOME, 'done'))) throw new Error('lệnh trong terminal quá 90 giây');
    await sleep(800);
    const made = await reel.stop();
    await browser.close().catch(() => {});

    return made;
  } finally {
    try {
      process.platform === 'win32' ? execFileSync('taskkill', ['/PID', String(app.pid), '/T', '/F'], { stdio: 'ignore' }) : app.kill();
    } catch { /* đã đóng */ }
    await sleep(700);
  }
}

module.exports = { terminal };
