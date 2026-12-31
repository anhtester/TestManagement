#!/usr/bin/env node
/*
  Chạy test của TestManagement theo nhóm, chia đều ra nhiều tiến trình chạy cùng lúc:
    node tools/test.cjs                 xem các nhóm
    node tools/test.cjs smoke           luồng chính: test PHP + đi qua giao diện bằng Chrome thật, có cửa sổ
    node tools/test.cjs ticket quyen    nhóm phụ theo tính năng (tools/test-groups.json)
    node tools/test.cjs changed         nhóm ứng với file đang sửa (so với origin/main, tính cả file chưa commit)
    node tools/test.cjs all             toàn bộ test PHP
    node tools/test.cjs ui              chỉ phần giao diện của smoke
    node tools/test.cjs hanh-vi         dò hành vi mọi trang: bấm đúp, mất nội dung đang nhập, khoảng cách (tools/ui-behavior.js)
    node tools/test.cjs code            định dạng, PHPStan, TypeScript, như GitHub Actions
  Thêm --no-ui để bỏ phần giao diện của smoke, --time để xem từng bước giao diện mất bao lâu. Mã thoát 0 là đạt hết.
  PHP: biến TM_PHP, hoặc php 8.4 trở lên trong PATH, hoặc bản mới nhất của WAMP.
*/
const { execFileSync, spawn } = require('node:child_process');
const { existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync } = require('node:fs');
const { createServer } = require('node:net');
const { cpus, tmpdir } = require('node:os');
const { delimiter, dirname, join, resolve } = require('node:path');

const ROOT = resolve(__dirname, '..');
const GROUPS = JSON.parse(readFileSync(join(__dirname, 'test-groups.json'), 'utf8'));
const WORKERS = Math.max(1, Math.min(5, Math.floor(cpus().length / 2)));

function php() {
  const wamp = 'C:/wamp64/bin/php';
  const found = [process.env.TM_PHP, 'php', ...(existsSync(wamp) ? readdirSync(wamp).sort((a, b) => b.localeCompare(a, 'en', { numeric: true })).map((d) => `${wamp}/${d}/php.exe`) : [])];

  for (const bin of found.filter(Boolean)) {
    try {
      if (execFileSync(bin, ['-r', 'echo PHP_VERSION_ID;'], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], env: { ...process.env, XDEBUG_MODE: 'off' } }) >= 80400) return bin;
    } catch { /* thử bản sau */ }
  }

  throw new Error('Không thấy PHP 8.4 trở lên. Đặt biến TM_PHP trỏ tới php.');
}

/** Mọi file test: tên lớp → số hàm test, để chia đều việc */
function testFiles(dir = join(ROOT, 'tests')) {
  return Object.assign({}, ...readdirSync(dir, { withFileTypes: true }).map((e) => {
    const path = join(dir, e.name);
    if (e.isDirectory()) return testFiles(path);
    return e.name.endsWith('Test.php') ? { [e.name.slice(0, -4)]: (readFileSync(path, 'utf8').match(/function test_/g) ?? []).length } : {};
  }));
}

const run = (bin, args, env = {}, cwd = ROOT) => new Promise((done) => {
  const child = spawn(bin, args, { cwd, env: { ...process.env, ...env } });
  let out = '';
  child.stdout.on('data', (d) => (out += d));
  child.stderr.on('data', (d) => (out += d));
  child.on('error', (e) => done({ code: 1, out: e.message }));
  child.on('close', (code) => done({ code: code ?? 1, out }));
});

/** Chia việc theo số test, tiến trình nào đang ít thì nhận tiếp */
function split(names, sizes) {
  const parts = Array.from({ length: Math.min(WORKERS, names.length) }, () => ({ size: 0, names: [] }));

  for (const name of [...names].sort((a, b) => sizes[b] - sizes[a])) {
    const part = parts.reduce((a, b) => (b.size < a.size ? b : a));
    part.names.push(name);
    part.size += sizes[name] + 1;
  }

  return parts.map((p) => p.names);
}

