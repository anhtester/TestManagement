import { Head, router } from '@inertiajs/react';
import {
    FileArchive,
    FileText,
    FolderOpen,
    TriangleAlert,
    Upload,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import CodeText from '@/components/code-text';
import Heading from '@/components/heading';
import ImportRows, {
    ResultFilter,
    ResultPill,
    StatPills,
} from '@/components/import-rows';
import InputError from '@/components/input-error';
import TemplateLinks from '@/components/template-links';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import ProjectLayout from '@/layouts/project-layout';
import { postJson } from '@/lib/http';
import {
    docsPath,
    hasData,
    isExcel,
    isMacJunk,
    isZip,
    packageCode,
} from '@/lib/import-files';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { takeOver } from '@/lib/pending-files';
import { unzipText, UnzipError } from '@/lib/unzip';
import type { FileReport, ImportFile, ImportResult } from '@/types/import';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

/** Ba cách chọn: từng file, cả thư mục docs/, gói zip của nút Xuất cả dự án */
const PICKERS = [
    { kind: 'files', icon: FileText, accept: '.md,.xlsx' },
    { kind: 'folder', icon: FolderOpen, accept: '.md' },
    { kind: 'zip', icon: FileArchive, accept: '.zip' },
] as const;

/** File Excel gửi đi dạng base64: đọc bằng data URL rồi bỏ phần đầu */
function readBase64(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () =>
            resolve(
                typeof reader.result === 'string'
                    ? reader.result.replace(/^[^,]*,/, '')
                    : '',
            );
        reader.onerror = () => reject(reader.error ?? new Error());
        reader.readAsDataURL(file);
    });
}

