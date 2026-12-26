import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';
import type { MouseEvent } from 'react';
import { FoldHead, useFold } from '@/components/fold';
import GuideTabs from '@/components/guide-tabs';
import type { GuideTab } from '@/components/guide-tabs';
import Heading from '@/components/heading';
import { useClipboard } from '@/hooks/use-clipboard';
import { useScrollSpy } from '@/hooks/use-scroll-spy';
import { highlightHtml } from '@/lib/highlight';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Hướng dẫn kết nối, xem ngay trong app. Nội dung là các file docs/*.md, server đổi sang HTML (App\Support\Guide). */
export default function Guide({
    guide,
    html,
    sections,
}: {
    guide: Exclude<GuideTab, 'reference'>;
    html: string;
    sections: { id: string; title: string }[];
}) {
    const t = useT();
    const [, copy] = useClipboard();
    const fold = useFold('guide-toc');
    const [reading, pick] = useScrollSpy(sections.map((s) => s.id));
    const content = useMemo(() => ({ __html: highlightHtml(html) }), [html]);

    // nút Sao chép và link sang hướng dẫn khác nằm trong HTML của server nên bắt chung ở khung ngoài
    const onClick = (e: MouseEvent<HTMLElement>) => {
        const target = e.target as HTMLElement;
        const button = target.closest<HTMLButtonElement>('[data-copy]');
        const link = target.closest<HTMLAnchorElement>(
            'a[href^="/guides/"]:not([download])',
        );

        if (button) {
            const text =
                button.closest('.codebox')?.querySelector('pre')?.textContent ??
                '';
            const label = button.querySelector('span');

            void copy(text.trimEnd()).then((ok) => {
                if (ok && label) {
                    label.textContent = t('common.copied');
                    setTimeout(() => {
                        label.textContent = t('common.copy');
                    }, 2000);
                }
            });
        } else if (link && !e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();
            router.visit(link.getAttribute('href') ?? '');
        }
    };

    return (
        <>
            <Head title={`${t(`guide.${guide}`)} · ${t('nav.guide')}`} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.guide')}
                    description={t('guide.description')}
                />
                <div className="grid gap-4">
                    <GuideTabs current={guide} />
                    <div
                        className={cn('doc-layout', fold.folded && 'is-folded')}
                    >
                        <nav
                            className="card doc-toc fold"
                            aria-label={t('guide.contents')}
                        >
                            <FoldHead
                                fold={fold}
                                name={t('guide.contents')}
                                title
                                side="right"
                            />
                            <ul>
                                {sections.map(({ id, title }) => (
                                    <li key={id}>
                                        <a
                                            href={`#${id}`}
                                            aria-current={
                                                reading === id
                                                    ? 'location'
                                                    : undefined
                                            }
                                            onClick={() => pick(id)}
                                        >
                                            {title}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </nav>
                        {/* phím bấm trên nút, link bên trong vẫn sinh ra click nên không cần bắt riêng */}
                        <article
                            key={guide}
                            className="card doc"
                            data-test="guide"
                            onClick={onClick}
                            dangerouslySetInnerHTML={content}
                        />
                    </div>
                </div>
            </div>
        </>
    );
}

Guide.layout = {
    breadcrumbs: [{ title: 'nav.guide', href: '/guides/api' }],
};
