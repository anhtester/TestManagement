import { Download, FileCode2, FileSpreadsheet, FileText } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useT } from '@/lib/i18n';

const FORMATS = [
    ['md', FileCode2],
    ['xlsx', FileSpreadsheet],
    ['csv', FileText],
] as const;

/** Nút Xuất: ba định dạng, xuất đúng những mục đang lọc */
export default function ExportMenu({
    url,
    filters,
    secondary = false,
}: {
    url: string;
    filters: Record<string, string>;
    /** Màn đã có nút chính khác (Tạo): nút Xuất thành nút viền, mỗi màn một nút chính */
    secondary?: boolean;
}) {
    const t = useT();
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
                >
                    <Download />
                    {t('export.button')}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-[380px] max-w-[92vw]">
                {FORMATS.map(([format, Icon]) => (
                    <DropdownMenuItem key={format} asChild>
                        {/* tải file: đi thẳng tới server, không qua Inertia */}
                        <a
                            href={href(format)}
                            download
                            data-test={`export-${format}`}
                            className="items-start text-[var(--text)] no-underline"
                        >
                            <Icon className="mt-1" aria-hidden="true" />
                            <span className="grid gap-0.5">
                                <strong>{t(`export.${format}`)}</strong>
                                <span className="text-[var(--muted)]">
                                    {t(`export.${format}_help`)}
                                </span>
                            </span>
                        </a>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
