import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import Markdown from '@/components/markdown';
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
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';

type Item = { id: number; content: string | null };

type Props = {
    project: string;
    modules: { prefix: string; name: string }[];
    module: string;
    item: Item | null;
};

/**
 * Soạn bằng chữ Markdown thô, có tab xem trước: trình soạn thảo định dạng sẽ viết lại cả file, nên lần đẩy sau từ repo
 * skills sẽ thấy khác ở mọi dòng.
 */
function DocumentForm({
    project,
    modules,
    module,
    item,
    onDone,
}: Props & { onDone: () => void }) {
    const t = useT();
    const [preview, setPreview] = useState(false);
    const form = useForm({ title: '', module, content: item?.content ?? '' });
    const err = form.errors as Partial<Record<string, string>>;
    const base = `/projects/${project}/requirements/documents`;

    const submit = (acceptSuspects = false) => {
        form.transform((d) => ({
            ...(item ? {} : { title: d.title, module: d.module || null }),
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
            <div className="field">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Label htmlFor="doc-content">
                        {t('documents.content')}
                    </Label>
                    <div className="seg" role="group">
                        {[false, true].map((on) => (
                            <button
                                key={String(on)}
                                type="button"
                                aria-pressed={preview === on}
                                onClick={() => setPreview(on)}
                            >
                                {t(
                                    on
                                        ? 'documents.preview'
                                        : 'documents.write',
                                )}
                            </button>
                        ))}
                    </div>
                </div>
                {preview ? (
                    <div className="max-h-[52svh] min-h-[240px] overflow-y-auto rounded-[12px] border border-[var(--border)] p-4">
                        <Markdown rich text={form.data.content} />
                    </div>
                ) : (
                    <Textarea
                        id="doc-content"
                        rows={18}
                        className="max-h-[52svh] font-mono"
                        spellCheck={false}
                        value={form.data.content}
                        aria-invalid={err.content ? true : undefined}
                        onChange={(e) =>
                            form.setData('content', e.target.value)
                        }
                    />
                )}
                <InputError message={err.content} />
            </div>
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
