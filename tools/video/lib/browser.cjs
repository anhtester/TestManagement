/*
  Chrome thật, cửa sổ hiện ra và phóng to (rule giao-dien: không bao giờ chạy ẩn). Trang được vẽ sẵn đúng số điểm ảnh của
  video (SIZE.dpr), nên khung hình lấy ra không phải phóng thu. Có con trỏ vẽ tay, gợn khi bấm, khoanh và chú thích.
*/
const { SIZE, playwright, sleep } = require('./util.cjs');

const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2);

async function launch({ css = SIZE.css, dpr = SIZE.dpr } = {}) {
  const { chromium } = playwright();
  const browser = await chromium.launch({
    headless: false, channel: 'chrome', ignoreDefaultArgs: ['--disable-blink-features=AutomationControlled'],
    // cửa sổ khác che lên thì Chrome vẫn vẽ đều
    args: ['--start-maximized', '--disable-backgrounding-occluded-windows', '--disable-renderer-backgrounding', '--disable-features=CalculateNativeWinOcclusion'],
  });
  const context = await browser.newContext({ viewport: null, bypassCSP: true, locale: 'vi-VN' });
  const page = await context.newPage();
  const cdp = await context.newCDPSession(page);
  const { windowId } = await cdp.send('Browser.getWindowForTarget');
  let state = '';
  for (let i = 0; i < 20 && state !== 'maximized'; i++) {
    await cdp.send('Browser.setWindowBounds', { windowId, bounds: { windowState: 'maximized' } });
    await sleep(300);
    state = (await cdp.send('Browser.getWindowForTarget')).bounds.windowState;
  }
  if (state !== 'maximized') {
    await browser.close();
    throw new Error('Cửa sổ Chrome chưa phóng to: dừng.');
  }
  await cdp.send('Emulation.setDeviceMetricsOverride', { width: css.width, height: css.height, deviceScaleFactor: dpr, mobile: false });

  return { browser, context, page, cdp };
}

/** Chạy trong trang: con trỏ, gợn khi bấm, và lớp khoanh của window.__mark */
function overlay() {
  const add = () => {
    if (document.getElementById('__cur')) return;
    const css = document.createElement('style');

    if (window !== top) { // trong khung (report Allure…): báo vị trí chuột ra ngoài cho trang mẹ vẽ
      css.textContent = '*{cursor:none!important}';
      document.head.append(css);
      for (const kind of ['mousemove', 'mousedown']) addEventListener(kind, (e) => parent.postMessage({ __c: kind, x: e.clientX, y: e.clientY }, '*'), true);

      return;
    }

    addEventListener('message', (e) => {
      const frame = e.data?.__c && [...document.querySelectorAll('iframe')].find((f) => f.contentWindow === e.source);
      if (!frame) return;
      const box = frame.getBoundingClientRect();
      window.dispatchEvent(new MouseEvent(e.data.__c, { clientX: box.left + e.data.x, clientY: box.top + e.data.y }));
    });

    const wait = document.createElement('i'); // tour hướng dẫn của app đợi phần tử này, không tự bật lên giữa cảnh
    wait.setAttribute('data-tour-wait', '');
    wait.hidden = true;
    css.textContent = `*{cursor:none!important}
      @keyframes __ring{from{opacity:.55;transform:scale(.3)}to{opacity:0;transform:scale(1.7)}}
      @keyframes __in{from{opacity:0;transform:scale(1.06)}to{opacity:1;transform:none}}
      .__mark{position:fixed;z-index:2147483640;pointer-events:none;border:3px solid #F0531C;border-radius:12px;box-shadow:0 0 0 4px rgba(240,83,28,.2);animation:__in .28s ease-out both}
      .__note{position:fixed;z-index:2147483641;pointer-events:none;max-width:420px;box-sizing:border-box;padding:9px 16px;border-radius:10px;background:#B93A0B;color:#fff;font:600 18px/26px var(--font-sans,system-ui);box-shadow:0 8px 22px rgba(15,27,45,.28);animation:__in .28s ease-out both}`;
    document.head.append(css);
    const cursor = document.createElement('div');
    cursor.id = '__cur';
    cursor.style.cssText = `position:fixed;left:0;top:0;z-index:2147483647;pointer-events:none;width:30px;height:30px;transform:translate(${window.__x ?? innerWidth / 2}px,${window.__y ?? innerHeight / 2}px)`;
    cursor.innerHTML = '<svg width="30" height="30" viewBox="0 0 24 24" style="filter:drop-shadow(0 2px 3px rgba(0,0,0,.35))"><path d="M4 2l15 11.2-6.7 1L8.6 20.5z" fill="#0078CF" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/></svg>';
    document.body.append(wait, cursor);
    addEventListener('focusin', (e) => e.target.setAttribute?.('spellcheck', 'false'), true); // không để gạch đỏ dưới tiếng Việt
    addEventListener('mousemove', (e) => {
      window.__x = e.clientX;
      window.__y = e.clientY;
      cursor.style.transform = `translate(${e.clientX - 4}px,${e.clientY - 2}px)`;
    }, true);
    addEventListener('mousedown', (e) => {
      const ring = document.createElement('div');
      ring.style.cssText = `position:fixed;left:${e.clientX - 24}px;top:${e.clientY - 24}px;width:48px;height:48px;border-radius:50%;background:#0078CF;z-index:2147483646;pointer-events:none;animation:__ring .55s ease-out forwards`;
      document.body.append(ring);
      setTimeout(() => ring.remove(), 600);
    }, true);
  };
  window.__unmark = () => document.querySelectorAll('.__mark,.__note').forEach((e) => e.remove());
  window.__mark = (box, note) => {
    window.__unmark();
    const pad = 6;
    const ring = document.createElement('div');
    ring.className = '__mark';
    ring.style.cssText = `left:${box.x - pad}px;top:${box.y - pad}px;width:${box.width + pad * 2}px;height:${box.height + pad * 2}px`;
    document.body.append(ring);
    if (!note) return;
    const label = document.createElement('div');
    label.className = '__note';
    label.textContent = note;
    document.body.append(label);
    // dưới chỗ khoanh; hết chỗ thì lên trên; luôn nằm trọn trong màn hình
    const { width, height } = label.getBoundingClientRect();
    const below = box.y + box.height + pad + 14;
    label.style.top = `${below + height < innerHeight - 8 ? below : Math.max(8, box.y - pad - 14 - height)}px`;
    label.style.left = `${Math.max(8, Math.min(box.x - pad, innerWidth - width - 8))}px`;
  };
  document.body ? add() : addEventListener('DOMContentLoaded', add);
}

