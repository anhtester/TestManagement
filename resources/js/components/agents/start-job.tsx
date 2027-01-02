import { Link, router } from '@inertiajs/react';
import { Bot, CircleAlert, ListPlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { platformIcon } from '@/components/asset-pills';
import { accountLabel, agentName } from '@/components/agents/pills';
import TokenField from '@/components/assets/token-field';
import CodeText from '@/components/code-text';
import ExternalLink from '@/components/external-link';
import InputError from '@/components/input-error';
import LoadState from '@/components/load-state';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useStored } from '@/hooks/use-stored';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cleanSuggestions } from '@/lib/run-configs';
import type { Platform } from '@/types/asset';
import type { RunnerMode, RunnerOption } from '@/types/job';

/** Trang cài chính thức của từng agent */
const AGENT_DOWNLOADS = [
    ['Claude Code', 'https://code.claude.com/docs/en/setup'],
    ['Codex', 'https://developers.openai.com/codex/cli'],
    ['Antigravity', 'https://antigravity.google/download'],
];

type Options = {
    runners: RunnerOption[];
    /** agent => model chọn được */
    agents: Record<string, string[]>;
    workflows: Record<
        string,
        {
            target: 'run' | 'bug' | 'module';
            platforms: Platform[];
            options: Record<string, string[]>;
        }
    >;
    timeouts: number[];
    mode: RunnerMode;
    /** Chỉ có ở hộp chạy nhanh: người này có giao job được không, môi trường gợi ý */
    can_run_jobs?: boolean;
    environments?: string[];
};

/** Chưa nằm trong lần chạy nào: hệ thống tạo lần chạy trước rồi mới giao */
const isQuick = (target: JobTarget) =>
    'test_cases' in target || 'suite' in target;

const DEFAULT_TIMEOUT = 120;

/** Chạy một test case: nửa giờ là quá đủ, treo thì dừng sớm */
const ONE_TIMEOUT = 30;

const isOne = (target: JobTarget) =>
    ('run' in target && target.result !== undefined) ||
    ('test_cases' in target && target.test_cases.length === 1);

/** Lựa chọn của lần giao trước trên trình duyệt này: chạy từng test case thì khỏi chọn lại agent, model mỗi lần */
function remembered(value: unknown): Record<string, unknown> {
    return typeof value === 'object' && value !== null
        ? (value as Record<string, unknown>)
        : {};
}

/** Phạm vi chạy trong một lần chạy */
export type JobScope = 'untested' | 'failed' | 'all';

/**
 * Giao cái gì: một lần chạy (cả bộ hoặc đúng một mục), một bug, test case của một module trên một nền tảng, hoặc test case /
 * bộ test chưa nằm trong lần chạy nào (hệ thống tự tạo lần chạy)
 */
export type JobTarget =
    | { run: number; result?: number }
    | { test_cases: string[] }
    | { suite: number }
    | { bug: number }
    | { module: string; platform: Platform | '' };

