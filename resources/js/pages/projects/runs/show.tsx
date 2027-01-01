import Related from '@/components/related';
import type { RelatedGroup } from '@/components/related';
import {
    Head,
    Link,
    router,
    useForm,
    usePage,
    usePoll,
} from '@inertiajs/react';
import {
    Bot,
    CircleCheck,
    CirclePlay,
    Copy,
    Download,
    GitCompareArrows,
    History,
    Images,
    ListPlus,
    Pencil,
    RotateCcw,
    Search,
    Trash2,
    UserRound,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import CopyKey from '@/components/copy-key';
import { JobStatusPill } from '@/components/agents/pills';
import StartJob from '@/components/agents/start-job';
import { Fact } from '@/components/asset-browser';
import { PlatformLabel } from '@/components/asset-pills';
import ConfirmDialog from '@/components/confirm-dialog';
import { FoldHead, useFold } from '@/components/fold';
import type { Fold } from '@/components/fold';
import { HistoryList } from '@/components/history-list';
import LoadState from '@/components/load-state';
import Markdown from '@/components/markdown';
import { kindName, parseDevice } from '@/lib/device';
import CasePicker from '@/components/runs/case-picker';
import { BulkEvidence } from '@/components/runs/evidence';
import {
    AgentPill,
    OutcomeIcon,
    OutcomeLegend,
    ResultBar,
    RunStatusPill,
} from '@/components/runs/pills';
import MilestoneSelect from '@/components/plans/milestone-select';
import RunFields from '@/components/runs/run-fields';
import type { RunValues } from '@/components/runs/run-fields';
import RunItemPanel from '@/components/runs/run-item';
import SecretWarning from '@/components/tickets/secret-warning';
import InputError from '@/components/input-error';
import MoreMenu from '@/components/more-menu';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useDownload } from '@/hooks/use-download';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import ProjectLayout from '@/layouts/project-layout';
import { editMarks } from '@/lib/changed-fields';
import { formatDateTime } from '@/lib/audit';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { holdPolls } from '@/lib/live-poll';
import { personOption } from '@/lib/people';
import { matches } from '@/lib/search';
import { cn } from '@/lib/utils';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';
import { OUTCOMES } from '@/types/run';
import type {
    CaseOptions,
    Outcome,
    ResultRow,
    RunDetail,
    RunItem,
    RunJob,
    RunStats,
} from '@/types/run';
import type { MilestoneRef } from '@/types/plan';
import type { Member, ModuleRef } from '@/types/ticket';
import { formatDuration } from '@/lib/duration';

type Props = {
    project: ProjectSummary;
    can: ProjectAbilities;
    run: RunDetail;
    stats: RunStats;
    results: ResultRow[];
    item: RunItem | null;
    open: string;
    members: Member[];
    modules: ModuleRef[];
    milestones: MilestoneRef[];
    /** job đang chờ hoặc đang chạy trên lần chạy này */
    jobs: RunJob[];
    /** workflow giao được cho agent với nền tảng này; null khi không có hoặc không có quyền */
    workflow: string | null;
    /** gợi ý cho form sửa test case; null khi không có quyền sửa */
    caseOptions: CaseOptions | null;
    related: RelatedGroup[];
};

type Filter = Outcome | 'untested' | '';