/** Thao tác dùng trong kịch bản: h.click, h.type, h.scroll, h.mark… Toạ độ tính theo khung 1600×780 */
function hands(page, base) {
  let { width: x, height: y } = { width: SIZE.css.width / 2, height: SIZE.css.height / 2 };
  const pick = (target) => (typeof target === 'string' ? page.locator(target).filter({ visible: true }).first() : target);
  const box = async (target) => {
    const el = pick(target);
    await el.waitFor({ state: 'visible', timeout: 8000 });
    const b = await el.boundingBox();
    if (b.y < 0 || b.y + Math.min(b.height, 40) > SIZE.css.height) {
      await el.scrollIntoViewIfNeeded();
      await sleep(350);

      return el.boundingBox();
    }

    return b;
  };
  const h = {
    page, base, sleep,
    /** Chữ hiện đúng y như vậy trên trang */
    text: (t) => page.getByText(t, { exact: true }).filter({ visible: true }).first(),
    button: (name) => page.getByRole('button', { name, exact: typeof name === 'string' }).filter({ visible: true }).first(),
    link: (name) => page.getByRole('link', { name, exact: typeof name === 'string' }).filter({ visible: true }).last(),
    async move(tx, ty, ms = 650) {
      const [fx, fy, from] = [x, y, Date.now()];
      for (;;) {
        const t = Math.min(1, (Date.now() - from) / ms);
        x = fx + (tx - fx) * ease(t);
        y = fy + (ty - fy) * ease(t);
        await page.mouse.move(x, y);
        if (t >= 1) break;
        await sleep(12);
      }
    },
    async to(target, ms) {
      const b = await box(target);
      await h.move(b.x + Math.min(b.width / 2, 160), b.y + b.height / 2, ms);
    },
    async click(target, after = 900) {
      await h.to(target);
      await sleep(150);
      await page.mouse.down();
      await sleep(60);
      await page.mouse.up();
      await page.evaluate(() => window.__unmark?.()).catch(() => {});
      await sleep(after);
    },
    async scroll(dy, ms = 1800) {
      const from = Date.now();
      let done = 0;
      for (;;) {
        const t = Math.min(1, (Date.now() - from) / ms);
        const want = Math.round(dy * ease(t));
        if (want !== done) await page.mouse.wheel(0, want - done);
        done = want;
        if (t >= 1) break;
        await sleep(14);
      }
      await sleep(250);
    },
    async type(target, text) {
      const el = pick(target);
      for (const c of text) {
        await el.pressSequentially(c);
        await sleep(45);
      }
    },
    /** Khoanh một chỗ, kèm chú thích ngắn; tự gỡ khi bấm hay khoanh chỗ khác */
    async mark(target, note = '', ms = 1500) {
      const b = await box(target);
      await page.evaluate(([at, text]) => window.__mark(at, text), [b, note]);
      await sleep(ms);
    },
    unmark: () => page.evaluate(() => window.__unmark()),
    /** Hướng dẫn: khoanh, chờ người xem đọc, rồi bấm */
    async step(target, note, after = 900) {
      await h.mark(target, note, 1500);
      await h.click(target, after);
    },
  };

  return h;
}

module.exports = { hands, launch, overlay };
