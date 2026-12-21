import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { requirementPages } from '@/lib/project-tabs';

/** Chuyển giữa Requirement, AMB, RISK và Nhật ký thay đổi */
export default function RequirementTabs({ project }: { project: string }) {
    const t = useT();
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <nav
            className="seg justify-self-start"
            aria-label={t('notes.nav')}
            data-test="requirement-tabs"
        >
            {requirementPages(project).map(({ href, label, icon: Icon }) => (
                <Link
                    key={href}
                    href={href}
                    aria-current={isCurrentUrl(href) ? 'page' : undefined}
                >
                    <Icon className="size-4 shrink-0" aria-hidden="true" />
                    {t(label)}
                </Link>
            ))}
        </nav>
    );
}
