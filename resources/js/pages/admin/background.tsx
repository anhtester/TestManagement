import { Head, router, usePoll } from '@inertiajs/react';
import {
    CircleCheck,
    CircleX,
    Clock,
    Play,
    Server,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import HScroll from '@/components/h-scroll';
import CodeText from '@/components/code-text';
import CopyBox from '@/components/copy-box';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { runBackground } from '@/hooks/use-background';
import { formatDateTime } from '@/lib/audit';
import { postJson } from '@/lib/http';
import { useLocale, useT } from '@/lib/i18n';
import { tableWidth } from '@/lib/utils';

const URL = '/admin/background';

type Mode = 'cron' | 'browser' | 'off';
type Task = {
    name: string;
    minutes: number;
    ran_at: string | null;
    ok: boolean | null;
};

const TONES = {
    cron: ['callout-green', CircleCheck],
    browser: ['callout-green', CircleCheck],
    off: ['callout-amber', TriangleAlert],
} as const;

function every(minutes: number): string {
    return minutes >= 1440 ? 'day' : minutes === 1 ? 'minute' : 'minutes';
}

function TaskTable({ tasks }: { tasks: Task[] }) {
    const t = useT();
    const locale = useLocale();

    return (
        <table className="table" style={{ minWidth: tableWidth(820) }}>
            <thead>
                <tr>
                    <th scope="col">{t('admin.background.task')}</th>
                    <th scope="col">{t('admin.background.every')}</th>
                    <th scope="col">{t('admin.background.last')}</th>
                    <th scope="col">{t('admin.background.result')}</th>
                </tr>
            </thead>
            <tbody>
                {tasks.map((task) => (
                    <tr key={task.name}>
                        <td>{t(`admin.background.task.${task.name}`)}</td>
                        <td className="whitespace-nowrap">
                            {t(
                                `admin.background.every.${every(task.minutes)}`,
                                {
                                    count: task.minutes,
                                },
                            )}
                        </td>
                        <td className="whitespace-nowrap">
                            {task.ran_at
                                ? formatDateTime(task.ran_at, locale)
                                : '-'}
                        </td>
                        <td>
                            {task.ok === null ? (
                                <span className="muted">
                                    {t('admin.background.never')}
                                </span>
                            ) : (
                                <span
                                    className={`pill pill-no-dot ${task.ok ? 'pill-green' : 'pill-red'}`}
                                >
                                    {task.ok ? (
                                        <CircleCheck aria-hidden="true" />
                                    ) : (
                                        <CircleX aria-hidden="true" />
                                    )}
                                    {t(
                                        task.ok
                                            ? 'admin.background.ok'
                                            : 'admin.background.failed',
                                    )}
                                </span>
                            )}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/** Chạy nền: việc nào đang tự chạy, bấm chạy ngay, và cách thêm cron cho ai muốn chạy cả ngày */
export default function Background({
    mode,
    tasks,
    cron,
}: {
    mode: Mode;
    tasks: Task[];
    cron: string;
}) {
    const t = useT();
    const [busy, setBusy] = useState(false);
    // vừa thêm cron xong thì trạng thái tự đổi, không phải tải lại trang
    usePoll(20_000, { only: ['mode', 'tasks'] });
    const [tone, Icon] = TONES[mode];
    const run = async () => {
        setBusy(true);
        const asked = await postJson(URL, {}).catch(() => null);
        const done = asked?.ok === true && (await runBackground());
        let failed = 0;
        router.reload({
            onSuccess: (page) => {
                const after = page.props.tasks as Task[];
                failed = after.filter((task) => task.ok === false).length;
            },
            onFinish: () => {
                setBusy(false);

                if (!done) {
                    toast.error(t('admin.background.not_done'));
                } else if (failed > 0) {
                    toast.error(
                        t('admin.background.some_failed', { count: failed }),
                    );
                } else {
                    toast.success(t('admin.background.done'));
                }
            },
        });
    };

    return (
        <>
            <Head title={t('nav.background')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.background')}
                    description={t('admin.background.description')}
                    action={
                        <Button
                            disabled={busy}
                            data-test="run-background"
                            onClick={() => void run()}
                        >
                            {busy ? <Spinner /> : <Play />}
                            {t(
                                busy
                                    ? 'admin.background.running'
                                    : 'admin.background.run',
                            )}
                        </Button>
                    }
                />
                <div className="grid gap-5">
                    <div
                        className={`callout ${tone}`}
                        role="status"
                        data-tour="background-mode"
                        data-test={`background-${mode}`}
                    >
                        <Icon className="i" aria-hidden="true" />
                        <div className="grid gap-1">
                            <strong>
                                {t(`admin.background.mode.${mode}`)}
                            </strong>
                            <span>
                                {t(`admin.background.mode.${mode}_help`)}
                            </span>
                        </div>
                    </div>
                    <section
                        className="card grid gap-4"
                        data-tour="background-tasks"
                    >
                        <h2 className="flex items-center gap-2 text-xl">
                            <Clock className="i" aria-hidden="true" />
                            {t('admin.background.tasks')}
                        </h2>
                        <HScroll className="table-wrap">
                            <TaskTable tasks={tasks} />
                        </HScroll>
                    </section>
                    {mode !== 'cron' && (
                        <section
                            className="card grid gap-4"
                            data-tour="background-cron"
                        >
                            <header className="grid gap-2">
                                <h2 className="flex items-center gap-2 text-xl">
                                    <Server className="i" aria-hidden="true" />
                                    {t('admin.background.cron_title')}
                                </h2>
                                <p className="muted">
                                    {t('admin.background.cron_help')}
                                </p>
                            </header>
                            <ol className="chat-steps">
                                {[1, 2, 3].map((n) => (
                                    <li key={n}>
                                        <CodeText
                                            text={t(
                                                `admin.background.cron_step${n}`,
                                            )}
                                        />
                                    </li>
                                ))}
                            </ol>
                            <CopyBox text={cron} language="bash" />
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}

Background.layout = {
    breadcrumbs: [{ title: 'nav.background', href: URL }],
};