const unescape = (s) => s.replace(/&#(\d+);/g, (_, n) => String.fromCharCode(n)).replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&apos;/g, "'").replace(/&amp;/g, '&');

/** Đọc JUnit của PHPUnit: số test, test hỏng */
function junit(file) {
  const xml = existsSync(file) ? readFileSync(file, 'utf8') : '';
  const cases = [...xml.matchAll(/<testcase name="([^"]*)"[^>]*?class="([^"]*)"[^>]*?(?:\/>|>([\s\S]*?)<\/testcase>)/g)];

  return {
    total: cases.length,
    skipped: cases.filter((c) => /<skipped/.test(c[3] ?? '')).length,
    failed: cases.filter((c) => /<(failure|error)/.test(c[3] ?? '')).map((c) => ({ name: `${c[2].split('\\').pop()}::${unescape(c[1])}`, why: unescape((c[3].match(/<(?:failure|error)[^>]*>([\s\S]*?)<\//) ?? [])[1] ?? '').split('\n').slice(1, 14).join('\n      ').slice(0, 1200) })),
  };
}

async function phpTests(bin, names, tmp) {
  const parts = split(names, testFiles());
  const started = Date.now();
  let failed = 0;
  let total = 0;
  let skipped = 0;

  // TEST_TOKEN riêng để các tiến trình không giẫm lên thư mục của Storage::fake; VIEW_COMPILED_PATH riêng vì trên Windows hai tiến
  // trình cùng biên dịch một view thì một bên bị "Access is denied", báo hỏng oan khi bộ nhớ đệm view vừa bị xoá (gặp 01-01-2027)
  const results = await Promise.all(parts.map(async (part, i) => {
    const log = join(tmp, `junit-${i}.xml`);
    const views = join(tmp, `views-${i}`);
    mkdirSync(views);
    const { code, out } = await run(bin, ['vendor/bin/phpunit', '--filter', `/\\\\(${part.join('|')})::/`, '--log-junit', log, '--no-progress'], { XDEBUG_MODE: 'off', TEST_TOKEN: `g${i + 1}`, VIEW_COMPILED_PATH: views });

    return { part, code, out, ...junit(log) };
  }));

  for (const r of results) {
    total += r.total;
    skipped += r.skipped;
    failed += r.failed.length;
    r.failed.forEach((f) => console.log(`  ✗ ${f.name}\n      ${f.why}`));

    if (r.code !== 0 && r.failed.length === 0) {
      failed++;
      console.log(`  ✗ tiến trình chạy ${r.part.join(', ')} dừng giữa chừng:\n${r.out.slice(-1500)}`);
    }
  }

  console.log(`${failed ? '✗' : '✓'} Test PHP: ${total - failed - skipped} đạt, ${failed} hỏng${skipped ? `, ${skipped} bỏ qua` : ''} (${names.length} file, ${parts.length} tiến trình, ${Math.round((Date.now() - started) / 1000)} giây)`);

  return failed === 0;
}

const freePort = () => new Promise((done) => {
  const s = createServer().listen(0, '127.0.0.1', () => {
    const { port } = s.address();
    s.close(() => done(port));
  });
});

/**
 * Dò hành vi trên app thử có dự án mẫu. Mọi lệnh ghi bị chặn ở trình duyệt nên nhiều tiến trình dùng chung một database được.
 * TM_ONLY="tickets|members" để chỉ dò vài trang.
 */
async function behavior(servers) {
  // mỗi phần một profile Chrome riêng, một cửa sổ thật (người dùng chọn 5 luồng, 27-12-2026)
  const parts = Math.min(5, WORKERS);
  const results = await Promise.all(Array.from({ length: parts }, (_, k) => run(process.execPath, ['tools/browser.cjs', 'tools/ui-behavior.js'], {
    TM_BASE: [...servers.slice(k * 2), ...servers.slice(0, k * 2)].join(','), TM_PART: `${k + 1}/${parts}`, TM_PROJECT: 'DEMO',
  })));
  const total = { pages: 0, dialogs: 0, forms: 0, submits: 0 };
  const issues = [], errors = [];

  for (const { code, out } of results) {
    let r = null;
    try { r = JSON.parse(out); } catch { /* báo ở dưới */ }

    if (code !== 0 || !r) {
      console.log(`✗ Hành vi: ${out.slice(-800)}`);

      return false;
    }

    Object.keys(total).forEach((k) => { total[k] += r[k]; });
    issues.push(...r.issues);
    errors.push(...r.errors);
  }

  issues.sort().forEach((i) => console.log(`  ✗ ${i.join(' · ')}`));
  errors.forEach((e) => console.log(`  ? chưa thử được: ${e.join(' · ')}`));
  console.log(`${issues.length ? '✗' : '✓'} Hành vi: ${issues.length} lỗi, ${errors.length} nút chưa thử được (${total.pages} trang, ${total.dialogs} hộp thoại, ${total.forms} form, ${total.submits} lần bấm đúp)`);

  return issues.length === 0;
}

/** Dựng app riêng trên SQLite và thư mục storage tạm, đi qua các luồng chính bằng Chrome thật, có cửa sổ, xong thì xoá */
async function ui(bin, tmp, scan = false) {
  if (!existsSync(join(ROOT, 'public/build/manifest.json'))) {
    console.log('✗ Giao diện: chưa có bản dựng. Chạy npm run build trước.');

    return false;
  }

  const storage = join(tmp, 'storage');
  ['app/private', 'app/public', 'framework/views', 'framework/sessions', 'framework/cache/data', 'logs'].forEach((d) => mkdirSync(join(storage, d), { recursive: true }));
  const port = await freePort();
  const env = {
    XDEBUG_MODE: 'off', APP_ENV: 'local', APP_DEBUG: 'true', APP_URL: `http://127.0.0.1:${port}`, DB_CONNECTION: 'sqlite', DB_URL: '', DB_DATABASE: join(tmp, 'db.sqlite').replace(/\\/g, '/'),
    SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log', LARAVEL_STORAGE_PATH: storage.replace(/\\/g, '/'),
  };
  require('node:fs').writeFileSync(join(tmp, 'db.sqlite'), '');
  const started = Date.now();
  const migrated = await run(bin, ['artisan', 'migrate', '--force', '--seed'], env);

  if (migrated.code !== 0) {
    console.log(`✗ Giao diện: không dựng được app thử\n${migrated.out.slice(-1500)}`);

    return false;
  }

  if (scan) {
    const demo = await run(bin, ['artisan', 'tinker', '--execute=app(App\\Demo\\DemoProject::class)->create(App\\Models\\User::where("is_admin", true)->firstOrFail());'], env);
    if (demo.code !== 0) {
      console.log(`✗ Hành vi: không tạo được dự án mẫu\n${demo.out.slice(-800)}`);

      return false;
    }
  }

  // `php -S` không đưa biến môi trường vào $_ENV / $_SERVER, thiếu EGPCS thì Laravel bỏ qua LARAVEL_STORAGE_PATH và app thử
  // dùng chung storage thật: việc nền của nó (avatars:prune) xoá mất file của người đang dùng
  const serve = (at) => spawn(bin, ['-d', 'variables_order=EGPCS', '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-S', `127.0.0.1:${at}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], { cwd: join(ROOT, 'public'), env: { ...process.env, ...env }, stdio: 'ignore' });
  // `php -S` trả lời từng yêu cầu một: dò nhiều trang cùng lúc thì cần nhiều cổng
  const ports = [port];
  for (let i = 1; scan && i < 10; i++) ports.push(await freePort());
  const running = ports.map(serve);

  try {
    let up = false;

    for (let i = 0; i < 40 && !up; i++) {
      up = await fetch(`${env.APP_URL}/login`).then((r) => r.ok, () => false);
      if (!up) await new Promise((r) => setTimeout(r, 250));
    }

    if (!up) {
      console.log('✗ Giao diện: app thử không trả lời ở trang đăng nhập.');

      return false;
    }

    // mở trang đăng nhập là Laravel ghi phiên: không thấy trong thư mục tạm nghĩa là đang ghi vào storage thật, dừng ngay
    if (readdirSync(join(storage, 'framework/sessions')).length === 0) {
      console.log('✗ Giao diện: app thử không dùng thư mục storage riêng, dừng để khỏi đụng file thật.');

      return false;
    }

    if (scan) return await behavior(ports.map((p) => `http://127.0.0.1:${p}`));

    const { code, out } = await run(process.execPath, ['tools/browser.cjs', 'tools/smoke-ui.js'], { TM_BASE: env.APP_URL });
    let steps = null;
    try { steps = JSON.parse(out); } catch { /* in nguyên văn ở dưới */ }

    if (code !== 0 || !steps) {
      console.log(`✗ Giao diện: ${out.slice(-1500)}`);

      return false;
    }

    const bad = steps.filter((s) => s.error);
    if (process.argv.includes('--time')) steps.forEach((s) => console.log(`  ${String(s.ms).padStart(6)} ms  ${s.step}`));
    bad.forEach((s) => console.log(`  ✗ ${s.step}\n      ${s.error}`));

    if (bad.length && existsSync(join(storage, 'logs/laravel.log'))) {
      const errors = readFileSync(join(storage, 'logs/laravel.log'), 'utf8').split('\n').filter((l) => /\.ERROR:/.test(l)).slice(-3);
      errors.forEach((l) => console.log(`      log: ${l.slice(0, 400)}`));
    }

    console.log(`${bad.length ? '✗' : '✓'} Giao diện: ${steps.length - bad.length} bước đạt, ${bad.length} hỏng (${Math.round((Date.now() - started) / 1000)} giây)`);

    return bad.length === 0;
  } finally {
    running.forEach((s) => s.kill());
    await new Promise((r) => setTimeout(r, 300));
  }
}

/** docs/roadmap.html sửa tay mỗi ngày: thiếu một dấu phẩy là cả trang trắng */
function roadmap() {
  try {
    const html = readFileSync(join(ROOT, 'docs/roadmap.html'), 'utf8');
    // trạng thái lạ thì trang không báo gì, việc đó chỉ biến mất khỏi mọi số đếm (gặp 27-12-2026)
    const odd = html.match(/\{p:\d+,g:\d+,s:'(?!done'|doing'|todo'|drop')[^']*'/);
    if (odd) return { code: 1, out: `Trạng thái không có: ${odd[0]}` };
    [...html.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/g)].forEach((m) => new (require('node:vm').Script)(m[1]));

    return { code: 0, out: '' };
  } catch (e) {
    return { code: 1, out: String(e.stack).split('\n').slice(0, 4).join('\n').slice(0, 600) };
  }
}

/** Dấu gạch dài (U+2014): không dùng ở đâu, trừ bộ đọc file phải nhận tài liệu cũ (rule ngon-ngu-va-tai-lieu) */
function longDashes() {
  try {
    const out = execFileSync('git', ['grep', '-nI', '--untracked', String.fromCharCode(0x2014), '--', ':!public/trace-viewer', ':!tests', ':!app/Ingest', ':!resources/js/lib/markdown.ts'], { cwd: ROOT, encoding: 'utf8' });

    return { code: 1, out: `Thay bằng "-":\n${out}` };
  } catch (e) {
    return { code: e.status === 1 ? 0 : 1, out: String(e.stderr ?? e.message) }; // git grep không thấy gì thì trả 1
  }
}

/** Thử giao diện bằng Chrome chạy ẩn là cấm tuyệt đối (người dùng chốt 27-12-2026, rule giao-dien) */
function visibleBrowser() {
  const hidden = ['headless', '\\s*[:=]\\s*(true|.new)|--', 'headless']; // tách ra để bước này không tự bắt chính nó
  try {
    const out = execFileSync('git', ['grep', '-nIE', '--untracked', `${hidden[0]}${hidden[1]}${hidden[2]}`, '--', 'tools', 'docker', '.github', '.claude'], { cwd: ROOT, encoding: 'utf8' });

    return { code: 1, out: `Không được chạy Chrome ẩn, dùng tools/browser.cjs:\n${out}` };
  } catch (e) {
    return { code: e.status === 1 ? 0 : 1, out: String(e.stderr ?? e.message) };
  }
}

/** Các bước kiểm mã của GitHub Actions, chạy cùng lúc */
async function code(bin) {
  // npx trên Windows là file .cmd, phải gọi qua cmd
  const node = (tool, args) => (process.platform === 'win32' ? run('cmd', ['/c', 'npx', tool, ...args]) : run('npx', [tool, ...args]));
  const checks = {
    'Định dạng PHP (pint)': run(bin, ['vendor/bin/pint', '--parallel', '--test']),
    'PHPStan': run(bin, ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G'], { XDEBUG_MODE: 'off' }),
    'TypeScript': node('tsc', ['--noEmit']),
    'Định dạng, lint giao diện (vp)': node('vp', ['check']),
    'Trang lộ trình': roadmap(),
    'Không có dấu gạch dài': longDashes(),
    'Không chạy Chrome ẩn': visibleBrowser(),
  };
  let ok = true;

  for (const [name, check] of Object.entries(checks)) {
    const r = await check;
    ok &&= r.code === 0;
    console.log(`${r.code === 0 ? '✓' : '✗'} ${name}${r.code === 0 ? '' : `\n${r.out.slice(-3000)}`}`);
  }

  return ok;
}

/** Nhóm ứng với file đang sửa; file test đang sửa thì chạy chính nó */
function changed(files) {
  const git = (...args) => execFileSync('git', args, { cwd: ROOT, encoding: 'utf8' }).split('\n').filter(Boolean);
  const paths = [...new Set([...git('diff', '--name-only', 'origin/main'), ...git('ls-files', '--others', '--exclude-standard')])];
  const names = new Set(paths.filter((p) => p.startsWith('tests/')).map((p) => p.split('/').pop().replace('.php', '')).filter((n) => n in files));
  const groups = Object.entries(GROUPS.features).filter(([, g]) => g.paths.some((p) => paths.some((f) => f.startsWith(p)))).map(([k]) => k);
  // bảng, model, route dùng chung: không đoán được phần nào bị ảnh hưởng nên thêm nhóm smoke
  const shared = paths.some((p) => /^(app\/Models|database|routes|bootstrap|config)\//.test(p));
  groups.flatMap((g) => GROUPS.features[g].tests).concat(shared ? GROUPS.smoke.tests : []).forEach((t) => names.add(t));
  console.log(`${paths.length} file đang sửa → ${[...groups, ...(shared ? ['smoke'] : [])].join(', ') || 'không nhóm nào'}`);

  return [...names];
}

(async () => {
  const args = process.argv.slice(2);
  const wanted = args.filter((a) => !a.startsWith('--'));
  const files = testFiles();
  const listed = [GROUPS.smoke, ...Object.values(GROUPS.features)].flatMap((g) => g.tests);
  const gone = [...new Set(listed.filter((t) => !(t in files)))];
  const loose = Object.keys(files).filter((t) => !listed.includes(t));

  // nhóm khai sai thì test bị bỏ sót mà vẫn báo đạt: dừng
  if (gone.length) throw new Error(`tools/test-groups.json nhắc tới test không có: ${gone.join(', ')}`);
  if (loose.length) throw new Error(`Test chưa thuộc nhóm nào, thêm vào tools/test-groups.json: ${loose.join(', ')}`);

  if (!wanted.length) {
    const count = (g) => g.tests.reduce((n, t) => n + files[t], 0);
    console.log(`smoke         ${count(GROUPS.smoke)} test + giao diện. ${GROUPS.smoke.about}`);
    Object.entries(GROUPS.features).forEach(([k, g]) => console.log(`${k.padEnd(13)} ${count(g)} test. ${g.about}`));
    console.log(`all           ${Object.values(files).reduce((a, b) => a + b, 0)} test\nchanged · ui · hanh-vi · code`);

    return;
  }

  const special = ['smoke', 'all', 'changed', 'ui', 'hanh-vi', 'code'];
  const unknown = wanted.filter((w) => !special.includes(w) && !(w in GROUPS.features));
  if (unknown.length) throw new Error(`Không có nhóm ${unknown.join(', ')}. Chạy node tools/test.cjs để xem các nhóm.`);

  const bin = php();
  const names = new Set();
  if (wanted.includes('all')) Object.keys(files).forEach((t) => names.add(t));
  if (wanted.includes('smoke')) GROUPS.smoke.tests.forEach((t) => names.add(t));
  if (wanted.includes('changed')) changed(files).forEach((t) => names.add(t));
  wanted.forEach((w) => GROUPS.features[w]?.tests.forEach((t) => names.add(t)));
  // artisan, wayfinder gọi "php" trống
  if (bin !== 'php') process.env.PATH = dirname(bin) + delimiter + process.env.PATH;

  const tmp = mkdtempSync(join(tmpdir(), 'tm-test-'));
  let ok = true;

  try {
    const withUi = wanted.includes('ui') || (wanted.includes('smoke') && !args.includes('--no-ui'));
    ok = (await Promise.all([names.size ? phpTests(bin, [...names], tmp) : true, withUi ? ui(bin, tmp) : true])).every(Boolean);
    if (wanted.includes('hanh-vi')) ok = (await ui(bin, mkdtempSync(join(tmp, 'scan-')), true)) && ok;
    if (wanted.includes('code')) ok = (await code(bin)) && ok;
  } finally {
    rmSync(tmp, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
  }

  process.exitCode = ok ? 0 : 1;
})().catch((e) => {
  console.error(e.message);
  process.exitCode = 1;
});
