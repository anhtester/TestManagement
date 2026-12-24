import type { LucideIcon } from 'lucide-react';
import {
    agentPages,
    automationPages,
    planPages,
    projectTabs,
    reportPages,
    requirementPages,
    ticketPages,
} from '@/lib/project-tabs';
import type { PageAbilities, ProjectPage } from '@/lib/project-tabs';
import { matches, plain } from '@/lib/search';

/** Một trang mở được từ Tìm nhanh; chữ đã dịch */
export type PageEntry = {
    url: string;
    label: string;
    /** Mục chứa trang này: "Báo cáo" của "Truy vết" */
    parent?: string;
    /** Dự án của trang; trang chung của hệ thống thì không có */
    project?: { code: string; name: string };
    icon: LucideIcon;
};

/** Mọi trang của một dự án mà người dùng mở được: các mục trên menu và trang con của từng mục */
export function projectPages(
    project: { code: string; name: string },
    can: PageAbilities,
    t: (key: string) => string,
): PageEntry[] {
    const { code, name } = project;
    const children: Record<string, ProjectPage[]> = {
        '/tickets': ticketPages(code),
        '/requirements': requirementPages(code),
        '/plans': planPages(code),
        '/automation': automationPages(code),
        '/reports': reportPages(code),
        '/jobs': agentPages(code, can),
    };
    const entry = (page: ProjectPage, parent?: string): PageEntry => ({
        url: page.href,
        label: t(page.label),
        parent,
        project: { code, name },
        icon: page.icon,
    });

    return projectTabs(code, can).flatMap((tab) => {
        const inside = children[tab.href.slice(`/projects/${code}`.length)];

        if (!inside) {
            return [entry(tab)];
        }

        const [first, ...rest] = inside;

        return [
            // trang đầu chính là mục đó: tìm "Truy vết", "Kanban" cũng ra
            {
                ...entry(tab),
                ...(first.label === tab.label
                    ? {}
                    : { label: t(first.label), parent: t(tab.label) }),
            },
            ...rest.map((page) => entry(page, t(tab.label))),
        ];
    });
}

const wordsOf = (text: string) => plain(text).split(/\s+/).filter(Boolean);

/** Càng nhỏ càng đúng ý: trùng tên, tên bắt đầu bằng, có trong tên, chỉ khớp nhờ mục cha */
function rank(query: string, page: PageEntry): number {
    const names = [plain(page.label), plain(page.parent ?? '')];

    if (query === '') {
        return 4;
    }

    // tên mục cha mở trang đầu của nó, như bấm vào mục đó trên menu
    return names.includes(query)
        ? names[0] === query
            ? 0
            : 1
        : names[0].startsWith(query)
          ? 1
          : names[0].includes(query)
            ? 2
            : 3;
}

/**
 * Trang khớp chữ đang gõ, đúng ý nhất đứng trước, cùng mức thì giữ thứ tự đưa vào (dự án đang mở trước).
 * Chữ gõ có thể kèm mã hay tên dự án: "crm test case".
 * named: có chữ khớp chính tên trang, không chỉ khớp tên dự án.
 */
export function findPages(
    query: string,
    pages: PageEntry[],
): { pages: PageEntry[]; named: boolean } {
    const words = wordsOf(query);

    if (words.length === 0) {
        return { pages, named: false };
    }

    const found = pages
        .filter((p) =>
            matches(
                words.join(' '),
                p.project?.code,
                p.project?.name,
                p.parent,
                p.label,
            ),
        )
        .map((page) => {
            const own = plain(`${page.parent ?? ''} ${page.label}`);
            const project = plain(
                `${page.project?.code ?? ''} ${page.project?.name ?? ''}`,
            );
            const rest = words.filter((w) => !project.includes(w));

            return {
                page,
                named: words.some((w) => own.includes(w)),
                rank: Math.min(
                    rank(words.join(' '), page),
                    rank(rest.join(' '), page),
                ),
            };
        });
    const named = found.filter((f) => f.named);

    return {
        pages: (named.length > 0 ? named : found)
            .toSorted((a, b) => a.rank - b.rank)
            .map((f) => f.page),
        named: named.length > 0,
    };
}
