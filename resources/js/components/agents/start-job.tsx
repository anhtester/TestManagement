import { Link, router } from '@inertiajs/react';
import { Bot, CircleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { platformIcon } from '@/components/asset-pills';
import { agentName } from '@/components/agents/pills';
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
import { useT } from '@/lib/i18n';
import type { Platform } from '@/types/asset';
import type { RunnerOption } from '@/types/job';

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
};

const DEFAULT_TIMEOUT = 120;

/** Giao cái gì: một lần chạy, một bug, hoặc test case của một module trên một nền tảng */
export type JobTarget =
    | { run: number }
    | { bug: number }
    | { module: string; platform: Platform | '' };

function StartForm({
    project,
    target,
    workflow,
    options,
    onClose,
}: {
    project: string;
    target: JobTarget;
    workflow: string;
    options: Options;
    onClose: () => void;
}) {
    const t = useT();
    // ưu tiên máy đang mở
    const [runnerId, setRunnerId] = useState(
        (
            options.runners.find((r) => r.state === 'online') ??
            options.runners[0]
        ).id,
    );
    const runner =
        options.runners.find((r) => r.id === runnerId) ?? options.runners[0];
    const [picked, setPicked] = useState('');
    const agent =
        runner.agents.find((a) => a.id === picked)?.id ??
        runner.agents[0]?.id ??
        '';
    const [model, setModel] = useState('');
    const models = options.agents[agent] ?? [];
    const choices = options.workflows[workflow].options;
    const [values, setValues] = useState<Record<string, string>>(
        Object.fromEntries(
            Object.entries(choices).map(([name, list]) => [name, list[0]]),
        ),
    );
    const [timeout, setTimeoutMinutes] = useState(String(DEFAULT_TIMEOUT));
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
            `/projects/${project}/jobs`,
            {
                ...target,
                ...('module' in target ? { platform } : {}),
                workflow,
                runner_id: runner.id,
                agent,
                model: models.includes(model) ? model : null,
                timeout_minutes: Number(timeout),
                options: values,
            },
            {
                onStart: () => setBusy(true),
                onError: setErrors,
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <form noValidate className="grid gap-5" onSubmit={submit}>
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
                        options={runner.agents.map((a) => ({
                            value: a.id,
                            label: agentName(a.id),
                        }))}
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
            <InputError message={errors.workflow ?? errors.options} />
            <DialogFooter className="gap-2">
                <Button type="button" variant="neutral" onClick={onClose}>
                    {t('common.cancel')}
                </Button>
                <Button
                    type="submit"
                    data-test="submit-job"
                    disabled={busy || agent === ''}
                >
                    <Bot />
                    {t('jobs.start')}
                </Button>
            </DialogFooter>
        </form>
    );
}

function Loader({
    project,
    children,
}: {
    project: string;
    children: (options: Options) => React.ReactNode;
}) {
    const t = useT();
    const [options, setOptions] = useState<Options | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const abort = new AbortController();

        fetch(`/projects/${project}/jobs/options`, {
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
    }, [project, attempt]);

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
}) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button data-test="start-job" variant={variant} size={size}>
                    <Bot />
                    {label ?? t('jobs.start')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                <DialogTitle>
                    {t('jobs.start_title', { key: name })}
                </DialogTitle>
                <DialogDescription>{help}</DialogDescription>
                <Loader project={project}>
                    {(options) =>
                        options.runners.length === 0 ? (
                            <div className="empty">
                                <strong className="text-[var(--text)]">
                                    {t('jobs.no_runner')}
                                </strong>
                                <span>{t('jobs.no_runner_help')}</span>
                                <Button asChild>
                                    <Link
                                        href={`/projects/${project}/jobs/runners`}
                                    >
                                        {t('runners.add')}
                                    </Link>
                                </Button>
                            </div>
                        ) : (
                            <StartForm
                                project={project}
                                target={target}
                                workflow={workflow}
                                options={options}
                                onClose={() => setOpen(false)}
                            />
                        )
                    }
                </Loader>
            </DialogContent>
        </Dialog>
    );
}
