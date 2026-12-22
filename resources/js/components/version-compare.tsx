import { useState } from 'react';
import LoadState from '@/components/load-state';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { useJson } from '@/hooks/use-json';
import { formatDateTime } from '@/lib/audit';
import { diffWords } from '@/lib/diff';
import { useLocale, useT } from '@/lib/i18n';
import { cellLines } from '@/lib/markdown';

type Version = {
    version: number;
    source: string;
    author: string | null;
    created_at: string | null;
    snapshot: Record<string, unknown>;
};

/** Trường có tên hiển thị riêng cho từng giá trị */
const VALUE_PREFIX: Record<string, string> = {
    status: 'audit.value',
    platform: 'assets.platform',
    platforms: 'assets.platform',
    priority: 'assets.level',
    risk_level: 'assets.level',
    automation: 'assets.automation',
    level: 'notes.level',
    kind: 'audit.value',
};

function toText(
    field: string,
    value: unknown,
    t: (key: string) => string,
): string {
    if (value === null || value === undefined) {
        return '';
    }

    if (Array.isArray(value)) {
        return value.map((v) => toText(field, v, t)).join(', ');
    }

    if (typeof value === 'boolean') {
        return t(value ? 'audit.value.yes' : 'audit.value.no');
    }

    // cột thêm từ tài liệu: tên cột → nội dung, mỗi cột một đoạn
    if (typeof value === 'object') {
        return Object.entries(value)
            .map(([k, v]) => `${k}: ${cellLines(String(v)).join('\n')}`)
            .join('\n');
    }

    const text = typeof value === 'string' ? value : JSON.stringify(value);

    return VALUE_PREFIX[field]
        ? t(`${VALUE_PREFIX[field]}.${text}`)
        : cellLines(text).join('\n');
}

/** So sánh hai phiên bản: từng trường khác nhau, đánh dấu chữ bỏ đi và chữ thêm vào */
export default function VersionCompare({
    projectCode,
    type,
    id,
}: {
    projectCode: string;
    type: 'requirement' | 'test_case' | 'module_note' | 'project_document';
    id: number;
}) {
    const t = useT();
    const locale = useLocale();
    const { data, failed, retry } = useJson<Version[]>(
        `/projects/${projectCode}/versions/${type}/${id}`,
    );
    const [picked, setPicked] = useState<{ from?: string; to?: string }>({});

    if (data === null) {
        return (
            <LoadState
                failed={failed}
                error={t('assets.versions_error')}
                onRetry={retry}
            />
        );
    }

    const describe = (v: Version) =>
        `${t('assets.version', { n: v.version })} · ${formatDateTime(v.created_at, locale)} · ${v.author ?? t('audit.system')} · ${t(`assets.source.${v.source}`)}`;

    if (data.length < 2) {
        return (
            <div className="grid gap-2">
                {data.map((v) => (
                    <p key={v.version}>{describe(v)}</p>
                ))}
                <p className="muted">{t('assets.one_version')}</p>
            </div>
        );
    }

    // mới nhất đứng đầu: mặc định so bản mới nhất với bản ngay trước nó
    const to = data.find((v) => String(v.version) === picked.to) ?? data[0];
    const from = data.find((v) => String(v.version) === picked.from) ?? data[1];
    const options = data.map((v) => ({
        value: String(v.version),
        label: describe(v),
    }));
    const fields = Object.keys({ ...from.snapshot, ...to.snapshot })
        .map((field) => ({
            field,
            before: toText(field, from.snapshot[field], t),
            after: toText(field, to.snapshot[field], t),
        }))
        .filter((f) => f.before !== f.after);

    return (
        <div className="grid gap-5" data-test="versions">
            <div className="grid gap-4">
                <div className="field">
                    <Label htmlFor="version-from">
                        {t('assets.compare_from')}
                    </Label>
                    <Combobox
                        id="version-from"
                        value={String(from.version)}
                        options={options}
                        onChange={(v) => setPicked((p) => ({ ...p, from: v }))}
                    />
                </div>
                <div className="field">
                    <Label htmlFor="version-to">{t('assets.compare_to')}</Label>
                    <Combobox
                        id="version-to"
                        value={String(to.version)}
                        options={options}
                        onChange={(v) => setPicked((p) => ({ ...p, to: v }))}
                    />
                </div>
            </div>
            {fields.length === 0 && (
                <div className="empty">{t('assets.no_difference')}</div>
            )}
            {fields.map((f) => (
                <section key={f.field} className="grid gap-2">
                    <h3 className="text-base font-semibold text-[var(--muted)]">
                        {t(`audit.field.${f.field}`)}
                    </h3>
                    <div className="diff">
                        {diffWords(f.before, f.after).map((part, i) =>
                            part.type === 'same' ? (
                                <span key={i}>{part.text}</span>
                            ) : part.type === 'del' ? (
                                <del key={i}>{part.text}</del>
                            ) : (
                                <ins key={i}>{part.text}</ins>
                            ),
                        )}
                    </div>
                </section>
            ))}
        </div>
    );
}
