import {
    Activity,
    BadgeCheck,
    Bot,
    CircleHelp,
    CirclePlay,
    Columns3,
    ClipboardCheck,
    FileClock,
    FileInput,
    FileText,
    Flag,
    History,
    KeyRound,
    LayoutGrid,
    LayoutList,
    ListChecks,
    ListOrdered,
    Layers,
    MonitorCog,
    ShieldAlert,
    SquareKanban,
    Trash2,
    Users,
    Workflow,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ProjectAbilities } from '@/types/project';

/** label là khoá dịch */
export type ProjectPage = { href: string; label: string; icon: LucideIcon };

/** Các tab của một dự án mà người dùng mở được */
export function projectTabs(
    code: string,
    can: ProjectAbilities,
): ProjectPage[] {
    const base = `/projects/${code}`;
    const tab = (path: string, label: string, icon: LucideIcon, show = true) =>
        show ? [{ href: base + path, label, icon }] : [];

    return [
        ...tab('', 'projects.tab.overview', LayoutGrid),
        ...tab('/tickets', 'projects.tab.tickets', SquareKanban),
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
        ...tab('/jobs', 'projects.tab.agents', Bot, can.viewTestCases),
        ...tab('/members', 'projects.tab.members', Users),
        ...tab('/imports', 'projects.tab.imports', FileInput),
        ...tab('/tokens', 'projects.tab.tokens', KeyRound, can.tokens),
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

/** Bốn mục của tab Requirement */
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
        { href: `${base}/changes`, label: 'notes.changes', icon: FileClock },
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

/** Hai mục của tab Automation */
export function automationPages(code: string): ProjectPage[] {
    const base = `/projects/${code}/automation`;

    return [
        { href: base, label: 'automation.runs', icon: Workflow },
        {
            href: `${base}/cases`,
            label: 'automation.cases',
            icon: BadgeCheck,
        },
    ];
}

/** Ba mục của tab Agent */
export function agentPages(code: string, can: ProjectAbilities): ProjectPage[] {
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