function StartForm({
    project,
    target,
    workflow,
    options,
    scopes,
    environments,
    byHand,
    submitLabel,
    onClose,
    onStarted,
}: {
    project: string;
    target: JobTarget;
    workflow: string;
    options: Options;
    /** Chạy cả bộ: phạm vi nào có bao nhiêu test case */
    scopes?: Record<JobScope, number>;
    environments?: string[];
    /** Nút chỉ tạo lần chạy, đặt ở đầu hàng nút */
    byHand?: React.ReactNode;
    submitLabel: string;
    onClose: () => void;
    onStarted?: () => void;
}) {
    const t = useT();
    const locale = useLocale();
    const [stored, store] = useStored(`job-${workflow}`);
    const last = remembered(stored);
    const lastOptions = remembered(last.options);
    const ranges = scopes
        ? (['untested', 'failed', 'all'] as const).filter((s) => scopes[s] > 0)
        : [];
    const [scope, setScope] = useState<JobScope | undefined>(ranges[0]);
    // ưu tiên máy đang mở
    const [runnerId, setRunnerId] = useState(
        (
            options.runners.find((r) => r.state === 'online') ??
            options.runners[0]
        ).id,
    );
    const runner =
        options.runners.find((r) => r.id === runnerId) ?? options.runners[0];
    const [picked, setPicked] = useState(
        typeof last.agent === 'string' ? last.agent : '',
    );
    const agent =
        runner.agents.find((a) => a.id === picked)?.id ??
        runner.agents[0]?.id ??
        '';
    const [model, setModel] = useState(
        typeof last.model === 'string' ? last.model : '',
    );
    const models = options.agents[agent] ?? [];
    const choices = options.workflows[workflow].options;
    const [values, setValues] = useState<Record<string, string>>(
        Object.fromEntries(
            Object.entries(choices).map(([name, list]) => [
                name,
                list.find((v) => v === lastOptions[name]) ?? list[0],
            ]),
        ),
    );
    const [onLimit, setOnLimit] = useState(
        last.onLimit === 'stop' ? 'stop' : 'next',
    );
    const [timeout, setTimeoutMinutes] = useState(
        String(isOne(target) ? ONE_TIMEOUT : DEFAULT_TIMEOUT),
    );
    const { platforms } = options.workflows[workflow];
    const [platform, setPlatform] = useState(
        ('platform' in target && target.platform) || platforms[0],
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const note =
        runner.state === 'new'
            ? 'jobs.runner_new_note'
            : runner.agents.length === 0
              ? 'jobs.no_agent_note'
              : runner.state === 'offline'
                ? 'jobs.runner_offline_note'
                : null;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            `/projects/${project}/${isQuick(target) ? 'runs/quick' : 'jobs'}`,
            {
                ...target,
                ...(isQuick(target) ? { ai: true, environments } : {}),
                ...('module' in target ? { platform } : {}),
                ...(scope ? { cases: scope } : {}),
                workflow,
                runner_id: runner.id,
                agent,
                model: models.includes(model) ? model : null,
                timeout_minutes: Number(timeout),
                options: values,
                on_limit: onLimit,
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onSuccess: () => {
                    store({ agent, model, options: values, onLimit });
                    onClose();
                    onStarted?.();
                },
                onError: setErrors,
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <form noValidate className="grid gap-5" onSubmit={submit}>
            {scopes && scope && (
                <div className="field">
                    <Label htmlFor="job-scope">{t('jobs.scope')}</Label>
                    <Combobox
                        id="job-scope"
                        value={scope}
                        onChange={(value) => setScope(value as JobScope)}
                        options={ranges.map((value) => ({
                            value,
                            label: t(`jobs.scope.${value}`, {
                                count: formatNumber(scopes[value], locale),
                            }),
                        }))}
                    />
                </div>
            )}
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <div className="field">
                    <Label htmlFor="job-runner">{t('jobs.runner')}</Label>
                    <Combobox
                        id="job-runner"
                        searchable={options.runners.length > 5}
                        value={String(runner.id)}
                        onChange={(id) => setRunnerId(Number(id))}
                        options={options.runners.map((r) => ({
                            value: String(r.id),
                            label: `${r.name} · ${t(`runners.state.${r.state}`)}`,
                        }))}
                    />
                    <InputError message={errors.runner_id} />
                </div>
                <div className="field">
                    <Label htmlFor="job-agent">{t('jobs.agent')}</Label>
                    <Combobox
                        id="job-agent"
                        value={agent}
                        placeholder="-"
                        onChange={(value) => {
                            setPicked(value);
                            setModel('');
                        }}
                        options={runner.agents.map((a) => {
                            const account = accountLabel(a);

                            return {
                                value: a.id,
                                label: [agentName(a.id), account && t(account)]
                                    .filter(Boolean)
                                    .join(' · '),
                            };
                        })}
                    />
                    <InputError message={errors.agent} />
                </div>
                {note && (
                    <p className="callout callout-amber sm:col-span-2">
                        <CircleAlert className="i" aria-hidden="true" />
                        <span>
                            <CodeText text={t(note)} />
                            {note === 'jobs.no_agent_note' && (
                                <span className="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                                    {AGENT_DOWNLOADS.map(([name, href]) => (
                                        <ExternalLink key={name} href={href}>
                                            {name}
                                        </ExternalLink>
                                    ))}
                                </span>
                            )}
                        </span>
                    </p>
                )}
                {'module' in target && (
                    <div className="field">
                        <Label htmlFor="job-platform">
                            {t('jobs.platform')}
                        </Label>
                        <Combobox
                            id="job-platform"
                            value={platform}
                            onChange={(value) => setPlatform(value as Platform)}
                            options={platforms.map((value) => ({
                                value,
                                label: t(`assets.platform.${value}`),
                                icon: platformIcon(value),
                            }))}
                        />
                    </div>
                )}
                {models.length > 0 && (
                    <div className="field">
                        <Label htmlFor="job-model">{t('jobs.model')}</Label>
                        <Combobox
                            id="job-model"
                            value={model}
                            onChange={setModel}
                            options={[
                                { value: '', label: t('jobs.model_default') },
                                ...models.map((m) => ({ value: m, label: m })),
                            ]}
                        />
                        <InputError message={errors.model} />
                    </div>
                )}
                <div className="field">
                    <Label htmlFor="job-timeout">{t('jobs.timeout')}</Label>
                    <Combobox
                        id="job-timeout"
                        value={timeout}
                        onChange={setTimeoutMinutes}
                        options={options.timeouts.map((m) => ({
                            value: String(m),
                            label: t('jobs.minutes', { count: m }),
                        }))}
                    />
                    <InputError message={errors.timeout_minutes} />
                </div>
            </div>
            {Object.entries(choices).map(([name, list]) => (
                <div key={name} className="field">
                    <Label htmlFor={`job-${name}`}>
                        {t(`jobs.option.${name}`)}
                    </Label>
                    <Combobox
                        id={`job-${name}`}
                        value={values[name]}
                        onChange={(value) =>
                            setValues((v) => ({ ...v, [name]: value }))
                        }
                        options={list.map((value) => ({
                            value,
                            label: t(`jobs.option.${name}.${value}`),
                        }))}
                    />
                </div>
            ))}
            <div className="field">
                <Label htmlFor="job-on-limit">{t('jobs.on_limit')}</Label>
                <Combobox
                    id="job-on-limit"
                    value={onLimit}
                    onChange={setOnLimit}
                    options={['next', 'stop'].map((value) => ({
                        value,
                        label: t(`jobs.on_limit.${value}`),
                    }))}
                />
                {onLimit === 'next' && (
                    <p className="help">{t('jobs.on_limit_help')}</p>
                )}
            </div>
            <InputError
                message={
                    errors.workflow ??
                    errors.options ??
                    errors.cases ??
                    errors.test_cases ??
                    errors.configs ??
                    errors.environments ??
                    errors.environment ??
                    errors.secret
                }
            />
            <DialogFooter className="gap-2">
                {byHand}
                <Button type="button" variant="neutral" onClick={onClose}>
                    {t('common.cancel')}
                </Button>
                <Button
                    type="submit"
                    data-test="submit-job"
                    disabled={busy || agent === ''}
                >
                    <Bot />
                    {submitLabel}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Phần riêng của hộp chạy nhanh: chọn môi trường; chỉ tạo lần chạy để tự chấm */
