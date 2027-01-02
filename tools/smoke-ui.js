/*
  Đi qua các luồng chính của app như người dùng thật, bằng Chrome thật, có cửa sổ. Chạy qua: node tools/test.cjs smoke (hoặc ui), lệnh đó
  dựng app riêng trên SQLite tạm nên không đụng dữ liệu của ai. Mỗi bước trả { step, error? }.
  Bước nào cũng bắt lỗi JavaScript và trang trả từ 500 trở lên.
*/
async (page) => {
  const BASE = globalThis.TM_BASE;
  if (!BASE) throw new Error('Thiếu TM_BASE. Chạy qua node tools/test.cjs ui.');
  const steps = [];
  let problems = [];
  page.setDefaultTimeout(8000);
  page.on('pageerror', (e) => problems.push(`JavaScript: ${e.message}`));
  page.on('response', (r) => { if (r.status() >= 500) problems.push(`${r.status()} ${r.url().replace(BASE, '')}`); });

  // TM_STEP="Back|Mời": chỉ chạy bước có tên khớp, dùng khi đang sửa một bước không cần dữ liệu của bước trước
  const wanted = globalThis.process?.env.TM_STEP ? new RegExp(`^Đăng nhập$|${globalThis.process.env.TM_STEP}`) : null;
  const step = async (name, run) => {
    if (wanted && !wanted.test(name)) return;
    problems = [];
    let error = null;
    const started = Date.now();
    try { await run(); } catch (e) { error = String(e.message).split('\n').slice(0, 4).join(' ').slice(0, 500); }
    if (problems.length) error = [error, ...problems].filter(Boolean).join(' | ');
    const ms = Date.now() - started;
    steps.push(error ? { step: name, ms, error: `${error} (đang ở ${page.url().replace(BASE, '')})` } : { step: name, ms });
  };
  const go = async (path) => {
    const res = await page.goto(BASE + path);
    if (!res || res.status() !== 200) throw new Error(`${path} trả ${res && res.status()}`);
    await page.locator('h1').first().waitFor();
    await page.waitForLoadState('networkidle');
    // tour hướng dẫn tự mở ở lần vào đầu tiên của mỗi trang
    for (let i = 0; i < 3 && await page.locator('[data-test=tour]').count(); i++) { await page.keyboard.press('Escape'); await page.waitForTimeout(200); }
  };
  const test = (name) => page.locator(`[data-test="${name}"]`);
  const see = (text) => page.getByText(text, { exact: false }).first().waitFor();
  const P = '/projects/CRM';
  const shot = (name) => globalThis.TM_SHOTS ? page.screenshot({ path: `${globalThis.TM_SHOTS}/${name}.png` }) : undefined;

  await step('Đăng nhập sai mật khẩu bị từ chối', async () => {
    await go('/login');
    await page.fill('#email', 'admin@example.com');
    await page.fill('#password', 'sai-mat-khau');
    await page.click('[data-test=login-button]');
    await page.locator('.error-text, [role=alert], .field-error, [aria-invalid=true]').first().waitFor();
    if (!page.url().endsWith('/login')) throw new Error('đã vào được');
  });
  await step('Đăng nhập', async () => {
    if (wanted) await go('/login');
    await page.fill('#email', 'admin@example.com');
    await page.fill('#password', '123456');
    await page.click('[data-test=login-button]');
    await page.waitForURL('**/dashboard');
    await page.waitForLoadState('networkidle');
  });

  await step('Nhập requirement và test case từ file Markdown', async () => {
    await go(`${P}/imports/new`);
    await page.locator('input[type=file]').first().setInputFiles([
      { name: 'requirements_login_web.md', mimeType: 'text/markdown', buffer: Buffer.from('# Đặc tả\n\n| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái |\n|---|---|---|---|---|\n| REQ-LOGIN-01 | Đăng nhập đúng tài khoản | Vào trang chủ | Thấy tên người dùng | 🟢 |\n') },
      { name: 'test_cases_login_web.md', mimeType: 'text/markdown', buffer: Buffer.from('# TC\n\n| TC ID | REQ ID | Module | Test Scenario | Test Steps | Expected Result | Priority |\n|---|---|---|---|---|---|---|\n| CRM_LOGIN_TC_001 | REQ-LOGIN-01 | LOGIN | Đăng nhập bằng tài khoản đúng | 1. Mở trang<br>2. Bấm Đăng nhập | 1. Thấy form<br>2. Vào trang chủ | High |\n') },
    ]);
    await test('import-preview').click();
    await test('import-save').click();
    await page.waitForURL(/\/imports(\/|$|\?)(?!new)/);
    await go(`${P}/test-cases`);
    await see('CRM_LOGIN_TC_001');
    await go(`${P}/requirements?open=REQ-LOGIN-01`);
    await see('Đăng nhập đúng tài khoản');
  });

  await step('Tạo test case trên web', async () => {
    await go(`${P}/test-cases?module=LOGIN`);
    await test('new-case').click();
    await page.fill('#c-scenario', 'Đăng nhập khi bỏ trống mật khẩu');
    await test('save-case').click();
    await test('case-form').waitFor({ state: 'detached' });
    await see('CRM_LOGIN_TC_002');
  });

  await step('Nhập file ngay trên trang Test case, không sang trang khác', async () => {
    await go(`${P}/test-cases?module=LOGIN`);
    await test('import-open').click();
    // file không có bảng: nói rõ cần cột gì, không âm thầm cất thành tài liệu
    await test('import-dialog').locator('input[type=file]').setInputFiles([{ name: 'ghi-chu.md', mimeType: 'text/markdown', buffer: Buffer.from('# Ghi chú\n\nBước 1: mở trang') }]);
    await test('skipped-group').getByText('Test Scenario').waitFor();
    await shot('khong-co-bang');
    const head = '| TC ID | REQ ID | Module | Risk Level | Test Scenario | Pre-Condition | Test Steps | Test Data | Expected Result | Priority | Tags | Note |\n|---|---|---|---|---|---|---|---|---|---|---|---|\n';
    await test('import-dialog').locator('input[type=file]').setInputFiles([{ name: 'test_cases_123.md', mimeType: 'text/markdown', buffer: Buffer.from(`# Test Cases - LOGIN · Web\n\n${head}| CRM_LOGIN_TC_050 | CL-01 | LOGIN | High | Nhập từ hộp thoại | - | Gửi GET http://localhost:3000/products/abc | - | 1. Thấy | High | - | Ghi chú riêng |\n\n## Assumptions\n\n| Mã | Điểm chưa rõ | Giả định |\n|---|---|---|\n| - | Không có | Không có |\n`) }]);
    await test('import-save').waitFor();
    if (await test('import-dialog').locator('.pill-red').count()) throw new Error('dòng "Không có" vẫn bị báo chặn');
    if (await test('import-notice').count() !== 1) throw new Error(`có ${await test('import-notice').count()} lời nhắc, cần 1`);
    await shot('nhap-tren-trang-test-case');
    await test('import-save').click();
    await test('import-dialog').waitFor({ state: 'detached' });
    if (!page.url().includes('/test-cases?module=LOGIN')) throw new Error('nhập xong bị chuyển sang trang khác');
    await see('CRM_LOGIN_TC_050');
  });

  await step('Sửa chữ của link thì địa chỉ đổi theo; gõ lại tag khác chữ hoa thường được giữ', async () => {
    await go(`${P}/test-cases?open=CRM_LOGIN_TC_050`);
    const open = async () => { await test('edit-case').click(); await page.locator('#c-steps').waitFor(); };
    const save = async () => { await test('save-case').click(); await test('case-form').waitFor({ state: 'detached' }); };
    await open();
    await page.locator('#c-steps').click();
    await page.keyboard.press(process.platform === 'darwin' ? 'Meta+ArrowDown' : 'Control+End');
    for (let i = 0; i < 3; i++) await page.keyboard.press('ArrowLeft');
    await page.keyboard.type('1');
    await page.fill('#c-tags', '@smoke');
    await page.keyboard.press('Enter');
    await save();
    const link = test('detail').locator('a[href*="localhost:3000"]');
    if (await link.getAttribute('href') !== 'http://localhost:3000/products/1abc') throw new Error(`link mở ${await link.getAttribute('href')}`);

    await open();
    await test('case-form').locator('.token__remove').first().click();
    await page.fill('#c-tags', '@Smoke');
    await page.keyboard.press('Enter');
    await shot('go-lai-tag');
    await save();
    const tags = await test('detail').locator('.tag').allInnerTexts();
    if (!tags.includes('@Smoke') || tags.includes('@smoke')) throw new Error(`tag còn là ${tags.join(', ')}`);
  });

  await step('Test case gọn: trường ít dùng gập lại, cột Automation chỉ hiện khi có dữ liệu, menu thao tác khác', async () => {
    const more = () => test('more-case').evaluate((e) => e.open);
    const headers = () => page.locator('.split__list thead th').allInnerTexts();
    await go(`${P}/test-cases?module=LOGIN`);
    if ((await headers()).some((h) => h.includes('Automation'))) throw new Error('chưa có test case nào ghi Automation mà vẫn hiện cột');
    await test('new-case').click();
    if (await more()) throw new Error('tạo mới mà mục Thêm trường mở sẵn');
    await shot('tao-gon');
    await test('more-case').locator('summary').click();
    await page.locator('#c-automation').click();
    await page.getByRole('option').nth(1).click();
    await page.fill('#c-scenario', 'Có ghi Automation');
    await shot('tao-day-du');
    await test('save-case').click();
    await test('case-form').waitFor({ state: 'detached' });
    await test('edit-case').click();
    if (!(await more())) throw new Error('test case có dữ liệu ở trường gập mà không mở sẵn');
    await page.locator('[role=dialog]').getByRole('button', { name: 'Huỷ' }).click();
    await test('case-menu').click();
    await shot('menu-chi-tiet');
    await test('deprecate-case').click();
    await test('detail').getByText('Deprecated', { exact: true }).first().waitFor();
    await page.locator('[role=menu]').waitFor({ state: 'detached' });
    await test('case-menu').click();
    await test('deprecate-case').getByText('Dùng lại').waitFor();
    await test('delete-case').click();
    await page.locator('[role=alertdialog] button, [role=dialog] button').filter({ hasText: 'Xoá' }).last().click();
    await test('detail').waitFor({ state: 'detached' });
  });

  await step('Đóng rồi mở lại hộp thoại ngay: nền tối không đè lên hộp', async () => {
    await go(`${P}/test-cases?module=LOGIN`);
    for (let wait = 0; wait <= 240; wait += 30) {
      await test('new-case').click();
      await page.locator('#c-scenario').waitFor();
      await page.evaluate((ms) => new Promise((done) => {
        [...document.querySelectorAll('[data-slot=dialog-content] button')].find((b) => b.textContent.trim() === 'Huỷ').click();
        setTimeout(() => { document.querySelector('[data-test=new-case]').click(); setTimeout(done, 400); }, ms);
      }), wait);
      const top = await page.evaluate(() => { const b = document.querySelector('#c-scenario').getBoundingClientRect(); return document.elementFromPoint(b.x + 20, b.y + b.height / 2)?.id; });
      if (top !== 'c-scenario') throw new Error(`mở lại sau ${wait} ms thì bị che`);
      await page.locator('[data-slot=dialog-content]').getByRole('button', { name: 'Huỷ' }).click();
      await page.locator('[data-slot=dialog-content]').waitFor({ state: 'detached' });
    }
  });

  await step('Thêm module ngay trong hộp tạo test case; nhân bản từ danh sách', async () => {
    await go(`${P}/test-cases?module=LOGIN`);
    await test('new-case').click();
    await page.fill('#c-scenario', 'Đang viết dở');
    await test('add-module').click();
    await page.fill('#prefix', 'NEWMOD');
    await page.fill('#module-name', 'Module mới');
    await page.locator('[role=dialog]').last().locator('button[type=submit]').click();
    await page.locator('#prefix').waitFor({ state: 'detached' });
    if (!(await page.locator('#c-module').innerText()).includes('NEWMOD')) throw new Error('module vừa thêm chưa được chọn sẵn');
    if (await page.inputValue('#c-scenario') !== 'Đang viết dở') throw new Error('mất chữ đang viết');
    await test('save-case').click();
    await test('case-form').waitFor({ state: 'detached' });
    await see('CRM_NEWMOD_TC_001');
    await go(`${P}/test-cases?module=NEWMOD`);
    await test('pick-row').first().click();
    await test('bulk-duplicate').click();
    await page.locator('[role=alertdialog] button, [role=dialog] button').filter({ hasText: 'Áp dụng' }).click();
    await see('CRM_NEWMOD_TC_002');
  });

  await step('Viết tài liệu', async () => {
    await go(`${P}/requirements/documents`);
    await test('new-document').first().click();
    await page.fill('#doc-title', 'Quy ước smoke');
    await page.fill('#doc-content', 'Nội dung thử.');
    await test('save-document').click();
    await see('docs/documents/quy_uoc_smoke.md');
  });

  await step('Báo lỗi ngay lúc nhập, không đợi gửi form', async () => {
    // chữ lỗi đang thấy ở một ô, kèm "đỏ" khi viền đỏ
    const seen = (id) => page.evaluate((i) => {
      const el = document.getElementById(i);
      return [...el.closest('.field').querySelectorAll('.error-text')].filter((e) => e.checkVisibility()).map((e) => e.innerText).join(' + ') + (el.getAttribute('aria-invalid') === 'true' ? ' đỏ' : '');
    }, id);
    const want = async (id, pattern, when) => {
      let now = '';
      for (let i = 0; i < 20; i++) { now = await seen(id); if (pattern.test(now)) return; await page.waitForTimeout(100); }
      throw new Error(`${when}: ô ${id} đang hiện "${now}"`);
    };
    await go('/settings/security');
    // trang bảo mật hỏi lại mật khẩu trước khi vào
    if (page.url().includes('confirm-password')) {
      await page.fill('#password', '123456');
      await page.keyboard.press('Enter');
      await page.waitForURL('**/settings/security');
      await page.waitForLoadState('networkidle');
    }
    await page.focus('#current_password');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await want('current_password', /^Không được để trống\. đỏ$/, 'rời ô trống');
    await page.locator('#password').pressSequentially('abc');
    await want('password', /ít nhất 8 ký tự, đang có 3\. đỏ$/, 'mật khẩu ngắn');
    await page.locator('#password_confirmation').pressSequentially('xyz');
    await want('password_confirmation', /chưa giống nhau\. đỏ$/, 'nhập lại sai');
    await test('generate-password').click();
    await want('password', /^$/, 'tạo mật khẩu');
    await want('password_confirmation', /^$/, 'tạo mật khẩu điền cả hai ô');

    // lỗi của server: sửa ô thì ẩn, gửi lại vẫn sai thì hiện lại đủ chữ và viền đỏ
    await go(P);
    await page.getByRole('button', { name: 'Thêm module' }).click();
    const send = page.locator('form:has(#prefix) button[type=submit]');
    await send.click();
    await want('prefix', /^Không được để trống\. đỏ$/, 'gửi khi còn trống');
    await page.fill('#prefix', 'LOGIN');
    await page.fill('#module-name', 'Trùng');
    for (const time of ['gửi lần 1', 'gửi lần 2']) {
      const answer = page.waitForResponse((r) => r.request().method() === 'GET' && r.url().endsWith(P));
      await send.click();
      if (time === 'gửi lần 2') await page.locator('#prefix').pressSequentially('X'); // gõ tiếp trong lúc đợi
      await answer;
      await want('prefix', /.+ đỏ$/, time);
      await page.locator('#prefix').press('End');
      await page.locator('#prefix').pressSequentially('X');
      await want('prefix', /^$/, `${time}, sửa ô`);
      await page.fill('#prefix', 'LOGIN');
    }
  });

  await step('Đang nhập trong hộp thoại: bấm ra ngoài, Esc không mất; bấm đúp chỉ gửi một lần', async () => {
    await go(P);
    const add = page.getByRole('button', { name: 'Thêm module' });
    const open = () => page.locator('[role=dialog]').count();
    await add.click();
    await page.keyboard.press('Escape');
    await page.locator('#prefix').waitFor({ state: 'detached' }); // chưa nhập gì thì đóng ngay
    await add.click();
    await page.fill('#prefix', 'DUP');
    await page.fill('#module-name', 'Bấm đúp');
    await page.mouse.click(4, 400);
    await page.keyboard.press('Escape');
    await test('discard-dialog').waitFor();
    await page.waitForFunction(() => document.querySelector('[data-test=discard-dialog]')?.contains(document.activeElement)); // con trỏ đã vào hộp hỏi
    await page.keyboard.press('Escape');
    await test('discard-dialog').waitFor({ state: 'detached' });
    if (await open() !== 1 || await page.inputValue('#prefix') !== 'DUP') throw new Error('mất nội dung đang nhập');
    let sent = 0;
    const count = (r) => { if (r.method() === 'POST' && r.url().includes('/modules')) sent++; };
    page.on('request', count);
    await page.locator('form:has(#prefix) button[type=submit]').dblclick();
    await page.locator('#prefix').waitFor({ state: 'detached' });
    page.off('request', count);
    if (sent !== 1) throw new Error(`bấm đúp gửi ${sent} lần`);
  });

  await step('Tạo ticket', async () => {
    await go(`${P}/tickets/list`);
    await test('new-ticket').first().click();
    await page.fill('#t-title', 'Việc smoke');
    await test('save-ticket').click();
    await see('Việc smoke');
    await go(`${P}/tickets`);
    await see('Việc smoke');
  });

  await step('Thêm nhanh ticket trong cột Kanban, chọn sẵn loại, Priority, hạn, người', async () => {
    await page.locator('[data-test^=quick-][data-test$=-open]').first().click();
    const box = page.locator('.quick');
    const pick = async (part, option) => { await box.locator(`[id$=-${part}]`).click(); await page.getByRole('option', { name: option }).first().click(); };
    await pick('type', 'Bug');
    await pick('priority', 'High');
    await pick('assignee', 'QA');
    await box.locator('[id$=-due]').click();
    await page.locator('.calendar .calendar__foot button').last().click();
    await box.locator('textarea').fill('Bug thêm nhanh');
    await page.keyboard.press('Enter');
    const card = page.locator('.kcard', { hasText: 'Bug thêm nhanh' });
    await card.waitFor();
    await card.locator('[data-test=type-bug]').waitFor();
    if (!await card.locator('[data-tip*="QA"]').count()) throw new Error('thẻ thiếu người phụ trách');
    if (!await card.locator('.lucide-calendar-clock').count()) throw new Error('thẻ thiếu hạn');
    if (await box.locator('textarea').inputValue() !== '') throw new Error('ô tiêu đề chưa về trống');
    await page.locator('h1').first().click();
    if (await box.count()) throw new Error('bấm ra ngoài mà ô chưa đóng');
    // Priority không hiện trên thẻ, xem ở Danh sách
    await go(`${P}/tickets/list?q=${encodeURIComponent('Bug thêm nhanh')}`);
    await page.locator('.prio-high').first().waitFor();
    await go(`${P}/tickets`);
  });

  await step('Thẻ Kanban: icon sao chép link, bấm mã thì mở ticket, bấm số comment thì tới phần comment', async () => {
    const card = page.locator('.kcard').first();
    const key = await card.getAttribute('data-key');
    await page.evaluate(() => { navigator.clipboard.writeText = async (text) => { window.__copied = text; }; });
    await card.locator('[data-test=copy-link]').click();
    await page.locator('.tip-layer', { hasText: 'Đã sao chép' }).waitFor();
    const copied = await page.evaluate(() => window.__copied);
    if (copied !== `${BASE}${P}/ticket/${key}`) throw new Error(`link chép ra: ${copied}`);
    await card.locator('.kcard__foot .kcard__key').click();
    await page.waitForURL(`**/ticket/${key}`);
    await page.locator('#comments [contenteditable=true], #comments textarea').first().waitFor();
    for (let i = 0; i < 3 && await page.locator('[data-test=tour]').count(); i++) { await page.keyboard.press('Escape'); await page.waitForTimeout(200); }
    await page.locator('#comments [contenteditable=true], #comments textarea').first().click();
    await page.keyboard.type('Comment smoke');
    await test('send-comment').first().click();
    await page.locator('[data-test=comments]').getByText('Comment smoke').waitFor();
    await go(`${P}/tickets`);
    await page.locator(`.kcard[data-key="${key}"] [data-test=card-comments]`).click();
    await page.waitForURL(`**/ticket/${key}#comments`);
    await page.waitForTimeout(500);
    const box = await page.locator('#comments').boundingBox();
    if (box.y < 0 || box.y > 700) throw new Error(`chưa cuộn tới phần comment (y = ${box.y})`);
    await go(`${P}/tickets`);
  });

  await step('Kanban hẹp: thanh cuộn ngang ẩn, rê chuột vào khung thì hiện ở đáy màn hình', async () => {
    const size = page.viewportSize();
    await page.setViewportSize({ width: 1000, height: 600 });
    await go(`${P}/tickets`);
    const rail = await page.locator('.hscroll__rail').boundingBox();
    if (!rail || rail.y + rail.height > 600) throw new Error(`thanh cuộn nằm ngoài màn hình: ${JSON.stringify(rail)}`);
    const thumb = () => page.locator('.hscroll__rail').evaluate((e) => getComputedStyle(e, '::-webkit-scrollbar-thumb').backgroundColor);
    await page.mouse.move(500, 5);
    await page.waitForTimeout(1000);
    if (await thumb() !== 'rgba(0, 0, 0, 0)') throw new Error(`chưa rê chuột mà thanh đã hiện: ${await thumb()}`);
    await page.locator('.kanban').hover({ position: { x: 300, y: 40 } });
    if (await thumb() === 'rgba(0, 0, 0, 0)') throw new Error('rê chuột vào Kanban mà thanh không hiện');
    await page.locator('.hscroll__rail').evaluate((e) => { e.scrollLeft = 200; });
    await page.waitForTimeout(200);
    const left = await page.locator('.kanban').evaluate((e) => e.scrollLeft);
    if (Math.abs(left - 200) > 1) throw new Error(`Kanban không cuộn theo: ${left}`);
    await page.setViewportSize(size);
    await go(`${P}/tickets`);
  });

  await step('Danh sách ngắn, chi tiết dài: lăn chuột ngoài khung chi tiết thì trang cuộn đủ quãng', async () => {
    const size = page.viewportSize();
    await page.setViewportSize({ width: 1500, height: 800 });
    await go(`${P}/test-cases`);
    // dựng lại đúng cảnh đó bằng nội dung giả: một khung chia cột chỉ có chi tiết dài
    await page.locator('.split').first().evaluate((e) => {
      const box = document.createElement('div');
      box.className = 'split has-detail';
      box.innerHTML = '<div></div><div class="split__detail"><div style="height:5000px"></div></div>';
      e.style.display = 'none';
      e.after(box);
    });
    await page.waitForTimeout(400);
    const box = await page.locator('.split__detail').last().boundingBox();
    await page.mouse.move(box.x - 60, 600);
    await page.mouse.wheel(0, 80);
    await page.waitForTimeout(500);
    const y = await page.evaluate(() => window.scrollY);
    if (y < 70) throw new Error(`lăn 80px mà trang chỉ đi ${y}px`);
    await page.setViewportSize(size);
    await go(`${P}/tickets`);
  });

  await step('Điện thoại, cỡ chữ 12px: ô nhập vẫn từ 16px nên trang không bị phóng to', async () => {
    const ctx = await page.context().browser().newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, bypassCSP: true, storageState: await page.context().storageState() });
    try {
      const small = await Promise.all([`${P}/tickets/list`, `${P}/runs/new`, '/settings/profile', '/guides/reference'].map(async (path) => {
        const phone = await ctx.newPage();
        await phone.goto(BASE + path);
        await phone.locator('input:not([type=hidden], [type=file], [type=checkbox], [type=radio])').first().waitFor({ state: 'attached' });
        return phone.evaluate((path) => {
          document.documentElement.style.setProperty('--fs-base', '12px', 'important');
          return [...document.querySelectorAll('input:not([type=hidden], [type=file], [type=checkbox], [type=radio]), textarea, select, [contenteditable=true]')].filter((e) => parseFloat(getComputedStyle(e).fontSize) < 16).map((e) => `${path} ${e.tagName}#${e.id}`);
        }, path);
      }));
      if (small.flat().length) throw new Error(`ô nhập dưới 16px: ${small.flat().join(', ')}`);
    } finally {
      await ctx.close();
    }
  });

  await step('Menu thu gọn vẫn cuộn xuống cuối và lên đầu được', async () => {
    const size = page.viewportSize();
    await page.setViewportSize({ width: 1300, height: 500 });
    await go(`${P}/tickets`);
    const menu = page.locator('[data-sidebar=content]');
    const at = () => menu.evaluate((e) => e.scrollTop);
    // cuộn dở rồi mới thu gọn: chỗ từng bị kẹt
    await menu.evaluate((e) => { e.scrollTop = 200; });
    await page.locator('[data-sidebar=trigger]').first().click();
    await page.waitForTimeout(500);
    const box = await menu.boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.wheel(0, 3000);
    await page.waitForTimeout(300);
    if (await at() < 100) throw new Error('không cuộn xuống được');
    await page.mouse.wheel(0, -5000);
    await page.waitForTimeout(300);
    if (await at() !== 0) throw new Error(`không cuộn lên đầu được: ${await at()}`);
    await page.locator('[data-sidebar=trigger]').first().click();
    await page.setViewportSize(size);
    await go(`${P}/tickets`);
  });

  await step('Gửi email thử tới địa chỉ tự nhập; Enter ở ô này không lưu cả trang', async () => {
    await go('/admin/notifications');
    if (await test('test_to').inputValue()) throw new Error('địa chỉ mẫu example.com không có hộp thư thật mà vẫn điền sẵn');
    await test('test_to').fill('hop-thu@example.test');
    let saved = 0;
    const watch = (r) => { if (r.method() === 'PUT') saved++; };
    page.on('request', watch);
    const sent = page.waitForRequest((r) => r.method() === 'POST' && r.url().endsWith('/test-email'));
    await test('test_to').press('Enter');
    if ((await sent).postDataJSON().test_to !== 'hop-thu@example.test') throw new Error('gửi sai địa chỉ');
    await see('hop-thu@example.test');
    page.off('request', watch);
    if (saved) throw new Error('Enter ở ô gửi thử lại lưu cả trang');
    await shot('gui-thu');
    // chữ trong ô này không phải nội dung cần lưu: rời trang không bị hỏi
    await page.locator('a[href$="/admin/background"]').first().click();
    await page.waitForURL('**/admin/background');
  });

  await step('Tour chuyển bước trượt êm: khung và hộp không đổi chiều giữa chừng', async () => {
    const back = page.url();
    await go('/admin/notifications');
    await test('tour-help').first().click();
    await test('tour-next').waitFor();
    await page.waitForTimeout(600);
    const watch = page.evaluate(() => new Promise((done) => {
      const rows = [], t0 = performance.now();
      const tick = () => {
        const spot = document.querySelector('[data-test=tour-spot]')?.getBoundingClientRect(), pop = document.querySelector('[data-test=tour]');
        rows.push([spot?.top ?? null, spot?.height ?? null, pop.getBoundingClientRect().top, pop.dataset.side]);
        if (performance.now() - t0 < 900) requestAnimationFrame(tick); else done(rows);
      };
      tick();
    }));
    await test('tour-next').click();
    const rows = await watch;
    ['khung', 'chiều cao khung', 'hộp'].forEach((name, i) => {
      let turns = 0, dir = 0;
      for (let k = 1; k < rows.length; k++) { const d = rows[k][i] - rows[k - 1][i]; if (rows[k][i] === null || Math.abs(d) <= 1) continue; if (dir && Math.sign(d) !== dir) turns++; dir = Math.sign(d); }
      if (turns) throw new Error(`${name} đổi chiều ${turns} lần`);
    });
    if (rows.at(-1)[3] === undefined || rows.at(-1)[0] === null) throw new Error('bước sau không hiện khung');
    await page.keyboard.press('Escape');
    await go(back.replace(BASE, ''));
  });

  await step('Đổi ngôn ngữ: chữ đổi ngay, không lộ mã dịch', async () => {
    const leaked = () => page.evaluate(() => document.body.innerText.match(/\b(nav|settings|search|tickets|common)\.[a-z_]+[a-z.]*/g) ?? []);
    const menu = page.locator('[data-sidebar=content]');
    await go(`${P}/tickets`);
    await test('lang-en').first().click();
    await menu.getByText('Test cases', { exact: true }).waitFor();
    await page.waitForLoadState('networkidle');
    if ((await leaked()).length) throw new Error(`lộ mã dịch: ${(await leaked()).join(', ')}`);
    await page.reload();
    await menu.getByText('Test cases', { exact: true }).waitFor();
    await test('lang-vi').first().click();
    await menu.getByText('Kế hoạch', { exact: true }).waitFor();
    await page.waitForLoadState('networkidle');
    if ((await leaked()).length) throw new Error(`lộ mã dịch: ${(await leaked()).join(', ')}`);
  });

  await step('Rê chuột vào mã ticket thì sao chép được', async () => {
    await page.goto(await page.locator('a[href*="/ticket/CRM-"]').first().evaluate((a) => a.href));
    await page.waitForLoadState('networkidle');
    for (let i = 0; i < 3 && await page.locator('[data-test=tour]').count(); i++) { await page.keyboard.press('Escape'); await page.waitForTimeout(200); }
    await page.locator('.copy-key .code-chip').first().hover();
    await test('copy-key').first().click();
    await page.locator('.tip-layer', { hasText: 'Đã sao chép' }).waitFor();
  });

  await step('Tạo lần chạy và chấm kết quả', async () => {
    await go(`${P}/runs/new`);
    await page.fill('#run-name', 'Smoke run');
    await test('all-cases').click();
    await test('save-run').click();
    await page.waitForURL(/\/run\//);
    await page.waitForLoadState('networkidle');
    await page.keyboard.press('Escape');
    await test('outcome-fail').click();
    await page.fill('#i-actual', 'Trang trắng');
    await test('save-result').click();
    await page.waitForTimeout(600);
    await page.reload();
    await see('Smoke run');
    if (!await page.locator('[data-test=queue]').getByText(/fail/i).count() && !await page.getByText(/fail/i).count()) throw new Error('chưa thấy kết quả Fail');
  });

  await step('Tạo bug từ kết quả fail', async () => {
    await page.locator('[data-test=queue] a, [data-test=queue] button').first().click();
    await test('create-bug').first().click();
    await test('save-bug').click();
    await page.waitForTimeout(900);
    await go(`${P}/tickets/list?type=bug`);
    await page.locator('a[href*="/ticket/CRM-"]').first().waitFor();
  });

  await step('Chọn nhiều test case: duyệt cả nhóm', async () => {
    await go(`${P}/test-cases`);
    await page.locator('table input[type=checkbox], table [role=checkbox]').first().click();
    await test('bulk-run').waitFor();
    await test('bulk-approve').click();
    await see('Đây không phải kết quả Pass / Fail');
    await shot('bulk-approve');
    await test('confirm').click();
    await test('bulk-run').waitFor({ state: 'detached' });
  });

  // runner giả: gọi đúng giao thức của tm-runner, thay cho Claude thật
  const runner = { instance: '0b0e7a52-7a3b-4c55-9d0f-0a1b2c3d4e5f', token: '' };
  const call = (path, data = {}) => page.evaluate(async ({ path, data, runner }) => {
    const res = await fetch(`/api/v1/runner/${path}`, { method: 'POST', body: JSON.stringify(data), headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${runner.token}`, 'X-Runner-Instance': runner.instance } });
    if (!res.ok) throw new Error(`${path} trả ${res.status} ${(await res.text()).slice(0, 200)}`);
    return (await res.json()).data;
  }, { path, data, runner });
  const report = (token, run, result) => page.evaluate(async ({ token, run, result }) => {
    const res = await fetch('/mcp', { method: 'POST', headers: { Accept: 'application/json, text/event-stream', 'Content-Type': 'application/json', Authorization: `Bearer ${token}` }, body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name: 'tm_report_result', arguments: { run, results: [result] } } }) });
    const body = await res.json();
    if (body.error || body.result.isError) throw new Error(JSON.stringify(body).slice(0, 300));
  }, { token, run, result });
  let aiRun = '';
  let aiJob = '';

  await step('Chưa có runner: hộp chạy báo phải nối máy, vẫn tạo được lần chạy để tự chấm', async () => {
    await go(`${P}/test-cases?open=CRM_LOGIN_TC_001`);
    await test('run-case').click();
    await see('Cần nối một máy trước khi chạy bằng AI');
    await test('quick-by-hand').waitFor();
    await shot('no-runner');
    await page.keyboard.press('Escape');
  });

  await step('Chạy test case bằng AI: tự tạo lần chạy, giao việc, kết quả tự hiện', async () => {
    runner.token = await page.evaluate(async (p) => {
      const xsrf = decodeURIComponent(/XSRF-TOKEN=([^;]+)/.exec(document.cookie)[1]);
      const res = await fetch(`${p}/jobs/runners`, { method: 'POST', body: JSON.stringify({ name: 'Máy smoke', shared: false }), headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf } });
      return (await res.json()).token;
    }, P);
    await call('hello', { instance: runner.instance, version: '1.2.0', os: 'Windows', host: 'SMOKE', agents: [{ id: 'claude-code', version: '2.1' }], workflows: ['execute-test-cases'], devices: [{ os: 'Android', version: '17', name: 'Pixel_10_Pro_XL', kind: 'virtual', cloud: null }] });
    await go(`${P}/test-cases?open=CRM_LOGIN_TC_001`);
    await test('run-case').click();
    await page.fill('#job-environments', 'https://staging.example.com');
    await page.keyboard.press('Enter');
    await shot('quick-run');
    await test('submit-job').click();
    await page.waitForURL(/\/run\/CRM-R\d+\?open=CRM_LOGIN_TC_001/);
    aiRun = /CRM-R\d+/.exec(page.url())[0];
    await test('item-job').waitFor();
    await shot('ai-waiting');
    const job = await call('jobs/next');
    if (job.run.key !== aiRun || job.run.cases !== 'untested') throw new Error(`job sai: ${JSON.stringify(job.run)}`);
    await report(job.mcp.token, aiRun, { tc_id: 'CRM_LOGIN_TC_001', result: 'fail', actual: 'Trang trắng', failed_step: '2' });
    const said = 'Lần chạy đã xong: **0 pass, 1 fail**.\n\n**Kết quả**\n- **CRM_LOGIN_TC_001: FAIL ở bước 2.** Tab ghi `CRM - Login`, mong đợi `Perfex CRM | Login`.\n- Đã gửi ảnh.\n\n**Việc cần làm tiếp**\n1. Đối chiếu tiêu đề.\n2. Sửa test case bằng `/review-testcases`.';
    await call(`jobs/${job.number}/events`, { events: [{ seq: 1, type: 'info', text: 'Claude Code · haiku' }, { seq: 2, type: 'text', text: 'Tôi mở trang đăng nhập.' }, { seq: 3, type: 'tool', text: 'playwright · browser_navigate · url=https://staging.example.com' }, { seq: 4, type: 'text', text: said }] });
    await call(`jobs/${job.number}/finish`, { status: 'done', summary: 'Xong' });
    aiJob = job.key;
    await test('run-item').getByText('Fail', { exact: true }).first().waitFor({ timeout: 15000 });
    await test('item-job').waitFor({ state: 'detached', timeout: 15000 });
  });

  await step('Nhật ký chạy: lời của agent hiện đúng định dạng, không lộ dấu Markdown', async () => {
    await go(`${P}/job/${aiJob}`);
    const log = test('job-log');
    await log.locator('strong', { hasText: 'Việc cần làm tiếp' }).waitFor();
    if (/\*\*|`/.test(await log.innerText())) throw new Error('còn dấu ** hoặc `');
    if (await log.locator('ol li, ul li').count() < 4) throw new Error('danh sách chưa thành dòng riêng');
    await log.scrollIntoViewIfNeeded();
    await shot('job-log');
  });

  await step('Lọc test case Fail để chạy lại: ở trang Test case và trang Chạy test', async () => {
    await go(`${P}/test-cases`);
    await test('latest-fail').click();
    await page.waitForURL(/result=fail/);
    await see('CRM_LOGIN_TC_001');
    await test('rerun-failed').waitFor();
    await shot('latest-cases');
    await go(`${P}/runs?result=fail`);
    await test(`rerun-${aiRun}`).click();
    await see('Fail và Blocked (1)');
    await shot('latest-runs');
    await page.keyboard.press('Escape');
  });

  await step('Chạy lại đúng test case đang mở ở lần chạy đã kết thúc: kết quả đổi tại chỗ, lần chạy vẫn đóng', async () => {
    await go(`${P}/run/${aiRun}?open=CRM_LOGIN_TC_001`);
    await test('toggle-status').click();
    await see('Đã kết thúc');
    await page.waitForLoadState('networkidle');
    await test('run-item-ai').click();
    await shot('run-again');
    await test('submit-job').click();
    await test('item-job').waitFor();
    if (!page.url().includes(`/run/${aiRun}`)) throw new Error('bị đưa sang trang khác');
    const job = await call('jobs/next');
    if (job.run.cases !== 'job') throw new Error(`phạm vi sai: ${job.run.cases}`);
    await report(job.mcp.token, aiRun, { tc_id: 'CRM_LOGIN_TC_001', result: 'pass' });
    await call(`jobs/${job.number}/finish`, { status: 'done' });
    await test('run-item').getByText('Pass', { exact: true }).first().waitFor({ timeout: 15000 });
    await see('Đã kết thúc');
    await shot('ai-done');
  });

  await step('Phím J lùi, K tới trong hàng đợi của lần chạy', async () => {
    await go(`${P}/runs/new`);
    await page.fill('#run-name', 'Phím tắt');
    await test('all-cases').click();
    await test('save-run').click();
    await page.waitForURL(/\/run\/CRM-R\d+/);
    await go(`${P}/run/${/CRM-R\d+/.exec(page.url())[0]}`);
    const keys = await page.locator('[data-test=queue] [data-key]').evaluateAll((els) => els.map((e) => e.dataset.key));
    // chờ mục mở xong mới bấm tiếp: đang tải thì phím bị bỏ qua để không chấm nhầm mục cũ
    const at = (key) => page.waitForFunction((k) => document.querySelector('[data-test=queue] [aria-current=true]')?.dataset.key === k && document.querySelector('[data-test=run-item] .code-chip')?.textContent === k, key);
    await at(keys[0]);
    await page.keyboard.press('k');
    await at(keys[1]);
    await page.keyboard.press('j');
    await at(keys[0]);
  });

  await step('Chấm dở rồi sang test case khác: có chữ thì hỏi, chưa gõ gì hay đã lưu thì đi luôn', async () => {
    const key = (i) => page.locator('[data-test=queue] [data-key]').nth(i);
    const keys = await page.locator('[data-test=queue] [data-key]').evaluateAll((els) => els.map((e) => e.dataset.key));
    const at = (k) => page.waitForFunction((want) => document.querySelector('[data-test=queue] [aria-current=true]')?.dataset.key === want && document.querySelector('[data-test=run-item] .code-chip')?.textContent === want, k);
    const ask = page.getByRole('dialog');
    await at(keys[0]);
    // mới bấm Fail, chưa gõ gì
    await test('outcome-fail').click();
    await test('next-item').click();
    await at(keys[1]);
    if (await ask.count()) throw new Error('chưa gõ gì mà vẫn hỏi');
    // gõ lý do rồi bấm mục khác ở hàng đợi
    await test('outcome-fail').click();
    await page.fill('#i-actual', 'Lý do chưa lưu');
    await key(0).click();
    await ask.waitFor();
    await ask.getByRole('button', { name: 'Nhập tiếp' }).click();
    await ask.waitFor({ state: 'detached' });
    await at(keys[1]);
    if (!(await page.locator('#i-actual').textContent()).includes('Lý do chưa lưu')) throw new Error('mất lý do đang gõ');
    // lưu rồi thì đi luôn
    await test('save-result').click();
    await page.waitForFunction(() => document.querySelector('[data-test=clear-result]') && document.querySelector('[data-test=save-result]')?.disabled);
    await test('clear-result').click();
    await test('remove-case').waitFor();
    await key(0).click();
    await at(keys[0]);
    if (await ask.count()) throw new Error('đã lưu mà vẫn hỏi');
    // kết thúc lần chạy lúc đang gõ: hỏi trước, chưa kết thúc
    await test('outcome-fail').click();
    await page.fill('#i-actual', 'Bỏ cũng được');
    await test('toggle-status').click();
    await ask.waitFor();
    await ask.getByRole('button', { name: 'Nhập tiếp' }).click();
    await ask.waitFor({ state: 'detached' });
    if (!(await page.locator('#i-actual').textContent()).includes('Bỏ cũng được')) throw new Error('mất lý do khi bấm Kết thúc');
    // bỏ hẳn phần đang gõ
    await test('next-item').click();
    await test('confirm').click();
    await at(keys[1]);
  });

  await step('Chạy cả bộ bằng AI: chọn được phạm vi', async () => {
    await go(`${P}/run/${aiRun}`);
    await test('start-job').click();
    await page.locator('#job-scope').waitFor();
    await see('Cả bộ (1)');
    await page.keyboard.press('Escape');
  });

  await step('Chạy test: sửa test case ngay tại mục đang chấm, mở được sang trang test case', async () => {
    await go(`${P}/run/${aiRun}?open=CRM_LOGIN_TC_001`);
    await test('run-edit-case').click();
    await page.fill('#c-scenario', 'Đăng nhập bằng tài khoản đúng, sửa từ lần chạy');
    await test('save-case').click();
    await test('case-form').waitFor({ state: 'detached' });
    await page.locator('#item-title', { hasText: 'sửa từ lần chạy' }).waitFor();
    if (!page.url().includes(`/run/${aiRun}`)) throw new Error('lưu xong bị đưa khỏi lần chạy');
    await shot('sua-tu-lan-chay');
    await test('run-open-case').click();
    await page.waitForURL('**/test-cases?open=CRM_LOGIN_TC_001');
    await page.locator('.split__detail', { hasText: 'sửa từ lần chạy' }).waitFor();
  });

  await step('Đi qua lại giữa requirement, test case, lần chạy, ticket bằng link; mã viết trong comment cũng bấm được', async () => {
    const jump = async (from, to) => { await from.first().click(); await page.waitForURL(to); await page.locator('h1').first().waitFor(); };
    await go(`${P}/requirements?open=REQ-LOGIN-01`);
    await jump(page.locator('.split__detail a', { hasText: 'CRM_LOGIN_TC_001' }), '**/test-cases?open=CRM_LOGIN_TC_001');
    await jump(page.locator('.split__detail a[href*="/run/"]'), /\/run\/CRM-R\d+\?open=CRM_LOGIN_TC_001/);
    await jump(page.locator('[data-test=run-item] a', { hasText: 'REQ-LOGIN-01' }), '**/requirements?open=REQ-LOGIN-01');
    // mã không có trong dự án: nói rõ, không để trang trống
    await go(`${P}/requirements?open=REQ-LOGIN-99`);
    await test('open-missing').waitFor();
    await go(`${P}/tickets/list`);
    await jump(page.locator('main a[href*="/ticket/CRM-"]'), '**/ticket/CRM-*');
    await page.locator('#comments [contenteditable=true], #comments textarea').first().click();
    await page.keyboard.type('Xem CRM_LOGIN_TC_001 trước');
    await test('send-comment').click();
    await jump(page.locator('#comments .md a', { hasText: 'CRM_LOGIN_TC_001' }), '**/test-cases?open=CRM_LOGIN_TC_001');
    await shot('lien-quan');
  });

  await step('Tạo lần chạy: nhiều nền tảng, thiết bị mobile lấy từ runner và khai tay', async () => {
    await go(`${P}/runs/new`);
    await test('platform-mobile').check({ force: true });
    if (!await test('platform-web').isChecked()) throw new Error('chọn Mobile làm mất Web');
    await page.click('#run-mobile');
    await see('Pixel_10_Pro_XL · Android 17 · Emulator');
    await page.keyboard.press('Escape');
    await test('add-device').click();
    await page.fill('#device-version', '27');
    await page.fill('#device-name', 'iPhone 17');
    await page.click('#device-os');
    await page.getByRole('option', { name: 'iOS' }).click();
    await page.click('#device-cloud');
    await page.getByRole('option', { name: 'BrowserStack' }).click();
    await shot('device');
    await test('save-device').click();
    await see('iPhone 17 · iOS 27 · Real Device · BrowserStack');
    await shot('create-run');
    await go(P);
  });

  await step('Phím tắt trong ô soạn thảo: in đậm không thu thanh bên; mục đang mở luôn thấy trong thanh bên', async () => {
    const mac = process.platform === 'darwin';
    const size = page.viewportSize();
    await page.goto(`${BASE}/projects/CRM/plans/new`);
    const editor = page.locator('.editor .ProseMirror').first();
    await editor.click();
    await page.keyboard.type('abc');
    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.press('ControlOrMeta+b');
    await editor.locator('strong').waitFor();
    if (await page.locator('[data-slot=sidebar][data-state=collapsed]').count()) throw new Error('in đậm làm thanh bên thu lại');
    await page.locator('.editor__tool').nth(1).hover();
    const tip = await page.locator('[data-slot=tooltip-content]').first().innerText();
    if (tip.includes('Ctrl') === mac) throw new Error(`gợi ý phím tắt sai máy: ${tip}`);
    page.once('dialog', (d) => d.accept());
    await page.setViewportSize({ width: 1280, height: 620 }); // cửa sổ trên MacBook Air
    await page.goto(`${BASE}/projects/CRM/trash`);
    await page.waitForTimeout(300);
    const seen = await page.evaluate(() => { const a = document.querySelector('[data-sidebar=content] [aria-current=page]').getBoundingClientRect(), b = document.querySelector('[data-sidebar=content]').getBoundingClientRect(); return a.top >= b.top && a.bottom <= b.bottom; });
    await page.setViewportSize(size);
    if (!seen) throw new Error('mục đang mở nằm khuất trong thanh bên');
  });

  await step('Tìm nhanh', async () => {
    await page.keyboard.press('ControlOrMeta+k');
    await page.locator('[data-test=palette] input').fill('smoke');
    await page.locator('[data-test=palette]').getByText('Việc smoke').first().waitFor();
    await page.keyboard.press('Escape');
  });

  await step('Xuất cả dự án: nút báo đang tải rồi trả file zip', async () => {
    await go(P);
    await page.route('**/export.zip', async (route) => { await new Promise((r) => setTimeout(r, 600)); await route.continue(); });
    const file = page.waitForEvent('download');
    await test('export-project').click();
    await page.locator('[data-test=export-project][aria-busy=true] [role=status]').waitFor();
    if (!/^crm_.+\.zip$/.test((await file).suggestedFilename())) throw new Error('tên file sai');
    await page.locator('[data-test=export-project][aria-busy=false]').waitFor();
    await page.unroute('**/export.zip');
  });

  await step('Xuất test case ra Excel và bảng truy vết ra CSV', async () => {
    await go(`${P}/test-cases`);
    await test('export').click();
    let file = page.waitForEvent('download');
    await test('export-xlsx').click();
    if (!/\.xlsx$/.test((await file).suggestedFilename())) throw new Error('không phải file Excel');
    await go(`${P}/reports`);
    file = page.waitForEvent('download');
    await test('export-rtm').click();
    if (!/\.csv$/.test((await file).suggestedFilename())) throw new Error('không phải file CSV');
  });

  await step('Tìm nhanh mở được trang của dự án khi đứng ngoài dự án', async () => {
    await go('/dashboard');
    await page.keyboard.press('ControlOrMeta+k');
    await page.locator('[data-test=palette] input').fill('test case');
    await page.locator('[data-test=palette] [data-url="/projects/CRM/test-cases"]').first().click();
    await page.waitForURL('**/projects/CRM/test-cases');
  });

  await step('Tuỳ chỉnh trang Tổng quan: ẩn, thêm hàng 4 cột, tải lại vẫn giữ', async () => {
    await go('/dashboard');
    await test('customize').click();
    await test('hide-my-work').click();
    await test('hide-calendar').click();
    // hàng mới nằm cuối, đặt lịch vào cột 2 của nó
    const rows = await page.locator('[data-row]').count() + 1;
    await test('add-row-four').click();
    await test(`fill-${rows}-2`).click();
    await test('pick-calendar').click();
    await test(`cell-${rows}-2`).locator('[data-test=widget-calendar]').waitFor();
    await test('move-calendar').click();
    await test('to-1-1').click();
    await test('cell-1-1').locator('[data-test=widget-calendar]').waitFor();
    // chờ lưu xong mới rời trang: networkidle trả lời ngay vì trang đã từng yên, rời sớm là huỷ luôn lệnh lưu
    await Promise.all([page.waitForResponse((r) => r.request().method() === 'PATCH' && r.url().endsWith('/preferences')), test('layout-save').click()]);
    await test('calendar').waitFor();
    await go('/dashboard');
    await test('dash-row-1').locator('[data-test=calendar] .agenda__day').first().waitFor();
    if (await test('my-work').count()) throw new Error('widget đã ẩn vẫn hiện');
    await test('customize').click();
    await test('layout-reset').click();
    await test('layout-save').click();
    await test('my-work').waitFor();
    await page.waitForLoadState('networkidle');
  });

  await step('Mời vào dự án qua email', async () => {
    await go(`${P}/members`);
    await test('invite-members').click();
    await page.fill('#invite-emails', 'khong-phai-email');
    await test('invite-send').click();
    await see('Email chưa đúng');
    // người thật không sửa xong trong vài mili giây: gõ đúng lúc lỗi vừa về thì máy bấm trượt (hỏng một lần 26-12-2026)
    await page.waitForLoadState('networkidle');
    await page.fill('#invite-emails', 'lan.tran@example.com');
    await shot('moi');
    // giữ chuột như người bấm: dòng lỗi biến mất không được đẩy nút đi khỏi con trỏ
    await test('invite-send').click({ delay: 120 });
    await page.locator('#invite-emails').waitFor({ state: 'detached' });
    await see('lan.tran@example.com');
    await see('Chờ nhận lời mời');
    await page.locator('[data-test^=resend-]').first().click();
    await see('Đã gửi lời mời tới');
    await shot('thanh-vien');
  });
  await step('Đổi vai trò ở trang Người dùng', async () => {
    await go('/admin/users');
    await page.waitForLoadState('networkidle'); // việc nền giữ server thử: bấm Lưu lúc đó là phải xếp hàng
    const row = page.locator('tr', { hasText: 'lan.tran@example.com' });
    await row.locator('[data-test^=user-roles-]').click();
    const box = page.getByRole('dialog');
    await box.getByRole('checkbox', { name: 'Developer' }).click();
    await shot('doi-vai-tro');
    await test('user-roles-save').click();
    await box.waitFor({ state: 'detached' });
    await row.getByText('Developer').waitFor();
    // thông báo đóng được bằng nút X, không phải đợi tự tắt
    const toast = page.locator('[data-sonner-toast]', { hasText: 'Đã đổi vai trò' });
    await toast.locator('[data-close-button]').click();
    await toast.waitFor({ state: 'detached', timeout: 1500 });
  });
  await step('Tạo và thu hồi API token cá nhân', async () => {
    await go('/settings/tokens');
    await test('create-token').click();
    await page.fill('#token-name', 'Máy của tôi');
    // hạn dùng: chọn nhanh, rồi chọn thẳng một ngày trên lịch
    const expires = page.locator('#token-expires');
    const first = await expires.textContent();
    await expires.click();
    await page.locator('.calendar__presets .chip').first().click();
    const quick = await expires.textContent();
    await expires.click();
    await shot('token-han-dung');
    await page.locator('.calendar__grid').press('ArrowLeft');
    await page.locator('.calendar__grid').press('Enter');
    const picked = await expires.textContent();
    if (new Set([first, quick, picked]).size !== 3) throw new Error(`chọn hạn dùng không đổi: ${first} | ${quick} | ${picked}`);
    await page.locator('[role=dialog] button[type=submit]').click();
    await test('new-token').waitFor();
    const token = ((await test('new-token').textContent()) ?? '').match(/\d+\|\w+/)?.[0];
    const me = await page.evaluate(async (value) => (await fetch('/api/v1/me', { headers: { Accept: 'application/json', Authorization: `Bearer ${value}` } })).json(), token);
    if (!me.data?.projects?.some((x) => x.code === 'CRM')) throw new Error(`token không vào được dự án: ${JSON.stringify(me).slice(0, 200)}`);
    await test('token-done').click();
    await see('Máy của tôi');
    await shot('token');
    await test('revoke-token').first().click();
    await test('confirm').click();
    await see('Đã thu hồi');
  });
  await step('Thùng rác: xoá vĩnh viễn một mục rồi dọn sạch', async () => {
    // tạo ba ticket rồi xoá, như bấm nút trên trang
    await page.evaluate(async (base) => {
      const call = (method, url, body) => fetch(url, { method, headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]) }, body: body && JSON.stringify(body), redirect: method === 'DELETE' ? 'manual' : 'follow' });
      for (const title of ['Bỏ đi 1', 'Bỏ đi 2', 'Bỏ đi 3']) await call('DELETE', new URL((await call('POST', `${base}/tickets`, { type: 'task', title })).url).pathname);
    }, P);
    await go(`${P}/trash`);
    await see('Bỏ đi 3');
    await shot('thung-rac');
    await test('purge-one').first().click();
    await shot('thung-rac-hoi');
    await test('confirm').click();
    await see('Đã xoá vĩnh viễn 1 mục');
    await page.locator('[data-test=trash-rows] [role=checkbox]').first().click();
    await test('purge-selected').waitFor();
    await test('restore-selected').waitFor();
    await shot('thung-rac-chon');
    await page.locator('[data-test=trash-rows] [role=checkbox]').first().click();
    await test('trash-clear').click();
    await test('confirm').click();
    await see('Thùng rác trống');
  });

  await step('Nút Back của trình duyệt không làm mất nội dung đang nhập', async () => {
    const asked = page.getByRole('dialog').last();
    // form cả trang
    await go(`${P}/plans`);
    await page.locator(`main a[href$="/plans/new"]`).first().click();
    await page.waitForURL('**/plans/new');
    const name = page.locator('main form input[type=text]:visible, main form input:not([type]):visible').first();
    await name.fill('Mốc đang gõ dở');
    await page.goBack();
    await page.getByRole('dialog').waitFor();
    if (!page.url().endsWith('/plans/new')) throw new Error('Back đã rời trang trước khi hỏi');
    await asked.getByRole('button', { name: 'Nhập tiếp' }).click();
    await page.getByRole('dialog').waitFor({ state: 'detached' });
    if (await name.inputValue() !== 'Mốc đang gõ dở') throw new Error('mất nội dung trong form');
    await page.goBack();
    await asked.locator('[data-test=confirm]').click();
    await page.waitForURL('**/plans');
    // chưa nhập gì thì Back đi luôn; Forward cũng vậy
    await page.goForward();
    await page.waitForURL('**/plans/new');
    await page.goBack();
    await page.waitForURL('**/plans');
    if (await page.getByRole('dialog').count()) throw new Error('chưa nhập gì mà vẫn hỏi');
    // hộp thoại
    await page.locator(`[data-sidebar=sidebar] a[href$="${P}/members"]`).first().click();
    await page.waitForURL('**/members');
    await test('invite-members').click();
    await page.fill('#invite-emails', 'dang-go@example.com');
    await page.goBack();
    await page.waitForFunction(() => document.querySelectorAll('[role=dialog]').length === 2);
    if (!page.url().endsWith('/members')) throw new Error('Back đã rời trang khi hộp thoại đang mở');
    await asked.getByRole('button', { name: 'Nhập tiếp' }).click();
    await page.waitForFunction(() => document.querySelectorAll('[role=dialog]').length === 1);
    if (await page.inputValue('#invite-emails') !== 'dang-go@example.com') throw new Error('mất nội dung trong hộp thoại');
    await page.goBack();
    await asked.locator('[data-test=confirm]').click();
    await page.waitForURL('**/plans');
  });

  await step('Trang chia cột: thu gọn cột nào, cửa sổ rộng bao nhiêu thì phần chính vẫn rộng nhất', async () => {
    const size = page.viewportSize();
    const bad = [];
    const user = await page.evaluate(() => Object.keys(localStorage).map((k) => /^tm:(\d+):/.exec(k)?.[1]).find(Boolean) ?? '1');
    const store = (values) => page.evaluate(([user, values]) => {
      for (const [k, v] of Object.entries(values)) {
        if (v) localStorage.setItem(`tm:${user}:${k}`, 'true');
        else localStorage.removeItem(`tm:${user}:${k}`);
      }
    }, [user, values]);
    // phần chính: chi tiết đang mở, hoặc cột không có nút thu gọn
    const check = async (label, box, main) => {
      for (const width of [1030, 1200, 1290, 1366, 1500, 1650, 1920]) {
        await page.setViewportSize({ width, height: 800 });
        const got = await page.evaluate(([box, main]) => {
          const e = document.querySelector(box);
          const m = e && [...e.querySelectorAll(main)].find((x) => x.getBoundingClientRect().width > 0);
          if (!m) return null;
          const others = [...e.children].filter((c) => c !== m && !c.contains(m)).map((c) => c.getBoundingClientRect()).filter((r) => r.width);
          const r = m.getBoundingClientRect();
          return { main: Math.round(r.width), all: Math.round(e.getBoundingClientRect().width), side: Math.round(Math.max(0, ...others.filter((o) => o.top < r.bottom && o.bottom > r.top && (o.right <= r.left + 1 || o.left >= r.right - 1)).map((o) => o.width))) };
        }, [box, main]);
        if (!got) bad.push(`${label} ${width}px: không thấy phần chính`);
        else if (got.main < got.side || got.main < got.all * 0.4) bad.push(`${label} ${width}px: phần chính ${got.main}px, cột bên ${got.side}px, cả khung ${got.all}px`);
      }
    };
    for (const tree of [false, true]) {
      for (const list of [false, true]) {
        await store({ 'asset-tree-collapsed': tree, 'fold-asset-list': list });
        const state = `${tree ? 'cây thu gọn' : 'cây mở'}, ${list ? 'danh sách thu gọn' : 'danh sách mở'}`;
        for (const open of ['test-cases?open=CRM_LOGIN_TC_001', 'requirements?open=REQ-LOGIN-01']) {
          await go(`${P}/${open}`);
          await page.locator('.split.has-detail .split__detail').waitFor();
          await check(`${open} (${state})`, '.split', '.split__detail');
        }
      }
      await go(`${P}/test-cases`);
      await check(`test-cases chưa mở chi tiết (${tree ? 'cây thu gọn' : 'cây mở'})`, '.split', '.split__list');
    }
    await go(`${P}/tickets`);
    const ticket = await page.locator('a[href*="/ticket/CRM-"]').first().evaluate((a) => new URL(a.href).pathname);
    for (const [path, fold, box] of [['/settings/profile', 'settings', '.settings-split'], ['/admin/roles', 'roles', '.roles'], ['/guides/api', 'guide-toc', '.doc-layout'], [ticket, 'ticket-side', '.ticket'], [`${P}/run/${aiRun}`, 'run-queue', '.run']]) {
      for (const folded of [false, true]) {
        await store({ [`fold-${fold}`]: folded });
        await go(path);
        await check(`${path} (${folded ? 'thu gọn' : 'mở'})`, box, ':scope > :not(.fold)');
        if (fold !== 'guide-toc') continue;
        // Chat AI chỉ chia cột khi đã nối GitHub: dựng khung cùng class để đo
        await page.locator(box).evaluate((e, folded) => {
          e.outerHTML = `<div class="chat${folded ? ' is-folded' : ''}"><aside class="chat-list fold"><div class="fold__head"><strong>Hội thoại</strong><button class="btn fold__btn">x</button></div><ul><li>${'Nội dung dài '.repeat(9)}</li></ul></aside><section class="chat-main">${'Nội dung '.repeat(300)}</section></div>`;
        }, folded);
        await check(`Chat AI (${folded ? 'thu gọn' : 'mở'})`, '.chat', ':scope > :not(.fold)');
      }
      await store({ [`fold-${fold}`]: false });
    }
    await store({ 'asset-tree-collapsed': false, 'fold-asset-list': false });
    await page.setViewportSize(size);
    await go(`${P}/tickets`);
    if (bad.length) throw new Error(bad.join('; '));
  });

  await step('Module chưa có test case không hiện ở trang Test case; hàng Kết quả gần nhất theo đúng bộ lọc', async () => {
    await go(`${P}/imports/new`);
    await page.locator('input[type=file]').first().setInputFiles([
      { name: 'requirements_empty_web.md', mimeType: 'text/markdown', buffer: Buffer.from('# Đặc tả\n\n| REQ ID | Tên yêu cầu | Mô tả | Acceptance Criteria | Trạng thái |\n|---|---|---|---|---|\n| REQ-EMPTY-01 | Module chỉ có requirement | Chưa viết test case | Có mặt ở trang Requirement | 🟢 |\n') },
    ]);
    await test('import-preview').click();
    await test('import-save').click();
    await page.waitForURL(/\/imports(\/|$|\?)(?!new)/);
    const names = () => page.locator('[data-test=tree] .tree__name').allInnerTexts();
    await go(`${P}/requirements`);
    if (!(await names()).includes('EMPTY')) throw new Error(`trang Requirement thiếu module EMPTY: ${(await names()).join(', ')}`);
    await go(`${P}/test-cases`);
    if ((await names()).includes('EMPTY')) throw new Error(`cây ở trang Test case vẫn liệt kê module trống: ${(await names()).join(', ')}`);
    // đang chọn nó thì vẫn thấy
    await go(`${P}/test-cases?module=EMPTY`);
    if (await page.locator('[data-test=tree] [aria-current]').count() !== 1) throw new Error('mở từ link tới module trống mà cây không cho biết đang ở đâu');
    if (await test('latest-bar').count()) throw new Error('module không có test case mà vẫn đếm kết quả');
    // lọc tại chỗ: số ở hàng kết quả đổi theo, không giữ số cũ
    await go(`${P}/test-cases`);
    await test('latest-bar').waitFor();
    await page.fill('#asset-q', 'khong-co-muc-nao-khop');
    await test('latest-bar').waitFor({ state: 'detached' });
  });

  await step('Lưu chỗ khác trên trang không làm mất chữ đang viết ở form, hộp thoại còn mở', async () => {
    const ask = page.getByRole('dialog');
    const away = () => page.locator(`[data-sidebar=sidebar] a[href$="${P}/members"]`).first().click();
    // lưu xong máy chủ chuyển về trang: chờ trang đó tới nơi, không thì bấm đi lúc lệnh lưu còn đang gửi
    const saved = async (method) => {
      const res = await page.waitForResponse((r) => r.request().redirectedFrom()?.method() === method);
      await res.finished();
      await page.waitForTimeout(300);
    };
    // comment viết dở, đổi Priority ở cột phải rồi sang trang khác
    await go(`${P}/tickets/list`);
    await page.locator('a[href*="/ticket/CRM-"]').first().click();
    await page.waitForURL(/\/ticket\/CRM-\d+/);
    await page.locator('#new-comment').click();
    await page.keyboard.type('Comment viết dở');
    await page.locator('#s-priority').click();
    const patched = saved('PATCH');
    await page.locator('[role=option][aria-selected=false]').last().click();
    await patched;
    await page.waitForLoadState('networkidle');
    await away();
    await ask.waitFor();
    await ask.getByRole('button', { name: 'Nhập tiếp' }).click();
    await ask.waitFor({ state: 'detached' });
    if (!(await page.locator('#new-comment').textContent()).includes('Comment viết dở')) throw new Error('mất comment đang viết');
    await away();
    await test('confirm').click();
    await page.waitForURL('**/members');
    // thêm module ngay trong hộp tạo test case: hộp ngoài vẫn là chưa lưu
    await go(`${P}/test-cases`);
    await test('new-case').click();
    await page.fill('#c-scenario', 'Đang soạn dở');
    await test('case-form').getByRole('button', { name: 'Thêm module' }).click();
    await page.fill('#prefix', 'NESTED');
    await page.fill('#module-name', 'Thêm giữa chừng');
    await page.locator('form:has(#prefix) button[type=submit]').click();
    await page.locator('#prefix').waitFor({ state: 'detached' });
    await page.locator('#c-scenario').press('Escape');
    await test('discard-dialog').waitFor();
    await test('discard').click();
    await test('case-form').waitFor({ state: 'detached' });
    // lưu chính form đó rồi đi thì không hỏi
    await go(P);
    await page.fill('#p-description', 'Mô tả vừa lưu');
    const done = saved('PATCH');
    await page.locator('form:has(#p-description) .form-actions button').click();
    await done;
    await page.waitForLoadState('networkidle');
    await away();
    await page.waitForURL('**/members');
    if (await ask.count()) throw new Error('đã lưu mà vẫn hỏi');
  });

  await step('Chat AI: dự án chưa nối repo nào nối thẳng được repo code', async () => {
    await go(`${P}/chat`);
    await test('chat-kind-code').click();
    await see('Nối với repo code');
    await page.fill('#chat-repo', 'owner/ten-repo');
    await page.fill('#chat-token', 'khong-phai-token-that');
    if (await test('chat-kind-code').getAttribute('aria-pressed') !== 'true') throw new Error('nút Repo code không sáng');
    await page.waitForTimeout(400); // nút đổi màu xong mới chụp
    await shot('chat-code');
    // bỏ token trước khi tới server: server từ chối ngay, không gọi ra GitHub
    let sent = null;
    await page.route('**/chat/settings', (route) => { sent = route.request().postDataJSON(); return route.continue({ postData: JSON.stringify({ ...sent, token: '' }) }); });
    await page.locator('[data-test=chat-settings-form] button[type=submit]').click();
    await page.locator('[data-test=chat-settings-form] .error-text, [data-test=chat-settings-form] [aria-invalid=true]').first().waitFor();
    await page.unroute('**/chat/settings');
    if (!sent || sent.kind !== 'code' || sent.sync_web) throw new Error(`gửi sai loại repo: ${sent ? `${sent.kind}, sync_web ${sent.sync_web}` : 'không gửi'}`);
    await page.fill('#chat-repo', ''); await page.fill('#chat-token', '');
  });

  // mọi trang còn lại mở được, có tiêu đề, không lỗi
  const pages = ['/dashboard', '/projects', P, `${P}/members`, `${P}/tickets/backlog`, `${P}/requirements/ambiguities`, `${P}/requirements/risks`, `${P}/requirements/changes`, `${P}/requirements/change-requests`,
    `${P}/plans`, `${P}/plans/suites`, `${P}/plans/checklists`, `${P}/runs`, `${P}/automation`, `${P}/automation/cases`, `${P}/automation/history`, `${P}/automation/github`, `${P}/reports`, `${P}/reports/risk`, `${P}/reports/trends`, `${P}/reports/select`,
    `${P}/reports/bugs`, `${P}/jobs`, `${P}/jobs/runners`, `${P}/chat`, `${P}/imports`, `${P}/tokens`, `${P}/audit`, `${P}/trash`, '/guides/api', '/guides/mcp', '/guides/reference', '/notifications/all',
    '/settings/profile', '/settings/appearance', '/settings/notifications', '/settings/tokens', '/admin/general', '/admin/users', '/admin/roles', '/admin/backups', '/admin/cleanup', '/admin/background', '/admin/sso', '/admin/notifications', '/admin/audit'];

  // lần lượt, không mở nhiều tab: server của PHP chỉ phục vụ một yêu cầu một lúc, mở song song có lần bị đứng
  for (const path of pages) {
    await step(`Mở ${path}`, async () => {
      const res = await page.goto(BASE + path);
      if (!res || res.status() !== 200) throw new Error(`trả ${res && res.status()}`);
      await page.locator('h1').first().waitFor();
    });
  }

  await step('Dự án không có thì trả 404', async () => {
    const status = await page.evaluate(async () => (await fetch('/projects/KHONGCO', { headers: { Accept: 'text/html' } })).status);
    if (status !== 404) throw new Error(`trả ${status}`);
  });
  await step('Trang gọn: menu của lần chạy, menu Thiết lập của Ticket, trường gập trong form', async () => {
    const closed = async (name) => { if (await test(name).evaluate((e) => e.open)) throw new Error(`${name} mở sẵn khi chưa có dữ liệu`); };
    const cancel = () => page.locator('[data-slot=dialog-content]').getByRole('button', { name: 'Huỷ' }).click();
    // menu còn đang đóng thì chưa bấm mở lại được
    const menu = async (name) => { await page.locator('[role=menu]').waitFor({ state: 'detached' }); await test(name).click(); };
    await go(`${P}/runs`);
    await page.locator('table a[href*="/run/"]').first().click();
    await test('run-menu').waitFor();
    await menu('run-menu');
    await shot('gon-lan-chay');
    await test('edit-run').click();
    await page.locator('[data-slot=dialog-content] #run-name').waitFor();
    await cancel();
    await menu('run-menu');
    const file = page.waitForEvent('download');
    await test('export-run').click();
    await file;
    await menu('run-menu');
    await test('run-history').click();
    await menu('run-menu');
    await test('run-history').getByText('Ẩn lịch sử').waitFor();
    await page.keyboard.press('Escape');

    await go(`${P}/tickets`);
    for (const id of ['statuses', 'types', 'labels']) {
      await menu('ticket-setup');
      await test(id).click();
      await page.locator('[data-slot=dialog-content]').waitFor();
      await page.keyboard.press('Escape');
      await page.locator('[data-slot=dialog-content]').waitFor({ state: 'detached' });
    }
    await test('new-ticket').click();
    await closed('more-ticket');
    await shot('gon-tao-ticket');
    await test('more-ticket').locator('summary').click();
    await page.locator('#t-module').waitFor();
    await cancel();
    await go(`${P}/requirements?open=REQ-LOGIN-01`);
    await page.locator('button:has-text("Tạo requirement")').first().click();
    await closed('more-requirement');
    await cancel();
    await go(`${P}/plans/new`);
    await closed('more-milestone');
  });

  await step('Thanh trên cùng không tràn khi chữ lớn, cửa sổ hẹp; VI / EN luôn có đúng một chỗ', async () => {
    const size = page.viewportSize();
    await go('/settings/profile');
    try {
      for (const [font, width] of [[24, 768], [24, 1024], [15, 768], [15, 390]]) {
        await page.setViewportSize({ width, height: 800 });
        await page.evaluate((f) => { const r = document.documentElement; r.style.setProperty('--fs-base', `${f}px`); r.toggleAttribute('data-text-large', f >= 20); }, font);
        const over = await page.evaluate(() => { const bar = document.querySelector('.topbar'); return Math.round(Math.max(...[...bar.querySelectorAll('*')].filter((e) => e.checkVisibility()).map((e) => e.getBoundingClientRect().right)) - bar.getBoundingClientRect().right); });
        if (over > 0) throw new Error(`chữ ${font}px, rộng ${width}px: tràn ${over}px`);
        const onBar = await page.locator('.topbar [data-test=lang-en]').isVisible();
        await test('user-menu').click();
        await page.locator('[role=menu]').waitFor();
        if (await page.locator('.user-prefs').isVisible() === onBar) throw new Error(`chữ ${font}px, rộng ${width}px: VI / EN ${onBar ? 'hiện hai chỗ' : 'không hiện ở đâu'}`);
        await page.keyboard.press('Escape');
        await page.locator('[role=menu]').waitFor({ state: 'detached' });
      }
    } finally {
      await page.setViewportSize(size);
    }
  });
  await step('Đăng xuất', async () => {
    await go('/dashboard');
    await test('user-menu').click();
    await test('logout-button').click();
    await page.waitForURL(/\/(login)?$/);
    await page.goto(`${BASE}/dashboard`);
    if (!page.url().includes('/login')) throw new Error('vẫn vào được sau khi đăng xuất');
  });

  return steps;
}