function EditDialog({
    url,
    run,
    modules,
    milestones,
    onClose,
}: {
    url: string;
    run: RunDetail;
    modules: ModuleRef[];
    milestones: MilestoneRef[];
    onClose: () => void;
}) {
    const t = useT();
    // bản lúc mở hộp: trang có thể tải số mới về trong lúc đang sửa
    const [marks] = useState(run.seen);
    const [opened] = useState<RunValues & { milestone_id: number | null }>(
        () => ({
            name: run.name ?? '',
            module_id: run.module?.id ?? null,
            milestone_id: run.milestone?.id ?? null,
            environment: run.environment ?? '',
            build: run.build ?? '',
            device: run.device ?? '',
            note: run.note ?? '',
        }),
    );
    const form = useForm(opened);
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (accept = false) => {
        form.transform((data) => ({
            ...data,
            ...editMarks(opened, data, marks),
            ...(accept ? { accept_secret: true } : {}),
        }));
        form.patch(url, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
                <DialogTitle>{t('runs.edit', { key: run.key })}</DialogTitle>
                <DialogDescription>{t('runs.edit_help')}</DialogDescription>
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <RunFields
                        values={form.data}
                        errors={errors}
                        modules={modules}
                        onChange={(next) =>
                            form.setData((d) => ({ ...d, ...next }))
                        }
                    />
                    <MilestoneSelect
                        value={form.data.milestone_id}
                        milestones={milestones}
                        error={errors.milestone_id}
                        onChange={(id) => form.setData('milestone_id', id)}
                    />
                    <InputError message={errors.form} />
                    <SecretWarning
                        message={errors.secret}
                        disabled={form.processing}
                        onAccept={() => submit(true)}
                    />
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={onClose}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={form.processing}>
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function AddCasesDialog({
    project,
    run,
    url,
    modules,
}: {
    project: string;
    run: RunDetail;
    url: string;
    modules: ModuleRef[];
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [ids, setIds] = useState<Set<number>>(new Set());
    const [error, setError] = useState('');

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setIds(new Set());
                setError('');
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" data-test="add-cases">
                    <ListPlus />
                    {t('runs.add_cases')}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-3xl">
                <DialogTitle>{t('runs.add_cases')}</DialogTitle>
                <DialogDescription>
                    {t('runs.choose_cases_help')}
                </DialogDescription>
                <CasePicker
                    project={project}
                    platform={run.platform}
                    modules={modules}
                    exclude={run.id}
                    value={ids}
                    onChange={setIds}
                />
                <InputError message={error} />
                <DialogFooter className="gap-2">
                    <Button variant="neutral" onClick={() => setOpen(false)}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        disabled={ids.size === 0}
                        onClick={() =>
                            router.post(
                                `${url}/cases`,
                                { test_cases: [...ids] },
                                {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onSuccess: () => setOpen(false),
                                    onError: (errors) =>
                                        setError(
                                            Object.values(errors)[0] ?? '',
                                        ),
                                },
                            )
                        }
                    >
                        {t('tickets.add')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Hàng đợi bên trái: lọc theo kết quả, tìm, tích nhiều mục để giao một lần */
function Queue({
    rows,
    all,
    filter,
    setFilter,
    q,
    setQ,
    open,
    stats,
    members,
    assignable,
    onAssign,
    onOpen,
    fold,
    pending,
}: {
    rows: ResultRow[];
    all: ResultRow[];
    filter: Filter;
    setFilter: (filter: Filter) => void;
    q: string;
    setQ: (q: string) => void;
    open: string;
    stats: RunStats;
    members: Member[];
    assignable: boolean;
    onAssign: (ids: number[], assignee: number | null) => void;
    onOpen: (key: string) => void;
    fold: Fold;
    /** Mục đang được AI chạy hoặc chờ chạy */
    pending: Set<number>;
}) {
    const t = useT();
    const locale = useLocale();
    const [picking, setPicking] = useState(false);
    const [picked, setPicked] = useState<Set<number>>(new Set());
    const list = useRef<HTMLUListElement>(null);

    // mục đang mở luôn nằm trong tầm nhìn của hàng đợi
    useEffect(() => {
        const box = list.current;
        const row = box?.querySelector('[aria-current=true]');

        if (!box || !row) {
            return;
        }

        // chỉ cuộn trong danh sách: scrollIntoView kéo cả trang khi vừa mở
        const [b, r] = [box, row].map((el) => el.getBoundingClientRect());
        box.scrollTop +=
            r.top < b.top ? r.top - b.top : Math.max(0, r.bottom - b.bottom);
    }, [open, fold.folded]);

    const visible = rows.map((r) => r.id);
    const allPicked =
        visible.length > 0 && visible.every((id) => picked.has(id));

    return (
        <aside className="card run__queue fold" aria-label={t('runs.queue')}>
            <FoldHead fold={fold} name={t('runs.queue')} title />
            <div className="input-icon">
                <Search className="i" aria-hidden="true" />
                <Input
                    id="queue-q"
                    type="search"
                    aria-label={t('common.search')}
                    value={q}
                    placeholder={t('runs.search_queue')}
                    onChange={(e) => setQ(e.target.value)}
                />
            </div>
            <div
                className="flex flex-wrap gap-2"
                role="group"
                aria-label={t('runs.result')}
            >
                <button
                    type="button"
                    className="chip"
                    aria-pressed={filter === ''}
                    onClick={() => setFilter('')}
                >
                    {t('audit.all')} {formatNumber(all.length, locale)}
                </button>
                {(['untested', ...OUTCOMES] as const)
                    .filter((o) => stats[o] > 0)
                    .map((o) => (
                        <button
                            key={o}
                            type="button"
                            className="chip"
                            data-test={`queue-${o}`}
                            aria-pressed={filter === o}
                            onClick={() => setFilter(filter === o ? '' : o)}
                        >
                            {t(`runs.outcome.${o}`)}{' '}
                            {formatNumber(stats[o], locale)}
                        </button>
                    ))}
            </div>
            {assignable && (
                <div className="grid gap-2">
                    <Button
                        variant={picking ? 'accent' : 'outline'}
                        size="sm"
                        className="justify-self-start"
                        aria-pressed={picking}
                        data-test="pick-mode"
                        onClick={() => {
                            setPicking((p) => !p);
                            setPicked(new Set());
                        }}
                    >
                        <UserRound />
                        {t('runs.assign')}
                    </Button>
                    {picking && (
                        <>
                            <label className="check">
                                <Checkbox
                                    checked={allPicked}
                                    onCheckedChange={() =>
                                        setPicked(
                                            new Set(allPicked ? [] : visible),
                                        )
                                    }
                                />
                                <span>
                                    {t('runs.select_all', {
                                        count: formatNumber(
                                            visible.length,
                                            locale,
                                        ),
                                    })}
                                </span>
                            </label>
                            {picked.size > 0 && (
                                <>
                                    <label
                                        htmlFor="queue-assignee"
                                        className="sr-only"
                                    >
                                        {t('runs.assignee')}
                                    </label>
                                    <Combobox
                                        id="queue-assignee"
                                        searchable
                                        value=""
                                        placeholder={t('runs.assign_to', {
                                            count: picked.size,
                                        })}
                                        options={[
                                            ...members.map((m) =>
                                                personOption(m, t),
                                            ),
                                            {
                                                value: 'none',
                                                label: t('tickets.unassigned'),
                                            },
                                        ]}
                                        onChange={(id) => {
                                            onAssign(
                                                [...picked],
                                                id === 'none'
                                                    ? null
                                                    : Number(id),
                                            );
                                            setPicking(false);
                                            setPicked(new Set());
                                        }}
                                    />
                                </>
                            )}
                        </>
                    )}
                </div>
            )}
            {rows.length === 0 ? (
                <div className="empty">{t('assets.no_match')}</div>
            ) : (
                <ul ref={list} className="run__list" data-test="queue">
                    {rows.map((r) => (
                        <li key={r.id} className="flex items-start gap-2">
                            {picking && (
                                <span className="pt-3 pl-1">
                                    <Checkbox
                                        checked={picked.has(r.id)}
                                        aria-label={r.key}
                                        onCheckedChange={(on) =>
                                            setPicked((s) => {
                                                const next = new Set(s);

                                                if (on === true) {
                                                    next.add(r.id);
                                                } else {
                                                    next.delete(r.id);
                                                }

                                                return next;
                                            })
                                        }
                                    />
                                </span>
                            )}
                            <button
                                type="button"
                                className="run__row"
                                aria-current={
                                    r.key === open ? 'true' : undefined
                                }
                                data-key={r.key}
                                onClick={() => onOpen(r.key)}
                            >
                                <OutcomeIcon result={r.result} />
                                <span className="grid min-w-0 gap-0.5">
                                    <span className="font-mono [overflow-wrap:anywhere]">
                                        {r.key}
                                    </span>
                                    <Markdown inline text={r.title} />
                                    {pending.has(r.id) && (
                                        <span className="flex items-center gap-2 text-[var(--accent)]">
                                            <Bot
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            {t('jobs.item.queued')}
                                        </span>
                                    )}
                                    {r.assignee && (
                                        <span className="text-[var(--muted)]">
                                            {r.assignee.name}
                                        </span>
                                    )}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </aside>
    );
}

export default function RunShow({
    project,
    can,
    run,
    stats,
    results,
    item,
    open,
    members,
    modules,
    milestones,
    jobs,
    workflow,
    caseOptions,
    related,
}: Props) {
    const t = useT();
    const locale = useLocale();
    const { url: currentUrl } = usePage();
    const base = `/projects/${project.code}/runs`;
    const url = `/projects/${project.code}/run/${run.key}`;
    // mở từ một con số của báo cáo (?show=fail): lọc sẵn hàng đợi đúng các mục đó
    const [filter, setFilter] = useState<Filter>(() => {
        const show = new URL(
            currentUrl,
            window.location.origin,
        ).searchParams.get('show');

        return ([...OUTCOMES, 'untested'] as string[]).includes(show ?? '')
            ? (show as Filter)
            : '';
    });
    const [q, setQ] = useState('');
    /** Mục đang tải: ẩn mục cũ đi để không chấm nhầm vào nó khi bấm phím nhanh */
    const [target, setTarget] = useState<string | null>(null);
    const current = target ?? open;
    /** Đang lưu kết quả: chờ xong mới làm việc khác, vì lượt gửi sau sẽ cắt ngang lượt đang gửi */
    const [saving, setSaving] = useState(false);
    const unsaved = useRef<() => boolean>(() => false);
    /** Việc muốn làm, đang hỏi có bỏ phần chưa lưu không */
    const [leaving, setLeaving] = useState<(() => void) | null>(null);
    /** Lý do đang gõ nằm trong mục đang mở: sang mục khác, kết thúc hay rời lần chạy là mất, nên hỏi trước */
    const whenSaved = (act: () => void) =>
        unsaved.current() ? setLeaving(() => act) : act();
    const [deleting, setDeleting] = useState(false);
    const [showHistory, setShowHistory] = useState(false);
    const fold = useFold('run-queue');
    const isOpen = run.status === 'open';
    const device = run.platform === 'mobile' ? parseDevice(run.device) : null;
    // mục đang được AI chạy hoặc chờ chạy
    const pending = new Set(jobs.flatMap((j) => j.pending));
    const rows = results.filter(
        (r) =>
            (filter === '' || (r.result ?? 'untested') === filter) &&
            matches(q, `${r.key} ${r.title ?? ''} ${r.assignee?.name ?? ''}`),
    );

    const go = (key: string, replace = open !== '') => {
        setTarget(key);
        router.get(
            url,
            { open: key },
            {
                only: ['item', 'open'],
                preserveState: true,
                preserveScroll: true,
                replace,
                onFinish: () => setTarget((now) => (now === key ? null : now)),
            },
        );
    };
    const openItem = (key: string) => {
        if (saving) {
            return;
        }

        if (key === current) {
            go(key);
        } else {
            whenSaved(() => go(key));
        }
    };
    const move = (step: 1 | -1) => {
        const next =
            here >= 0
                ? rows[here + step]
                : rows[
                      Math.min(
                          place.current - (step < 0 ? 1 : 0),
                          rows.length - 1,
                      )
                  ];

        if (next) {
            openItem(next.key);
        }
    };
    // đang lọc mà mục vừa chấm rơi khỏi danh sách: đi tiếp từ chỗ nó đứng, không nhảy về đầu
    const place = useRef(0);
    const here = rows.findIndex((r) => r.key === current);
    useEffect(() => {
        if (here >= 0) {
            place.current = here;
        }
    }, [here]);
    const nextUntested = () => {
        const index = results.findIndex((r) => r.key === current);
        const next = [
            ...results.slice(index + 1),
            ...results.slice(0, index),
        ].find((r) => r.result === null);

        if (next) {
            openItem(next.key);
        }
    };

    // màn rộng: mở sẵn mục đầu tiên chưa chạy, khỏi phải bấm
    const openFirst = () => {
        const start =
            rows.find((r) => r.result === null) ?? rows[0] ?? results[0];

        if (start && window.matchMedia('(min-width: 1024px)').matches) {
            go(start.key, true);
        }
    };
    const first = useRef(openFirst);
    useEffect(() => {
        first.current = openFirst;
    });
    useEffect(() => {
        if (open === '') {
            first.current();
        }
    }, [open, run.id]);

    // agent đang làm: lấy kết quả mới định kỳ
    const working = jobs.length > 0;
    useEffect(() => holdPolls(router), []);
    const { start, stop } = usePoll(
        8000,
        { only: ['jobs', 'run', 'stats', 'results', 'item'] },
        { autoStart: false },
    );
    useEffect(() => {
        if (working) {
            start();
        }

        return stop;
    }, [working, start, stop]);

    const toRetest = stats.fail + stats.blocked;
    const [tool, setTool] = useState<'edit' | 'evidence' | null>(null);
    const exporting = useDownload();
    // đang tạo lần chạy mới: khoá nút, bấm đúp không thành hai lần chạy
    const [creating, setCreating] = useState(false);
    const once = {
        onStart: () => setCreating(true),
        onFinish: () => setCreating(false),
        onError: (e: Record<string, string>) => {
            const [message] = Object.values(e);

            if (message) {
                toast.error(message);
            }
        },
    };

    return (
        <>
            <Head title={`${run.key} ${run.name ?? ''}`} />
            <ProjectLayout project={project} can={can} back={base}>
                <section className="card grid gap-5">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <CopyKey value={run.key} />
                        <RunStatusPill status={run.status} />
                        <PlatformLabel platform={run.platform} />
                        {run.external_code && (
                            <span className="min-w-0 font-mono [overflow-wrap:anywhere] text-[var(--muted)]">
                                {run.external_code}
                            </span>
                        )}
                        {run.source === 'ai' && <AgentPill agent={run.agent} />}
                    </div>
                    <h2 className="text-2xl font-bold break-words">
                        {run.name}
                    </h2>
                    {jobs.map((job) => (
                        <div
                            key={job.key}
                            className="callout callout-blue flex-wrap items-center"
                            data-test="active-job"
                        >
                            <Bot className="i" aria-hidden="true" />
                            <strong>{t('jobs.active')}</strong>
                            <JobStatusPill status={job.status} />
                            <Link
                                className="text-link"
                                href={`/projects/${project.code}/job/${project.code}-J${job.number}`}
                            >
                                {t('jobs.active_open', { key: job.key })}
                            </Link>
                        </div>
                    ))}
                    <div className="grid gap-2">
                        <ResultBar stats={stats} />
                        <OutcomeLegend
                            stats={stats}
                            href={(show) => `${url}?show=${show}`}
                        />
                    </div>
                    <dl className="facts facts-roomy">
                        {run.module && (
                            <Fact label={t('assets.module')}>
                                <Link
                                    className="text-link"
                                    href={`/projects/${project.code}/test-cases?module=${run.module.prefix}`}
                                >
                                    {run.module.name}
                                </Link>
                            </Fact>
                        )}
                        {run.milestone && (
                            <Fact label={t('plans.milestone')}>
                                <Link
                                    className="text-link"
                                    href={`/projects/${project.code}/plans/${run.milestone.slug}`}
                                >
                                    {run.milestone.name}
                                </Link>
                            </Fact>
                        )}
                        {(['environment', 'device', 'build'] as const).map(
                            (name) =>
                                run[name] && (
                                    <Fact key={name} label={t(`runs.${name}`)}>
                                        <Markdown inline text={run[name]} />
                                    </Fact>
                                ),
                        )}
                        {device && (
                            <Fact label={t('devices.info')}>
                                <span data-test="run-device">
                                    {[
                                        `${device.os} ${device.version}`.trim(),
                                        kindName(device.os, device.kind),
                                        device.cloud,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </Fact>
                        )}
                        <Fact label={t('runs.executor')}>
                            {run.executor ?? run.creator ?? '-'}
                        </Fact>
                        {run.started_at && (
                            <Fact label={t('runs.started_at')}>
                                {formatDateTime(run.started_at, locale)}
                            </Fact>
                        )}
                        {run.finished_at && (
                            <Fact label={t('runs.finished_at')}>
                                {formatDateTime(run.finished_at, locale)}
                            </Fact>
                        )}
                        {run.duration.measured > 0 && (
                            <Fact label={t('runs.duration')}>
                                <span data-test="run-duration">
                                    {formatDuration(
                                        run.duration.seconds,
                                        t,
                                        locale,
                                    )}
                                </span>
                                <span className="block text-[var(--muted)]">
                                    {t('runs.duration_measured', {
                                        count: formatNumber(
                                            run.duration.measured,
                                            locale,
                                        ),
                                    })}
                                </span>
                            </Fact>
                        )}
                        {run.retest_of && (
                            <Fact label={t('runs.retest_of')}>
                                <Link
                                    className="text-link font-mono"
                                    href={`/projects/${project.code}/run/${run.retest_of.key}`}
                                >
                                    {run.retest_of.key}
                                </Link>
                            </Fact>
                        )}
                        {run.note && (
                            <Fact label={t('runs.note')} wide>
                                <Markdown rich text={run.note} />
                            </Fact>
                        )}
                    </dl>
                    <Related groups={related} />
                    <div className="flex flex-wrap justify-end gap-3">
                        <MoreMenu test="run-menu" busy={exporting.busy}>
                            {can.manageRuns && (
                                <>
                                    <DropdownMenuItem
                                        data-test="edit-run"
                                        onSelect={() => setTool('edit')}
                                    >
                                        <Pencil />
                                        {t('tickets.edit')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        data-test="bulk-evidence"
                                        onSelect={() => setTool('evidence')}
                                    >
                                        <Images />
                                        {t('runs.bulk_evidence')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        data-test="duplicate-run"
                                        disabled={saving || creating}
                                        onSelect={() =>
                                            whenSaved(() =>
                                                router.post(
                                                    `${url}/duplicate`,
                                                    {},
                                                    {
                                                        preserveState: false,
                                                        ...once,
                                                    },
                                                ),
                                            )
                                        }
                                    >
                                        <Copy />
                                        {t('runs.duplicate')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={`/projects/${project.code}/reports/compare?b=${run.key}`}
                                            data-test="compare-run"
                                        >
                                            <GitCompareArrows />
                                            {t('reports.compare_short')}
                                        </Link>
                                    </DropdownMenuItem>
                                </>
                            )}
                            <DropdownMenuItem
                                data-test="export-run"
                                disabled={exporting.busy}
                                onSelect={() =>
                                    void exporting.download(`${url}/report.md`)
                                }
                            >
                                <Download />
                                {t('runs.export')}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                data-test="run-history"
                                onSelect={() => setShowHistory((s) => !s)}
                            >
                                <History />
                                {t(
                                    showHistory
                                        ? 'runs.hide_history'
                                        : 'audit.history',
                                )}
                            </DropdownMenuItem>
                            {can.manageRuns && (
                                <DropdownMenuItem
                                    variant="destructive"
                                    data-test="delete-run"
                                    onSelect={() => setDeleting(true)}
                                >
                                    <Trash2 />
                                    {t('common.delete')}
                                </DropdownMenuItem>
                            )}
                        </MoreMenu>
                        {tool === 'edit' && (
                            <EditDialog
                                url={url}
                                run={run}
                                modules={modules}
                                milestones={milestones}
                                onClose={() => setTool(null)}
                            />
                        )}
                        {tool === 'evidence' && (
                            <BulkEvidence
                                project={project.code}
                                run={run.number}
                                results={results}
                                onClose={() => setTool(null)}
                            />
                        )}
                        <span className="flex flex-wrap justify-end gap-3">
                            {can.manageRuns && (
                                <>
                                    {isOpen && (
                                        <AddCasesDialog
                                            project={project.code}
                                            run={run}
                                            url={url}
                                            modules={modules}
                                        />
                                    )}
                                    {toRetest > 0 && (
                                        <Button
                                            variant="outline"
                                            data-test="retest-run"
                                            data-tip={t('runs.retest_tip')}
                                            disabled={saving || creating}
                                            onClick={() =>
                                                whenSaved(() =>
                                                    router.post(
                                                        `${url}/retest`,
                                                        {},
                                                        // lần chạy mới: bỏ bộ lọc, mục đang mở của lần cũ
                                                        {
                                                            preserveState: false,
                                                            ...once,
                                                        },
                                                    ),
                                                )
                                            }
                                        >
                                            <RotateCcw />
                                            {t('runs.retest', {
                                                count: toRetest,
                                            })}
                                        </Button>
                                    )}
                                    {workflow &&
                                        jobs.length === 0 &&
                                        stats.total > 0 && (
                                            <StartJob
                                                project={project.code}
                                                target={{ run: run.number }}
                                                name={run.key}
                                                help={t('jobs.start_run_help')}
                                                scopes={{
                                                    untested: stats.untested,
                                                    failed: toRetest,
                                                    all: stats.total,
                                                }}
                                                workflow={workflow}
                                            />
                                        )}
                                    <Button
                                        variant={isOpen ? 'success' : 'outline'}
                                        data-test="toggle-status"
                                        data-tip={t(
                                            isOpen
                                                ? 'runs.finish_tip'
                                                : 'runs.reopen_tip',
                                        )}
                                        disabled={saving}
                                        onClick={() =>
                                            whenSaved(() =>
                                                router.post(
                                                    `${url}/status`,
                                                    {
                                                        status: isOpen
                                                            ? 'done'
                                                            : 'open',
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        preserveState: true,
                                                    },
                                                ),
                                            )
                                        }
                                    >
                                        {isOpen ? (
                                            <CircleCheck />
                                        ) : (
                                            <CirclePlay />
                                        )}
                                        {t(
                                            isOpen
                                                ? 'runs.finish'
                                                : 'runs.reopen',
                                        )}
                                    </Button>
                                </>
                            )}
                        </span>
                    </div>
                    {showHistory && (
                        <HistoryList
                            projectCode={project.code}
                            type="test_run"
                            id={run.id}
                        />
                    )}
                </section>
                {results.length === 0 ? (
                    <section className="card">
                        <div className="empty">{t('runs.no_cases')}</div>
                    </section>
                ) : (
                    <div className={cn('run', fold.folded && 'is-folded')}>
                        <Queue
                            rows={rows}
                            all={results}
                            filter={filter}
                            setFilter={setFilter}
                            q={q}
                            setQ={setQ}
                            open={current}
                            stats={stats}
                            members={members}
                            assignable={can.manageRuns && isOpen && !saving}
                            onAssign={(ids, assignee) =>
                                router.post(
                                    `${url}/assign`,
                                    { results: ids, assignee_id: assignee },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                            onOpen={(key) => openItem(key)}
                            fold={fold}
                            pending={pending}
                        />
                        {target !== null && target !== item?.key ? (
                            <section className="card">
                                <LoadState
                                    failed={false}
                                    error=""
                                    onRetry={() => undefined}
                                />
                            </section>
                        ) : item ? (
                            <RunItemPanel
                                // agent vừa chấm đúng mục đang mở: vẽ lại theo kết quả mới
                                key={`${item.id}-${run.status}-${item.source === 'ai' ? item.executed_at : ''}`}
                                project={project.code}
                                run={run}
                                item={item}
                                members={members}
                                canManage={can.manageRuns}
                                onMove={move}
                                onNextUntested={nextUntested}
                                onSaving={setSaving}
                                unsaved={unsaved}
                                job={
                                    jobs.find((j) =>
                                        j.pending.includes(item.id),
                                    ) ?? null
                                }
                                workflow={workflow}
                                modules={modules}
                                caseOptions={caseOptions}
                            />
                        ) : (
                            <section className="card">
                                <div className="empty">{t('runs.pick')}</div>
                            </section>
                        )}
                    </div>
                )}
                {leaving && (
                    <ConfirmDialog
                        title={t('common.discard_title')}
                        description={t('common.discard_text')}
                        confirm={t('common.discard')}
                        cancel={t('common.keep_editing')}
                        onClose={() => setLeaving(null)}
                        onConfirm={() => {
                            setLeaving(null);
                            leaving();
                        }}
                    />
                )}
                {deleting && (
                    <ConfirmDialog
                        title={t('runs.delete_title', { key: run.key })}
                        description={t('runs.delete_help')}
                        confirm={t('common.delete')}
                        onClose={() => setDeleting(false)}
                        onConfirm={() =>
                            router.delete(url, {
                                onFinish: () => setDeleting(false),
                            })
                        }
                    />
                )}
            </ProjectLayout>
        </>
    );
}

RunShow.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