function QuickForm({
    project,
    target,
    options,
    children,
    onStarted,
}: {
    project: string;
    target: JobTarget;
    options: Options;
    children: (
        environments: string[],
        byHand: React.ReactNode,
    ) => React.ReactNode;
    onStarted?: () => void;
}) {
    const t = useT();
    const [environments, setEnvironments] = useState<string[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    return (
        <>
            <div className="field">
                <Label htmlFor="job-environments">
                    {t('jobs.environments')}
                </Label>
                <TokenField
                    id="job-environments"
                    value={environments}
                    complete={/\S/}
                    suggestions={cleanSuggestions(
                        'environment',
                        options.environments ?? [],
                    ).map((value) => ({ value }))}
                    placeholder={t('runs.environment_placeholder')}
                    onChange={setEnvironments}
                />
                <p className="help">
                    <CodeText text={t('jobs.environments_help')} />
                </p>
                <InputError
                    message={
                        errors.configs ??
                        errors.workflow ??
                        errors.environment ??
                        errors.secret ??
                        errors.environments
                    }
                />
            </div>
            {children(
                environments,
                <Button
                    type="button"
                    variant="ghost"
                    className="sm:mr-auto"
                    disabled={busy}
                    data-test="quick-by-hand"
                    onClick={() =>
                        router.post(
                            `/projects/${project}/runs/quick`,
                            { ...target, environments },
                            {
                                onStart: () => setBusy(true),
                                onFinish: () => setBusy(false),
                                onError: setErrors,
                                onSuccess: () => onStarted?.(),
                            },
                        )
                    }
                >
                    <ListPlus />
                    {t('jobs.by_hand')}
                </Button>,
            )}
        </>
    );
}

function Loader({
    project,
    quick,
    children,
}: {
    project: string;
    quick: boolean;
    children: (options: Options) => React.ReactNode;
}) {
    const t = useT();
    const [options, setOptions] = useState<Options | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const abort = new AbortController();

        fetch(`/projects/${project}/${quick ? 'runs/quick' : 'jobs/options'}`, {
            headers: { Accept: 'application/json' },
            signal: abort.signal,
        })
            .then((res) =>
                res.ok ? res.json() : Promise.reject(new Error(res.statusText)),
            )
            .then((body: Options) => setOptions(body))
            .catch(() => {
                if (!abort.signal.aborted) {
                    setFailed(true);
                }
            });

        return () => abort.abort();
    }, [project, quick, attempt]);

    return options === null ? (
        <LoadState
            failed={failed}
            error={t('jobs.load_failed')}
            onRetry={() => {
                setFailed(false);
                setAttempt((n) => n + 1);
            }}
        />
    ) : (
        children(options)
    );
}

