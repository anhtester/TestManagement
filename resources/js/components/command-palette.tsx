import { router, usePage } from '@inertiajs/react';
import { Command } from 'cmdk';
import {
    CircleHelp,
    CirclePlay,
    FileText,
    FolderKanban,
    ListChecks,
    Search,
    ShieldAlert,
    SquareKanban,
    Workflow,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useNavGroups } from '@/hooks/use-nav-groups';
import { useT } from '@/lib/i18n';
import {
    agentPages,
    automationPages,
    planPages,
    projectTabs,
    reportPages,
    requirementPages,
    ticketPages,
} from '@/lib/project-tabs';
import { matches } from '@/lib/search';
import { toUrl } from '@/lib/utils';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type Item = {
    key: string;
    title: string | null;
    project: string | null;
    url: string;
};

type Groups = Record<string, { items: Item[]; more: boolean }>;

const ICONS: Record<string, LucideIcon> = {
    project: FolderKanban,
    requirement: FileText,
    test_case: ListChecks,
    work_item: SquareKanban,
    test_run: CirclePlay,
    automation_run: Workflow,
    ambiguity: CircleHelp,
    risk: ShieldAlert,
    document: FileText,
};

/** Server chỉ tìm từ hai ký tự */
const MIN_LENGTH = 2;

/** Chờ người dùng ngừng gõ rồi mới hỏi server */
const TYPING_MS = 200;

