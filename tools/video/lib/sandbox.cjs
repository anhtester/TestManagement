/*
  Bản sao để quay: mã đã commit (HEAD), database tm_video, storage và repo skills riêng, chạy ở cổng 8020.
  Quay thoải mái thao tác ghi mà không đụng dữ liệu thật. Không gửi gì ra ngoài: Telegram, Slack, email bị gỡ khỏi bản sao,
  mọi yêu cầu HTTPS của app (Jira, GitLab, GitHub…) đi vào một cổng không có ai nghe.
*/
const { spawn } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { get } = require('node:http');
const { delimiter } = require('node:path');
const { APP, BASE, PORT, ROOT, SKILLS, WORK, cleanEnv, dirname, fs, join, php, read, run, saveState, sleep, state } = require('./util.cjs');

const DB = 'tm_video';
const ADMIN = 'admin@example.com';
const say = (text) => console.log(`  ${text}`);

const env = (file) => Object.fromEntries([...read(file).matchAll(/^([A-Z0-9_]+)=(.*)$/gm)].map(([, k, v]) => [k, v.trim().replace(/^"(.*)"$/, '$1')]));

function mysqlBin(name) {
  const wamp = 'C:/wamp64/bin/mysql';
  const dirs = fs.existsSync(wamp) ? fs.readdirSync(wamp).sort((a, b) => b.localeCompare(a, 'en', { numeric: true })) : [];

  return dirs.map((d) => `${wamp}/${d}/bin/${name}.exe`).find((f) => fs.existsSync(f)) ?? name;
}

function mysql(source) {
  const login = [`-h${source.DB_HOST}`, `-P${source.DB_PORT || 3306}`, `-u${source.DB_USERNAME}`];
  const secret = { env: { ...process.env, MYSQL_PWD: source.DB_PASSWORD ?? '' } };

  return {
    query: (sql, db = []) => run(mysqlBin('mysql'), [...login, '-N', ...[db].flat(), '-e', sql], secret),
    dump: (file) => run(mysqlBin('mysqldump'), [...login, '--single-transaction', '--skip-lock-tables', `--result-file=${file}`, source.DB_DATABASE], secret),
    load: (file) => run(mysqlBin('mysql'), [...login, DB, '-e', `source ${file.replace(/\\/g, '/')}`], secret),
  };
}

const copy = async (from, to, skip = []) => {
  if (process.platform !== 'win32') return run('rsync', ['-a', '--delete', ...skip.map((s) => `--exclude=${s}`), `${from}/`, `${to}/`]);
  // robocopy trả mã 1 đến 7 khi chép thành công
  return new Promise((ok, no) => spawn('robocopy', [from, to, '/MIR', '/MT:16', '/NFL', '/NDL', '/NJH', '/NJS', ...(skip.length ? ['/XD', ...skip] : [])], { stdio: 'ignore' }).on('error', no).on('close', (code) => (code < 8 ? ok() : no(new Error(`robocopy ${from}: mã ${code}`)))));
};

/** Mã nguồn và giao diện đúng bản đã commit; phần đang sửa dở trong thư mục làm việc không lọt vào video */
async function code(bin) {
  const head = (await run('git', ['rev-parse', 'HEAD'], { cwd: ROOT })).trim();
  if (state().commit === head && fs.existsSync(join(APP, 'public/build/manifest.json'))) return say(`Mã: giữ bản ${head.slice(0, 7)}`);

  const tar = join(WORK, 'app.tar');
  fs.mkdirSync(APP, { recursive: true });
  // bỏ mã cũ, giữ vendor để khỏi chép lại
  for (const name of fs.readdirSync(APP)) if (name !== 'vendor') fs.rmSync(join(APP, name), { recursive: true, force: true });
  await run('git', ['archive', '--format=tar', '-o', tar, 'HEAD'], { cwd: ROOT });
  await Promise.all([run('tar', ['-xf', 'app.tar', '-C', 'app'], { cwd: WORK }), copy(join(ROOT, 'vendor'), join(APP, 'vendor'))]);
  fs.rmSync(tar);
  for (const d of ['app/private', 'app/public', 'framework/views', 'framework/sessions', 'framework/cache/data', 'logs']) fs.mkdirSync(join(APP, 'storage', d), { recursive: true });
  writeEnv();

  const modules = join(APP, 'node_modules');
  fs.symlinkSync(join(ROOT, 'node_modules'), modules, 'junction');
  try {
    await run('npm run build', [], { cwd: APP, shell: true, env: cleanEnv({ PATH: `${dirname(bin)}${delimiter}${process.env.PATH}`, XDEBUG_MODE: 'off' }) });
  } finally {
    fs.unlinkSync(modules); // chỉ gỡ liên kết, không đụng node_modules thật
  }
  saveState({ commit: head });
  say(`Mã: đã dựng bản ${head.slice(0, 7)}`);
}

