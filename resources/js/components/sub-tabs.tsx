import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import type { ProjectPage } from '@/lib/project-tabs';

/** Chuyển giữa các mục của một tab dự án (Automation, Kế hoạch, Báo cáo) */
export default function SubTabs({
    pages,
    label,
}: {
    pages: ProjectPage[];
    label: string;
}) {
    const t = useT();
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <nav
            className="seg justify-self-start"
            aria-label={label}
            data-test="sub-tabs"
        >
            {pages.map(({ href, label: name, icon: Icon }) => (
                <Link
                    key={href}
                    href={href}
                    aria-current={isCurrentUrl(href) ? 'page' : undefined}
                >
                    <Icon className="size-4 shrink-0" aria-hidden="true" />
                    {t(name)}
                </Link>
            ))}
        </nav>
    );
}
