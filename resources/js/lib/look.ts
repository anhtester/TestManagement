import type { Accent, Primary } from '@/types/preferences';

/** Màu nút chính (khớp Preferences::PRIMARIES và tokens.css [data-primary]). */
export const PRIMARIES: { id: Primary; swatch: string }[] = [
    { id: 'blue', swatch: '#008AEE' },
    { id: 'cyan', swatch: '#009FC2' },
    { id: 'teal', swatch: '#009B86' },
    { id: 'green', swatch: '#1AA53D' },
    { id: 'amber', swatch: '#DA8A11' },
    { id: 'orange', swatch: '#E36311' },
    { id: 'red', swatch: '#E2362E' },
    { id: 'pink', swatch: '#DC2A8F' },
    { id: 'violet', swatch: '#7C38E1' },
    { id: 'indigo', swatch: '#3C53DF' },
    { id: 'emerald', swatch: '#009469' },
];

/** Màu đang chọn (khớp Preferences::ACCENTS và tokens.css [data-accent]). */
export const ACCENTS: { id: Accent; swatch: string }[] = [
    { id: 'blue', swatch: '#1A6FC9' },
    { id: 'green', swatch: '#42BC40' },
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
