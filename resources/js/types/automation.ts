import type { AutomationValue, Level, Platform } from '@/types/asset';
import type { RunStats } from '@/types/run';

export type AutomationOutcome = 'pass' | 'fail' | 'skipped';
export type AutomationKind = 'automated' | 'planned' | 'manual';
export type AutomationStats = RunStats & { flaky: number; unlinked: number };

export type AutomationRun = {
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
    ci_url: string | null;
    duration_ms: number;
    source: 'web' | 'api';
    creator: string | null;
    started_at: string;
};

export type AutomationResult = {
    id: number;
    key: string | null;
    title: string;
    file: string | null;
    variant: string | null;
    result: AutomationOutcome;
    retries: number;
    is_flaky: boolean;
    duration_ms: number;
    error: string | null;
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
