import { Form } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import { oneLine } from '@/lib/one-line';

export type ModuleRow = {
    id: number;
    prefix: string;
    name: string;
    folder: string | null;
    description: string | null;
    requirements_count: number;
    test_cases_count: number;
};

/** Hộp thêm, sửa module: ở trang Tổng quan của dự án, và ngay trong hộp tạo test case, requirement */
export default function ModuleDialog({
    project,
    module,
    small = false,
}: {
    /** Mã dự án */
    project: string;
    module?: ModuleRow;
    /** Nút nhỏ, đặt trong form khác */
    small?: boolean;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const editing = module !== undefined;
    const locked =
        editing && module.requirements_count + module.test_cases_count > 0;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {editing ? (
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t('projects.module_edit', {
                            prefix: module.prefix,
                        })}
                    >
                        <Pencil />
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant={small ? 'outline' : 'default'}
                        size={small ? 'sm' : 'default'}
                        data-test="add-module"
                    >
                        <Plus />
                        {t('projects.module_add')}
                    </Button>
                )}
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {editing
                        ? t('projects.module_edit', { prefix: module.prefix })
                        : t('projects.module_add')}
                </DialogTitle>
                <DialogDescription>
                    <CodeText text={t('projects.module_help')} />
                </DialogDescription>
                <Form
                    noValidate
                    action={
                        editing
                            ? `/projects/${project}/modules/${module.id}`
                            : `/projects/${project}/modules`
                    }
                    method={editing ? 'patch' : 'post'}
                    onSuccess={() => setOpen(false)}
                    options={{ preserveScroll: true }}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="field">
                                <Label htmlFor="prefix">
                                    {t('projects.prefix')}
                                </Label>
                                <Input
                                    id="prefix"
                                    name="prefix"
                                    required
                                    maxLength={30}
                                    defaultValue={module?.prefix}
                                    readOnly={locked}
                                    placeholder="LOGIN"
                                    className="font-mono uppercase"
                                    aria-describedby="prefix-help"
                                    aria-invalid={
                                        errors.prefix ? true : undefined
                                    }
                                />
                                <p id="prefix-help" className="help">
                                    <CodeText
                                        text={t(
                                            locked
                                                ? 'projects.prefix_locked'
                                                : 'projects.prefix_help',
                                        )}
                                    />
                                </p>
                                <InputError message={errors.prefix} />
                            </div>
                            <div className="field">
                                <Label htmlFor="module-name">
                                    {t('projects.module_name')}
                                </Label>
                                <Textarea
                                    rows={1}
                                    autosize
                                    id="module-name"
                                    name="name"
                                    required
                                    maxLength={255}
                                    defaultValue={module?.name}
                                    onKeyDown={oneLine}
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="field">
                                <Label htmlFor="folder">
                                    {t('projects.folder')}
                                </Label>
                                <Input
                                    id="folder"
                                    name="folder"
                                    maxLength={100}
                                    defaultValue={module?.folder ?? ''}
                                    placeholder="login"
                                    className="font-mono"
                                    aria-describedby="folder-help"
                                    aria-invalid={
                                        errors.folder ? true : undefined
                                    }
                                />
                                <p id="folder-help" className="help">
                                    <CodeText
                                        text={t('projects.folder_help')}
                                    />
                                </p>
                                <InputError message={errors.folder} />
                            </div>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {t('common.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {t('common.save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