export default function ImportCreate({
    project,
    can,
    limits,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    limits: { files: number; fileKb: number; totalKb: number };
}) {
    const t = useT();
    const locale = useLocale();
    const base = `/projects/${project.code}/imports`;
    const [files, setFiles] = useState<ImportFile[]>([]);
    const [reports, setReports] = useState<FileReport[] | null>(null);
    /** lý do bỏ qua => các file: cả thư mục docs/ có thể bỏ qua hàng chục file cùng một lý do */
    const [skipped, setSkipped] = useState<Record<string, string[]>>({});
    const skippedCount = Object.values(skipped).flat().length;
    const [accept, setAccept] = useState(false);
    // mục bị chặn vì trông như mật khẩu, ghi lại lúc chưa xác nhận để ô xác nhận không biến mất
    const [suspects, setSuspects] = useState(0);
    // mục đã sửa trên web mà file cũng đổi; mặc định giữ bản web
    const [overwrite, setOverwrite] = useState(false);
    const [conflicts, setConflicts] = useState(0);
    const [filter, setFilter] = useState<ImportResult | null>(null);
    const [busy, setBusy] = useState<'read' | 'save' | null>(null);
    const [error, setError] = useState<string>();

    const reset = () => {
        setFiles([]);
        setReports(null);
        setSkipped({});
        setAccept(false);
        setSuspects(0);
        setOverwrite(false);
        setConflicts(0);
        setFilter(null);
        setError(undefined);
    };

    const preview = async (
        list: ImportFile[],
        acceptSuspects: boolean,
        overwriteWeb = overwrite,
    ) => {
        setBusy('read');
        setError(undefined);

        try {
            const res = await postJson<{ files: FileReport[] }>(
                `${base}/preview`,
                {
                    files: list,
                    accept_suspects: acceptSuspects,
                    overwrite_web: overwriteWeb,
                },
            );

            if (!res.ok) {
                throw new Error(Object.values(res.errors)[0]);
            }

            const found = res.data.files;
            const used = found.filter((f) => f.status !== 'ignored');
            const ignored = found.filter((f) => f.status === 'ignored');
            setReports(used);
            // lần gửi sau chỉ còn file có dữ liệu của project này
            setFiles(list.filter((f) => used.some((u) => u.path === f.path)));
            setSkipped((s) =>
                ignored.reduce(
                    (all, { path, message }) => ({
                        ...all,
                        [message ?? '']: [...(all[message ?? ''] ?? []), path],
                    }),
                    s,
                ),
            );

            if (!overwriteWeb) {
                setConflicts(
                    used.flatMap((f) => f.rows).filter((r) => r.conflict)
                        .length,
                );
            }

            if (!acceptSuspects) {
                setSuspects(
                    used.flatMap((f) => f.rows).filter((r) => r.suspect).length,
                );
            }
        } catch (e) {
            setError((e as Error).message || t('imports.read_failed'));
        } finally {
            setBusy(null);
        }
    };

    const openFile = async (f: File): Promise<ImportFile[]> => [
        {
            path: f.webkitRelativePath || f.name,
            content: isExcel(f.name) ? await readBase64(f) : await f.text(),
        },
    ];

    /** Gói Xuất cả dự án: lấy mọi file Markdown; Excel ticket trong gói chỉ để xem */
    const openZip = async (f: File): Promise<ImportFile[]> => {
        let found: ImportFile[];

        try {
            found = await unzipText(
                f,
                (path) => /\.md$/i.test(path) && !isMacJunk(path),
                limits.totalKb * 1024,
            );
        } catch (e) {
            throw new Error(
                e instanceof UnzipError && e.reason === 'too_large'
                    ? t('ingest.total_too_large', { mb: limits.totalKb / 1024 })
                    : t('imports.bad_zip', { name: f.name }),
            );
        }

        const code = packageCode(found);

        if (code !== null && code !== project.code) {
            throw new Error(
                t('imports.zip_of_other_project', {
                    name: f.name,
                    code,
                    own: project.code,
                }),
            );
        }

        // README đầu gói chỉ ghi số liệu, không phải dữ liệu
        return found.filter(
            ({ path }) => !/^(?:[^/]+\/)?README\.md$/i.test(path),
        );
    };

    const choose = async (picked: ArrayLike<File> | null, folder: boolean) => {
        // chọn cả thư mục thì chỉ lấy Markdown: file Excel lẫn trong đó thường không phải để nhập
        const all = Array.from(picked ?? []).filter(
            (f) =>
                (folder ? /\.md$/i : /\.(md|xlsx|zip)$/i).test(f.name) &&
                !isMacJunk(f.name),
        );

        if (!picked?.length) {
            return;
        }

        reset();

        if (all.length === 0) {
            setError(t('imports.no_markdown'));

            return;
        }

        const big = all.find(
            (f) => !isZip(f.name) && f.size > limits.fileKb * 1024,
        );

        if (big) {
            setError(
                t('ingest.too_large', {
                    name: big.name,
                    mb: limits.fileKb / 1024,
                }),
            );

            return;
        }

        setBusy('read');
        let read: ImportFile[];

        try {
            read = (
                await Promise.all(
                    all.map((f) => (isZip(f.name) ? openZip(f) : openFile(f))),
                )
            )
                .flat()
                .map((f) => ({ ...f, path: docsPath(f.path) }));
        } catch (e) {
            setBusy(null);
            setError((e as Error).message || t('imports.read_failed'));

            return;
        }

        const useful = read.filter(hasData);
        const empty = read.filter((f) => !hasData(f)).map((f) => f.path);
        setSkipped(empty.length > 0 ? { [t('ingest.no_table')]: empty } : {});
        // đếm byte như server: chữ có dấu chiếm 2–3 byte
        const size = new Blob(useful.map((f) => f.content)).size;

        if (useful.length === 0 || useful.length > limits.files) {
            setBusy(null);
            setError(
                useful.length === 0
                    ? t('imports.nothing')
                    : t('imports.too_many', {
                          max: formatNumber(limits.files, locale),
                      }),
            );
        } else if (size > limits.totalKb * 1024) {
            setBusy(null);
            setError(
                t('ingest.total_too_large', { mb: limits.totalKb / 1024 }),
            );
        } else {
            await preview(useful, false);
        }
    };

    // file đã chọn sẵn ở màn khác (nút Nhập file bug ở màn Ticket): đọc luôn, không bắt chọn lại
    const start = useRef(choose);
    useEffect(() => {
        void start.current(takeOver(), false);
    }, []);

    const save = () =>
        router.post(
            base,
            { files, accept_suspects: accept, overwrite_web: overwrite },
            {
                onStart: () => setBusy('save'),
                onFinish: () => setBusy(null),
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? undefined),
            },
        );

    const setPlatform = (path: string, platform: string) => {
        const next = files.map((f) =>
            f.path === path ? { ...f, platform } : f,
        );
        setFiles(next);
        void preview(next, accept);
    };

    const rows = reports?.flatMap((f) => f.rows) ?? [];
    const counts: Partial<Record<ImportResult, number>> = {};

    for (const r of rows) {
        counts[r.result] = (counts[r.result] ?? 0) + 1;
    }

    const willWrite = (counts.created ?? 0) + (counts.updated ?? 0);
    const newModules = [
        ...new Set(reports?.flatMap((f) => f.new_modules) ?? []),
    ];

    return (
        <>
            <Head title={`${t('imports.new')} · ${project.code}`} />
            <ProjectLayout project={project} can={can} back={base}>
                <section className="card grid gap-5">
                    <Heading
                        variant="small"
                        title={t('imports.new')}
                        description={t('imports.new_help')}
                    />
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {PICKERS.map(({ kind, icon: Icon, accept: types }) => (
                            <label key={kind} className="file">
                                <input
                                    className="file__input"
                                    type="file"
                                    multiple={kind !== 'zip'}
                                    accept={types}
                                    disabled={busy !== null}
                                    data-test={`import-${kind}`}
                                    // chọn cả thư mục docs/ của repo skills
                                    {...(kind === 'folder'
                                        ? { webkitdirectory: '' }
                                        : {})}
                                    onChange={(e) => {
                                        void choose(
                                            e.target.files,
                                            kind === 'folder',
                                        );
                                        e.target.value = '';
                                    }}
                                />
                                <span
                                    className="ico ico-accent"
                                    aria-hidden="true"
                                >
                                    <Icon />
                                </span>
                                <span className="file__body">
                                    <span className="file__title">
                                        <CodeText
                                            text={t(`imports.pick_${kind}`)}
                                        />
                                    </span>
                                    <span className="file__meta">
                                        <CodeText
                                            text={t(
                                                `imports.pick_${kind}_help`,
                                            )}
                                        />
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                    <p className="muted" data-test="import-limits">
                        {t('imports.limits', {
                            files: formatNumber(limits.files, locale),
                            mb: formatNumber(limits.totalKb / 1024, locale),
                        })}
                    </p>
                    <div className="grid gap-3">
                        <span className="muted">
                            {t('imports.template_help')}
                        </span>
                        <TemplateLinks projectCode={project.code} />
                    </div>
                    <InputError message={error} />
                    {busy === 'read' && (
                        <p
                            className="muted flex items-center gap-2"
                            role="status"
                        >
                            <Spinner />
                            {t('imports.reading')}
                        </p>
                    )}
                </section>

                {reports && (
                    <section
                        className="card grid gap-5"
                        data-test="import-preview"
                    >
                        <Heading
                            variant="small"
                            title={t('imports.preview')}
                            description={t('imports.preview_help')}
                        />

                        {newModules.length > 0 && (
                            <div className="callout callout-blue">
                                <span>
                                    {t('imports.new_modules', {
                                        modules: newModules.join(', '),
                                    })}
                                </span>
                            </div>
                        )}

                        {suspects > 0 && (
                            <div className="callout callout-amber">
                                <TriangleAlert className="i" aria-hidden />
                                <div className="grid gap-2">
                                    <strong>
                                        {t('imports.suspects', {
                                            count: formatNumber(
                                                suspects,
                                                locale,
                                            ),
                                        })}
                                    </strong>
                                    <label className="check">
                                        <Checkbox
                                            data-test="accept-suspects"
                                            checked={accept}
                                            disabled={busy !== null}
                                            onCheckedChange={(on) => {
                                                setAccept(on === true);
                                                void preview(
                                                    files,
                                                    on === true,
                                                );
                                            }}
                                        />
                                        <span>
                                            {t('imports.accept_suspects')}
                                        </span>
                                    </label>
                                </div>
                            </div>
                        )}

                        {conflicts > 0 && (
                            <div className="callout callout-amber">
                                <TriangleAlert className="i" aria-hidden />
                                <label className="check">
                                    <Checkbox
                                        data-test="overwrite-web"
                                        checked={overwrite}
                                        disabled={busy !== null}
                                        onCheckedChange={(on) => {
                                            setOverwrite(on === true);
                                            void preview(
                                                files,
                                                accept,
                                                on === true,
                                            );
                                        }}
                                    />
                                    <span>
                                        {t('imports.overwrite_web', {
                                            count: formatNumber(
                                                conflicts,
                                                locale,
                                            ),
                                        })}
                                    </span>
                                </label>
                            </div>
                        )}

                        {rows.length > 0 && (
                            <ResultFilter
                                counts={counts}
                                value={filter}
                                onChange={setFilter}
                            />
                        )}

                        <ul className="grid gap-3">
                            {reports.map((file) => {
                                const shown = filter
                                    ? file.rows.filter(
                                          (r) => r.result === filter,
                                      )
                                    : file.rows;

                                if (filter && shown.length === 0) {
                                    return null;
                                }

                                return (
                                    <li
                                        key={file.path}
                                        className="grid gap-3 rounded-[12px] border border-[var(--border)] p-4"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <strong className="min-w-0 [overflow-wrap:anywhere]">
                                                {file.path}
                                            </strong>
                                            {file.status === 'denied' ? (
                                                <ResultPill result="blocked" />
                                            ) : (
                                                <StatPills stats={file.stats} />
                                            )}
                                        </div>
                                        {file.status === 'denied' && (
                                            <p className="text-[var(--fail)]">
                                                <CodeText
                                                    text={file.message ?? ''}
                                                />
                                            </p>
                                        )}
                                        {file.errors.map((e) => (
                                            <p
                                                key={e}
                                                className="text-[var(--fail)]"
                                            >
                                                <CodeText text={e} />
                                            </p>
                                        ))}
                                        {file.notices.map((n) => (
                                            <p
                                                key={n}
                                                className="text-[var(--block)]"
                                                data-test="import-notice"
                                            >
                                                <CodeText text={n} />
                                            </p>
                                        ))}
                                        {(file.needs_platform ||
                                            files.find(
                                                (f) => f.path === file.path,
                                            )?.platform) && (
                                            <div className="field max-w-[260px]">
                                                <Label
                                                    htmlFor={`pf-${file.path}`}
                                                >
                                                    {t('imports.platform')}
                                                </Label>
                                                <Combobox
                                                    id={`pf-${file.path}`}
                                                    value={file.platform ?? ''}
                                                    placeholder={t(
                                                        'imports.platform_pick',
                                                    )}
                                                    onChange={(p) =>
                                                        setPlatform(
                                                            file.path,
                                                            p,
                                                        )
                                                    }
                                                    options={[
                                                        'web',
                                                        'mobile',
                                                        'api',
                                                    ].map((p) => ({
                                                        value: p,
                                                        label: p,
                                                    }))}
                                                />
                                            </div>
                                        )}
                                        {shown.length > 0 && (
                                            <details
                                                // đổi bộ lọc thì mở lại đúng trạng thái
                                                key={filter ?? 'all'}
                                                open={
                                                    filter !== null ||
                                                    (file.stats.blocked ?? 0) >
                                                        0
                                                }
                                            >
                                                <summary className="cursor-pointer text-[var(--accent)]">
                                                    {t('imports.rows', {
                                                        count: formatNumber(
                                                            shown.length,
                                                            locale,
                                                        ),
                                                    })}
                                                </summary>
                                                <div className="mt-3">
                                                    <ImportRows
                                                        rows={
                                                            filter
                                                                ? shown
                                                                : [
                                                                      // dòng bị chặn cần xử lý nên đứng đầu
                                                                      ...shown.filter(
                                                                          (r) =>
                                                                              r.result ===
                                                                              'blocked',
                                                                      ),
                                                                      ...shown.filter(
                                                                          (r) =>
                                                                              r.result !==
                                                                              'blocked',
                                                                      ),
                                                                  ]
                                                        }
                                                    />
                                                </div>
                                            </details>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>

                        {reports.length === 0 && (
                            <div className="empty">{t('imports.nothing')}</div>
                        )}

                        {skippedCount > 0 && (
                            <details>
                                <summary className="cursor-pointer text-[var(--muted)]">
                                    {t('imports.skipped', {
                                        count: formatNumber(
                                            skippedCount,
                                            locale,
                                        ),
                                    })}
                                </summary>
                                <div className="mt-3 grid gap-4 [overflow-wrap:anywhere]">
                                    {Object.entries(skipped).map(
                                        ([reason, paths]) => (
                                            <div
                                                key={reason}
                                                className="grid gap-1"
                                                data-test="skipped-group"
                                            >
                                                <p>
                                                    <CodeText text={reason} />
                                                </p>
                                                <ul className="muted grid list-disc gap-1 pl-6">
                                                    {paths.map((path) => (
                                                        <li key={path}>
                                                            {path}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        ),
                                    )}
                                </div>
                            </details>
                        )}

                        <div className="form-actions sticky bottom-0 z-10 border-t border-[var(--border)] bg-[var(--surface)] py-3">
                            <Button
                                variant="neutral"
                                disabled={busy !== null}
                                onClick={reset}
                            >
                                {t('imports.again')}
                            </Button>
                            <Button
                                data-test="import-save"
                                disabled={busy !== null || willWrite === 0}
                                onClick={save}
                            >
                                {busy === 'save' ? <Spinner /> : <Upload />}
                                {willWrite === 0
                                    ? t('imports.no_change')
                                    : t('imports.save', {
                                          count: formatNumber(
                                              willWrite,
                                              locale,
                                          ),
                                      })}
                            </Button>
                        </div>
                    </section>
                )}
            </ProjectLayout>
        </>
    );
}

ImportCreate.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