function writeEnv() {
  const own = { APP_ENV: 'local', APP_DEBUG: 'false', APP_URL: BASE, DB_DATABASE: DB, MAIL_MAILER: 'log', SESSION_COOKIE: 'tm_video_session', QUEUE_CONNECTION: 'sync', LOG_LEVEL: 'error' };
  const kept = read(join(ROOT, '.env')).split(/\r?\n/).filter((line) => !(line.split('=')[0] in own));
  fs.writeFileSync(join(APP, '.env'), `${kept.join('\n')}\n${Object.entries(own).map(([k, v]) => `${k}=${v}`).join('\n')}\n`);
}

/** Dữ liệu mới chép từ app thật */
async function data(bin) {
  const source = env(join(ROOT, '.env'));
  if (source.DB_CONNECTION !== 'mysql' || source.DB_DATABASE === DB) throw new Error('Bản sao cần app thật chạy MySQL, database khác tm_video.');
  const db = mysql(source);
  const file = join(WORK, 'data.sql');
  await Promise.all([db.dump(file), copy(join(ROOT, 'storage/app'), join(APP, 'storage/app'), [join(ROOT, 'storage/app/private/backups')])]);
  await db.query(`drop database if exists ${DB}; create database ${DB} character set utf8mb4 collate utf8mb4_unicode_ci`);
  await db.load(file);
  fs.rmSync(file);
  // không còn địa chỉ nào để gửi tin, không còn phiên đăng nhập của ai
  await db.query("delete from user_channels; delete from system_settings where `key` like 'telegram.%' or `key` like 'slack.%' or `key` like 'mail.%'; delete from sessions; delete from cache; delete from jobs; update users set two_factor_secret = null, two_factor_confirmed_at = null", DB);
  writeEnv();
  await run(bin, ['artisan', 'migrate', '--force'], { cwd: APP, env: cleanEnv({ XDEBUG_MODE: 'off' }) });

  // file sao lưu của app thật không chép sang, tạo vài bản mới cho trang Sao lưu dữ liệu khỏi trống
  await run(bin, ['artisan', 'tinker', '--execute=for ($i = 0; $i < 3; $i++) { app(App\\Backup\\BackupStore::class)->create(); }'], { cwd: APP, env: cleanEnv({ XDEBUG_MODE: 'off' }) });

  const password = randomBytes(6).toString('hex');
  await run(bin, ['artisan', 'tinker', `--execute=App\\Models\\User::where('email', '${ADMIN}')->firstOrFail()->forceFill(['password' => Illuminate\\Support\\Facades\\Hash::make('${password}')])->save();`], { cwd: APP, env: cleanEnv({ XDEBUG_MODE: 'off' }) });
  saveState({ admin: { email: ADMIN, password }, data: new Date().toISOString() });
  say('Dữ liệu: đã chép sang database tm_video, gỡ các kênh gửi tin');
}

