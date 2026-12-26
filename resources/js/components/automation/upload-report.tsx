import { useForm } from '@inertiajs/react';
import { FileUp, Upload } from 'lucide-react';
import { useState } from 'react';
import { platformIcon } from '@/components/asset-pills';
import CodeText from '@/components/code-text';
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
import UploadProgress from '@/components/upload-progress';
import { useStash } from '@/hooks/use-uploads';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const EMPTY = {
    file: null as File | null,
    name: '',
    platform: '',
    build: '',
    environment: '',
    device: '',
};

/** Tải một file kết quả automation, dùng khi CI chưa gửi tự động */
export default function UploadReport({ project }: { project: string }) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const form = useForm(EMPTY);
    const { data, setData, errors } = form;
    const uploads = useStash(project, 'automation');
    const busy = form.processing || uploads.busy;

    // gửi file trước theo từng khúc, rồi form chỉ kèm mã của file
    const submit = async () => {
        const ids = data.file ? await uploads.stash([data.file]) : null;

        if (ids !== null) {
            form.transform(
                ({ name, platform, build, environment, device }) => ({
                    name,
                    platform,
                    build,
                    environment,
                    device,
                    upload: ids[0],
                }),
            );
            form.post(`/projects/${project}/automation`);
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    form.reset();
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button data-test="upload-report">
                    <Upload />
                    {t('automation.upload')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('automation.upload')}</DialogTitle>
                <DialogDescription>
                    <CodeText text={t('automation.upload_help')} />
                </DialogDescription>
                <form
                    noValidate
                    className="grid gap-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void submit();
                    }}
                >
                    <div className="field">
                        <label
                            className={cn(
                                'file',
                                data.file && 'has-file',
                                errors.file && 'is-invalid',
                            )}
                        >
                            <input
                                className="file__input"
                                type="file"
                                accept=".xml,.json,.zip,.html,.htm"
                                data-test="report-file"
                                onChange={(e) => {
                                    setData(
                                        'file',
                                        e.target.files?.[0] ?? null,
                                    );
                                    form.clearErrors('file');
                                }}
                            />
                            <span className="ico ico-accent" aria-hidden="true">
                                <FileUp />
                            </span>
                            <span className="file__body">
                                <span className="file__title">
                                    {data.file?.name ?? t('automation.pick')}
                                </span>
                                <span className="file__meta">
                                    <CodeText
                                        text={t('automation.pick_help')}
                                    />
                                </span>
                            </span>
                        </label>
                        <UploadProgress items={uploads.items} />
                        <InputError message={errors.file} />
                    </div>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <div className="field">
                            <Label htmlFor="report-name">
                                {t('automation.name')}
                            </Label>
                            <Input
                                id="report-name"
                                maxLength={255}
                                value={data.name}
                                placeholder={t('automation.name_placeholder')}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="field">
                            <Label htmlFor="report-platform">
                                {t('audit.field.platform')}
                            </Label>
                            <Combobox
                                id="report-platform"
                                value={data.platform}
                                options={[
                                    {
                                        value: '',
                                        label: t('automation.platform_auto'),
                                    },
                                    ...['web', 'mobile', 'api'].map(
                                        (value) => ({
                                            value,
                                            label: t(
                                                `assets.platform.${value}`,
                                            ),
                                            icon: platformIcon(value),
                                        }),
                                    ),
                                ]}
                                onChange={(value) => setData('platform', value)}
                            />
                            <InputError message={errors.platform} />
                        </div>
                        <div className="field">
                            <Label htmlFor="report-build">
                                {t('runs.build')}
                            </Label>
                            <Input
                                id="report-build"
                                maxLength={255}
                                value={data.build}
                                placeholder={t('runs.build_placeholder')}
                                onChange={(e) =>
                                    setData('build', e.target.value)
                                }
                            />
                            <InputError message={errors.build} />
                        </div>
                        <div className="field">
                            <Label htmlFor="report-environment">
                                {t('runs.environment')}
                            </Label>
                            <Input
                                id="report-environment"
                                maxLength={500}
                                value={data.environment}
                                placeholder={t('runs.environment_placeholder')}
                                onChange={(e) =>
                                    setData('environment', e.target.value)
                                }
                            />
                            <InputError message={errors.environment} />
                        </div>
                        <div className="field sm:col-span-2">
                            <Label htmlFor="report-device">
                                {t('runs.device')}
                            </Label>
                            <Input
                                id="report-device"
                                maxLength={500}
                                value={data.device}
                                placeholder={t('devices.report_placeholder')}
                                onChange={(e) =>
                                    setData('device', e.target.value)
                                }
                            />
                            <InputError message={errors.device} />
                        </div>
                    </div>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="neutral">
                                {t('common.cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            data-test="submit-report"
                            disabled={busy || data.file === null}
                        >
                            {busy && <Spinner />}
                            {t('automation.upload_submit')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
