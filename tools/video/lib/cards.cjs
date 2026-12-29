/* Nền, bóng khung, thẻ chữ dưới mỗi cảnh, màn mở đầu và kết. Vẽ bằng chữ và màu của app, đúng khổ 4K. */
const { BASE, SIZE, fs, join } = require('./util.cjs');
const { launch } = require('./browser.cjs');
const { serve } = require('./sandbox.cjs');

const Z = 2; // 1920×1080 điểm CSS, vẽ gấp đôi
const F = Object.fromEntries(Object.entries(SIZE.frame).map(([k, v]) => [k, v / Z]));
const R = 16;
const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;');
const gradient = '<linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#EAF2FD"/><stop offset=".55" stop-color="#DCE9FA"/><stop offset="1" stop-color="#CFE3F7"/></linearGradient>';
const svg = (inner) => `<svg width="1920" height="1080" style="position:absolute;inset:0">${inner}</svg>`;
const logo = (z) => `<svg width="${z}" height="${z}" viewBox="0 0 32 32" style="display:inline-block;filter:drop-shadow(0 18px 30px rgba(11,58,111,.28))"><rect width="32" height="32" rx="9" fill="#1A6FC9"/><path d="M8.5 16.5l5 5L23.5 11" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
const middle = (y, html) => `<div style="position:absolute;left:120px;right:120px;top:${y}px;text-align:center">${html}</div>`;
const line = (text) => `<div style="font-size:42px;line-height:60px;font-weight:500;color:#33475F">${esc(text)}</div>`;
const heading = (text) => `<div style="font-size:${text.length > 26 ? 72 : 104}px;line-height:124px;font-weight:800;letter-spacing:-.025em;color:#0F1B2D">${esc(text)}</div>`;

async function cards(video) {
  await serve();
  const dir = join(video.dir, 'cards');
  fs.mkdirSync(dir, { recursive: true });
  const { browser, page, cdp } = await launch({ css: { width: 1920, height: 1080 }, dpr: Z });

  try {
    await page.goto(`${BASE}/login`); // mượn font của app
    await cdp.send('Emulation.setDefaultBackgroundColorOverride', { color: { r: 0, g: 0, b: 0, a: 0 } });
    const shot = async (name, html, clip = { x: 0, y: 0, width: 1920, height: 1080 }) => {
      await page.evaluate(async (inner) => {
        document.querySelectorAll('body > *').forEach((e) => e.remove());
        document.documentElement.style.cssText = document.body.style.cssText = 'background:transparent!important;margin:0;overflow:hidden';
        const root = document.createElement('div');
        root.style.cssText = 'position:fixed;inset:0;font-family:var(--font-sans);-webkit-font-smoothing:antialiased';
        root.innerHTML = inner;
        document.body.append(root);
        await document.fonts.ready;
        await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
      }, html);
      const { data } = await cdp.send('Page.captureScreenshot', { format: 'png', clip: { ...clip, scale: 1 } });
      fs.writeFileSync(join(dir, `${name}.png`), Buffer.from(data, 'base64'));
    };
    const back = `<defs>${gradient}<filter id="b" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur stdDeviation="20"/></filter><mask id="m"><rect width="1920" height="1080" fill="#fff"/><rect x="${F.x}" y="${F.y}" width="${F.width}" height="${F.height}" rx="${R}" fill="#000"/></mask></defs>`;
    const shade = `<rect width="1920" height="1080" fill="url(#g)"/><rect x="${F.x}" y="${F.y + 12}" width="${F.width}" height="${F.height}" rx="${R}" fill="#0B3A6F" opacity=".28" filter="url(#b)"/><rect x="${F.x - 1}" y="${F.y - 1}" width="${F.width + 2}" height="${F.height + 2}" rx="${R + 1}" fill="none" stroke="#fff" stroke-width="2"/>`;
    await shot('plain', svg(`<defs>${gradient}</defs><rect width="1920" height="1080" fill="url(#g)"/>`));
    await shot('back', svg(back + shade));
    // hai dải mỏng che bốn góc, cho khung hình bo tròn mà không phải trộn cả màn hình
    const holes = svg(`${back}<g mask="url(#m)">${shade}</g>`);
    await shot('top', holes, { x: F.x, y: F.y, width: F.width, height: R });
    await shot('bottom', holes, { x: F.x, y: F.y + F.height - R, width: F.width, height: R });

    const top = F.y + F.height + 30;
    for (const [i, s] of video.scenes.entries()) {
      const chip = s.chapter ?? (video.type === 'huong-dan' ? `Bước ${i + 1}/${video.scenes.length}` : '');
      await shot(`c_${s.id}`, `<div style="position:absolute;left:${F.x}px;right:${F.x}px;top:${top}px;display:flex;align-items:center;gap:36px">${chip ? `<div style="flex:none;min-width:150px;box-sizing:border-box;text-align:center;font-size:24px;font-weight:600;color:#fff;background:#0070C4;border-radius:999px;padding:10px 26px;line-height:32px">${esc(chip)}</div>` : ''}<div><div style="font-size:46px;line-height:60px;font-weight:700;letter-spacing:-.01em;color:#0F1B2D">${esc(s.title)}</div><div style="font-size:29px;line-height:42px;font-weight:500;color:#3D4F66;margin-top:4px">${esc(s.sub)}</div></div></div>`, { x: F.x, y: top - 10, width: F.width, height: 1080 - top + 10 });
    }
    for (const [key, part] of [['_in', video.intro], ['_out', video.outro]]) {
      if (!part) continue;
      await shot(`${key}1`, middle(270, logo(170)) + middle(478, heading(part.title ?? video.title)));
      await shot(`${key}2`, middle(632, line(part.sub)));
    }
  } finally {
    await browser.close();
  }

  return { dir, caption: { x: SIZE.frame.x, y: (F.y + F.height + 20) * Z } };
}

module.exports = { cards };
