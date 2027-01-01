import type { AutomationValue, Level, Platform } from '@/types/asset';
import type { RunStats } from '@/types/run';
import type { TicketAttachment } from '@/types/ticket';

export type AutomationOutcome = 'pass' | 'fail' | 'skipped';
export type AutomationKind = 'automated' | 'planned' | 'manual';
export type AutomationStats = RunStats & { flaky: number; unlinked: number };

export type AutomationRun = {
    /** Dấu vết các ô của form sửa; chỉ có ở trang của lần chạy */
    seen?: Record<string, string>;
    id: number;
    number: number;
    key: string;
    external_code: string | null;
    name: string;
    platform: Platform | null;
    format: 'junit' | 'playwright' | 'allure';
    branch: string | null;
    commit: string | null;
    build: string | null;
    environment: string | null;
    device: string | null;
    ci_url: string | null;
    report_url: string | null;
    report_size: number | null;
    has_report: boolean;
    /** Đã có report nhưng quá hạn giữ, file bị dọn */
    report_pruned: boolean;
    milestone: { id: number; slug: string; name: string } | null;
    duration_ms: number;
    source: 'web' | 'api' | 'github' | 'gitlab';
    creator: string | null;
    started_at: string;
};

export type AutomationResult = {
    id: number;
    key: string | null;
    title: string;
    file: string | null;
    variant: string | null;
    /** Bộ dữ liệu: "Vai trò: admin" */
    params: string | null;
    result: AutomationOutcome;
    /** failed: assert sai; broken: script gãy (hết giờ, không tìm thấy phần tử) */
    failure_type: 'failed' | 'broken' | null;
    retries: number;
    is_flaky: boolean;
    duration_ms: number;
    error: string | null;
    step: string | null;
    trace: string | null;
    /** Dòng mã làm test hỏng; code trống khi chỉ biết file và số dòng */
    point: {
        path: string;
        line: number;
        url: string | null;
        code: { line: number; text: string; bad: boolean }[];
    } | null;
    /** Để điền sẵn khi mở bug từ test hỏng */
    case: {
        id: number;
        /** Priority và người nhận điền sẵn cho bug mở từ kết quả này */
        priority: string | null;
        assignee_id: number | null;
        steps: string | null;
        expected: string | null;
    } | null;
    /** Bug đang mở của test case này */
    bugs: { number: number; key: string; title: string }[];
    /** Ảnh, video, log script đính vào lần hỏng */
    evidence: TicketAttachment[];
    known: boolean;
    scenario: string | null;
    deprecated: boolean;
};

export type AutomationState = {
    last: AutomationOutcome;
    flaky: boolean;
    flips: number;
    runs: number;
    pass: number;
    run: number;
    at: string;
    history: { run: number; result: AutomationOutcome; flaky: boolean }[];
};

export type AutomationCase = {
    id: number;
    key: string;
    title: string | null;
    priority: Level | null;
    automation: AutomationValue | null;
    platform: Platform;
    module: string;
    deprecated: boolean;
    kind: AutomationKind;
    state: AutomationState | null;
};