/** Bản sao repo skills, .env trỏ về cổng quay: lệnh tm và runner chạy thật ở đây */
async function skills() {
  const from = [process.env.TM_SKILLS_REPO, join(ROOT, '../ClaudeCode/claude-testing-skills-new'), join(ROOT, '../claude-testing-skills-new'), 'D:/TestingSkills/claude-testing-skills-new'].find((d) => d && fs.existsSync(join(d, 'scripts/test-management/tm.mjs')));
  if (!from) return say('Repo skills: không thấy (đặt TM_SKILLS_REPO), các cảnh terminal sẽ không quay được');
  fs.rmSync(SKILLS, { recursive: true, force: true });
  await run('git', ['clone', '-q', from, SKILLS]);
  if (fs.existsSync(join(from, '.env'))) fs.writeFileSync(join(SKILLS, '.env'), read(join(from, '.env')).replace(/^TM_URL=.*$/m, `TM_URL=${BASE}`).replace(/^TM_RUNNER_TOKEN=.*\r?\n?/m, ''));
  await run('git', ['config', 'user.name', 'demo'], { cwd: SKILLS });
  await run('git', ['config', 'user.email', 'demo@example.com'], { cwd: SKILLS });
  fs.appendFileSync(join(SKILLS, '.git/info/exclude'), '\n.vscode/\n');
  say('Repo skills: đã tạo bản sao');
}

const alive = () => new Promise((done) => {
  const request = get(`${BASE}/login`, { timeout: 4000 }, (res) => {
    res.resume();
    done(res.statusCode === 200);
  });
  request.on('timeout', () => request.destroy()).on('error', () => done(false));
});

/** Bật app nếu chưa chạy. HTTPS_PROXY trỏ vào cổng 9: app không gọi được ra Internet */
async function serve(bin = php()) {
  if (await alive()) {
    if (!state().server) throw new Error(`Cổng ${PORT} đang có chương trình khác dùng. Đặt TM_VIDEO_PORT sang cổng khác.`);

    return;
  }
  const child = spawn(bin, ['-d', 'variables_order=EGPCS', '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-S', `127.0.0.1:${PORT}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], {
    cwd: join(APP, 'public'), detached: true, stdio: 'ignore', windowsHide: true, env: cleanEnv({ XDEBUG_MODE: 'off', HTTPS_PROXY: 'http://127.0.0.1:9', https_proxy: 'http://127.0.0.1:9' }),
  });
  child.unref();
  saveState({ server: child.pid });
  for (let i = 0; i < 40 && !(await alive()); i++) await sleep(500);
  if (!(await alive())) throw new Error('App quay không lên. Xem storage/logs trong thư mục bản sao.');
}

function kill(key) {
  const pid = state()[key];
  if (!pid) return;
  try {
    process.platform === 'win32' ? require('node:child_process').execFileSync('taskkill', ['/PID', String(pid), '/T', '/F'], { stdio: 'ignore' }) : process.kill(-pid);
  } catch { /* đã tắt */ }
  saveState({ [key]: null });
}

async function up({ fresh = false } = {}) {
  const bin = php();
  fs.mkdirSync(WORK, { recursive: true });
  const ready = !fresh && state().data && state().commit;
  if (!ready) {
    kill('runner');
    kill('server');
    await Promise.all([code(bin), skills()]);
    await data(bin);
  }
  await serve(bin);
  say(`App quay: ${BASE}`);
}

/** Xoá app, database và các file .env của bản sao; cảnh đã quay và giọng đọc giữ lại */
async function down() {
  kill('runner');
  kill('server');
  await mysql(env(join(ROOT, '.env'))).query(`drop database if exists ${DB}`);
  await sleep(800); // Windows nhả file của tiến trình vừa tắt
  for (const d of [APP, SKILLS, join(WORK, 'vscode')]) fs.rmSync(d, { recursive: true, force: true, maxRetries: 5 });
  fs.rmSync(join(WORK, 'state.json'), { force: true });
  say('Đã dọn bản sao (cảnh đã quay và giọng đọc vẫn giữ)');
}

module.exports = { down, kill, serve, up };
