import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import SecretWarning from '@/components/tickets/secret-warning';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useT } from '@/lib/i18n';

type Item = { id: number; content: string | null; version: number };

type Props = {
    project: string;
    modules: { prefix: string; name: string }[];
    module: string;
    item: Item | null;
};

/** File đồng bộ với repo skills nên soạn ở chế độ exact: không để trình soạn thảo viết lại cả file, lần đẩy sau thấy khác mọi dòng. */
function DocumentForm({
    project,
    modules,
    module,
    item: current,
    onDone,
}: Props & { onDone: () => void }) {
    const t = useT();
    // bản lúc mở form: lưu bị từ chối thì trang tải bản mới về, form vẫn so với bản người dùng đã thấy
    const [item] = useState(current);
    const form = useForm({ title: '', module, content: item?.content ?? '' });
    const err = form.errors as Partial<Record<string, string>>;
    const base = `/projects/${project}/requirements/documents`;

    const submit = (acceptSuspects = false) => {
        if (item && form.data.content === (item.content ?? '')) {
            onDone();

            return;
        }

        form.transform((d) => ({
            ...(item
                ? { version: item.version }
                : { title: d.title, module: d.module || null }),
            content: d.content,
            accept_suspects: acceptSuspects,
        }));
        const options = { preserveScroll: true, onSuccess: onDone };

        if (item) {
            form.patch(`${base}/${item.id}`, options);
        } else {
            form.post(base, options);
        }
    };

    return (
        <form
            noValidate
            className="grid gap-5"
            data-test="document-form"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            {!item && (
                <div className="grid gap-5 md:grid-cols-[1fr_320px]">
                    <div className="field">
                        <Label htmlFor="doc-title">{t('documents.name')}</Label>
                        <Input
                            id="doc-title"
                            required
                            maxLength={200}
                            value={form.data.title}
                            aria-invalid={err.title ? true : undefined}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                        <InputError message={err.title} />
                    </div>
                    <div className="field">
                        <Label htmlFor="doc-module">
                            {t('documents.module')}
                        </Label>
                        <Combobox
                            id="doc-module"
                            searchable
                            value={form.data.module}
                            options={[
                                { value: '', label: t('documents.no_module') },
                                ...modules.map((m) => ({
                                    value: m.prefix,
                                    label: `${m.prefix} · ${m.name}`,
                                })),
                            ]}
                            onChange={(v) => form.setData('module', v)}
                        />
                        <InputError message={err.module} />
                    </div>
                </div>
            )}
            <RichText
                id="doc-content"
                exact
                rows={16}
                label={t('documents.content')}
                value={form.data.content}
                error={err.content}
                onChange={(v) => form.setData('content', v)}
            />
            {!err.suspect && <InputError message={err.form} />}
            <SecretWarning
                message={err.suspect ? err.form : undefined}
                disabled={form.processing}
                onAccept={() => submit(true)}
            />
            <DialogFooter className="dialog-foot gap-2">
                <Button type="button" variant="neutral" onClick={onDone}>
                    {t('common.cancel')}
                </Button>
                <Button disabled={form.processing} data-test="save-document">
                    {form.processing && <Spinner />}
                    {t(item ? 'common.save' : 'documents.new')}
                </Button>
            </DialogFooter>
        </form>
    );
}

export default function DocumentFormDialog({
    trigger,
    ...props
}: Props & { trigger: ReactNode }) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent
                className="max-h-[92svh] overflow-y-auto sm:max-w-6xl"
                onInteractOutside={(e) => e.preventDefault()}
            >
                <DialogTitle>
                    {t(props.item ? 'documents.edit' : 'documents.new')}
                </DialogTitle>
                <DialogDescription>
                    {t(
                        props.item
                            ? 'documents.edit_help'
                            : 'documents.new_help',
                    )}
                </DialogDescription>
                {open && (
                    <DocumentForm {...props} onDone={() => setOpen(false)} />
                )}
            </DialogContent>
        </Dialog>
    );
}
