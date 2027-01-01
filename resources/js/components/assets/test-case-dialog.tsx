import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { levelIcon, platformIcon } from '@/components/asset-pills';
import ModuleField from '@/components/assets/module-field';
import RequirementField from '@/components/assets/requirement-field';
import TokenField from '@/components/assets/token-field';
import CodeText from '@/components/code-text';
import RichText from '@/components/editor/rich-text';
import InputError from '@/components/input-error';
import MoreFields from '@/components/more-fields';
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
import { changedFields, pickFields } from '@/lib/changed-fields';
import { fixLinks } from '@/lib/editor-markdown';
import { useT } from '@/lib/i18n';
import { cellToMarkdown, isBlank, keepCell } from '@/lib/markdown';
import type { AutomationValue, Level, Platform } from '@/types/asset';

const LEVELS: Level[] = ['critical', 'high', 'medium', 'low'];
const AUTOMATION: AutomationValue[] = ['yes', 'partial', 'no'];
const PLATFORMS: Platform[] = ['web', 'mobile', 'api'];
const ROUNDS = ['V1', 'V2', 'V3', 'V4'];
/** Ô nội dung dài của bảng 13 cột */
const TEXTS = [
    'pre_condition',
    'steps',
    'test_data',
    'expected_result',
] as const;

/** Nằm trong mục "Thêm trường" */
const MORE = [
    'risk_level',
    'automation',
    'round',
    'group_code',
    'group_name',
    'req_ids',
] as const;

/** Test case đang có, dạng lưu (ô bảng có <br>) */
export type EditableCase = {
    key: string;
    /** Phiên bản đang xem, để server biết có ai sửa sau đó không */
    version?: number;
    title: string | null;
    platform: Platform;
    pre_condition: string | null;
    steps: string | null;
    test_data: string | null;
    expected_result: string | null;
    priority: Level | null;
    risk_level: Level | null;
    automation: AutomationValue | null;
    auto_type: string | null;
    round: string | null;
    tags: string[];
    group: { code: string | null; name: string | null } | null;
    requirements: { key: string }[];
};

type Form = {
    module: string;
    platform: Platform;
    scenario: string;
    pre_condition: string;
    steps: string;
    test_data: string;
    expected_result: string;
    priority: string;
    risk_level: string;
    automation: string;
    auto_type: string;
    round: string;
    group_code: string;
    group_name: string;
    tags: string[];
    req_ids: string[];
};

const cell = (text: string | null) =>
    isBlank(text) ? '' : fixLinks(cellToMarkdown(text ?? ''));

function initial(
    item: EditableCase | null,
    module: string,
    copy = false,
): Form {
    return {
        module,
        platform: item?.platform ?? 'web',
        scenario: item ? cellToMarkdown(item.title ?? '') : '',
        pre_condition: cell(item?.pre_condition ?? null),
        steps: cell(item?.steps ?? null),
        test_data: cell(item?.test_data ?? null),
        expected_result: cell(item?.expected_result ?? null),
        priority: item?.priority ?? '',
        risk_level: item?.risk_level ?? '',
        automation: item?.automation ?? '',
        auto_type: item?.auto_type ?? '',
        round: item?.round ?? '',
        group_code: item?.group?.code ?? '',
        group_name: item?.group?.name ?? '',
        // bản sao bắt đầu như test case đang dùng; sửa thì giữ nguyên, kể cả @Deprecated
        tags: (item?.tags ?? []).filter(
            (tag) => !copy || tag.toLowerCase() !== '@deprecated',
        ),
        req_ids: item?.requirements.map((r) => r.key) ?? [],
    };
}

