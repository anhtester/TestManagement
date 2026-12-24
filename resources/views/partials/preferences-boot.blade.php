{{--
    Áp cài đặt giao diện TRƯỚC khi vẽ trang (không nháy màu):
    - "Theo hệ thống": đặt data-theme theo prefers-color-scheme.
    - Màu sidebar tự chọn: tính chữ / nền mục đang chọn đạt 4.5:1 (cùng thuật toán design/ui-kit/theme.js).
    window.TMPrefs.apply(prefs) được React gọi lại mỗi khi người dùng đổi cài đặt (resources/js/lib/preferences.ts).
--}}
<script nonce="{{ Vite::cspNonce() }}">
(function () {
    var LIGHT = '#FFFFFF', DARK = '#111114', MIN = 4.5, HEADROOM = 5.5;
    function parse(h) { h = String(h).replace('#', ''); var n = parseInt(h, 16); return [(n >> 16) & 255, (n >> 8) & 255, n & 255]; }
    function hex(c) { return '#' + c.map(function (v) { return Math.round(Math.max(0, Math.min(255, v))).toString(16).padStart(2, '0'); }).join('').toUpperCase(); }
    function mix(a, b, t) { var x = parse(a), y = parse(b); return hex([0, 1, 2].map(function (i) { return x[i] * t + y[i] * (1 - t); })); }
    function lum(h) { var c = parse(h).map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]; }
    function contrast(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
    function sidebar(input) {
        var bg = String(input).toUpperCase(), adjusted = false;
        for (var k = 0; k < 40 && Math.max(contrast(LIGHT, bg), contrast(DARK, bg)) < HEADROOM; k++) { bg = mix('#000000', bg, 0.06); adjusted = true; }
        var ink = contrast(LIGHT, bg) >= contrast(DARK, bg) ? LIGHT : DARK, onDark = ink === LIGHT, muted = ink, active = bg;
        [0.72, 0.8, 0.88].some(function (t) { var m = mix(ink, bg, t); if (contrast(m, bg) >= MIN) { muted = m; return true; } return false; });
        (onDark ? [0.18, 0.14, 0.1, 0.06] : [0.1, 0.07, 0.04]).some(function (t) { var a = mix(ink, bg, t); if (contrast(ink, a) >= MIN) { active = a; return true; } return false; });
        return {
            bg: bg, text: ink, muted: muted, hover: mix(ink, bg, onDark ? 0.1 : 0.06), activeBg: active, activeText: ink,
            border: mix(ink, bg, onDark ? 0.16 : 0.12), brandBg: onDark ? mix(ink, bg, 0.2) : 'var(--deco-blue)', brandInk: '#FFFFFF',
            ratio: Math.round(contrast(ink, bg) * 10) / 10, mutedRatio: Math.round(contrast(muted, bg) * 10) / 10,
            activeRatio: Math.round(contrast(ink, active) * 10) / 10, adjusted: adjusted, onDark: onDark
        };
    }
    var VARS = { bg: '--sb-bg', text: '--sb-text', muted: '--sb-muted', hover: '--sb-hover', activeBg: '--sb-active-bg', activeText: '--sb-active-text', border: '--sb-border', brandBg: '--sb-brand-bg', brandInk: '--sb-brand-ink' };
    var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    var current = null;
    function apply(p) {
        current = p;
        var root = document.documentElement;
        var dark = p.theme === 'dark' || (p.theme === 'system' && media && media.matches);
        root.setAttribute('data-theme', dark ? 'dark' : 'light');
        root.classList.toggle('dark', dark);
        root.style.colorScheme = dark ? 'dark' : 'light';
        if (p.primary && p.primary !== 'blue') root.setAttribute('data-primary', p.primary); else root.removeAttribute('data-primary');
        if (p.accent && p.accent !== 'blue') root.setAttribute('data-accent', p.accent); else root.removeAttribute('data-accent');
        root.setAttribute('data-density', p.density || 'default');
        root.setAttribute('data-weight', p.text_weight || 'default');
        root.setAttribute('lang', p.lang || 'vi');
        // cỡ chữ gốc; mọi cỡ khác tính theo (tokens.css)
        if (p.text_size) root.style.setProperty('--fs-base', p.text_size + 'px'); else root.style.removeProperty('--fs-base');
        root.toggleAttribute('data-text-large', p.text_size >= 20);
        var sb = p.sidebar && p.sidebar !== 'default' ? sidebar(p.sidebar) : null;
        Object.keys(VARS).forEach(function (k) { if (sb) root.style.setProperty(VARS[k], sb[k]); else root.style.removeProperty(VARS[k]); });
        return sb;
    }
    if (media) {
        var follow = function () { if (current && current.theme === 'system') apply(current); };
        media.addEventListener ? media.addEventListener('change', follow) : media.addListener(follow);
    }
    window.TMPrefs = { apply: apply, deriveSidebar: sidebar, contrast: contrast };
    apply(@json($preferences ?? \App\Support\Preferences::defaults()));
})();
</script>
