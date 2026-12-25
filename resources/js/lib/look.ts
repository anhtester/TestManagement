import type { Accent, Primary } from '@/types/preferences';

/** Màu nút chính (khớp Preferences::PRIMARIES và tokens.css [data-primary]). */
export const PRIMARIES: { id: Primary; swatch: string }[] = [
    { id: 'blue', swatch: '#0078CF' },
    { id: 'cyan', swatch: '#00809D' },
    { id: 'teal', swatch: '#008573' },
    { id: 'green', swatch: '#158832' },
    { id: 'amber', swatch: '#A5680D' },
    { id: 'orange', swatch: '#C2550F' },
    { id: 'red', swatch: '#E12D25' },
    { id: 'pink', swatch: '#DA248B' },
    { id: 'violet', swatch: '#7C38E1' },
    { id: 'indigo', swatch: '#3C53DF' },
    { id: 'emerald', swatch: '#00865F' },
];

/** Màu đang chọn (khớp Preferences::ACCENTS và tokens.css [data-accent]). */
export const ACCENTS: { id: Accent; swatch: string }[] = [
    { id: 'blue', swatch: '#1A6FC9' },
    { id: 'green', swatch: '#24851F' },
    { id: 'teal', swatch: '#0E7C73' },
    { id: 'indigo', swatch: '#4F46E5' },
    { id: 'violet', swatch: '#7C3AED' },
];

/** Màu sidebar có sẵn, giống PRESETS trong design/ui-kit/theme.js. */
export const SIDEBAR_PRESETS = [
    'default',
    '#14532D',
    '#134E4A',
    '#1E3A8A',
    '#312E81',
    '#3B0764',
    '#7C2D12',
    '#1E293B',
    '#EBF7EA',
    '#CCFBF1',
] as const;

/** Khoá dịch tên màu sidebar */
export const sidebarKey = (id: string) =>
    `preferences.sidebar.${id.replace('#', '').toLowerCase()}`;
