import type { EditableCase } from '@/components/assets/test-case-dialog';
import type { Level, Platform } from '@/types/asset';
import type {
    Member,
    ModuleRef,
    StatusInfo,
    TicketAttachment,
    TicketStatus,
} from '@/types/ticket';

export const OUTCOMES = ['pass', 'fail', 'blocked', 'skipped'] as const;
export const SEVERITIES = ['critical', 'major', 'minor', 'trivial'] as const;
export const RESOLUTIONS = [
    'fixed',
    'wont_fix',
    'duplicate',
    'cannot_reproduce',
    'not_a_bug',
] as const;
export const RETEST_RESULTS = [
    'fixed',
    'not_fixed',
    'partial',
    'cannot_verify',
] as const;

export type Outcome = (typeof OUTCOMES)[number];
export type Severity = (typeof SEVERITIES)[number];
export type Resolution = (typeof RESOLUTIONS)[number];
export type RetestResult = (typeof RETEST_RESULTS)[number];

export type RunStats = Record<Outcome | 'untested' | 'total', number>;

export type RunRef = { number: number; key: string; name?: string | null };

export type Run = {
    id: number;
    number: number;
    key: string;
    external_code: string | null;
    name: string | null;
    platform: Platform;
    status: 'open' | 'done';
    environment: string | null;
    build: string | null;
    device: string | null;
    module: ModuleRef | null;
    milestone: { id: number; slug: string; name: string } | null;
    source: 'web' | 'import' | 'ai';
    agent: string | null;
    creator: string | null;
    created_at: string | null;
    started_at: string | null;
    finished_at: string | null;
};

export type RunDetail = Run & {
    /** Dấu vết các ô của form sửa (App\Support\EditGuard) */
    seen: Record<string, string>;
    note: string | null;
    executor: string | null;
    /** tổng thời gian đã đo, số test case có đo */
    duration: { seconds: number; measured: number };
    retest_of: RunRef | null;
};

/** Một dòng trong hàng đợi của lần chạy */
export type ResultRow = {
    id: number;
    key: string;
    title: string | null;
    priority: Level | null;
    result: Outcome | null;
    assignee: Member | null;
    deprecated: boolean;
};

export type RunBug = {
    id: number;
    number: number;
    key: string;
    title: string | null;
    status: TicketStatus;
    status_info: StatusInfo | null;
    severity: Severity | null;
    closed: boolean;
    /** mở từ chính kết quả này */
    from_here: boolean;
};

export type CaseRun = {
    run: number;
    key: string;
    name: string | null;
    result: Outcome;
    failed_step: string | null;
    executed_at: string | null;
};

/** Test case đang mở trong lần chạy */
export type RunItem = {
    id: number;
    key: string;
    title: string | null;
    priority: Level | null;
    deprecated: boolean;
    pre_condition: string | null;
    steps: string | null;
    test_data: string | null;
    expected_result: string | null;
    requirements: string[];
    tags: string[];
    trashed: boolean;
    /** Phần còn lại của form sửa test case; null khi không được sửa */
    edit:
        | (Omit<
              EditableCase,
              | 'key'
              | 'title'
              | 'pre_condition'
              | 'steps'
              | 'test_data'
              | 'expected_result'
              | 'priority'
              | 'tags'
          > & { module: string })
        | null;
    /** Điền sẵn khi mở bug từ kết quả này: theo module và mặc định của dự án */
    bug_defaults: { assignee_id: number | null; priority: string | null };
    changed_since: boolean;
    result: Outcome | null;
    failed_step: string | null;
    actual: string | null;
    note: string | null;
    step_results: Record<string, 'pass' | 'fail'> | null;
    agent: string | null;
    source: string;
    executed_by: string | null;
    executed_at: string | null;
    /** giây của lần chấm này; null là chưa đo */
    duration: number | null;
    assignee: Member | null;
    attachments: TicketAttachment[];
    bugs: RunBug[];
    history: CaseRun[];
    /** Lần giao AI gần nhất cho mục này không ra kết quả */
    failed_job: { key: string; error: string | null } | null;
    can: { create_bug: boolean; retest: boolean };
};

/** Dữ liệu cho form sửa test case mở ngay ở trang Chạy test */
export type CaseOptions = {
    tags: string[];
};

/** Job AI đang chờ hoặc đang chạy trên lần chạy; pending: các mục còn phải chạy */
export type RunJob = {
    number: number;
    key: string;
    status: 'queued' | 'running';
    agent: string;
    runner: string;
    runner_state: 'new' | 'online' | 'offline' | 'revoked';
    pending: number[];
};

/** Phần riêng của ticket Bug */
export type BugInfo = {
    severity: Severity | null;
    resolution: Resolution | null;
    platform: Platform | null;
    environment: string | null;
    build: string | null;
    steps: string | null;
    expected: string | null;
    actual: string | null;
    found_on: string | null;
    test_case: {
        id: number;
        key: string;
        title: string | null;
        requirements: string[];
    } | null;
    run: RunRef | null;
    evidence: TicketAttachment[];
    confirmed_by: string | null;
    confirmed_at: string | null;
    can_retest: boolean;
    can_reject: boolean;
    can_resolve: boolean;
    retests: {
        id: number;
        result: RetestResult;
        build: string | null;
        note: string | null;
        date: string;
        by: string | null;
        agent: string | null;
        run: RunRef | null;
    }[];
};
