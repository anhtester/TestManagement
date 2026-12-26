import type { Platform } from '@/types/asset';
import type { Outcome, RunStats, Severity } from '@/types/run';
import type { StatusInfo, TicketStatus } from '@/types/ticket';

export type MilestoneStatus = 'planned' | 'active' | 'done';
export type Recommendation = 'go' | 'conditional' | 'no_go' | 'no_data';
export type Decision = Exclude<Recommendation, 'no_data'>;

export type MilestoneRef = { id: number; slug: string; name: string };

export type Milestone = MilestoneRef & {
    version: string | null;
    status: MilestoneStatus;
    decision: Decision | null;
    starts_on: string | null;
    due_on: string | null;
};

/** Số tóm tắt của mốc trên danh sách, và ảnh chụp lúc quyết định */
export type MilestoneSummary = {
    recommendation: Recommendation;
    total: RunStats;
    rate: number | null;
    bugs: number;
    units: number;
    units_run: number;
    criteria: number;
    met: number;
};

export type Criterion = {
    id: string;
    on: boolean;
    threshold: number | null;
    text: string | null;
};

export type CriterionStatus =
    | 'met'
    | 'unmet'
    | 'waived'
    | 'no_data'
    | 'pending'
    | 'not_met';

export type CriterionResult = {
    id: string;
    text: string | null;
    kind: 'max' | 'min' | 'manual';
    unit: 'count' | 'percent' | null;
    threshold: number | null;
    actual: number | null;
    status: CriterionStatus;
    waiver: { note: string; by: string; at: string } | null;
};

export type ReleaseUnit = {
    module: { prefix: string; name: string };
    platform: Platform;
    counts: RunStats;
    rate: number | null;
    state: 'run' | 'not_run' | 'no_cases';
};

export type ReleaseReportData = {
    /** Mốc có khai phạm vi riêng; không thì số liệu là của cả dự án */
    scoped: boolean;
    units: ReleaseUnit[];
    units_run: number;
    total: RunStats;
    rate: number | null;
    criteria: CriterionResult[];
    recommendation: Recommendation;
    bugs: {
        total: number;
        severity: Partial<Record<Severity, number>>;
        unrated: number;
        items: {
            number: number;
            key: string;
            title: string;
            severity: Severity | null;
            status: TicketStatus;
            status_info: StatusInfo | null;
            module: string | null;
            tc_id: string | null;
        }[];
    };
    critical_requirements: {
        total: number;
        passed: number;
        missing: string[];
    };
    coverage: { total: number; covered: number; missing: string[] };
    automation: {
        total: number;
        automated: number;
        pass: number;
        fail: number;
        flaky: number;
    };
    checklists: {
        id: number;
        code: string;
        title: string;
        type: ChecklistType;
        platform: Platform;
        module: string | null;
        build: string | null;
        date: string | null;
        counts: RunStats;
        p1_failed: number;
    }[];
    criteria_changed_late: boolean;
};

export const CHECKLIST_TYPES = [
    'smoke',
    'post_hotfix',
    'regression',
    'release',
] as const;
export type ChecklistType = (typeof CHECKLIST_TYPES)[number];

export type Checklist = {
    id: number;
    code: string;
    title: string;
    type: ChecklistType;
    platform: Platform;
    source: 'web' | 'import';
    module: { prefix: string; name: string } | null;
    creator: string | null;
    created_at: string | null;
};

export type ChecklistItem = {
    id: number;
    no: number;
    key: string;
    group_name: string | null;
    title: string;
    expected: string | null;
    priority: 'P1' | 'P2' | 'P3' | null;
    module_prefix: string | null;
    req_ids: string[] | null;
    tc_ids: string[] | null;
};

export type ChecklistRun = {
    id: number;
    environment: string | null;
    build: string | null;
    status: 'open' | 'done';
    external_code: string | null;
    creator: string | null;
    /** slug null: mốc đang ở thùng rác */
    milestone: { slug: string | null; name: string } | null;
    started_at: string | null;
    finished_at: string | null;
    stats: RunStats;
};

export type ItemState = {
    result: Outcome;
    from: 'checklist' | 'test_case';
    run: number | null;
};
