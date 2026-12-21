import { Link, setLayoutProps } from '@inertiajs/react';
import {
    FileInput,
    FileText,
    History,
    KeyRound,
    LayoutGrid,
    ListChecks,
    Trash2,
    Users,
} from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Khung trang trong một project: tiêu đề + menu con (Tổng quan, Requirement, Test case, Thành viên…). */
export default function ProjectLayout({
    project,
    can,
    action,
    back = '/projects',
    children,
}: PropsWithChildren<{
    project: ProjectSummary;
    can: ProjectAbilities;
    action?: React.ReactNode;
    /** Trang cha: mặc định là danh sách project; trang con của một tab thì là tab đó */
    back?: string;
}>) {
    const t = useT();
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const base = `/projects/${project.code}`;
    const nav = useRef<HTMLElement>(null);

    // màn hẹp: thanh tab cuộn ngang, đưa tab đang mở vào giữa tầm nhìn
    useEffect(() => {
        const bar = nav.current;
        const tab = bar?.querySelector<HTMLElement>('[aria-current="page"]');

        if (bar && tab) {
            bar.scrollLeft =
                tab.offsetLeft -
                bar.offsetLeft -
                (bar.clientWidth - tab.offsetWidth) / 2;
        }
    }, []);

    // đường dẫn: Project › CRM (mã project không dịch)
    setLayoutProps({
        breadcrumbs: [
            { title: 'nav.projects', href: '/projects' },
            { title: project.code, href: base },
        ],
    });
    const tabs = [
        {
            href: base,
            label: t('projects.tab.overview'),
            icon: LayoutGrid,
            show: true,
        },
        {
            href: `${base}/requirements`,
            label: t('projects.tab.requirements'),
            icon: FileText,
            show: can.viewRequirements,
        },
        {
            href: `${base}/test-cases`,
            label: t('projects.tab.test_cases'),
            icon: ListChecks,
            show: can.viewTestCases,
        },
        {
            href: `${base}/members`,
            label: t('projects.tab.members'),
            icon: Users,
            show: true,
        },
        {
            href: `${base}/imports`,
            label: t('projects.tab.imports'),
            icon: FileInput,
            show: true,
        },
        {
            href: `${base}/tokens`,
            label: t('projects.tab.tokens'),
            icon: KeyRound,
            show: can.tokens,
        },
        {
            href: `${base}/audit`,
            label: t('projects.tab.audit'),
            icon: History,
            show: can.viewAudit,
        },
        {
            href: `${base}/trash`,
            label: t('projects.tab.trash'),
            icon: Trash2,
            show: true,
        },
    ].filter((tab) => tab.show);

    return (
        <div className="p-4 md:p-6">
            <Heading
                title={`${project.code} · ${project.name}`}
                description={project.description ?? undefined}
                back={back}
                action={action}
            />
            <nav ref={nav} className="tabs mb-6" aria-label={project.name}>
                {tabs.map((tab) => {
                    // tab có trang con (nhập dữ liệu) vẫn sáng khi đang ở trang con
                    const active =
                        tab.href === base
                            ? isCurrentUrl(tab.href)
                            : isCurrentOrParentUrl(tab.href);

                    return (
                        <Link
                            key={tab.href}
                            href={tab.href}
                            className="tab"
                            aria-current={active ? 'page' : undefined}
                        >
                            <tab.icon className="size-5" aria-hidden="true" />
                            {tab.label}
                        </Link>
                    );
                })}
            </nav>
            <div className="grid gap-6">{children}</div>
        </div>
    );
}
