import { Head, Link, router } from '@inertiajs/react';
import { Bot, Code, MessagesSquare, MonitorCog } from 'lucide-react';
import { useMemo } from 'react';
import type { MouseEvent } from 'react';
import Heading from '@/components/heading';
import { useClipboard } from '@/hooks/use-clipboard';
import { useScrollSpy } from '@/hooks/use-scroll-spy';
import { highlightHtml } from '@/lib/highlight';
import { useT } from '@/lib/i18n';

const GUIDES = [
    ['api', Code],
    ['mcp', Bot],
    ['runner', MonitorCog],
    ['chat', MessagesSquare],
] as const;

/** Hướng dẫn kết nối, xem ngay trong app. Nội dung là các file docs/*.md, server đổi sang HTML (App\Support\Guide). */
export default function Guide({
    guide,
    html,
    sections,
}: {
    guide: (typeof GUIDES)[number][0];
    html: string;
    sections: { id: string; title: string }[];
}) {
    const t = useT();
    const [, copy] = useClipboard();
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
                    <nav
                        className="seg justify-self-start"
                        aria-label={t('nav.guide')}
                    >
                        {GUIDES.map(([name, Icon]) => (
                            <Link
                                key={name}
                                href={`/guides/${name}`}
                                aria-current={
                                    guide === name ? 'page' : undefined
                                }
                            >
                                <Icon
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {t(`guide.${name}`)}
                            </Link>
                        ))}
                    </nav>
                    <div className="doc-layout">
                        <nav
                            className="card doc-toc"
                            aria-label={t('guide.contents')}
                        >
                            <strong>{t('guide.contents')}</strong>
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