/** Tên trong tài liệu có dấu Markdown và <br>: ở đây chỉ cần chữ */
function plainTitle(title: string | null): string {
    return (title ?? '').replace(/<br\s*\/?>/gi, ' ').replace(/[*`~]/g, '');
}

/** Các trang mở được: các mục của dự án đang mở, rồi menu chính */
function usePages(): { url: string; label: string; icon: LucideIcon }[] {
    const t = useT();
    const { project, can } = usePage<{
        project?: ProjectSummary;
        can?: ProjectAbilities;
    }>().props;
    const inProject =
        project && can && 'viewRequirements' in can
            ? [
                  ...projectTabs(project.code, can),
                  ...ticketPages(project.code).slice(1),
                  ...(can.viewTestCases
                      ? [
                            ...planPages(project.code).slice(1),
                            ...automationPages(project.code).slice(1),
                            ...(can.viewRequirements
                                ? reportPages(project.code).slice(1)
                                : []),
                            ...agentPages(project.code, can).slice(1),
                        ]
                      : []),
                  ...(can.viewRequirements
                      ? requirementPages(project.code).slice(1)
                      : []),
              ].map((page) => ({
                  url: page.href,
                  label: `${project.code} · ${t(page.label)}`,
                  icon: page.icon,
              }))
            : [];
    const menu = useNavGroups().flatMap((group) =>
        group.items.map((item) => ({
            url: toUrl(item.href),
            label: t(item.title),
            icon: (item.icon ?? FolderKanban) as LucideIcon,
        })),
    );

    return [...inProject, ...menu];
}

function Palette({ onClose }: { onClose: () => void }) {
    const t = useT();
    const { project } = usePage<{ project?: ProjectSummary }>().props;
    const [query, setQuery] = useState('');
    /** Kết quả gắn với câu tìm đã sinh ra nó; groups null: hỏi server không được */
    const [found, setFound] = useState<{ q: string; groups: Groups | null }>({
        q: '',
        groups: {},
    });
    const q = query.trim();
    const asks = q.length >= MIN_LENGTH;
    const code = project?.code ?? '';

    useEffect(() => {
        if (!asks) {
            return;
        }

        const abort = new AbortController();
        const timer = setTimeout(() => {
            fetch(`/search?${new URLSearchParams({ q, project: code })}`, {
                headers: { Accept: 'application/json' },
                signal: abort.signal,
            })
                .then((res) =>
                    res.ok
                        ? res.json()
                        : Promise.reject(new Error(res.statusText)),
                )
                // không có nhóm nào thì PHP trả mảng rỗng
                .then((body: { data: Groups }) =>
                    setFound({ q, groups: { ...body.data } }),
                )
                .catch(() => {
                    if (!abort.signal.aborted) {
                        setFound({ q, groups: null });
                    }
                });
        }, TYPING_MS);

        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [q, asks, code]);

    const pages = usePages().filter((p) => q === '' || matches(q, p.label));
    const waiting = asks && found.q !== q;
    // trong lúc chờ vẫn giữ kết quả cũ để danh sách không nhấp nháy
    const groups = asks ? Object.entries(found.groups ?? {}) : [];
    const go = (url: string) => {
        onClose();
        router.visit(url);
    };

    return (
        <Command shouldFilter={false} loop label={t('search.title')}>
            <div className="palette__head">
                <Search className="size-5 shrink-0" aria-hidden="true" />
                <Command.Input
                    autoFocus
                    value={query}
                    maxLength={100}
                    onValueChange={setQuery}
                    placeholder={t('search.placeholder')}
                    className="palette__input"
                />
            </div>
            <Command.List className="palette__list" aria-busy={waiting}>
                {groups.map(([kind, group]) => {
                    const Icon = ICONS[kind] ?? FileText;

                    return (
                        <Command.Group
                            key={kind}
                            heading={t(`search.group.${kind}`)}
                        >
                            {group.items.map((item) => (
                                <Command.Item
                                    key={item.url}
                                    value={item.url}
                                    onSelect={() => go(item.url)}
                                    className="palette__item"
                                >
                                    <Icon aria-hidden="true" />
                                    <span className="palette__text">
                                        <span className="flex flex-wrap items-center gap-x-3">
                                            <strong className="font-mono">
                                                {item.key}
                                            </strong>
                                            {item.project && (
                                                <span className="palette__meta">
                                                    {item.project}
                                                </span>
                                            )}
                                        </span>
                                        <span>{plainTitle(item.title)}</span>
                                    </span>
                                </Command.Item>
                            ))}
                            {group.more && (
                                <p className="palette__note">
                                    {t('search.more')}
                                </p>
                            )}
                        </Command.Group>
                    );
                })}
                {pages.length > 0 && (
                    <Command.Group heading={t('search.group.page')}>
                        {pages.map(({ url, label, icon: Icon }) => (
                            <Command.Item
                                key={url}
                                value={`page:${url}`}
                                onSelect={() => go(url)}
                                className="palette__item"
                            >
                                <Icon aria-hidden="true" />
                                <span className="palette__text">{label}</span>
                            </Command.Item>
                        ))}
                    </Command.Group>
                )}
                {waiting ? (
                    <p className="palette__note" role="status">
                        {t('common.loading')}…
                    </p>
                ) : asks && found.groups === null ? (
                    <p className="palette__note" role="alert">
                        {t('search.failed')}
                    </p>
                ) : (
                    groups.length + pages.length === 0 && (
                        <p className="palette__note" role="status">
                            {t('search.empty')}
                        </p>
                    )
                )}
            </Command.List>
        </Command>
    );
}

/** Ô tìm nhanh trên thanh đầu trang; Ctrl+K (⌘K trên Mac) mở ở mọi trang */
export default function CommandPalette() {
    const t = useT();
    const [open, setOpen] = useState(false);
    const mac =
        typeof navigator !== 'undefined' &&
        /Mac|iPhone|iPad/.test(navigator.userAgent);

    useEffect(() => {
        const onKeyDown = (e: KeyboardEvent) => {
            if (
                e.key.toLowerCase() !== 'k' ||
                !(e.ctrlKey || e.metaKey) ||
                e.altKey ||
                e.shiftKey
            ) {
                return;
            }

            e.preventDefault();
            // đang mở thì đóng; đang ở hộp thoại khác thì không chồng thêm một hộp nữa
            const busy = document.querySelector(
                '[role="dialog"], [role="alertdialog"]',
            );
            setOpen((isOpen) => !isOpen && busy === null);
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    return (
        <>
            <button
                type="button"
                className="search"
                aria-label={t('search.open')}
                aria-keyshortcuts={mac ? 'Meta+K' : 'Control+K'}
                data-test="open-search"
                onClick={() => setOpen(true)}
            >
                <Search className="size-5 shrink-0" aria-hidden="true" />
                <span className="hidden lg:inline">{t('search.open')}</span>
                <span className="kbd !hidden lg:!inline-flex">
                    {mac ? '⌘ K' : 'Ctrl K'}
                </span>
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent
                    className="palette top-[8svh] translate-y-0 gap-0 p-0 sm:max-w-2xl"
                    data-test="palette"
                >
                    <DialogTitle className="sr-only">
                        {t('search.title')}
                    </DialogTitle>
                    <Palette onClose={() => setOpen(false)} />
                    <DialogDescription className="palette__foot">
                        {t('search.help')}
                    </DialogDescription>
                </DialogContent>
            </Dialog>
        </>
    );
}