/** Hộp giao một việc cho agent: chạy test, retest bug, review test case */
export default function StartJob({
    project,
    target,
    name,
    help,
    label,
    variant,
    size,
    workflow,
    scopes,
    test = 'start-job',
    onStarted,
}: {
    project: string;
    target: JobTarget;
    /** mã hiện ở tiêu đề hộp */
    name: string;
    help: string;
    label?: string;
    variant?: 'outline' | 'neutral';
    size?: 'sm';
    workflow: string;
    scopes?: Record<JobScope, number>;
    test?: string;
    onStarted?: () => void;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    // chạy test case thì nói thẳng là chạy; retest bug, review thì là giao việc
    const runs = !('bug' in target) && !('module' in target);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button data-test={test} variant={variant} size={size}>
                    <Bot />
                    {label ?? t(runs ? 'jobs.start' : 'jobs.give')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                <DialogTitle>
                    {t(runs ? 'jobs.start_title' : 'jobs.give_title', {
                        key: name,
                    })}
                </DialogTitle>
                <DialogDescription>{help}</DialogDescription>
                <Loader project={project} quick={isQuick(target)}>
                    {(options) => {
                        const form = (
                            environments?: string[],
                            byHand?: React.ReactNode,
                        ) =>
                            options.can_run_jobs === false ? (
                                <DialogFooter>{byHand}</DialogFooter>
                            ) : options.runners.length === 0 ? (
                                <>
                                    <div className="empty">
                                        <strong className="text-[var(--text)]">
                                            {t(
                                                options.mode === 'shared'
                                                    ? 'jobs.no_shared_runner'
                                                    : 'jobs.no_runner',
                                            )}
                                        </strong>
                                        <span>
                                            {t(
                                                options.mode === 'shared'
                                                    ? 'jobs.no_shared_runner_help'
                                                    : 'jobs.no_runner_help',
                                            )}
                                        </span>
                                        <Button asChild>
                                            <Link
                                                href={`/projects/${project}/jobs/runners`}
                                            >
                                                {t('runners.add')}
                                            </Link>
                                        </Button>
                                    </div>
                                    {byHand && (
                                        <DialogFooter>{byHand}</DialogFooter>
                                    )}
                                </>
                            ) : (
                                <StartForm
                                    project={project}
                                    target={target}
                                    workflow={workflow}
                                    options={options}
                                    scopes={scopes}
                                    environments={environments}
                                    byHand={byHand}
                                    submitLabel={t(
                                        runs ? 'jobs.start' : 'jobs.give',
                                    )}
                                    onStarted={onStarted}
                                    onClose={() => setOpen(false)}
                                />
                            );

                        return isQuick(target) ? (
                            <QuickForm
                                project={project}
                                target={target}
                                options={options}
                                onStarted={onStarted}
                            >
                                {form}
                            </QuickForm>
                        ) : (
                            form()
                        );
                    }}
                </Loader>
            </DialogContent>
        </Dialog>
    );
}
