import type { Platform } from '@/types/asset';
import type { RunStats } from '@/types/run';
import type { ImportStats } from '@/types/import';

export const JOB_STATUSES = [
    'queued',
    'running',
    'done',
    'failed',
    'cancelled',
] as const;

export type JobStatus = (typeof JOB_STATUSES)[number];

export type RunnerState = 'new' | 'online' | 'offline' | 'revoked';

export type RunnerOption = {
    id: number;
    name: string;
    owner: string;
    mine: boolean;
    shared: boolean;
    state: RunnerState;
    /** agent runner tìm thấy trên máy */
    agents: { id: string; version: string | null }[];
    workflows: string[];
    /** thiết bị mobile khai trong capabilities.json */
    devices: string[];
};

export type RunnerRow = RunnerOption & {
    os: string | null;
    host: string | null;
    version: string | null;
    last_seen_at: string | null;
    expires_at: string | null;
    active_jobs: number;
    jobs: number;
    can: { edit: boolean; revoke: boolean };
};

export type Job = {
    id: number;
    number: number;
    key: string;
    status: JobStatus;
    error: string | null;
    workflow: string;
    agent: string;
    model: string | null;
    runner: string;
    creator: string | null;
    /** null: mục của job đã bị xoá */
    target: {
        type: 'run' | 'bug' | 'module';
        key: string;
        name: string | null;
        platform: Platform | null;
        /** TC ID khi job chỉ chạy đúng một test case */
        case?: string | null;
    } | null;
    created_at: string | null;
    started_at: string | null;
    finished_at: string | null;
};

export type JobDetail = Job & {
    options: Record<string, string>;
    timeout_minutes: number;
    message: string | null;
    summary: string | null;
    usage: {
        turns?: number;
        input_tokens?: number;
        output_tokens?: number;
        cost_usd?: number;
    } | null;
    /** đã bấm dừng, chờ runner dừng agent */
    cancelling: boolean;
    cancelled_by: string | null;
    runner_state: RunnerState;
    /** job chạy các mục được chọn: tổng số và số còn lại */
    picks: { total: number; left: number } | null;
    can: { cancel: boolean; again: boolean };
};

export type JobEvent = {
    seq: number;
    type: 'info' | 'text' | 'tool' | 'error';
    text: string;
    at: string | null;
};

export type JobFeed = {
    job: JobDetail;
    stats: RunStats | null;
    events: JobEvent[];
    more: boolean;
};

export type AgentSummary = {
    agent: string;
    batches: number;
    last_at: string;
    /** loại mục => số mục đã ghi */
    written: Record<string, number>;
    blocked: number;
    reverted: number;
};

export type AgentBatch = {
    code: string;
    kind: string;
    source: 'api' | 'mcp';
    status: string;
    agent: string | null;
    model: string | null;
    user: string | null;
    token: string | null;
    job: number | null;
    stats: ImportStats;
    created_at: string | null;
    items: { type: string; key: string; result: string }[];
    more: number;
};
