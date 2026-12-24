import { useForm } from '@inertiajs/react';
import { levelIcon } from '@/components/asset-pills';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import { PRIORITIES } from '@/types/ticket';
import type { Member } from '@/types/ticket';

export type BugDefaultsData = {
    priority: string | null;
    auto_assign: boolean;
    members: Member[];
    /** id module => id người nhận Project Manager đã chọn */
    assignees: Record<string, number>;
    /** id module => người đang được giao nhiều bug của module nhất */
    suggested: Record<string, number>;
};

/**
 * Bug mới tự có người nhận và priority: áp dụng cho cả bug do AI mở, tạo nhanh, đồng bộ từ Jira.
 * Module để trống thì theo công tắc Tự chọn (App\WorkItems\BugDefaults).
 */
export default function BugDefaults({
    project,
    modules,
    defaults,
}: {
    project: string;
    modules: { id: number; prefix: string; name: string }[];
    defaults: BugDefaultsData;
}) {
    const t = useT();
    const form = useForm<{
        priority: string;
        auto_assign: boolean;
        assignees: Record<string, string>;
    }>({
        priority: defaults.priority ?? '',
        auto_assign: defaults.auto_assign,
        assignees: Object.fromEntries(
            modules.map((m) => [m.id, String(defaults.assignees[m.id] ?? '')]),
        ),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const people = defaults.members.map((m) => personOption(m, t));
    const blank = (id: number) => {
        if (!form.data.auto_assign) {
            return t('tickets.unassigned');
        }

        const who = defaults.members.find(
            (m) => m.id === defaults.suggested[id],
        );

        return who
            ? t('projects.bug_defaults.auto_person', { name: who.name })
            : t('projects.bug_defaults.auto_none');
    };

    return (
        <section className="card grid gap-5" data-tour="bug-defaults">
            <Heading
                variant="small"
                title={t('projects.bug_defaults.title')}
                description={t('projects.bug_defaults.description')}
            />
            <form
                noValidate
                className="grid gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((data) => ({
                        ...data,
                        priority: data.priority || null,
                        assignees: Object.fromEntries(
                            // module vừa thêm chưa có trong form thì để trống
                            modules.map((m) => [
                                m.id,
                                Number(data.assignees[m.id]) || null,
                            ]),
                        ),
                    }));
                    form.patch(`/projects/${project}/bug-defaults`, {
                        preserveScroll: true,
                    });
                }}
            >
                <div className="grid gap-5 md:grid-cols-2">
                    <div className="field">
                        <Label htmlFor="bd-priority">
                            {t('projects.bug_defaults.priority')}
                        </Label>
                        <Combobox
                            id="bd-priority"
                            value={form.data.priority}
                            options={[
                                {
                                    value: '',
                                    label: t(
                                        'projects.bug_defaults.priority_case',
                                    ),
                                },
                                ...PRIORITIES.map((value) => ({
                                    value,
                                    label: t(`assets.level.${value}`),
                                    icon: levelIcon(value),
                                })),
                            ]}
                            onChange={(value) =>
                                form.setData('priority', value)
                            }
                        />
                        <InputError message={errors.priority} />
                    </div>
                    <div className="grid content-start gap-2">
                        <Switch
                            checked={form.data.auto_assign}
                            onChange={(on) => form.setData('auto_assign', on)}
                            label={t('projects.bug_defaults.auto')}
                            data-test="bug-auto-assign"
                        />
                        <p className="help">
                            {t('projects.bug_defaults.auto_help')}
                        </p>
                    </div>
                    {modules.map((m) => (
                        <div className="field" key={m.id}>
                            <Label htmlFor={`bd-m-${m.id}`}>
                                {`${m.prefix} · ${m.name}`}
                            </Label>
                            <Combobox
                                id={`bd-m-${m.id}`}
                                searchable
                                value={form.data.assignees[m.id] ?? ''}
                                options={[
                                    { value: '', label: blank(m.id) },
                                    ...people,
                                ]}
                                onChange={(value) =>
                                    form.setData('assignees', {
                                        ...form.data.assignees,
                                        [m.id]: value,
                                    })
                                }
                            />
                            <InputError message={errors[`assignees.${m.id}`]} />
                        </div>
                    ))}
                </div>
                <div className="form-actions">
                    <Button
                        disabled={form.processing}
                        data-test="save-bug-defaults"
                    >
                        {form.processing && <Spinner />}
                        {t('common.save')}
                    </Button>
                </div>
            </form>
        </section>
    );
}
