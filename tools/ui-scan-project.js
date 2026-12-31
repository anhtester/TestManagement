/*
  Dò mọi trang chức năng của MỘT dự án: giao diện (tools/ui-scan.js) và dữ liệu (trang trả 200, không lỗi JavaScript, danh sách
  chính có dữ liệu). Chạy trong cửa sổ Playwright MCP đã đăng nhập Admin (rule giao-dien: cửa sổ hiện ra, maximize):
    browser_run_code_unsafe với filename = tools/ui-scan-project.js
  Dự án: dự án của trang đang mở (mở /projects/BK trước để dò BK), không có thì CRM. Mặc định 4 bề rộng × (sáng / VI,
  tối / EN). Xong thì trả cài đặt giao diện như cũ.
  Chỉ dò vài trang: globalThis.TM_SCAN = { only: ['/chat'], base: 'http://127.0.0.1:8001' } trước khi chạy.
  Trả về { data: tóm tắt số liệu từng trang ở tổ hợp đầu, problems: lỗi } để đối chiếu với cơ sở dữ liệu.
*/
async (page) => {
  const cfg = globalThis.TM_SCAN ?? {};
  const BASE = cfg.base ?? 'http://127.0.0.1:8000';
  const SCAN = 'D:/ANHTESTER/TestManagement-dev/tools/ui-scan.js'; // đường dẫn trên máy này
  const P = cfg.project ?? page.url().match(/\/projects\/([A-Z][A-Z0-9]*)/)?.[1] ?? 'CRM'; // dự án của trang đang mở
  const combos = cfg.combos ?? [['light', 'vi', 1829], ['light', 'vi', 1024], ['light', 'vi', 768], ['light', 'vi', 360],
    ['dark', 'en', 1829], ['dark', 'en', 1024], ['dark', 'en', 768], ['dark', 'en', 360]];

  // mã của các trang chi tiết: lấy từ chính danh sách để không ghi cứng
  const props = async () => page.evaluate(() => {
    const el = document.querySelector('script[data-page]') || document.querySelector('[data-page]');
    const raw = el ? (el.tagName === 'SCRIPT' ? el.textContent : el.getAttribute('data-page')) : null;
    return raw ? JSON.parse(raw) : null;
  });
  const first = async (url, find) => {
    await page.goto(BASE + url);
    await page.waitForLoadState('networkidle');
    const data = await props();
    try { return find(data?.props ?? {}); } catch { return null; }
  };
  const pick = (o, path) => path.split('.').reduce((v, k) => (v == null ? v : v[k]), o);
  const list = (o, path) => { const v = pick(o, path); return Array.isArray(v) ? v : Array.isArray(v?.data) ? v.data : []; };

  const run = await first(`/projects/${P}/runs`, (p) => list(p, 'runs')[0]?.number);
  const auto = await first(`/projects/${P}/automation`, (p) => list(p, 'runs')[0]?.number);
  const plan = await first(`/projects/${P}/plans`, (p) => list(p, 'milestones')[0]?.slug);
  const checklist = await first(`/projects/${P}/plans/checklists`, (p) => list(p, 'checklists')[0]?.id);
  const suite = await first(`/projects/${P}/plans/suites`, (p) => list(p, 'suites')[0]?.id);
  const change = await first(`/projects/${P}/requirements/change-requests`, (p) => list(p, 'changes')[0]?.id ?? list(p, 'items')[0]?.id);
  const batch = await first(`/projects/${P}/imports`, (p) => list(p, 'batches')[0]?.code);
  const tickets = await first(`/projects/${P}/tickets/list`, (p) => list(p, 'items').concat(list(p, 'tickets')));
  const ticket = (type) => tickets?.find((t) => t.type === type)?.number;
  const chat = await first(`/projects/${P}/chat`, (p) => list(p, 'chats')[0]?.id);
  const tc = await first(`/projects/${P}/test-cases`, (p) => list(p, 'items')[0]?.key ?? list(p, 'testCases')[0]?.key);

  const urls = [
    '', '/tickets', '/tickets/backlog', '/tickets/list',
    ...['epic', 'story', 'task', 'subtask', 'bug'].map(ticket).filter(Boolean).map((n) => `/ticket/${n}`),
    '/requirements', '/requirements/ambiguities', '/requirements/risks', '/requirements/changes',
    '/requirements/change-requests', '/requirements/change-requests/new', change && `/requirements/change-requests/${change}`,
    '/test-cases', tc && `/test-cases?open=${tc}`,
    '/plans', '/plans/new', plan && `/plans/${plan}`, plan && `/plans/${plan}/edit`,
    '/plans/checklists', '/plans/checklists/new', checklist && `/plans/checklists/${checklist}`,
    '/plans/suites', '/plans/suites/new', suite && `/plans/suites/${suite}/edit`,
    '/runs', '/runs/new', run && `/run/${run}`,
    '/automation', '/automation/cases', '/automation/github', auto && `/automation/${auto}`,
    '/reports', '/reports/bugs', '/reports/compare', '/reports/risk', '/reports/select', '/reports/trends',
    '/jobs', '/jobs/runners', '/jobs/activity', '/chat', chat && `/chat/${chat}`,
    '/members', '/imports', '/imports/new', batch && `/imports/${batch}`, '/tokens', '/audit', '/trash',
  ].filter((u) => u !== null && u !== undefined && u !== false)
    .filter((u) => !cfg.only || cfg.only.some((o) => u === o || u.startsWith(`${o}/`)))
    .map((u) => `/projects/${P}${u}`);

  const setPrefs = (prefs) => page.evaluate(async (prefs) => {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    await fetch('/preferences', {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-XSRF-TOKEN': decodeURIComponent(m ? m[1] : ''), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(prefs),
    });
  }, prefs);

  // tóm tắt dữ liệu một trang: số phần tử của mọi danh sách trong props (bỏ phần dùng chung của layout)
  const SHARED = ['auth', 'preferences', 'flash', 'errors', 'name', 'quote', 'sidebarOpen', 'locale', 'roleLabels', 'nav', 'project', 'projects', 'can', 'notifications', 'ziggy'];
  const summary = (p) => {
    const out = {};
    for (const [k, v] of Object.entries(p ?? {})) {
      if (SHARED.includes(k)) continue;
      if (Array.isArray(v)) out[k] = v.length;
      else if (v && Array.isArray(v.data)) out[k] = v.total ?? v.meta?.total ?? v.data.length;
      else if (v && typeof v === 'object') {
        for (const [k2, v2] of Object.entries(v)) if (Array.isArray(v2)) out[`${k}.${k2}`] = v2.length;
      }
    }
    return out;
  };

  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e).slice(0, 200)));
  page.on('console', (m) => { if (m.type() === 'error' && !/favicon|DevTools/.test(m.text())) errors.push(m.text().slice(0, 200)); });

  // app có CSP: nạp bộ dò bằng init script (CDP), không chèn thẻ <script> và không phải tắt CSP
  if (!globalThis.TM_SCAN_LOADED) {
    await page.context().addInitScript({ path: SCAN });
    globalThis.TM_SCAN_LOADED = true;
  }

  const original = (await props())?.props?.preferences ?? null;
  const data = {};
  const problems = [];

  for (const [i, [theme, lang, width]] of combos.entries()) {
    await setPrefs({ theme, lang });
    await page.setViewportSize({ width, height: 900 });

    for (const url of urls) {
      errors.length = 0;
      const res = await page.goto(BASE + url);
      await page.waitForLoadState('networkidle');
      const tag = `${theme}/${lang}/${width} ${url}`;

      if (!res || res.status() !== 200) { problems.push({ tag, status: res?.status() }); continue; }

      if (i === 0) data[url.replace(`/projects/${P}`, '') || '/'] = summary((await props())?.props);

      // tắt transition để đo đúng màu; viết thẳng vào DOM qua CDP nên CSP của app không chặn
      await page.evaluate(() => { const s = document.createElement('style'); s.textContent = '*,*::before,*::after{transition:none!important;animation:none!important}'; document.head.append(s); });
      const r = await page.evaluate(() => window.__scan());
      const bad = Object.fromEntries(Object.entries(r).filter(([, v]) => (Array.isArray(v) ? v.length : v)));
      if (errors.length) bad.js = [...errors];
      if (Object.keys(bad).length) problems.push({ tag, bad });
    }
  }

  if (original) await setPrefs({ theme: original.theme, lang: original.lang });
  await page.setViewportSize(null).catch(() => {});

  return { project: P, pages: urls.length, data, problems: problems.slice(0, 60), more: Math.max(0, problems.length - 60) };
}
