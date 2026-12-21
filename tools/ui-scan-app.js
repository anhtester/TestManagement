/*
  Dò giao diện cả app TestManagement bằng tools/ui-scan.js — chạy qua Playwright MCP:
    browser_run_code_unsafe { filename: "<repo>/tools/ui-scan-app.js" }
  Cần app đang chạy ở BASE và có tài khoản mẫu của DatabaseSeeder (database/seeders/DatabaseSeeder.php, dùng qa@example.com).
  Dò mọi trang khách + trang đã đăng nhập (kể cả Bảo mật sau bước xác nhận mật khẩu), hộp thoại xoá tài khoản, menu người dùng,
  ở 6 bề rộng × sáng / tối × VI / EN; cuối cùng trả cài đặt của tài khoản mẫu về mặc định. Trả về "clean" hoặc danh sách lỗi.
  Sửa SCAN thành đường dẫn tuyệt đối của tools/ui-scan.js trên máy đang chạy.
*/
async (page) => {
  const BASE = 'http://127.0.0.1:8000';
  const SCAN = 'D:/ANHTESTER/TestManagement/tools/ui-scan.js'; // đường dẫn trên máy này
  const widths = [1829, 1024, 768, 400, 360, 320];
  const browser = page.context().browser();
  const results = [];

  const setPrefs = async (p, prefs) => {
    await p.goto(BASE + (p.url().includes('/login') || !p.url().startsWith(BASE) ? '/login' : '/dashboard'));
    await p.waitForLoadState('networkidle');
    await p.evaluate(async (prefs) => {
      const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
      await fetch('/preferences', {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', 'Accept': 'text/html', 'X-XSRF-TOKEN': decodeURIComponent(m ? m[1] : ''), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(prefs),
      });
    }, prefs);
  };

  const scanPage = async (p, url, tag) => {
    await p.goto(BASE + url);
    await p.waitForLoadState('networkidle');
    await p.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
    await p.addScriptTag({ path: SCAN });
    const r = await p.evaluate(() => window.__scan());
    const bad = Object.fromEntries(Object.entries(r).filter(([k, v]) => Array.isArray(v) ? v.length : v));
    if (Object.keys(bad).length) results.push({ tag, url, bad });
  };

  // mỗi ngữ cảnh mới là một cửa sổ mới: maximize ngay (người dùng dặn: mở là phải full maximize)
  const maximize = async (p) => {
    const c = await p.context().newCDPSession(p);
    const { windowId } = await c.send('Browser.getWindowForTarget');
    await c.send('Browser.setWindowBounds', { windowId, bounds: { windowState: 'maximized' } });
  };

  for (const auth of [false, true]) {
    const ctx = await browser.newContext({ viewport: null, bypassCSP: true });
    const p = await ctx.newPage();
    await maximize(p);
    await p.goto(BASE + '/login');
    if (auth) {
      await p.fill('#email', 'admin@example.com'); // Admin thấy mọi trang, kể cả quản trị
      await p.fill('#password', '123456');
      await p.click('[data-test=login-button]');
      await p.waitForURL('**/dashboard');
      // trang Bảo mật đòi xác nhận mật khẩu trước
      await p.goto(BASE + '/settings/security');
      await p.fill('#password', '123456');
      await p.click('[data-test=confirm-password-button]');
      await p.waitForURL('**/settings/security');
    }
    // ghi lại cài đặt giao diện của tài khoản để trả lại nguyên trạng sau khi dò
    const original = auth ? await p.evaluate(() => {
      const el = document.querySelector('script[data-page]') || document.querySelector('[data-page]');
      const raw = el ? (el.textContent && el.tagName === 'SCRIPT' ? el.textContent : el.getAttribute('data-page')) : null;
      return raw ? JSON.parse(raw).props.preferences : null;
    }) : null;
    const urls = auth
      ? ['/dashboard', '/settings/profile', '/settings/security', '/settings/appearance',
         '/projects', '/projects/CRM', '/projects/CRM/members', '/projects/CRM/audit', '/projects/CRM/trash',
         '/admin/users', '/admin/roles', '/admin/audit']
      : ['/login', '/forgot-password'];
    // trạng thái mở cần dò: [trang, nút mở]
    const openStates = [
      ['/projects', '[data-test=create-project]'],
      ['/admin/users', '[data-test=create-user]'],
      ['/admin/roles', '[data-test=add-role]'],
      ['/admin/audit', '#audit-event'],
      ['/admin/audit', '#audit-to'],
      ['/projects/CRM/members', '[data-test^=permissions-]'],
      ['/projects/CRM/members', '[data-test=add-member]'],
    ];
    for (const theme of ['light', 'dark']) for (const lang of ['vi', 'en']) {
      await setPrefs(p, { theme, lang });
      for (const w of widths) {
        await p.setViewportSize({ width: w, height: 900 });
        for (const url of urls) await scanPage(p, url, `${theme}/${lang}/${w}`);
        if (auth) {
          // trạng thái mở: hộp thoại xoá tài khoản, menu người dùng
          await scanPage(p, '/settings/profile', `${theme}/${lang}/${w}/dialog`);
          await p.click('[data-test=delete-user-button]'); await p.waitForTimeout(200);
          const r1 = await p.evaluate(() => window.__scan());
          const b1 = Object.fromEntries(Object.entries(r1).filter(([k, v]) => Array.isArray(v) ? v.length : v));
          if (Object.keys(b1).length) results.push({ tag: `${theme}/${lang}/${w}`, url: 'delete-dialog', bad: b1 });
          await p.keyboard.press('Escape');
          if (w >= 768) {
            await p.click('[data-test=sidebar-menu-button]'); await p.waitForTimeout(200);
            const r2 = await p.evaluate(() => window.__scan());
            const b2 = Object.fromEntries(Object.entries(r2).filter(([k, v]) => Array.isArray(v) ? v.length : v));
            if (Object.keys(b2).length) results.push({ tag: `${theme}/${lang}/${w}`, url: 'user-menu', bad: b2 });
            await p.keyboard.press('Escape');
          }
          for (const [url, opener] of openStates) {
            await scanPage(p, url, `${theme}/${lang}/${w}/open`);
            const btn = p.locator(opener).first();
            if (!(await btn.count())) continue;
            await btn.click(); await p.waitForTimeout(250);
            const r3 = await p.evaluate(() => window.__scan());
            const b3 = Object.fromEntries(Object.entries(r3).filter(([k, v]) => Array.isArray(v) ? v.length : v));
            if (Object.keys(b3).length) results.push({ tag: `${theme}/${lang}/${w}`, url: `${url} ${opener}`, bad: b3 });
            await p.keyboard.press('Escape');
          }
        }
      }
    }
    await setPrefs(p, original ?? { theme: 'system', lang: 'vi' });
    await ctx.close();
  }
  return results.length ? results.slice(0, 40) : 'clean';
}
