import { Head, usePage } from '@inertiajs/react';
import { FolderKanban, ListChecks, Play, Bug } from 'lucide-react';
import Heading from '@/components/heading';
import { useT } from '@/lib/i18n';
import { dashboard } from '@/routes';

/**
 * Tổng quan. Giai đoạn 1 chưa có dữ liệu nghiệp vụ: hiện các ô số liệu ở trạng thái 0
 * và hướng dẫn bước đầu. Số liệu thật nối vào khi có project / test case.
 */
const STATS = [
    { key: 'dashboard.stat.projects', icon: FolderKanban, tone: 'tone-blue' },
    { key: 'dashboard.stat.test_cases', icon: ListChecks, tone: 'tone-teal' },
    { key: 'dashboard.stat.runs', icon: Play, tone: 'tone-green' },
    { key: 'dashboard.stat.open_bugs', icon: Bug, tone: 'tone-red' },
] as const;

export default function Dashboard() {
    const t = useT();
    const { auth } = usePage().props;

    return (
        <>
            <Head title={t('nav.dashboard')} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('dashboard.greeting', { name: auth.user.name })}
                    description={t('dashboard.description')}
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {STATS.map((stat) => (
                        <div className="stat" key={stat.key}>
                            <div className="stat__top">
                                <span
                                    className={`stat__icon ${stat.tone}`}
                                    aria-hidden="true"
                                >
                                    <stat.icon />
                                </span>
                                <div>
                                    <div className="stat__value">0</div>
                                    <div className="stat__label">
                                        {t(stat.key)}
                                    </div>
                                </div>
                            </div>
                        </div>
                    ))}
                </div>

                <div className="section-card mt-5">
                    <div className="section-card__body">
                        <div className="empty">
                            <span
                                className="stat__icon tone-blue"
                                aria-hidden="true"
                            >
                                <FolderKanban />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('dashboard.empty_title')}
                            </strong>
                            <span>{t('dashboard.empty_text')}</span>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'nav.dashboard',
            href: dashboard(),
        },
    ],
};
