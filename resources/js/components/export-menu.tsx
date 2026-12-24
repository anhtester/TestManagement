import { Download, FileCode2, FileSpreadsheet, FileText } from 'lucide-react';
import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useDownload } from '@/hooks/use-download';
import { useT } from '@/lib/i18n';

const FORMATS = {
    md: FileCode2,
    xlsx: FileSpreadsheet,
    csv: FileText,
} as const;

type Format = keyof typeof FORMATS;

/** Nút Xuất: ba định dạng, xuất đúng những mục đang lọc */
export default function ExportMenu({
    url,
    filters,
    secondary = false,
    formats = ['md', 'xlsx', 'csv'],
    labels = 'export',
}: {
    url: string;
    filters: Record<string, string>;
    /** Màn đã có nút chính khác (Tạo): nút Xuất thành nút viền, mỗi màn một nút chính */
    secondary?: boolean;
    /** Định dạng có ở màn này, theo thứ tự hiện */
    formats?: Format[];
    /** Tiền tố khoá chữ của từng định dạng: <labels>.<định dạng> và <labels>.<định dạng>_help */
    labels?: string;
}) {
    const t = useT();
    const { busy, download } = useDownload();
    const href = (format: string) =>
        `${url}/export?${new URLSearchParams({
            ...Object.fromEntries(
                Object.entries(filters).filter(
                    ([key, value]) => value !== '' && key !== 'open',
                ),
            ),
            format,
        })}`;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    data-test="export"
                    variant={secondary ? 'outline' : 'default'}
                    disabled={busy}
                    aria-busy={busy}
                >
                    {busy ? <Spinner /> : <Download />}
                    {t('export.button')}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-[380px] max-w-[92vw]">
                {formats
                    .map((format) => [format, FORMATS[format]] as const)
                    .map(([format, Icon]) => (
                        <DropdownMenuItem
                            key={format}
                            data-test={`export-${format}`}
                            className="items-start"
                            onSelect={() => void download(href(format))}
                        >
                            <Icon className="mt-1" aria-hidden="true" />
                            <span className="grid gap-0.5">
                                <strong>{t(`${labels}.${format}`)}</strong>
                                <span className="text-[var(--muted)]">
                                    <CodeText
                                        text={t(`${labels}.${format}_help`)}
                                    />
                                </span>
                            </span>
                        </DropdownMenuItem>
                    ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
