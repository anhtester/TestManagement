/*
  Bộ dò HÀNH VI giao diện: tự bấm từng nút trên từng trang, mở được hộp thoại hay form nào thì thử như người dùng lỡ tay.
    node tools/test.cjs hanh-vi                       dựng app thử riêng có dự án mẫu rồi dò
    TM_BASE=http://127.0.0.1:8010 node tools/browser.cjs tools/ui-behavior.js    dò app đang chạy (nhiều địa chỉ cách nhau bằng dấu phẩy thì chia việc)
  Mọi yêu cầu ghi (POST, PUT, PATCH, DELETE) bị chặn ở trình duyệt nên không đổi dữ liệu. Không chạy vào app người khác đang dùng.
  Trả về { pages, dialogs, forms, submits, errors, issues }, mỗi mục của issues là [loại, trang, nút mở, chi tiết]:
    outside / escape / close   đang nhập dở mà bấm ra ngoài / Esc / nút X thì mất nội dung, không hỏi
    nag                        chưa nhập gì mà đóng hộp thoại vẫn bị hỏi
    double                     bấm đúp nút gửi thì gửi hai yêu cầu giống nhau
    busy                       đang gửi mà nút vẫn bấm được, không có dấu hiệu gì
    leave                      form cả trang đang nhập dở, bấm sang trang khác thì mất, không hỏi
    focus                      mở hộp thoại mà con trỏ bàn phím không vào trong
    scan                       lỗi của tools/ui-scan.js: trang ở 1313px và 400px, và từng hộp thoại đang mở; trang có nút thu gọn cột thì thêm
                               mọi tổ hợp thu gọn ở 1030, 1313, 1500, 1700px
    js                         lỗi JavaScript
  Xem skill .claude/skills/kiem-tra-ui.
*/
async (page) => {
  const bases = (globalThis.TM_BASE || 'http://127.0.0.1:8010').split(',');
  const env = globalThis.process?.env ?? {};
  const P = env.TM_PROJECT || 'CRM';
  const only = env.TM_ONLY ? new RegExp(env.TM_ONLY) : null;
  const LOGIN = [env.TM_USER || 'admin@example.com', env.TM_PASS || '123456'];
  const inP = ['', '/members', '/tickets', '/tickets/list', '/tickets/backlog', '/requirements', '/requirements/documents', '/requirements/ambiguities', '/requirements/risks', '/requirements/change-requests', '/requirements/change-requests/new', '/test-cases', '/runs', '/runs/new', '/plans', '/plans/new', '/plans/suites', '/plans/suites/new', '/plans/checklists', '/plans/checklists/new', '/automation', '/automation/cases', '/automation/github', '/jobs', '/jobs/runners', '/imports', '/imports/new', '/chat', '/integrations', '/tokens', '/trash', '/reports', '/reports/risk', '/reports/select'];
  let urls = ['/dashboard', '/projects', '/notifications/all', '/guides/chat', '/admin/audit', '/settings/profile', '/settings/appearance', '/settings/notifications', '/settings/tokens', '/admin/users', '/admin/roles', '/admin/general', '/admin/notifications', '/admin/sso', '/admin/backups', '/admin/background', '/admin/cleanup', ...inP.map((u) => `/projects/${P}${u}`)];

  // dùng luôn cửa sổ đã mở và phóng to: mở ngữ cảnh khác là thừa ra một cửa sổ trống (người dùng báo 27-12-2026)
  const ctx = page.context();
  const full = page.viewportSize(); // cả cửa sổ đã phóng to
  const issues = [], errors = [], tried = new Set();
  const total = { pages: 0, dialogs: 0, forms: 0, submits: 0 };
  let guarding = false;
  const sent = new Map(); // trang -> yêu cầu ghi đã chặn
  await ctx.route((u) => /^http/.test(u.protocol), async (route) => {
    const r = route.request();
    // việc nền chạy vài chục giây, giữ luôn cổng của `php -S`: không cho chạy, kể cả lúc đang đăng nhập
    if (/\/background\/run$/.test(r.url())) return route.fulfill({ status: 204 });
    // đánh dấu đã xem tour thì cho đi, nếu không tour tự mở lại che mất trang
    if (r.method() === 'GET' || !guarding || /\/onboarding$/.test(r.url())) return route.continue();
    sent.get(r.frame().page())?.push(`${r.method()} ${new URL(r.url()).pathname} ${r.postData() ?? ''}`);
    await new Promise((done) => setTimeout(done, 450));
    return route.abort().catch(() => {});
  });

  const first = page;
  // nhiều phần cùng đăng nhập vào một file SQLite thì có phần bị khoá ghi: vào lệch nhau, hỏng thì thử lại
  await first.waitForTimeout((parseInt(env.TM_PART || '1', 10) - 1) * 1200);
  for (let k = 0; ; k++) {
    try {
      await first.goto(`${bases[0]}/login`);
      // lần thử trước vào được nhưng trang chủ tải lâu: /login đưa thẳng về trang chủ
      if (first.url().endsWith('/dashboard')) break;
      await first.fill('#email', LOGIN[0]);
      await first.fill('#password', LOGIN[1]);
      await first.click('[data-test=login-button]');
      await first.waitForURL('**/dashboard', { timeout: 10000 });
      break;
    } catch (e) { if (k === 2) throw e; }
  }
  // trang chi tiết: lấy mục đầu tiên của từng danh sách
  for (const [list, pattern] of [['/runs', `/projects/${P}/run/`], ['/tickets/list', `/projects/${P}/ticket/`], ['/plans', `/projects/${P}/plans/(?!new|suites|checklists)`], ['/plans/checklists', `/plans/checklists/\\d+$`], ['/requirements/change-requests', `/change-requests/\\d+$`], ['/automation', `/automation/${P}-A\\d+$`], ['/imports', `/imports/(?!new|templates)[^/]+$`], ['/requirements', '[?&]open='], ['/test-cases', '[?&]open=']]) {
    await first.goto(`${bases[0]}/projects/${P}${list}`);
    await first.waitForSelector('main h1').catch(() => {});
    // danh sách tải xong muộn hơn tiêu đề khi máy bận
    await first.waitForFunction((p) => [...document.querySelectorAll('main a[href]')].some((x) => new RegExp(p).test(x.getAttribute('href'))), pattern, { timeout: 5000 }).catch(() => {});
    const href = await first.$$eval('main a[href]', (a, p) => a.map((x) => x.getAttribute('href')).find((h) => new RegExp(p).test(h)), pattern);
    if (href) urls.push(href.replace(/^https?:\/\/[^/]+/, '').replace(/#.*/, ''));
    else errors.push([list, '', `không thấy link tới trang chi tiết (${pattern})`]); // im lặng bỏ qua là mất cả một trang không được dò
  }
  // trang nhiều nút nhất chạy trước, để cuối giờ không còn một tab làm một mình
  const heavy = /dashboard|appearance|release|ticket|run\/|requirements\?|test-cases/;
  urls.sort((a, b) => Number(heavy.test(b)) - Number(heavy.test(a)));
  if (only) urls = urls.filter((u) => only.test(u));
  // chia việc cho nhiều tiến trình: TM_PART=1/3 là phần thứ nhất trong ba phần
  const [part, parts] = (env.TM_PART || '1/1').split('/').map(Number);
  urls = urls.filter((_, k) => k % parts === part - 1);
  guarding = true;

  const DIALOG = '[role=dialog][data-slot=dialog-content], [role=dialog][data-slot=sheet-content], [role=alertdialog]';
  const FIELD = 'input:not([type=hidden],[type=checkbox],[type=radio],[type=file],[type=search],[role=combobox],[cmdk-input],[readonly],:disabled), textarea:not([readonly],:disabled), [contenteditable=true]';
  const sign = (s) => s.replace(/\d+/g, '#');

  const work = async (p, base) => {
    const requests = [];
    sent.set(p, requests);
    let at = '';
    p.setDefaultTimeout(6000);
    p.on('pageerror', (e) => { if (!/network|Network|Failed to fetch|aborted|ERR_FAILED/.test(e.message)) issues.push(['js', at, '', e.message.slice(0, 160)]); });
    p.on('dialog', (d) => d.accept().catch(() => {}));
    const pause = (ms) => p.waitForTimeout(ms);
    const go = async (url) => {
      await p.goto(base + url, { waitUntil: 'load', timeout: 15000 });
      await p.waitForSelector('main h1, main h2', { timeout: 8000 });
      await p.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
      for (let i = 0; i < 3 && await p.locator('[data-test=tour]').count(); i++) { await p.keyboard.press('Escape'); await pause(120); }
    };
    // tên của nút: tải lại trang thì tìm lại theo tên và lần gặp thứ mấy, không theo số thứ tự (thanh trên cùng, danh sách tải sau)
    const TOGGLE = /^(export|tour-help|fullscreen|lang|theme|header-|Thu gọn|Toggle|Chuyển sang giao diện|tree-toggle|fold-|column-collapse|column-expand|hide-done|VI$|EN$)/; // đổi cách hiện của cả app, nhớ qua lần tải sau; xuất file do smoke-ui.js thử
    const nameOf = `(b) => (b.dataset.test || b.getAttribute('aria-label') || b.innerText.trim().slice(0, 40) || 'icon ' + b.className.slice(0, 40))`;
    const OPENERS = 'main button, header button';
    const pick = async (name) => {
      for (let k = 0; k < 25; k++) {
        if (k === 5) await go(at); // cú bấm trước đổi màn hình (chế độ sắp xếp, mở khung lọc): về lại như đầu
        const found = await p.evaluate(`(() => { document.querySelectorAll('[data-probe]').forEach((e) => e.removeAttribute('data-probe')); const f = [...document.querySelectorAll('${OPENERS}')].find((b) => b.checkVisibility() && (${nameOf})(b) === ${JSON.stringify(name)}); f?.setAttribute('data-probe', ''); return !!f; })()`);
        if (found) {
          // như người dùng: rê chuột vào thẻ trước, nút trên thẻ Kanban lúc đó mới bấm được
          const b = p.locator('[data-probe]');
          if (await b.evaluate((e) => { document.querySelectorAll('[data-probe-card]').forEach((c) => c.removeAttribute('data-probe-card')); const card = e.closest('.kcard'); card?.setAttribute('data-probe-card', ''); return !!card; })) await p.locator('[data-probe-card]').hover({ timeout: 2000 }).catch(() => {});
          return b;
        }
        await pause(100);
      }
      throw new Error('không thấy lại nút');
    };
    const dialogs = () => p.locator(DIALOG).count();
    const fill = async (scope) => {
      let n = 0;
      for (const f of await scope.locator(FIELD).all()) {
        if (n > 7 || !await f.isVisible().catch(() => false)) continue;
        const kind = await f.evaluate((e) => (e.isContentEditable ? 'rich' : e.type));
        const text = { email: 'thu@example.com', url: 'https://example.com', number: '3', password: 'Matkhau@12345' }[kind] ?? 'Noi dung dang nhap';
        try { if (kind === 'rich') { await f.click(); await p.keyboard.type(text); } else await f.fill(text); if (kind !== 'password') n++; } catch { /* ô bị che, thử ô khác */ }
      }
      return n;
    };
    // nút gửi: nút chính cuối cùng của hộp thoại hoặc form
    const submitOf = (scope) => scope.locator('button.btn-primary:visible, button.btn-success:visible, button.btn-danger:visible').last();
    const double = async (scope, url, name) => {
      const button = submitOf(scope);
      if (!await button.count() || !await button.isEnabled()) return;
      await button.scrollIntoViewIfNeeded();
      const box = await button.boundingBox();
      if (!box) return;
      requests.length = 0;
      await p.mouse.click(box.x + box.width / 2, box.y + box.height / 2, { clickCount: 2, delay: 25 });
      await pause(130);
      if (!requests.length) return;
      total.submits++;
      const same = requests.filter((r) => r.replace(/-{4,}\w+/g, '') === requests[0].replace(/-{4,}\w+/g, ''));
      if (same.length > 1) issues.push(['double', url, name, `${same.length} lần ${requests[0].slice(0, 90)}`]);
      else if (await button.isVisible().catch(() => false) && await button.isEnabled().catch(() => false) && !await button.evaluate((e) => e.closest('[aria-busy=true]') !== null).catch(() => true)) issues.push(['busy', url, name, requests[0].slice(0, 90)]);
      await pause(450);
    };
    const tryDialog = async (url, name, open) => {
      total.dialogs++;
      const box = p.locator(DIALOG).last();
      if (!await box.evaluate((e) => e.contains(document.activeElement))) issues.push(['focus', url, name, 'focus nằm ngoài hộp thoại']);
      await p.addScriptTag({ path: env.TM_SCAN || 'tools/ui-scan.js' });
      const bad = Object.entries(await p.evaluate(() => window.__scan())).filter(([k, v]) => k !== 'overflowX' && Array.isArray(v) && v.length);
      if (bad.length) issues.push(['scan', url, name, JSON.stringify(bad).slice(0, 400)]);
      const depth = await dialogs();
      // chưa nhập gì thì Esc phải đóng ngay
      await p.keyboard.press('Escape'); await pause(110);
      if (await p.locator('[data-test=discard-dialog]').count()) { issues.push(['nag', url, name, 'chưa nhập gì mà vẫn hỏi']); await p.keyboard.press('Escape'); await pause(90); }
      else if (await dialogs() < depth && !await open()) return;
      // hộp chỉ để hỏi (gõ câu xác nhận): không có gì để mất
      if (await fill(box) && !await box.evaluate((e) => e.hasAttribute('data-no-guard'))) {
        for (const [kind, act] of [
          ['outside', async () => { await p.mouse.click(4, 400); }],
          ['escape', async () => { await p.keyboard.press('Escape'); }],
          ['close', async () => { await p.locator(DIALOG).nth(depth - 1).locator('.dialog-close').last().click(); }],
        ]) {
          await act(); await pause(120);
          const now = await dialogs();
          if (now < depth) {
            issues.push([kind, url, name, 'mất nội dung đang nhập']);
            if (!await open() || !await fill(p.locator(DIALOG).last())) return;
          } else if (now > depth) { await p.keyboard.press('Escape'); await pause(120); } // hộp hỏi lại: ở lại
        }
      }
      await double(p.locator(DIALOG).nth(depth - 1), url, name);
      // đóng lại để thử nút kế tiếp mà không phải tải lại trang
      for (let k = 0; k < 4 && await dialogs(); k++) {
        const discard = p.locator('[data-test=discard]');
        if (await discard.count()) await discard.click(); else await p.keyboard.press('Escape');
        await pause(90);
      }
    };
    const scan = async (url) => {
      await p.addScriptTag({ path: env.TM_SCAN || 'tools/ui-scan.js' });
      for (const width of [400, 1313]) {
        await p.setViewportSize({ width, height: 784 }); await pause(120);
        const bad = Object.entries(await p.evaluate(() => window.__scan())).filter(([, v]) => (Array.isArray(v) ? v.length : v));
        if (bad.length) issues.push(['scan', url, `${width}px`, JSON.stringify(bad).slice(0, 600)]);
      }
      // hai kiểu thu gọn cùng lúc từng đè quy tắc cột của nhau, chi tiết còn một dải (người dùng báo 26-12-2026)
      await p.setViewportSize(full);
      const folds = await p.$$eval('[data-test^="fold-"], [data-test="tree-toggle"]', (a) => a.map((e) => e.dataset.test));
      if (!folds.length) return;
      // các tab dùng chung localStorage: không cho lưu, để trang khác không mở ra ở trạng thái thu gọn
      await p.evaluate(() => { Storage.prototype.setItem = () => {}; Storage.prototype.removeItem = () => {}; });
      const flip = (name) => p.evaluate((name) => document.querySelector(`[data-test="${name}"]`)?.click(), name);
      for (let mask = 1; mask < 2 ** folds.length; mask++) {
        const on = folds.filter((_, k) => mask & (1 << k));
        for (const name of on) { await flip(name); await pause(60); }
        for (const width of [1030, 1313, 1500, 1700]) {
          await p.setViewportSize({ width, height: 784 }); await pause(120);
          const bad = Object.entries(await p.evaluate(() => window.__scan())).filter(([, v]) => (Array.isArray(v) ? v.length : v));
          if (bad.length) issues.push(['scan', url, `${width}px, thu gọn ${on.join(' + ')}`, JSON.stringify(bad).slice(0, 600)]);
        }
        for (const name of on) { await flip(name); await pause(60); }
      }
      await p.setViewportSize(full);
      await go(url);
    };

    while (urls.length) {
      const url = at = urls.shift();
      try {
        await go(url);
        total.pages++;
        await p.waitForLoadState('networkidle', { timeout: 3000 }).catch(() => {});
        await scan(url);
        const names = await p.evaluate(`[...document.querySelectorAll('${OPENERS}')].filter((b) => b.checkVisibility()).map((b) => ({ off: b.disabled || b.matches('[role=combobox],[role=tab],[role=checkbox],[role=switch],[data-copy],[type=submit],.dialog-close,.codebox__copy'), name: (${nameOf})(b) }))`);
        const place = sign(url.replace(/\?.*/, ''));
        for (const { off, name } of names) {
          // nút lặp ở mỗi dòng của bảng, hay ở mọi trang, chỉ thử một lần
          const key = `${/^(header|user|bell|lang|theme)/.test(name) ? '' : place}|${sign(name)}`;
          if (off || TOGGLE.test(name) || tried.has(key)) continue;
          tried.add(key);
          const press = async () => { await go(url); requests.length = 0; await (await pick(name)).click(); await pause(170); };
          try {
            if (p.url() !== base + url || await dialogs() || await p.locator('[role=menu]').count() || requests.length) await go(url);
            requests.length = 0;
            await (await pick(name)).click({ timeout: 3000 }).catch(async () => { await go(url); const b = await pick(name); await b.evaluate((e) => e.scrollIntoView({ block: 'center' })); await b.hover({ force: true }); await b.click({ force: true }); }); await pause(170);
            if (requests.length) { // nút gửi ngay, không qua hộp thoại
              await go(url); requests.length = 0;
              await (await pick(name)).dblclick(); await pause(130); total.submits++;
              if (requests.filter((r) => r === requests[0]).length > 1) issues.push(['double', url, name, `${requests.length} lần ${requests[0].slice(0, 90)}`]);
              await go(url);
            } else if (await dialogs()) await tryDialog(url, name, async () => { await press(); return dialogs(); });
            else if (await p.locator('[role=menu]').count()) {
              const items = await p.locator('[role=menuitem]').evaluateAll((a) => a.map((m) => (m.closest('a,[href],[data-disabled]') || m.getAttribute('aria-haspopup') ? null : m.innerText.trim())));
              for (const [n, item] of items.entries()) {
                const k = `${place}|menu|${sign(item ?? '')}`;
                if (!item || tried.has(k)) continue;
                tried.add(k);
                const again = async () => { await press(); await p.locator('[role=menuitem]').nth(n).click(); await pause(170); return dialogs(); };
                if (await again()) await tryDialog(url, `${name} → ${item}`, again);
              }
            }
          } catch (e) { errors.push([url, name, e.message.replace(/\u001b\[\d+m/g, '').split('\n').map((l) => l.trim()).filter((l) => l && !/^Call log/.test(l)).slice(0, 14).join(' | ').slice(0, 700)]); }
        }
        // form cả trang: đang nhập dở mà bấm sang trang khác
        await go(url);
        const form = p.locator('main form:visible').filter({ has: p.locator(FIELD) }).filter({ has: p.locator('button:not([type=button])') }).first();
        if (await form.count() && await fill(form)) {
          total.forms++;
          await p.locator('[data-sidebar=sidebar] a[href="/projects"]').first().click();
          await pause(700);
          if (!p.url().startsWith(base + url)) { issues.push(['leave', url, 'form', 'sang trang khác mất nội dung đang nhập']); await go(url); await fill(form); }
          else if (await dialogs()) { await p.keyboard.press('Escape'); await pause(120); }
          await double(form, url, 'form');
        }
      } catch (e) { errors.push([url, '', e.message.split('\n')[0].slice(0, 110)]); }
    }
  };

  const tab = async () => { const p = await ctx.newPage(); await p.setViewportSize(full); return p; };
  const crew = Array.from({ length: Number(env.TM_TABS) || 4 }, (_, k) => bases[k % bases.length]);
  await Promise.all(crew.map(async (base, k) => work(k ? await tab() : first, base)));
  return { ...total, issues, errors };
}
