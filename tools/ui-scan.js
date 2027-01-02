/*
  Bộ dò giao diện TestManagement - chạy trong trang qua Playwright MCP:
    // app có CSP: mở ngữ cảnh bằng newContext({ bypassCSP: true }), nếu không addScriptTag bị chặn
    await page.addScriptTag({ path: '<repo>/tools/ui-scan.js' });
    await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important}' }); // đo khi màu đang chuyển sẽ sai
    const r = await page.evaluate(() => window.__scan());
  Trả về: native (control HTML thuần còn hiện), small (chữ nhỏ hơn cỡ gốc --fs-base, mặc định 15px), stuck (hai đoạn chữ khác phần tử cách nhau < 2px trên cùng dòng; trừ trong khung mã, dấu câu của mã vốn đứng sát, và hai lớp nổi khác nhau), overlap (hai đoạn chữ đè lên nhau),
  contrast (< 4.5:1; bỏ qua chữ trên nền gradient - đo riêng), cut (bị cắt / ellipsis, placeholder dài hơn ô), tight (dòng chữ chồng nhau), overflowX (trang rộng hơn màn hình),
  spacing (nhãn – ô – gợi ý cách nhau > 16px), offCenter (nút mắt, icon tìm, mũi tên, icon lịch lệch tâm ô > 2px),
  font (chữ cái không có trong font web đã khai: trình duyệt lấy font hệ điều hành thay, nhìn lẫn hai kiểu chữ),
  touch (hai nút / ô có viền cách nhau < 3px),
  row (nút, ô nhập, nhóm tab đứng cạnh nhau mà cao thấp khác nhau hoặc lệch tâm; ảnh người .people nhỏ hơn nút là cố ý),
  near (nút, ô nhập, nhãn, chữ đứng quá sát nhau: < 6px theo chiều ngang, < 4px theo chiều dọc; chữ sát mép thẻ, khung < 8px),
  target (nút, link icon nhỏ hơn 24×24px mà không có khoảng trống quanh nó, theo WCAG 2.5.8),
  name (nút, link, ô nhập, hộp thoại không có tên cho trình đọc màn hình),
  key (mã dịch lộ ra màn hình, vd activity.type.checklist: thiếu chữ trong lang/*.json),
  squeezed (chữ bị bẻ dọc từng ký tự vì cột quá hẹp: một từ, một mã nằm trên 3 dòng trở lên, mỗi dòng chưa tới 5 ký tự; TC ID bị bẻ giữa chừng),
  column (trang chia cột mà phần chính hẹp hơn cột bên cạnh, vd chi tiết hẹp hơn danh sách),
  uneven (thẻ cùng hàng, cùng chiều cao mà hàng nút cuối thẻ không ngang nhau).
  Xem rule .claude/rules/giao-dien.md mục "Kiểm tra giao diện".
*/
window.__scan = function () {
  // checkVisibility: bỏ qua nội dung của <details> đang đóng (có kích thước nhưng người dùng không thấy)
  const vis = el => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el); return r.width > 0 && r.height > 0 && (!el.checkVisibility || el.checkVisibility()) && cs.visibility !== 'hidden' && +cs.opacity > 0.05 && !el.closest('[hidden],dialog:not([open])'); };
  // chữ đã cuộn khuất trong một khung cuộn (hàng đợi, danh sách chọn): không nằm cạnh gì cả, đừng so với chữ bên ngoài
  const inView = (el, r) => {
    for (let p = el; p && p !== document.body; p = p.parentElement) {
      if (!/(auto|scroll|hidden|clip)/.test(getComputedStyle(p).overflowY)) continue;
      const b = p.getBoundingClientRect();
      if (r.bottom <= b.top || r.top >= b.bottom) return false;
    }
    return true;
  };
  const out = { native: [], small: [], stuck: [], overlap: [], contrast: [], cut: [], tight: [], overflowX: document.documentElement.scrollWidth > innerWidth };
  document.querySelectorAll('select,input[type=date],input[type=file],input[type=color],input[type=checkbox],input[type=radio],[title]').forEach(el => {
    if (!vis(el)) return;
    // control ẩn cho trình đọc màn hình / form (vd <select aria-hidden> Radix chèn để gửi form): người dùng không thấy
    if (el.closest('[aria-hidden=true]')) return;
    if (el.matches('input[type=checkbox],input[type=radio]') && getComputedStyle(el).appearance === 'none') return;
    if (el.matches('[title]') && !el.getAttribute('title')) return;
    out.native.push(el.tagName + (el.type ? '[' + el.type + ']' : '') + '#' + (el.id || el.className));
  });
  const layer = el => { for (let e = el; e; e = e.parentElement) if (/fixed|sticky/.test(getComputedStyle(e).position)) return e; return null; };
  // chữ đang cuộn khuất trong một khung cuộn: người dùng không thấy, không tính là đè lên chữ ngoài khung
  const scrolledAway = (el, rc) => { for (let e = el.parentElement; e; e = e.parentElement) if (/(auto|scroll|hidden)/.test(getComputedStyle(e).overflowY)) { const b = e.getBoundingClientRect(); if (rc.top >= b.bottom - 2 || rc.bottom <= b.top + 2) return true; } return false; };
  // nhãn 1px chỉ dành cho trình đọc màn hình (cách làm của Radix, cmdk)
  const srOnly = el => { const b = el.getBoundingClientRect(); return b.width <= 1 && b.height <= 1; };
  // người dùng chọn cỡ chữ gốc nhỏ hơn 16 thì ngưỡng theo cỡ đó
  const minFs = Math.min(16, parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--fs-base')) || 16);
  const texts = [];
  const squeezed = out.squeezed = [];
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  let n;
  while ((n = walker.nextNode())) {
    const txt = n.textContent; if (!txt.trim()) continue;
    const el = n.parentElement; if (!el || el.closest('script,style,[aria-hidden=true]') || !vis(el)) continue;
    const fs = parseFloat(getComputedStyle(el).fontSize);
    if (fs < minFs && !el.closest('.stat__label'))   /* nhãn in hoa của thẻ số liệu nhỏ hơn 2px theo ý người dùng */
      out.small.push(el.tagName + '.' + el.className + ' ' + fs + 'px "' + txt.trim().slice(0, 30) + '"');
    const start = txt.search(/\S/), end = txt.trimEnd().length;
    const rg = document.createRange(); rg.setStart(n, start); rg.setEnd(n, end);
    const rects = [...rg.getClientRects()].filter(r => r.width > 0 && inView(el, r));
    // một từ dài hơn 5 ký tự trải ra nhiều dòng: đo từng từ, vì đoạn văn nhiều dòng là bình thường
    if (rects.length > 2 && !el.closest('pre')) for (const m of txt.matchAll(/\S{6,}/g)) {
      rg.setStart(n, m.index); rg.setEnd(n, m.index + m[0].length);
      const lines = new Set([...rg.getClientRects()].filter(r => r.width > 0).map(r => Math.round(r.top))).size;
      if (lines > 2 && m[0].length / lines < 5) { squeezed.push('"' + m[0].slice(0, 30) + '" bẻ thành ' + lines + ' dòng'); break; }
    }
    // TC ID bẻ làm hai dòng ("DEMO_CART_TC_0" / "04", gặp 03-01-2027): dấu _ không phải chỗ ngắt dòng, bẻ được là do khung cho ngắt bất kỳ đâu
    if (rects.length > 1 && /^[A-Z][A-Z0-9]*(_[A-Z0-9]+)+$/.test(txt.trim()) && new Set(rects.map(r => Math.round(r.top))).size > 1) squeezed.push('mã "' + txt.trim() + '" bẻ dòng');
    if (rects.length) texts.push({ el, first: rects[0], last: rects[rects.length - 1], txt: txt.trim().slice(0, 24) });
  }
  for (let i = 0; i < texts.length; i++) for (let j = 0; j < texts.length; j++) {
    if (i === j) continue;
    const a = texts[i], b = texts[j];
    if (a.el === b.el || a.el.contains(b.el) || b.el.contains(a.el)) continue;
    const ra = a.last, rb = b.first;
    const overlapY = Math.min(ra.bottom, rb.bottom) - Math.max(ra.top, rb.top);
    if (overlapY < Math.min(ra.height, rb.height) * 0.6) continue;
    const gap = rb.left - ra.right;
    if (gap >= -1 && gap < 2 && layer(a.el) === layer(b.el) && !srOnly(a.el) && !srOnly(b.el) && !(a.el.closest('.diff, pre') && b.el.closest('.diff, pre'))) out.stuck.push('"' + a.txt + '" | "' + b.txt + '" gap ' + gap.toFixed(1));
    // hai đoạn chữ đè lên nhau thật: cùng một lớp hiển thị (không phải menu, lịch, hộp thoại, thanh dính nổi đè lên trang)
    if (gap < -3 && ra.right < rb.right && !a.el.closest('.sr-only') && !b.el.closest('.sr-only') && layer(a.el) === layer(b.el) && !a.el.contains(b.el) && !b.el.contains(a.el) && !scrolledAway(a.el, ra) && !scrolledAway(b.el, rb)) out.overlap.push('"' + a.txt + '" x "' + b.txt + '" ' + gap.toFixed(1));
  }
  const ctx2d = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
  // oklab(), oklch(), color(): đọc thẳng số thì ra nền đen, nên vẽ một điểm ảnh để lấy RGB
  const parse = c => { if (/^(okl|lab|lch|color)/.test(c)) { ctx2d.clearRect(0, 0, 1, 1); ctx2d.fillStyle = c; ctx2d.fillRect(0, 0, 1, 1); const d = ctx2d.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; } const m = c.match(/[\d.]+/g); return m ? m.map(Number) : null; };
  const lum = ([r, g, b]) => { const f = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
  const bgOf = el => { for (let e = el; e; e = e.parentElement) { const cs = getComputedStyle(e); if (cs.backgroundImage !== 'none' && !e.matches('.chart-plot')) return 'gradient'; const c = parse(cs.backgroundColor); if (c && (c.length < 4 || c[3] > 0.5)) return c; } return [255, 255, 255]; };
  new Set(texts.map(t => t.el)).forEach(el => {
    if (el.closest(':disabled,[aria-disabled=true],.skeleton,.sr-only')) return;
    const bg = bgOf(el); if (bg === 'gradient') return;
    const fg = parse(getComputedStyle(el).color); const L1 = lum(fg), L2 = lum(bg);
    const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
    if (ratio < 4.5) out.contrast.push(el.tagName + '.' + el.className + ' "' + el.textContent.trim().slice(0, 24) + '" ' + ratio.toFixed(2));
  });
  document.querySelectorAll('body *').forEach(el => {
    if (!vis(el) || el.matches('.sr-only') || srOnly(el)) return; const cs = getComputedStyle(el);
    if ((/(hidden|clip)/.test(cs.overflowX) && el.scrollWidth > el.clientWidth + 1 || /(hidden|clip)/.test(cs.overflowY) && el.scrollHeight > el.clientHeight + 1) && !el.matches('[data-sidebar=content],.table,.section-card,.progress,.chart-plot,.dropdown__list,.toc,.table-wrap,.nav,.calendar__grid,.hscroll__rail')) out.cut.push(el.tagName + '.' + el.className);
    if (cs.textOverflow === 'ellipsis' && el.scrollWidth > el.clientWidth) out.cut.push('ellipsis ' + el.tagName + '.' + el.className);
  });
  /* Chữ gợi ý (placeholder) dài hơn ô: người dùng không đọc được phần cuối */
  const pen = document.createElement('canvas').getContext('2d');
  const bigText = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--fs-base')) > 16; // chữ gợi ý viết vừa ô ở cỡ chữ mặc định
  document.querySelectorAll('input[placeholder]').forEach(el => {
    if (bigText || !vis(el) || el.value) return; const cs = getComputedStyle(el);
    pen.font = cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily;
    if (pen.measureText(el.placeholder).width > el.getBoundingClientRect().width - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight) - 1) out.cut.push('placeholder "' + el.placeholder + '"');
  });
  /* Dòng chữ chồng nhau: khối nhiều dòng có line-height nhỏ hơn 1.2 cỡ chữ */
  new Set(texts.filter(t => t.last.top > t.first.top + 4).map(t => t.el)).forEach(el => {
    const cs = getComputedStyle(el);
    if (parseFloat(cs.lineHeight) < parseFloat(cs.fontSize) * 1.2) out.tight.push(el.tagName + '.' + el.className + ' "' + el.textContent.trim().slice(0, 24) + '"');
  });
  /* Nhãn xa ô: trong .field / bộ lọc, hai phần tử liền nhau cách nhau quá 16px (thẻ bị kéo cao làm lưới chia khoảng trống) */
  out.spacing = [];
  document.querySelectorAll('.field, .filters__grid > div').forEach(f => {
    if (!vis(f)) return;
    const kids = [...f.children].filter(vis);
    for (let i = 1; i < kids.length; i++) {
      const gap = kids[i].getBoundingClientRect().top - kids[i - 1].getBoundingClientRect().bottom;
      if (gap > 16) out.spacing.push((f.querySelector('label,.label,.filter__label') || f).textContent.trim().slice(0, 24) + ' gap ' + Math.round(gap));
    }
  });
  /* Lệch tâm: nút / icon nằm trong ô phải ở giữa chiều cao ô */
  out.offCenter = [];
  [['.password__toggle', '.password .input'], ['.input-icon > .i', '.input-icon > .input'], ['.dropdown__chev', '.dropdown__trigger, .date-trigger']].forEach(([inner, host]) => {
    document.querySelectorAll(inner).forEach(el => {
      if (!vis(el)) return;
      const box = el.parentElement.querySelector(host) || el.closest(host); if (!box) return;
      const a = el.getBoundingClientRect(), b = box.getBoundingClientRect();
      const d = (a.top + a.height / 2) - (b.top + b.height / 2);
      if (Math.abs(d) > 2) out.offCenter.push(inner + ' lệch ' + d.toFixed(1) + 'px');
    });
  });
  /* Chữ rơi về font hệ điều hành: font web khai thiếu bộ chữ (vd chỉ 'latin', thiếu 'vietnamese') */
  const clean = f => f.trim().replace(/^["']|["']$/g, '');
  const ranges = {};
  document.fonts.forEach(f => { (ranges[clean(f.family)] ||= []).push(...f.unicodeRange.split(',').map(u => { const [a, b] = u.trim().replace(/^U\+/i, '').split('-'); return [parseInt(a.replace(/\?/g, '0'), 16), parseInt((b || a).replace(/\?/g, 'F'), 16)]; })); });
  const missing = {};
  new Set(texts.map(t => t.el)).forEach(el => {
    const family = clean(getComputedStyle(el).fontFamily.split(',')[0]);
    if (/^(ui-|system-ui|-apple|sans-serif|serif|monospace)/.test(family)) return; // chủ ý dùng font hệ điều hành (vd trang lỗi mặc định)
    const own = [...el.childNodes].filter(c => c.nodeType === 3).map(c => c.textContent).join('');
    // chữ Latin và tiếng Việt: bộ font phải có; ký hiệu lạ trong dữ liệu (ᴾ, ℹ) thì trình duyệt mượn font khác là đúng
    for (const ch of (own.match(/\p{L}/gu) || []).filter(c => /[\u0000-\u024F\u1E00-\u1EFF]/u.test(c))) if (!(ranges[family] || []).some(([a, b]) => ch.codePointAt(0) >= a && ch.codePointAt(0) <= b)) (missing[family] ||= new Set()).add(ch);
  });
  out.font = Object.entries(missing).map(([f, set]) => f + ' thiếu: ' + [...set].join(''));
  // touch: hai nút / ô có viền nằm sát nhau (< 3px; khoảng 4px của hàng nút, menu là cố ý) - chữ cách xa nên mục stuck không bắt được (gặp 23-12-2026: nút GitHub dính
  // nút passkey ở trang đăng nhập). Bỏ qua nhóm cố ý ghép liền (nhóm nút, tab, ô mật khẩu có nút mắt).
  const framed = el => { const cs = getComputedStyle(el); return cs.boxShadow !== 'none' || parseFloat(cs.borderTopWidth) > 0 || (cs.backgroundColor !== 'rgba(0, 0, 0, 0)' && cs.backgroundColor !== 'transparent'); };
  const boxes = [...document.querySelectorAll('.btn, .input, .textarea, .check-card')]
    .filter(el => vis(el) && framed(el) && !el.closest('[role=group],[role=tablist],[role=radiogroup],.seg,.password,[data-scan-joined]') && !el.parentElement.closest('.btn, .input'))
    .map(el => ({ el, r: el.getBoundingClientRect() }));
  out.touch = [];
  for (let i = 0; i < boxes.length; i++) for (let j = i + 1; j < boxes.length; j++) {
    const a = boxes[i].r, b = boxes[j].r;
    const overlapX = Math.min(a.right, b.right) - Math.max(a.left, b.left), overlapY = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
    if (layer(boxes[i].el) !== layer(boxes[j].el)) continue;
    const gapY = Math.max(b.top - a.bottom, a.top - b.bottom), gapX = Math.max(b.left - a.right, a.left - b.right);
    if ((overlapX > 8 && gapY >= -1 && gapY < 3) || (overlapY > 8 && gapX >= -1 && gapX < 3)) {
      const name = el => (el.innerText || el.getAttribute('aria-label') || el.getAttribute('placeholder') || el.tagName).trim().slice(0, 30);
      out.touch.push('"' + name(boxes[i].el) + '" | "' + name(boxes[j].el) + '" gap ' + Math.max(gapX, gapY).toFixed(1));
    }
  }
  /* Chưa đồng bộ: control đứng cạnh nhau (cách ≤ 40px) mà chiều cao lệch 2–13px, hoặc tâm lệch */
  const CONTROL = '.btn:not(.btn-link), .input, .select, .seg, .search';
  const controls = [...document.querySelectorAll(CONTROL)].filter(el => vis(el) && !el.parentElement.closest(CONTROL) && !el.closest('table, .calendar, [data-sidebar=sidebar]')).map(el => ({ el, r: el.getBoundingClientRect() }));
  const label = el => (el.innerText || el.getAttribute('aria-label') || el.getAttribute('placeholder') || el.tagName).trim().replace(/\s+/g, ' ').slice(0, 26);
  out.row = [];
  for (let i = 0; i < controls.length; i++) for (let j = i + 1; j < controls.length; j++) {
    const a = controls[i].r, b = controls[j].r, gap = Math.max(b.left - a.right, a.left - b.right);
    if (layer(controls[i].el) !== layer(controls[j].el)) continue; // nút trong hộp thoại với nút ở trang nằm dưới
    if (gap < 0 || gap > 40 || Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) < 12) continue;
    const dh = Math.abs(a.height - b.height), dc = Math.abs((a.top + a.bottom - b.top - b.bottom) / 2);
    if ((dh > 1.5 && dh < 14) || (dc > 1.5 && dc < 14)) out.row.push('"' + label(controls[i].el) + '" ' + Math.round(a.height) + ' | "' + label(controls[j].el) + '" ' + Math.round(b.height) + ' lệch tâm ' + dc.toFixed(1));
  }
  /* near: thứ đứng cạnh nhau quá sát. Bỏ nhóm cố ý ghép liền và phần tử lồng nhau */
  out.near = [];
  const BOX = '.btn, .input, .textarea, .pill, .code-chip, .dropdown__trigger, .check .tick, .switch, .check-card, .callout';
  const JOINED = '[role=group],[role=tablist],[role=radiogroup],[role=menu],[role=listbox],.seg,.password,.input-icon,.calendar,.codebox,.editor,pre,.md,.doc,[data-scan-joined]';
  const solid = [...document.querySelectorAll(BOX)].filter(el => vis(el) && !srOnly(el) && !el.closest('[aria-hidden=true]') && !el.closest(JOINED) && !el.parentElement.closest('.btn, .input, .pill, .check-card, .dropdown__trigger') && (el.matches('.tick, .switch, .pill, .code-chip') || framed(el))).map(el => ({ el, r: el.getBoundingClientRect(), txt: label(el) }));
  const words2 = texts.filter(t => !srOnly(t.el) && !t.el.closest(JOINED) && !t.el.closest(BOX)).flatMap(t => t.first === t.last ? [{ el: t.el, r: t.first, txt: t.txt }] : [{ el: t.el, r: t.first, txt: t.txt, side: 'top' }, { el: t.el, r: t.last, txt: t.txt, side: 'bottom' }]);
  const close = (a, b) => {
    if (a.el.contains(b.el) || b.el.contains(a.el) || layer(a.el) !== layer(b.el) || !inView(a.el, a.r) || !inView(b.el, b.r)) return;
    const x = Math.min(a.r.right, b.r.right) - Math.max(a.r.left, b.r.left), y = Math.min(a.r.bottom, b.r.bottom) - Math.max(a.r.top, b.r.top);
    const gx = -x + 0.1, gy = -y + 0.1; // màn hình phóng 150%: khoảng 4px đo ra 3,98
    // hàng nút icon cách 4px là cố ý
    const icons = a.el.matches('.btn-icon') && b.el.matches('.btn-icon');
    if (y > 8 && gx >= -1 && gx < (icons ? 3 : 6)) out.near.push('"' + a.txt + '" | "' + b.txt + '" cách ngang ' + gx.toFixed(1));
    // chữ có sẵn khoảng trống trên dưới trong dòng của nó, nên ngưỡng dọc nhỏ
    else if (x > 8 && gy >= -1 && gy < (a.side || b.side || words2.includes(a) || words2.includes(b) ? 2 : 4)) out.near.push('"' + a.txt + '" / "' + b.txt + '" cách dọc ' + gy.toFixed(1));
  };
  for (let i = 0; i < solid.length; i++) { for (let j = i + 1; j < solid.length; j++) close(solid[i], solid[j]); for (const w of words2) close(solid[i], w); }
  /* chữ, nút sát mép khung chứa nó */
  document.querySelectorAll('.card, [data-slot=dialog-content], .callout, .table-wrap').forEach(card => {
    if (!vis(card) || card.scrollWidth > card.clientWidth + 1 && card.matches('.table-wrap')) return; const c = card.getBoundingClientRect();
    for (const t of texts) if (card.contains(t.el) && t.el.closest('.card, [data-slot=dialog-content], .callout, .table-wrap') === card && inView(t.el, t.first)) {
      const d = Math.min(t.first.left - c.left, c.right - t.last.right);
      if (d > -1 && d < 8) out.near.push('"' + t.txt + '" sát mép khung ' + d.toFixed(1));
    }
  });
  out.near = [...new Set(out.near)];
  /* column: phần chính là chi tiết đang mở, hoặc cột không có nút thu gọn. Cột xếp chồng (màn hẹp) thì không so */
  out.column = [];
  document.querySelectorAll('.split.has-detail, .chat, .run, .roles, .settings-split, .doc-layout, .ticket').forEach(box => {
    const kids = [...box.children].filter(vis), main = box.matches('.split') ? kids.find(k => k.matches('.split__detail')) : kids.find(k => !k.matches('.fold'));
    if (!main) return; const m = main.getBoundingClientRect();
    for (const k of kids) { const r = k.getBoundingClientRect(); if (k !== main && (r.right <= m.left + 1 || r.left >= m.right - 1) && r.width > m.width + 1) out.column.push(box.className + ': phần chính ' + Math.round(m.width) + 'px, cột bên ' + Math.round(r.width) + 'px'); }
  });
  /* uneven: chỉ so nút nằm ở đáy thẻ (dưới nó không còn chữ nào), giữa các thẻ thật sự nằm cùng hàng và cao bằng nhau */
  out.uneven = [];
  const foot = [...document.querySelectorAll('.card')].filter(c => vis(c) && !c.closest('table')).map(c => {
    const own = [...c.querySelectorAll('.btn')].filter(b => vis(b) && b.closest('.card') === c);
    const low = Math.max(...own.map(b => b.getBoundingClientRect().bottom));
    return own.length && !texts.some(t => c.contains(t.el) && t.last.top > low) ? { c, r: c.getBoundingClientRect(), low, txt: label(own[own.length - 1]) } : null;
  }).filter(Boolean);
  for (let i = 0; i < foot.length; i++) for (let j = i + 1; j < foot.length; j++) {
    const a = foot[i], b = foot[j];
    if (a.c.contains(b.c) || b.c.contains(a.c) || Math.abs(a.r.top - b.r.top) > 1 || Math.abs(a.r.height - b.r.height) > 1) continue;
    if (Math.abs(a.low - b.low) > 2) out.uneven.push('"' + a.txt + '" | "' + b.txt + '" lệch ' + Math.round(Math.abs(a.low - b.low)) + 'px');
  }
  /* target: vùng bấm nhỏ hơn 24px và không đủ chỗ trống quanh tâm (vòng tròn 24px chạm vùng bấm khác) */
  const hit = [...document.querySelectorAll('button, a[href], [role=button], [role=checkbox], [role=switch], input:not([type=hidden])')].filter(el => vis(el) && !srOnly(el) && !el.closest('[aria-hidden=true]')).map(el => ({ el, r: el.getBoundingClientRect() }));
  out.target = hit.filter(({ el, r }) => {
    // màn hình phóng 125%, 150%: 24px đo ra 23,98
    if ((r.width >= 23.5 && r.height >= 23.5) || getComputedStyle(el).display === 'inline') return false; // link giữa câu chữ được miễn
    const box = el.closest('label')?.getBoundingClientRect();
    if (box && box.width >= 23.5 && box.height >= 21.5) return false;
    const cx = (r.left + r.right) / 2, cy = (r.top + r.bottom) / 2;
    return hit.some(o => o.el !== el && !o.el.contains(el) && !el.contains(o.el) && Math.hypot(Math.max(o.r.left - cx, 0, cx - o.r.right), Math.max(o.r.top - cy, 0, cy - o.r.bottom)) < 12);
  }).map(({ el, r }) => label(el) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height));
  /* name: không có tên thì trình đọc màn hình chỉ đọc "nút" */
  const named = el => (el.getAttribute('aria-label') || (el.getAttribute('aria-labelledby') || '').split(' ').map(id => document.getElementById(id)?.textContent || '').join('') || el.innerText || el.textContent || el.querySelector('img')?.alt || el.getAttribute('placeholder') || [...(el.labels || [])].map(l => l.textContent).join('') || '').trim();
  out.name = [...document.querySelectorAll('button, a[href], input:not([type=hidden],[type=submit]), textarea, [role=dialog], [role=checkbox], [role=switch], [role=combobox]')].filter(el => vis(el) && !el.closest('[aria-hidden=true]') && !named(el)).map(el => el.tagName + '#' + (el.id || el.dataset.test || el.className).toString().slice(0, 60));
  /* Mã dịch lộ ra: chữ có dạng khoá của lang/*.json, trừ trong mã và nội dung người dùng viết */
  // file chữ đã nằm trong cache của trang; đọc đồng bộ vì bộ dò chạy một mạch
  const words = document.querySelector('link[rel=preload][as=fetch]')?.href;
  if (words && !window.__groups) { const x = new XMLHttpRequest(); x.open('GET', words, false); x.send(); window.__groups = [...new Set(Object.keys(JSON.parse(x.responseText)).map(k => k.split('.')[0]))]; }
  const groups = window.__groups ?? [];
  const leaked = groups.length ? new RegExp('(^|[^\\w./-])(' + groups.join('|') + ')\\.[a-z][a-z_]*(\\.[a-z_]+)*(?![\\w/(])') : null;
  out.key = leaked ? texts.filter(t => !t.el.closest('code, pre, .code-chip, .font-mono, .md, .doc')).map(t => t.el.textContent.match(leaked)?.[0].trim()).filter(Boolean) : [];
  return out;
};
