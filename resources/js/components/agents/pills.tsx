import {
    Ban,
    CircleCheck,
    CircleX,
    Clock,
    LoaderCircle,
    Plug,
    PlugZap,
    Unplug,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { AGENTS } from '@/components/agent-setup';
import { useT } from '@/lib/i18n';
import type { Job, JobStatus, RunnerAgent, RunnerState } from '@/types/job';

/** Tên hiển thị của agent; agent lạ thì giữ nguyên mã */
export const agentName = (id: string): string =>
    AGENTS.find(([value]) => value === id)?.[1] ?? id;

/** Mã chữ nói agent đang dùng tài khoản kiểu nào; null khi runner không báo */
export const accountLabel = (agent: RunnerAgent): string | null =>
    agent.logged_in === false
        ? 'runners.account.none'
        : agent.auth
          ? `runners.account.${agent.auth}`
          : null;

/** Trang của mục job đang làm: lần chạy, bug, hoặc test case của module */
export const targetUrl = (
    project: string,
    { type, key, platform, case: tc }: NonNullable<Job['target']>,
): string =>
    `/projects/${project}/${
        type === 'run'
            ? `run/${key}${tc ? `?open=${tc}` : ''}`
            : type === 'bug'
              ? `ticket/${key}`
              : `test-cases?module=${key}&platform=${platform ?? ''}`
    }`;

const JOB: Record<JobStatus, [pill: string, icon: LucideIcon]> = {
    queued: ['pill-amber', Clock],
    running: ['pill-blue', LoaderCircle],
    done: ['pill-green', CircleCheck],
    failed: ['pill-red', CircleX],
    cancelled: ['', Ban],
};

export function JobStatusPill({
    status,
    cancelling = false,
}: {
    status: JobStatus;
    cancelling?: boolean;
}) {
    const t = useT();
    const [pill, Icon] = JOB[status];

    return (
        <span className={`pill pill-no-dot ${pill}`}>
            <Icon
                className={`size-4 shrink-0 ${status === 'running' ? 'motion-safe:animate-spin' : ''}`}
                aria-hidden="true"
            />
            {t(cancelling ? 'jobs.cancelling' : `jobs.status.${status}`)}
        </span>
    );
}

const RUNNER: Record<RunnerState, [pill: string, icon: LucideIcon]> = {
    new: ['pill-amber', Plug],
    online: ['pill-green', PlugZap],
    offline: ['', Unplug],
    revoked: ['pill-red', Ban],
};

export function RunnerStatePill({ state }: { state: RunnerState }) {
    const t = useT();
    const [pill, Icon] = RUNNER[state];

    return (
        <span className={`pill pill-no-dot ${pill}`}>
            <Icon className="size-4 shrink-0" aria-hidden="true" />
            {t(`runners.state.${state}`)}
        </span>
    );
}
