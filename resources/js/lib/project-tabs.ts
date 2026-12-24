import {
    Activity,
    BadgeCheck,
    ChartNoAxesColumn,
    BookOpen,
    Bug,
    Bot,
    ChartColumn,
    CircleHelp,
    CirclePlay,
    CloudDownload,
    Columns3,
    ClipboardCheck,
    FileClock,
    FileInput,
    FileText,
    Flag,
    Flame,
    GitCompareArrows,
    GitPullRequestArrow,
    History,
    KeyRound,
    LayoutGrid,
    LayoutList,
    ListChecks,
    ListOrdered,
    MessagesSquare,
    Layers,
    MonitorCog,
    Plug,
    ShieldAlert,
    SquareKanban,
    Trash2,
    TrendingUp,
    Users,
    Waypoints,
    Workflow,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { TicketView } from '@/types/preferences';
import type { ProjectAbilities } from '@/types/project';

/** Các quyền quyết định người dùng mở được trang nào của dự án */
export type PageAbilities = Pick<
    ProjectAbilities,
    | 'viewRequirements'
    | 'viewTestCases'
    | 'viewChats'
    | 'viewAudit'
    | 'update'
    | 'tokens'
    | 'manageRunners'
>;

/** label là khoá dịch. also: trang một mục nằm ngoài href (danh sách /tickets, một ticket /ticket/CRM-29) */
export type ProjectPage = {
    href: string;
    label: string;
    icon: LucideIcon;
    also?: string[];
};

/** Mục đang mở: ở chính trang đó, trang con, hay trang một mục của nó */
export function isPageActive(
    page: ProjectPage,
    isCurrentOrParentUrl: (href: string) => boolean,
): boolean {
    return [page.href, ...(page.also ?? [])].some((href) =>
        isCurrentOrParentUrl(href),
    );
}

/** Trang ticket mở đầu: Kanban, Backlog hay Danh sách, theo lựa chọn ở Cài đặt giao diện */
export const ticketStart = (code: string, view: TicketView) =>
    `/projects/${code}/tickets${view === 'board' ? '' : `/${view}`}`;

/** Các tab của một dự án mà người dùng mở được */
export function projectTabs(
    code: string,
    can: PageAbilities,
    ticketView: TicketView = 'board',
): ProjectPage[] {
    const base = `/projects/${code}`;
    // trang một mục dùng số ít (/ticket/CRM-29, /run/CRM-R4, /job/CRM-J5)
    const single: Record<string, string> = {
        '/tickets': '/ticket',
        '/runs': '/run',
        '/jobs': '/job',
    };
    const tab = (path: string, label: string, icon: LucideIcon, show = true) =>
        show
            ? [
                  {
                      href: base + path,
                      label,
                      icon,
                      also: single[path] ? [base + single[path]] : undefined,
                  },
              ]
            : [];

    return [
        ...tab('', 'projects.tab.overview', LayoutGrid),
        ...tab('/tickets', 'projects.tab.tickets', SquareKanban).map(
            (page) => ({
                ...page,
                href: ticketStart(code, ticketView),
                also: [base + '/tickets', ...(page.also ?? [])],
            }),
        ),
        ...tab(
            '/requirements',
            'projects.tab.requirements',
            FileText,
            can.viewRequirements,
        ),
        ...tab(
            '/test-cases',
            'projects.tab.test_cases',
            ListChecks,
            can.viewTestCases,
        ),
        ...tab('/plans', 'projects.tab.plans', Flag, can.viewTestCases),
        ...tab('/runs', 'projects.tab.runs', CirclePlay, can.viewTestCases),
        ...tab(
            '/automation',
            'projects.tab.automation',
            Workflow,
            can.viewTestCases,
        ),
        ...tab(
            '/reports',
            'projects.tab.reports',
            ChartColumn,
            can.viewRequirements && can.viewTestCases,
        ),
        ...tab('/jobs', 'projects.tab.agents', Bot, can.viewTestCases),
        ...tab('/chat', 'projects.tab.chat', MessagesSquare, can.viewChats),
        ...tab('/members', 'projects.tab.members', Users),
        ...tab('/imports', 'projects.tab.imports', FileInput),
        ...tab('/tokens', 'projects.tab.tokens', KeyRound, can.tokens),
        ...tab('/integrations', 'projects.tab.integrations', Plug, can.update),
        ...tab('/audit', 'projects.tab.audit', History, can.viewAudit),
        ...tab('/trash', 'projects.tab.trash', Trash2),
    ];
}

/** Ba cách xem ticket */
export function ticketPages(code: string): ProjectPage[] {
    const base = `/projects/${code}/tickets`;

    return [
        { href: base, label: 'tickets.board', icon: Columns3 },
        {
            href: `${base}/backlog`,
            label: 'tickets.backlog',
            icon: ListOrdered,
        },
        { href: `${base}/list`, label: 'tickets.list', icon: LayoutList },
    ];
}

/** Năm mục của tab Requirement */
export function requirementPages(code: string): ProjectPage[] {
    const base = `/projects/${code}/requirements`;

    return [
        { href: base, label: 'projects.tab.requirements', icon: FileText },
        {
            href: `${base}/ambiguities`,
            label: 'notes.ambiguities',
            icon: CircleHelp,
        },
        { href: `${base}/risks`, label: 'notes.risks', icon: ShieldAlert },
        { href: `${base}/documents`, label: 'documents.title', icon: BookOpen },
        { href: `${base}/changes`, label: 'notes.changes', icon: FileClock },
        {
            href: `${base}/change-requests`,
            label: 'changes.title',
            icon: GitPullRequestArrow,
        },
    ];
}

/** Ba mục của tab Kế hoạch */
export function planPages(code: string): ProjectPage[] {
    const base = `/projects/${code}/plans`;

    return [
        { href: base, label: 'plans.milestones', icon: Flag },
        { href: `${base}/suites`, label: 'suites.title', icon: Layers },
        {
            href: `${base}/checklists`,
            label: 'checklists.title',
            icon: ClipboardCheck,
        },
    ];
}

/** Ba mục của tab Automation */
export function automationPages(code: string): ProjectPage[] {
    const base = `/projects/${code}/automation`;

    return [
        { href: base, label: 'automation.runs', icon: Workflow },
        {
            href: `${base}/cases`,
            label: 'automation.cases',
            icon: BadgeCheck,
        },
        {
            href: `${base}/history`,
            label: 'automation.history',
            icon: ChartNoAxesColumn,
        },
        {
            href: `${base}/github`,
            label: 'automation.github.tab',
            icon: CloudDownload,
        },
    ];
}

/** Các mục của tab Báo cáo */
export function reportPages(code: string): ProjectPage[] {
    const base = `/projects/${code}/reports`;

    return [
        { href: base, label: 'reports.traceability', icon: Waypoints },
        { href: `${base}/risk`, label: 'reports.risk', icon: Flame },
        { href: `${base}/trends`, label: 'reports.trends', icon: TrendingUp },
        { href: `${base}/select`, label: 'reports.select', icon: ListChecks },
        {
            href: `${base}/compare`,
            label: 'reports.compare',
            icon: GitCompareArrows,
        },
        { href: `${base}/bugs`, label: 'reports.bugs', icon: Bug },
    ];
}

/** Ba mục của tab Agent */
export function agentPages(code: string, can: PageAbilities): ProjectPage[] {
    const base = `/projects/${code}/jobs`;

    return [
        { href: base, label: 'jobs.title', icon: Bot },
        ...(can.manageRunners
            ? [
                  {
                      href: `${base}/runners`,
                      label: 'runners.title',
                      icon: MonitorCog,
                  },
              ]
            : []),
        { href: `${base}/activity`, label: 'activity.title', icon: Activity },
    ];
}