function CaseForm({
    project,
    item: current,
    copyOf,
    modules,
    module,
    tags,
    onDone,
}: {
    project: string;
    item: EditableCase | null;
    /** Nhân bản: điền sẵn nội dung của test case này, lưu thành test case mới với mã mới */
    copyOf?: EditableCase;
    modules: { prefix: string; name: string }[];
    module: string;
    tags: string[];
    onDone: () => void;
}) {
    const t = useT();
    // bản lúc mở form: lưu bị từ chối thì trang tải bản mới về, form vẫn so với bản người dùng đã thấy
    const [item] = useState(current);
    const [opened] = useState(() =>
        initial(item ?? copyOf ?? null, module, !item && !!copyOf),
    );
    const form = useForm<Form>(opened);
    const { data, errors } = form;
    const [accepted, setAccepted] = useState(false);
    const base = `/projects/${project}/test-cases`;
    const err = errors as Partial<Record<string, string>>;
    const firstError = (prefix: string) =>
        Object.entries(err).find(([k]) => k.startsWith(prefix))?.[1];

    const submit = (acceptSuspects = accepted) => {
        setAccepted(acceptSuspects);
        form.transform((d) => {
            const body = {
                platform: d.platform,
                scenario: keepCell(d.scenario, item?.title),
                ...Object.fromEntries(
                    TEXTS.map((k) => [k, keepCell(d[k], item?.[k]) || null]),
                ),
                priority: d.priority || null,
                risk_level: d.risk_level || null,
                automation: d.automation || null,
                auto_type: d.auto_type.trim() || null,
                round: d.round || null,
                group_code: d.group_code.trim() || null,
                group_name: d.group_name.trim() || null,
                tags: d.tags,
                req_ids: d.req_ids,
            };

            return {
                ...(item
                    ? {
                          ...pickFields(body, changedFields(opened, d)),
                          version: item.version,
                      }
                    : { ...body, module: d.module }),
                ...(!item && copyOf ? { copy_of: copyOf.key } : {}),
                accept_suspects: acceptSuspects,
            };
        });
        const options = { preserveScroll: true, onSuccess: onDone };

        if (item) {
            form.patch(`${base}/${item.key}`, options);
        } else {
            form.post(base, options);
        }
    };

    const select = (
        id: keyof Form,
        label: string,
        options: { value: string; label: string }[],
        allowEmpty = true,
    ) => (
        <div className="field">
            <Label htmlFor={`c-${id}`}>{label}</Label>
            <Combobox
                id={`c-${id}`}
                value={String(data[id])}
                placeholder={t('assets.not_set')}
                options={[
                    ...(allowEmpty
                        ? [{ value: '', label: t('assets.not_set') }]
                        : []),
                    ...options,
                ]}
                onChange={(v) => form.setData(id, v as never)}
            />
            <InputError message={err[id]} />
        </div>
    );

    return (
        <form
            noValidate
            className="grid gap-5"
            data-test="case-form"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="form-split">
                <div className="grid content-start gap-5">
                    <div className="field">
                        <Label htmlFor="c-scenario">
                            {t('audit.field.scenario')}
                        </Label>
                        <Textarea
                            id="c-scenario"
                            rows={1}
                            autosize
                            required
                            maxLength={20000}
                            value={data.scenario}
                            aria-invalid={err.scenario ? true : undefined}
                            onChange={(e) =>
                                form.setData('scenario', e.target.value)
                            }
                        />
                        <InputError message={err.scenario} />
                    </div>
                    {TEXTS.map((k) => (
                        <RichText
                            key={k}
                            id={`c-${k}`}
                            basic
                            rows={k === 'steps' ? 6 : 3}
                            maxLength={20000}
                            label={t(`audit.field.${k}`)}
                            value={data[k]}
                            error={err[k]}
                            onChange={(v) => form.setData(k, v)}
                        />
                    ))}
                </div>
                <div className="form-split__side">
                    {item ? (
                        <div className="field">
                            <span className="label">TC ID</span>
                            <span className="code-chip justify-self-start">
                                {item.key}
                            </span>
                            <p className="help">{t('assets.id_fixed')}</p>
                        </div>
                    ) : (
                        <ModuleField
                            id="c-module"
                            project={project}
                            value={data.module}
                            modules={modules}
                            error={err.module}
                            onChange={(v) => form.setData('module', v)}
                        />
                    )}
                    {select(
                        'platform',
                        t('audit.field.platform'),
                        PLATFORMS.map((p) => ({
                            value: p,
                            label: t(`assets.platform.${p}`),
                            icon: platformIcon(p),
                        })),
                        false,
                    )}
                    {select(
                        'priority',
                        'Priority',
                        LEVELS.map((l) => ({
                            value: l,
                            label: t(`assets.level.${l}`),
                            icon: levelIcon(l),
                        })),
                    )}
                    <div className="field">
                        <Label htmlFor="c-tags">Tags</Label>
                        <TokenField
                            id="c-tags"
                            value={data.tags}
                            suggestions={tags.map((value) => ({ value }))}
                            normalize={(v) => {
                                const tag = v.trim().replace(/\s+/g, '');

                                return tag === '' || tag.startsWith('@')
                                    ? tag
                                    : `@${tag}`;
                            }}
                            complete={/^@[\p{L}\d_-]+$/u}
                            placeholder="@Smoke"
                            invalid={!!firstError('tags')}
                            describedBy="c-tags-help"
                            onChange={(v) => form.setData('tags', v)}
                        />
                        <p className="help" id="c-tags-help">
                            <CodeText text={t('assets.tags_help')} />
                        </p>
                        <InputError message={firstError('tags')} />
                    </div>
                    {/* tester làm tay hiếm khi cần: gập lại, có dữ liệu thì mở sẵn để không ai tưởng là mất */}
                    <MoreFields
                        name="case"
                        remember={!item}
                        filled={MORE.some((k) => data[k].length > 0)}
                        error={MORE.some((k) => !!firstError(k))}
                    >
                        {select(
                            'risk_level',
                            'Risk Level',
                            LEVELS.map((l) => ({
                                value: l,
                                label: t(`assets.level.${l}`),
                                icon: levelIcon(l),
                            })),
                        )}
                        {select(
                            'automation',
                            'Automation',
                            AUTOMATION.map((a) => ({
                                value: a,
                                label: t(`assets.automation.${a}`),
                            })),
                        )}
                        {select(
                            'round',
                            t('audit.field.round'),
                            ROUNDS.map((r) => ({ value: r, label: r })),
                        )}
                        <div className="field">
                            <Label htmlFor="c-group_name">
                                {t('assets.group')}
                            </Label>
                            <div className="grid grid-cols-[minmax(0,6rem)_minmax(0,1fr)] gap-2">
                                <Input
                                    id="c-group_code"
                                    aria-label={t('assets.group_code')}
                                    placeholder="A"
                                    maxLength={10}
                                    value={data.group_code}
                                    onChange={(e) =>
                                        form.setData(
                                            'group_code',
                                            e.target.value,
                                        )
                                    }
                                />
                                <Textarea
                                    id="c-group_name"
                                    rows={1}
                                    autosize
                                    maxLength={255}
                                    value={data.group_name}
                                    onChange={(e) =>
                                        form.setData(
                                            'group_name',
                                            e.target.value.replace(/\n+/g, ' '),
                                        )
                                    }
                                />
                            </div>
                            <InputError
                                message={err.group_code ?? err.group_name}
                            />
                        </div>
                        <div className="field">
                            <Label htmlFor="c-req">Requirement</Label>
                            <RequirementField
                                id="c-req"
                                project={project}
                                value={data.req_ids}
                                invalid={!!firstError('req_ids')}
                                onChange={(v) => form.setData('req_ids', v)}
                            />
                            <InputError message={firstError('req_ids')} />
                        </div>
                    </MoreFields>
                </div>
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
                <Button disabled={form.processing} data-test="save-case">
                    {form.processing && <Spinner />}
                    {t(item ? 'common.save' : 'assets.case_create')}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Hộp tạo hoặc sửa test case, rộng hai cột như hộp tạo ticket. Mã do server cấp, không sửa được. */
export default function TestCaseDialog({
    trigger,
    ...props
}: {
    trigger: ReactNode;
    project: string;
    item: EditableCase | null;
    /** Nhân bản (đợt 4): hộp tạo mới điền sẵn nội dung test case này; server cấp TC ID mới */
    copyOf?: EditableCase;
    modules: { prefix: string; name: string }[];
    /** Module đang lọc: chọn sẵn khi tạo */
    module: string;
    tags: string[];
}) {
    const t = useT();
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent
                className="max-h-[92svh] overflow-y-auto sm:max-w-6xl"
                // đang viết dài mà lỡ bấm ra ngoài thì không mất
                onInteractOutside={(e) => e.preventDefault()}
            >
                <DialogTitle>
                    {props.item
                        ? t('assets.case_edit', { key: props.item.key })
                        : props.copyOf
                          ? t('assets.case_copy', { key: props.copyOf.key })
                          : t('assets.case_create')}
                </DialogTitle>
                <DialogDescription>
                    {t(
                        props.item
                            ? 'assets.case_edit_help'
                            : props.copyOf
                              ? 'assets.case_copy_help'
                              : 'assets.case_create_help',
                    )}
                </DialogDescription>
                {open && <CaseForm {...props} onDone={() => setOpen(false)} />}
            </DialogContent>
        </Dialog>
    );
}

/** Nút mở hộp tạo test case */
export function CreateCaseButton(
    props: Omit<Parameters<typeof TestCaseDialog>[0], 'trigger' | 'item'>,
) {
    const t = useT();

    return (
        <TestCaseDialog
            {...props}
            item={null}
            trigger={
                <Button data-test="new-case">
                    <Plus />
                    {t('assets.case_create')}
                </Button>
            }
        />
    );
}
