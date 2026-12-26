/*
  TestManagement UI Kit - cài đặt giao diện của từng người dùng.
  - Giao diện: light | dark | system (theo hệ điều hành, tự đổi khi hệ điều hành đổi).
  - Màu sidebar: 'default' (theo sáng / tối) hoặc một mã màu #RRGGBB.
  - Màu nút chính: blue (Xanh da trời, mặc định) và 10 màu khác, xem PRIMARIES.
  - Màu đang chọn: blue (Xanh dương, mặc định) | green (Xanh lá logo) | teal | indigo | violet.
  - Mật độ: compact | default | comfortable.
  - Cỡ chữ gốc: 12–24px, mặc định 16; ghi vào --fs-base trên <html>, mọi cỡ khác cộng thêm từ đó.
  - Ngôn ngữ: vi (mặc định) | en. Đặt lang trên <html>; chữ giao diện do kit.js đổi theo.

  Trong mockup, cài đặt lưu ở localStorage. Ở giai đoạn 1 lưu theo tài khoản:
  server in sẵn data-theme, data-density và các biến --sb-* lên <html>
  để trang không bị nháy màu khi tải.

  Nạp file này trong <head>, sau tokens.css, để áp cài đặt trước khi vẽ trang.
*/
(function () {
  var KEY = 'tm-ui-prefs';
  var DEFAULTS = { theme: 'system', primary: 'blue', accent: 'blue', sidebar: 'default', density: 'default', textSize: 15, textWeight: 'default', lang: 'vi' };
  /* Màu nút chính (tokens.css, [data-primary]) */
  var PRIMARIES = [
    { id: 'blue', name: 'Xanh da trời', swatch: '#0078CF' },
    { id: 'cyan', name: 'Xanh lơ', swatch: '#00809D' },
    { id: 'teal', name: 'Teal', swatch: '#008573' },
    { id: 'green', name: 'Xanh lá', swatch: '#158832' },
    { id: 'amber', name: 'Vàng cam', swatch: '#A5680D' },
    { id: 'orange', name: 'Cam', swatch: '#C2550F' },
    { id: 'red', name: 'Đỏ', swatch: '#E12D25' },
    { id: 'pink', name: 'Hồng', swatch: '#DA248B' },
    { id: 'violet', name: 'Tím', swatch: '#7C38E1' },
    { id: 'indigo', name: 'Chàm', swatch: '#3C53DF' },
    { id: 'emerald', name: 'Xanh ngọc', swatch: '#00865F' }
  ];
  /* Màu "đang chọn" (tab, chip, mục menu, nút phụ) */
  var ACCENTS = [
    { id: 'blue', name: 'Xanh dương', swatch: '#1A6FC9' },
    { id: 'green', name: 'Xanh lá logo', swatch: '#24851F' },
    { id: 'teal', name: 'Teal', swatch: '#0E7C73' },
    { id: 'indigo', name: 'Chàm', swatch: '#4F46E5' },
    { id: 'violet', name: 'Tím', swatch: '#7C3AED' }
  ];
  /* Màu sidebar có sẵn: tông đậm cùng họ các tone của kit, than chì, hai tông nhạt */
  var PRESETS = [
    { id: 'default', name: 'Mặc định' },
    { id: '#14532D', name: 'Xanh rừng' },
    { id: '#134E4A', name: 'Teal' },
    { id: '#1E3A8A', name: 'Xanh dương' },
    { id: '#312E81', name: 'Chàm' },
    { id: '#3B0764', name: 'Tím' },
    { id: '#7C2D12', name: 'Cam đất' },
    { id: '#1E293B', name: 'Than chì' },
    { id: '#EBF7EA', name: 'Xanh lá nhạt' },
    { id: '#CCFBF1', name: 'Teal nhạt' }
  ];
  var LIGHT_INK = '#FFFFFF';
  var DARK_INK = '#111114';
  var MIN_CONTRAST = 4.5;
  var BG_HEADROOM = 5.5; /* nền phải dư tương phản để mục đang chọn (nền đậm hơn) vẫn đạt 4.5:1 */

  /* ---- Màu ---- */
  function parse(hex) {
    var h = String(hex).replace('#', '');
    if (h.length === 3) h = h.replace(/./g, '$&$&');
    var n = parseInt(h, 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  }
  function toHex(rgb) {
    return '#' + rgb.map(function (v) {
      return Math.round(Math.max(0, Math.min(255, v))).toString(16).padStart(2, '0');
    }).join('').toUpperCase();
  }
  function mix(a, b, t) { /* t phần a, 1 - t phần b */
    var x = parse(a), y = parse(b);
    return toHex([0, 1, 2].map(function (i) { return x[i] * t + y[i] * (1 - t); }));
  }
  function luminance(hex) {
    var c = parse(hex).map(function (v) {
      v /= 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function contrast(a, b) {
    var x = luminance(a), y = luminance(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  }
  function isHex(v) { return /^#[0-9a-f]{6}$/i.test(v); }

  /*
    Tính bộ màu sidebar từ một màu nền bất kỳ.
    Chọn chữ trắng hoặc gần đen, cái nào tương phản hơn. Nếu cả hai chưa đạt 5.5:1
    (nền tông giữa), làm nền tối dần cho tới khi chữ trắng đạt, và báo adjusted = true.
    Mọi chữ trên sidebar, kể cả mục đang chọn, đạt tối thiểu 4.5:1.
  */
  function deriveSidebar(hex) {
    var bg = String(hex).toUpperCase();
    var adjusted = false;
    for (var k = 0; k < 40 && Math.max(contrast(LIGHT_INK, bg), contrast(DARK_INK, bg)) < BG_HEADROOM; k++) {
      bg = mix('#000000', bg, 0.06);
      adjusted = true;
    }
    var ink = contrast(LIGHT_INK, bg) >= contrast(DARK_INK, bg) ? LIGHT_INK : DARK_INK;
    var muted = ink;
    [0.72, 0.8, 0.88].some(function (t) {
      var m = mix(ink, bg, t);
      if (contrast(m, bg) >= MIN_CONTRAST) { muted = m; return true; }
      return false;
    });
    var onDark = ink === LIGHT_INK;
    var activeBg = bg;
    (onDark ? [0.18, 0.14, 0.1, 0.06] : [0.1, 0.07, 0.04]).some(function (t) {
      var a = mix(ink, bg, t);
      if (contrast(ink, a) >= MIN_CONTRAST) { activeBg = a; return true; }
      return false;
    });
    return {
      bg: bg,
      text: ink,
      muted: muted,
      hover: mix(ink, bg, onDark ? 0.1 : 0.06),
      activeBg: activeBg,
      activeText: ink,
      border: mix(ink, bg, onDark ? 0.16 : 0.12),
      brandBg: onDark ? mix(ink, bg, 0.2) : 'var(--deco-blue)', /* nền sáng: logo theo ô icon xanh dương */
      brandInk: '#FFFFFF',
      ratio: Math.round(contrast(ink, bg) * 10) / 10,
      mutedRatio: Math.round(contrast(muted, bg) * 10) / 10,
      activeRatio: Math.round(contrast(ink, activeBg) * 10) / 10,
      adjusted: adjusted,
      onDark: onDark
    };
  }

  /* ---- Lưu và áp cài đặt ---- */
  var prefs = load();
  var listeners = [];
  var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

  function load() {
    var p = {};
    try { p = JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) {}
    return {
      theme: ['light', 'dark', 'system'].indexOf(p.theme) >= 0 ? p.theme : DEFAULTS.theme,
      primary: PRIMARIES.some(function (a) { return a.id === p.primary; }) ? p.primary : DEFAULTS.primary,
      accent: ACCENTS.some(function (a) { return a.id === p.accent; }) ? p.accent : DEFAULTS.accent,
      sidebar: p.sidebar === 'default' || isHex(p.sidebar) ? p.sidebar : DEFAULTS.sidebar,
      density: ['compact', 'default', 'comfortable'].indexOf(p.density) >= 0 ? p.density : DEFAULTS.density,
      textSize: p.textSize >= 12 && p.textSize <= 24 ? Math.round(p.textSize) : DEFAULTS.textSize,
      textWeight: ['default', 'medium', 'light'].indexOf(p.textWeight) >= 0 ? p.textWeight : DEFAULTS.textWeight,
      lang: p.lang === 'en' ? 'en' : DEFAULTS.lang
    };
  }
  function save() { try { localStorage.setItem(KEY, JSON.stringify(prefs)); } catch (e) {} }
  function resolvedTheme() {
    if (prefs.theme !== 'system') return prefs.theme;
    return media && media.matches ? 'dark' : 'light';
  }

  var SB_VARS = {
    bg: '--sb-bg', text: '--sb-text', muted: '--sb-muted', hover: '--sb-hover',
    activeBg: '--sb-active-bg', activeText: '--sb-active-text', border: '--sb-border',
    brandBg: '--sb-brand-bg', brandInk: '--sb-brand-ink'
  };

  function apply() {
    var root = document.documentElement;
    root.setAttribute('data-theme', resolvedTheme());
    root.setAttribute('data-density', prefs.density);
    root.setAttribute('data-weight', prefs.textWeight);
    root.setAttribute('lang', prefs.lang);
    root.style.setProperty('--fs-base', prefs.textSize + 'px');
    if (prefs.primary === 'blue') root.removeAttribute('data-primary');
    else root.setAttribute('data-primary', prefs.primary);
    if (prefs.accent === 'blue') root.removeAttribute('data-accent');
    else root.setAttribute('data-accent', prefs.accent);
    var sb = prefs.sidebar === 'default' ? null : deriveSidebar(prefs.sidebar);
    Object.keys(SB_VARS).forEach(function (k) {
      if (sb) root.style.setProperty(SB_VARS[k], sb[k]);
      else root.style.removeProperty(SB_VARS[k]);
    });
    listeners.forEach(function (fn) { fn(get(), sb); });
  }

  function get() {
    return { theme: prefs.theme, resolved: resolvedTheme(), primary: prefs.primary, accent: prefs.accent, sidebar: prefs.sidebar, density: prefs.density, textSize: prefs.textSize, textWeight: prefs.textWeight, lang: prefs.lang };
  }
  function set(patch) {
    Object.keys(patch).forEach(function (k) { prefs[k] = patch[k]; });
    if (prefs.sidebar !== 'default' && !isHex(prefs.sidebar)) prefs.sidebar = 'default';
    save();
    apply();
  }
  function onChange(fn) { listeners.push(fn); }

  if (media) {
    var follow = function () { if (prefs.theme === 'system') apply(); };
    if (media.addEventListener) media.addEventListener('change', follow);
    else if (media.addListener) media.addListener(follow);
  }

  apply();

  window.TMTheme = {
    get: get, set: set, onChange: onChange,
    deriveSidebar: deriveSidebar, contrast: contrast,
    PRESETS: PRESETS, ACCENTS: ACCENTS, PRIMARIES: PRIMARIES
  };
})();
