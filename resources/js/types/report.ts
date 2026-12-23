import type { Platform, RequirementStatus } from '@/types/asset';
import type { Outcome, RunStats, Severity } from '@/types/run';

export const COVERAGES = [
    'none',
    'checklist',
    'manual',
    'partial',
    'automated',
    'excluded',
] as const;
export type Coverage = (typeof COVERAGES)[number];

/** Bốn chỉ số requirement (đợt 5): có test case, mọi test case đã duyệt, đã chạy, đạt */
export const METRICS = ['tested', 'reviewed', 'executed', 'passed'] as const;
export type Metric = (typeof METRICS)[number];

export type CoverageSummary = {
    coverage: Record<Coverage, number>;
    /** Requirement trong phạm vi: đã trừ phần loại trừ */
    in_scope: number;
    metrics: Record<Metric, number>;
    covered: number;
    platforms: { total: number; covered: number; gaps: number };
    cases: number;
    automated: number;
    results: RunStats;
};

export type MatrixRow = {
    id: number;
    key: string;
    title: string | null;
    status: RequirementStatus;
    platforms: Platform[];
    story: {
        number: number;
        key: string;
        code: string | null;
        title: string | null;
    } | null;
    epic: { number: number; key: string; title: string | null } | null;
    coverage: Coverage;
    metrics: Record<Metric, boolean>;
    checklist_items: number;
    test_cases: {
        key: string;
        platform: Platform;
        result: Outcome | null;
        automated: boolean;
        flaky: boolean;
        bugs: number;
    }[];
    open_bugs: { number: number; key: string; severity: Severity | null }[];
};

export type RiskFactor = 'C' | 'D' | 'I' | 'G' | 'B';
export type RiskUnit = {
    module: { prefix: string; name: string };
    platform: Platform;
    factors: Record<RiskFactor, number>;
    score: number;
    level: 'high' | 'medium' | 'low';
    /** Lên mức cao vì còn lỗi Critical hoặc chưa có test case, dù điểm thấp hơn ngưỡng */
    forced: boolean;
    no_data: boolean;
    changed: { key: string; kind: string; uncovered: boolean }[];
    facts: Record<
        | 'changes'
        | 'removed'
        | 'uncovered'
        | 'bugs'
        | 'points'
        | 'critical'
        | 'fail_rate'
        | 'shaky'
        | 'cases'
        | 'ran'
        | 'serious',
        number
    >;
};

export type TrendReport = {
    total: number;
    open: number;
    enough: boolean;
    months_with_bugs: number;
    months: { month: string; found: number; closed: number }[];
    modules: {
        prefix: string | null;
        name: string | null;
        total: number;
        open: number;
        points: number;
        severity: Partial<Record<Severity, number>>;
        old: number;
        not_fixed: number;
    }[];
    clusters: {
        key: string;
        title: string | null;
        bugs: { number: number; key: string; title: string; open: boolean }[];
    }[];
    cases: {
        key: string;
        title: string | null;
        module: string;
        platform: Platform;
        kind: 'new_fail' | 'repeated' | 'flip' | 'fail_once' | 'blocked';
        /** cũ trước, mới nhất sau */
        results: { run: number; result: Outcome }[];
        bugs: { number: number; key: string }[];
    }[];
};
