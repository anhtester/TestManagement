import { Link, router } from '@inertiajs/react';
import { Bot, CircleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { agentName } from '@/components/agents/pills';
import CodeText from '@/components/code-text';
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
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import type { RunnerOption } from '@/types/job';

type Options = {
    runners: RunnerOption[];
    /** agent => model chọn được */
    agents: Record<string, string[]>;
    workflows: Record<
        string,
        { platforms: string[]; options: Record<string, string[]> }
    >;
    timeouts: number[];
};

const DEFAULT_TIMEOUT = 120;

function StartForm({
    project,
    run,
    workflow,
    options,
    onClose,
}: {
    project: string;
    run: number;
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
                run,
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
                        placeholder="—"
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
                        </span>
                    </p>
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

/** Giao phần chưa chạy của một lần chạy test cho agent */
export default function StartJob({
    project,
    run,
    untested,
    workflow,
}: {
    project: string;
    run: { number: number; key: string };
    untested: number;
    workflow: string;
}) {
    const t = useT();
    const locale = useLocale();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button data-test="start-job">
                    <Bot />
                    {t('jobs.start')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                <DialogTitle>
                    {t('jobs.start_title', { key: run.key })}
                </DialogTitle>
                <DialogDescription>
                    {t('jobs.start_help', {
                        count: formatNumber(untested, locale),
                    })}
                </DialogDescription>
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
                                run={run.number}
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
