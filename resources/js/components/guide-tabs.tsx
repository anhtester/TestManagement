import { Link } from '@inertiajs/react';
import {
    Bot,
    Code,
    MessagesSquare,
    MonitorCog,
    SquarePlay,
    SquareTerminal,
} from 'lucide-react';
import { useT } from '@/lib/i18n';

/** Dùng cả cho Tìm nhanh; tên là guide.<tên> */
export const GUIDE_TABS = [
    ['api', Code],
    ['reference', SquarePlay],
    ['cli', SquareTerminal],
    ['mcp', Bot],
    ['runner', MonitorCog],
    ['chat', MessagesSquare],
] as const;

export type GuideTab = (typeof GUIDE_TABS)[number][0];

/** Các tab của trang Hướng dẫn kết nối: tài liệu (pages/guide.tsx) và trang gọi thử API (pages/guide-reference.tsx) */
export default function GuideTabs({ current }: { current: GuideTab }) {
    const t = useT();

    return (
        <nav className="seg justify-self-start" aria-label={t('nav.guide')}>
            {GUIDE_TABS.map(([name, Icon]) => (
                <Link
                    key={name}
                    href={`/guides/${name}`}
                    aria-current={current === name ? 'page' : undefined}
                >
                    <Icon className="size-4 shrink-0" aria-hidden="true" />
                    {t(`guide.${name}`)}
                </Link>
            ))}
        </nav>
    );
}
