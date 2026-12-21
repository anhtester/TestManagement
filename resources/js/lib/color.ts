/** Màu dạng HSV: h 0–360, s và v 0–1. Bảng chọn màu làm việc trên hệ này. */
export type Hsv = { h: number; s: number; v: number };

type Rgb = [number, number, number];

/** "1e3a8a", "#1E3A8A" → "#1E3A8A"; không phải mã màu thì null */
export function normHex(value: string): string | null {
    const v = value.trim().replace(/^#?/, '#').toUpperCase();

    return /^#[0-9A-F]{6}$/.test(v) ? v : null;
}

const toRgb = (hex: string): Rgb => {
    const n = parseInt(hex.slice(1), 16);

    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
};

const toHex = (rgb: number[]): string =>
    `#${rgb.map((c) => Math.round(c).toString(16).padStart(2, '0')).join('')}`.toUpperCase();

export function hexToHsv(hex: string): Hsv {
    const [r, g, b] = toRgb(hex).map((c) => c / 255);
    const max = Math.max(r, g, b);
    const d = max - Math.min(r, g, b);
    const h =
        d === 0
            ? 0
            : max === r
              ? ((g - b) / d + 6) % 6
              : max === g
                ? (b - r) / d + 2
                : (r - g) / d + 4;

    return { h: h * 60, s: max === 0 ? 0 : d / max, v: max };
}

export function hsvToHex({ h, s, v }: Hsv): string {
    const channel = (n: number) => {
        const k = (n + h / 60) % 6;

        return (v - v * s * Math.max(0, Math.min(k, 4 - k, 1))) * 255;
    };

    return toHex([channel(5), channel(3), channel(1)]);
}

/** Trộn: t phần của a, phần còn lại của b */
const mix = (a: string, b: string, t: number): string => {
    const y = toRgb(b);

    return toHex(toRgb(a).map((c, i) => c * t + y[i] * (1 - t)));
};

function luminance(hex: string): number {
    const [r, g, b] = toRgb(hex).map((c) => {
        const v = c / 255;

        return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a: string, b: string): number {
    const [x, y] = [luminance(a), luminance(b)].sort((m, n) => n - m);

    return (x + 0.05) / (y + 0.05);
}

/** Đậm (hoặc nhạt) dần màu chữ tới khi đọc rõ trên nền */
function readable(hex: string, background: string, toward: string): string {
    let ink = hex;

    for (let t = 0.9; t >= 0 && contrast(ink, background) < 4.6; t -= 0.1) {
        ink = mix(hex, toward, t);
    }

    return ink;
}

/** Nền nhạt và chữ cùng tông cho nhãn màu tự chọn, đủ tương phản ở cả giao diện sáng và tối */
export function pillColors(hex: string): Record<string, string> {
    const light = mix(hex, '#FFFFFF', 0.16);
    const dark = mix(hex, '#161B26', 0.3);

    return {
        '--pill-light-bg': light,
        '--pill-light-ink': readable(hex, light, '#000000'),
        '--pill-dark-bg': dark,
        '--pill-dark-ink': readable(hex, dark, '#FFFFFF'),
    };
}
