import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { agentPages } from '@/lib/project-tabs';
import type { ProjectAbilities } from '@/types/project';

/** Chuyển giữa Job, Runner và Nhật ký hoạt động */
export default function AgentTabs({
    project,
    can,
}: {
    project: string;
    can: ProjectAbilities;
}) {
    const t = useT();
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <nav
            className="seg justify-self-start"
            aria-label={t('jobs.nav')}
            data-test="agent-tabs"
        >
            {agentPages(project, can).map(({ href, label, icon: Icon }) => (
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
