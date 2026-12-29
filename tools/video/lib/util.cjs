/* Phần dùng chung của công cụ quay video: đường dẫn, chạy lệnh, đọc kịch bản. */
const { execFile, execFileSync, execSync } = require('node:child_process');
const fs = require('node:fs');
const { constants, setPriority } = require('node:os');
const { dirname, join, resolve } = require('node:path');

const ROOT = resolve(__dirname, '../../..');
// Nằm ngoài repo: agent chạy trong bản sao repo skills không được đọc nhầm CLAUDE.md của repo này
const WORK = resolve(process.env.TM_VIDEO_DIR || join(ROOT, '../tm-video'));
const APP = join(WORK, 'app');
const SKILLS = join(WORK, 'claude-testing-skills-new');
const PORT = Number(process.env.TM_VIDEO_PORT || 8020);
const BASE = `http://127.0.0.1:${PORT}`;
const STATE = join(WORK, 'state.json');

/** Khổ hình: xuất 4K, khung giao diện 1600×780 điểm CSS chiếu đúng 1:1 điểm ảnh, không phóng thu nên viền 1px không mất */
const SIZE = { width: 3840, height: 2160, fps: 60, dpr: 2.1, css: { width: 1600, height: 780 }, frame: { x: 240, y: 72, width: 3360, height: 1638 } };

const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const read = (file) => fs.readFileSync(file, 'utf8');
const state = () => (fs.existsSync(STATE) ? JSON.parse(read(STATE)) : {});
const saveState = (values) => fs.writeFileSync(STATE, JSON.stringify({ ...state(), ...values }, null, 1));

/** Tên tạm dành cho lệnh đang chạy trong Claude Code: bỏ đi để tiến trình con không tưởng mình là phiên con */
const cleanEnv = (extra = {}) => ({ ...Object.fromEntries(Object.entries(process.env).filter(([k]) => !/^(CLAUDE|ANTHROPIC|ELECTRON|VSCODE)/.test(k))), ...extra });

/** Chạy ở mức ưu tiên thấp: ghép 4K dùng hết CPU, người dùng vẫn phải làm việc khác trên máy được */
const calm = (child) => {
  try {
    setPriority(child.pid, constants.priority.PRIORITY_BELOW_NORMAL);
  } catch { /* tiến trình đã xong */ }

  return child;
};

const run = (bin, args, options = {}) => new Promise((ok, no) => {
  calm(execFile(bin, args, { maxBuffer: 1e9, windowsHide: true, ...options }, (error, out, err) => (error ? no(new Error(`${bin}: ${(err || out || error.message).slice(0, 1500)}`)) : ok(out))));
});
const ff = (args) => run('ffmpeg', ['-hide_banner', '-v', 'error', '-y', ...args]);
const seconds = (file) => Number(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', file], { encoding: 'utf8' }));

/** Chạy nhiều việc, mỗi lúc tối đa n việc */
async function pool(n, jobs) {
  const left = [...jobs];
  await Promise.all(Array.from({ length: n }, async () => {
    while (left.length) await left.shift()();
  }));
}

function php() {
  const wamp = 'C:/wamp64/bin/php';
  const found = [process.env.TM_PHP, 'php', ...(fs.existsSync(wamp) ? fs.readdirSync(wamp).sort((a, b) => b.localeCompare(a, 'en', { numeric: true })).map((d) => `${wamp}/${d}/php.exe`) : [])];

  for (const bin of found.filter(Boolean)) {
    try {
      if (Number(execFileSync(bin, ['-r', 'echo PHP_VERSION_ID;'], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], env: { ...process.env, XDEBUG_MODE: 'off' } })) >= 80400) return bin;
    } catch { /* thử bản sau */ }
  }

  throw new Error('Không thấy PHP 8.4 trở lên. Đặt biến TM_PHP trỏ tới php.');
}

const playwright = () => require(join(execSync('npm root -g', { encoding: 'utf8' }).trim(), 'playwright'));

/** Kịch bản: tools/video/kich-ban/<tên>.cjs, hoặc đường dẫn tới file .cjs khác */
function script(name) {
  const file = name && [join(__dirname, '../kich-ban', `${name}.cjs`), resolve(name)].find((f) => f.endsWith('.cjs') && fs.existsSync(f));
  if (!file) throw new Error(`Không thấy kịch bản "${name ?? ''}". Xem danh sách: node tools/video/video.cjs`);
  const video = require(file);
  const id = file.replace(/\\/g, '/').split('/').pop().replace('.cjs', '');
  const ids = video.scenes.map((s) => s.id);
  const twice = ids.filter((x, i) => ids.indexOf(x) !== i);
  if (twice.length || ids.some((x) => !/^[a-z0-9-]+$/.test(x))) throw new Error(`Mã cảnh trùng hoặc sai (chỉ a-z, 0-9, dấu -): ${twice.join(', ') || ids.filter((x) => !/^[a-z0-9-]+$/.test(x)).join(', ')}`);
  const dir = join(WORK, 'video', id);
  fs.mkdirSync(dir, { recursive: true });

  return { ...video, id, dir, rec: join(dir, 'rec') };
}

/** Mọi đoạn có lời: mở đầu, từng cảnh, kết */
const spoken = (video) => [
  ...(video.intro ? [{ id: '_in', say: video.intro.say }] : []),
  ...video.scenes.map(({ id, say }) => ({ id, say })),
  ...(video.outro ? [{ id: '_out', say: video.outro.say }] : []),
];

module.exports = { APP, BASE, PORT, ROOT, SIZE, SKILLS, WORK, calm, cleanEnv, dirname, ff, fs, join, php, playwright, pool, read, resolve, run, saveState, script, seconds, sleep, spoken, state };
