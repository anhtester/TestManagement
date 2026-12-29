/* Quay từng cảnh của kịch bản: mỗi cảnh một thư mục khung hình kèm thời lượng từng khung (list.txt cho ffmpeg). */
const { spawn } = require('node:child_process');
const { BASE, SIZE, SKILLS, WORK, cleanEnv, fs, join, php, run, saveState, sleep, state, APP } = require('./util.cjs');
const { hands, launch, overlay } = require('./browser.cjs');
const { kill, serve } = require('./sandbox.cjs');

/** Bắt khung hình của một trang: start() rồi stop() trả về số khung và thời lượng */
function capture(cdp, dir) {
  const frames = [];
  const writing = [];
  let from = 0;
  const on = (f) => {
    const name = `${String(frames.length).padStart(5, '0')}.jpg`;
    frames.push([name, f.metadata.timestamp]);
    cdp.send('Page.screencastFrameAck', { sessionId: f.sessionId }).catch(() => {}); // báo nhận trước, ghi đĩa sau: chờ ghi thì mất khung
    writing.push(fs.promises.writeFile(join(dir, name), Buffer.from(f.data, 'base64')));
  };

  return {
    async start() {
      fs.rmSync(dir, { recursive: true, force: true });
      fs.mkdirSync(dir, { recursive: true });
      cdp.on('Page.screencastFrame', on);
      // chất lượng 98: thấp hơn thì viền xám nhạt trên nền trắng bắt đầu lem
      await cdp.send('Page.startScreencast', { format: 'jpeg', quality: 98, maxWidth: 4096, maxHeight: 4096, everyNthFrame: 1 });
      from = Date.now() / 1000;
    },
    async stop() {
      const to = Date.now() / 1000;
      await cdp.send('Page.stopScreencast');
      cdp.off('Page.screencastFrame', on);
      await Promise.all(writing);
      if (!frames.length) throw new Error('không bắt được khung hình nào');
      const lines = frames.flatMap(([name, at], i) => [`file ${name}`, `duration ${Math.max(0.001, (i < frames.length - 1 ? frames[i + 1][1] : to) - (i ? at : from)).toFixed(4)}`]);
      fs.writeFileSync(join(dir, 'list.txt'), `ffconcat version 1.0\n${lines.join('\n')}\nfile ${frames.at(-1)[0]}\n`);

      return { frames: frames.length, seconds: to - from };
    },
  };
}

/** Hỏi bản sao app bằng một đoạn PHP có echo, để kịch bản tìm đúng mã job, mã lần chạy vừa sinh ra */
const tinker = async (code) => (await run(php(), ['artisan', 'tinker', `--execute=${code}`], { cwd: APP, env: cleanEnv({ XDEBUG_MODE: 'off' }) })).trim();

/** Runner thật của bản sao, để cảnh giao việc cho AI là chạy thật (dùng tài khoản Claude đang đăng nhập trên máy) */
async function runner() {
  const file = join(SKILLS, '.env');
  if (!fs.readFileSync(file, 'utf8').includes('TM_RUNNER_TOKEN=')) {
    const out = await tinker(`echo app(App\\Runners\\RunnerService::class)->register(App\\Models\\Project::where('code', 'CRM')->firstOrFail(), App\\Models\\User::where('email', '${state().admin.email}')->firstOrFail(), 'Máy của tester', false)['token'];`);
    fs.appendFileSync(file, `\nTM_RUNNER_TOKEN=${out.split(/\s/).pop()}\n`);
  }

  return {
    prepare() {}, // cảnh chỉ cần có token
    start() {
      const log = fs.openSync(join(WORK, 'runner.log'), 'w');
      const child = spawn(process.execPath, ['scripts/test-management/tm-runner.mjs'], { cwd: SKILLS, detached: true, windowsHide: true, stdio: ['ignore', log, log], env: cleanEnv({ TM_URL: BASE }) });
      child.unref();
      saveState({ runner: child.pid });
    },
    stop: () => kill('runner'),
  };
}

async function record(video, only = []) {
  const unknown = only.filter((id) => !video.scenes.some((s) => s.id === id));
  if (unknown.length) throw new Error(`Không có cảnh: ${unknown.join(', ')}`);
  await serve();
  const { terminal } = require('./vscode.cjs');
  const scenes = video.scenes.filter((s) => !only.length || only.includes(s.id));
  const failed = [];
  let web = null;
  let logged = false;

  const open = async () => {
    web = await launch();
    await web.page.addInitScript(overlay);
    web.h = hands(web.page, BASE);
    Object.assign(web.h, { admin: state().admin, php: tinker });
  };
  const login = async () => {
    const { email, password } = state().admin;
    await web.page.goto(`${BASE}/login`);
    await web.page.fill('#email', email);
    await web.page.fill('#password', password);
    await web.page.click('[data-test=login-button]');
    await web.page.waitForURL('**/dashboard');
    logged = true;
  };

  try {
    for (const s of scenes) {
      const dir = join(video.rec, s.id);
      let made = null;
      let error = null;

      if (s.runner) await (await runner())[s.runner]();

      if (s.terminal) {
        try {
          await s.before?.({ dir: SKILLS, fs, join, run });
          made = await terminal(s.terminal, (cdp) => capture(cdp, dir));
        } catch (e) {
          error = e.message.split('\n')[0];
        }
      } else {
        if (!web) await open();
        const { page, h } = web;
        await page.emulateMedia({ colorScheme: s.dark ? 'dark' : 'light' });
        if (!logged && !s.guest) await login();
        const film = capture(web.cdp, dir);
        let on = false;
        try {
          await page.goto(BASE + (typeof s.url === 'function' ? await s.url(h) : s.url), { waitUntil: 'load' });
          await page.evaluate(() => document.fonts.ready);
          await sleep(900);
          await h.move(SIZE.css.width * 0.62, SIZE.css.height * 0.5, 10);
          await s.before?.(h);
          await film.start();
          on = true;
          await sleep(700);
          await s.run(h);
          await sleep(1000);
        } catch (e) {
          error = e.message.split('\n')[0];
          await page.screenshot({ path: join(video.dir, `loi-${s.id}.png`) }).catch(() => {});
        }
        if (on) made = await film.stop();
        if (s.guest) logged = true;
      }

      if (error) failed.push(s.id);
      console.log(`${error ? '✗' : '✓'} ${s.id}${made ? ` ${made.seconds.toFixed(1)} giây, ${Math.round(made.frames / made.seconds)} khung/giây` : ''}${error ? ` · ${error}` : ''}`);
    }
  } finally {
    await web?.browser.close();
  }

  if (failed.length) throw new Error(`Cảnh hỏng: ${failed.join(', ')}. Ảnh lúc hỏng: ${video.dir}/loi-<cảnh>.png. Sửa kịch bản rồi quay lại đúng các cảnh này.`);
}

module.exports = { record };
