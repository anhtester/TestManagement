import { Link, setLayoutProps } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useT } from '@/lib/i18n';
import { projectTabs } from '@/lib/project-tabs';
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

    // không đủ chỗ cho mọi tab: đưa tab đang mở vào giữa, lăn chuột để cuộn ngang, mép còn tab thì mờ đi
    useEffect(() => {
        const bar = nav.current;

        if (!bar) {
            return;
        }

        const tab = bar.querySelector<HTMLElement>('[aria-current="page"]');

        if (tab) {
            bar.scrollLeft =
                tab.offsetLeft -
                bar.offsetLeft -
                (bar.clientWidth - tab.offsetWidth) / 2;
        }

        const end = () => bar.scrollWidth - bar.clientWidth;
        const fade = () => {
            const more = [
                bar.scrollLeft > 1 && 'left',
                bar.scrollLeft < end() - 1 && 'right',
            ].filter(Boolean);
            bar.toggleAttribute('data-more', more.length > 0);

            if (more.length > 0) {
                bar.dataset.more = more.join(' ');
            }
        };
        const wheel = (e: WheelEvent) => {
            const next = Math.max(
                0,
                Math.min(end(), bar.scrollLeft + e.deltaY),
            );

            // tới mép rồi thì để trang cuộn như thường
            if (e.deltaX === 0 && !e.ctrlKey && next !== bar.scrollLeft) {
                e.preventDefault();
                bar.scrollLeft = next;
            }
        };
        const resize = new ResizeObserver(fade);
        fade();
        resize.observe(bar);
        bar.addEventListener('scroll', fade, { passive: true });
        bar.addEventListener('wheel', wheel, { passive: false });

        return () => {
            resize.disconnect();
            bar.removeEventListener('scroll', fade);
            bar.removeEventListener('wheel', wheel);
        };
    }, []);

    // đường dẫn: Project › CRM (mã project không dịch)
    setLayoutProps({
        breadcrumbs: [
            { title: 'nav.projects', href: '/projects' },
            { title: project.code, href: base },
        ],
    });
    const tabs = projectTabs(project.code, can);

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
                            {t(tab.label)}
                        </Link>
                    );
                })}
            </nav>
            <div className="grid gap-6">{children}</div>
        </div>
    );
}
