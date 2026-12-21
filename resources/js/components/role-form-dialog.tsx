import { Form } from '@inertiajs/react';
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
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import type { RoleRow } from '@/types/role';

/** /admin/roles?role=reviewer: server đưa về đây sau khi tạo để mở sẵn vai trò mới */
export const roleInUrl = (url: string) =>
    new URLSearchParams(url.split('?')[1] ?? '').get('role');

/** Thêm vai trò mới, nhân bản một vai trò (source), hoặc sửa tên vai trò tự tạo (editing). */
export default function RoleFormDialog({
    editing,
    source,
    roles,
    onClose,
    onCreated,
}: {
    editing?: RoleRow;
    source?: RoleRow;
    roles: RoleRow[];
    onClose: () => void;
    onCreated: (name: string) => void;
}) {
    const t = useT();
    const [from, setFrom] = useState(source?.name ?? '');
    const title = editing
        ? 'admin.roles.edit'
        : source
          ? 'admin.roles.duplicate'
          : 'admin.roles.add';
    const initialLabel = source
        ? t('admin.roles.copy_name', { name: t(`roles.${source.name}`) })
        : (editing?.label ?? '');

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{t(title)}</DialogTitle>
                <DialogDescription>
                    {t(
                        editing
                            ? 'admin.roles.edit_help'
                            : 'admin.roles.add_help',
                    )}
                </DialogDescription>
                <Form
                    noValidate
                    action={
                        editing ? `/admin/roles/${editing.id}` : '/admin/roles'
                    }
                    method={editing ? 'patch' : 'post'}
                    transform={(data) =>
                        editing ? data : { ...data, copy_from: from || null }
                    }
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={(page) => {
                        if (!editing) {
                            onCreated(roleInUrl(page.url) ?? '');
                        }

                        onClose();
                    }}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="field">
                                <Label htmlFor="role-label">
                                    {t('admin.roles.label')}
                                </Label>
                                <Input
                                    id="role-label"
                                    name="label"
                                    required
                                    maxLength={50}
                                    autoComplete="off"
                                    defaultValue={initialLabel.slice(0, 50)}
                                    placeholder={t(
                                        'admin.roles.label_placeholder',
                                    )}
                                    aria-invalid={
                                        errors.label ? true : undefined
                                    }
                                />
                                <InputError message={errors.label} />
                            </div>
                            <div className="field">
                                <Label htmlFor="role-note">
                                    {t('admin.roles.note')}
                                </Label>
                                <Textarea
                                    id="role-note"
                                    name="description"
                                    rows={2}
                                    maxLength={255}
                                    defaultValue={editing?.description ?? ''}
                                    placeholder={t(
                                        'admin.roles.note_placeholder',
                                    )}
                                />
                                <InputError message={errors.description} />
                            </div>
                            {!editing && (
                                <div className="field">
                                    <Label htmlFor="role-from">
                                        {t('admin.roles.copy_from')}
                                    </Label>
                                    <Combobox
                                        id="role-from"
                                        value={from}
                                        onChange={setFrom}
                                        options={[
                                            {
                                                value: '',
                                                label: t(
                                                    'admin.roles.copy_none',
                                                ),
                                            },
                                            ...roles.map((r) => ({
                                                value: r.name,
                                                label: t(`roles.${r.name}`),
                                            })),
                                        ]}
                                    />
                                    <InputError message={errors.copy_from} />
                                </div>
                            )}
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {t('common.cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    data-test="submit-role"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    {t(
                                        editing
                                            ? 'common.save'
                                            : 'admin.roles.add_submit',
                                    )}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
