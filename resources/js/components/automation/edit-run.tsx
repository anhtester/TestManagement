import { useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { editMarks } from '@/lib/changed-fields';
import { useT } from '@/lib/i18n';
import type { AutomationRun } from '@/types/automation';

/** Gắn lần chạy vào mốc release, ghi link report nằm ở nơi khác */
export default function EditRun({
    project,
    run,
    milestones,
}: {
    project: string;
    run: AutomationRun;
    milestones: { id: number; name: string }[];
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    /** Giá trị và dấu vết lúc mở hộp */
    const start = () => ({
        seen: run.seen,
        values: {
            milestone_id: run.milestone ? String(run.milestone.id) : '',
            report_url: run.report_url ?? '',
        },
    });
    const [opened, setOpened] = useState(start);
    const form = useForm(opened.values);
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                form.clearErrors();

                if (next) {
                    const fresh = start();
                    setOpened(fresh);
                    form.setData(fresh.values);
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" size="sm" data-test="edit-automation">
                    <Pencil />
                    {t('common.edit')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('automation.edit')}</DialogTitle>
                <DialogDescription>
                    {t('automation.edit_help')}
                </DialogDescription>
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => ({
                            milestone_id: data.milestone_id
                                ? Number(data.milestone_id)
                                : null,
                            report_url: data.report_url.trim() || null,
                            ...editMarks(opened.values, data, opened.seen),
                        }));
                        form.patch(
                            `/projects/${project}/automation/${run.key}`,
                            {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            },
                        );
                    }}
                >
                    <div className="field">
                        <Label htmlFor="ar-milestone">
                            {t('plans.milestone')}
                        </Label>
                        <Combobox
                            id="ar-milestone"
                            value={form.data.milestone_id}
                            options={[
                                { value: '', label: t('common.none') },
                                ...milestones.map((m) => ({
                                    value: String(m.id),
                                    label: m.name,
                                })),
                            ]}
                            onChange={(value) =>
                                form.setData('milestone_id', value)
                            }
                        />
                        <InputError message={form.errors.milestone_id} />
                    </div>
                    <div className="field">
                        <Label htmlFor="ar-url">
                            {t('automation.report_url')}
                        </Label>
                        <Input
                            id="ar-url"
                            type="url"
                            maxLength={500}
                            placeholder="https://"
                            value={form.data.report_url}
                            aria-invalid={
                                form.errors.report_url ? true : undefined
                            }
                            onChange={(e) =>
                                form.setData('report_url', e.target.value)
                            }
                        />
                        <p className="muted">
                            {t('automation.report_url_help')}
                        </p>
                        <InputError message={form.errors.report_url} />
                    </div>
                    <InputError message={errors.form} />
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="neutral">
                                {t('common.cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            disabled={form.processing}
                            data-test="save-automation"
                        >
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
