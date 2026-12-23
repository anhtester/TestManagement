import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import NumberLink from '@/components/number-link';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatNumber, useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Phần của một dự án trong con số gộp, và danh sách ra đúng phần đó */
export type Part = { code: string; name: string; count: number; href: string };

/**
 * Con số gộp nhiều dự án. Danh sách nằm trong từng dự án, nên chỉ một dự án có số thì bấm là mở thẳng danh sách;
 * từ hai dự án thì bấm ra menu ghi số của từng dự án, chọn dự án nào mở danh sách dự án đó.
 */
export default function SplitLink({
    parts,
    children,
    className,
    test,
}: {
    parts: Part[];
    children: ReactNode;
    className?: string;
    test?: string;
}) {
    const t = useT();
    const locale = useLocale();
    const shown = parts.filter((p) => p.count > 0);

    if (shown.length < 2) {
        return (
            <NumberLink href={shown[0]?.href} className={className} test={test}>
                {children}
            </NumberLink>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={cn('num-link', className)}
                data-test={test}
            >
                {children}
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                className="max-h-(--radix-dropdown-menu-content-available-height) max-w-[min(420px,calc(100vw-24px))] overflow-y-auto"
            >
                <DropdownMenuLabel className="text-[var(--muted)]">
                    {t('dashboard.pick_project')}
                </DropdownMenuLabel>
                {shown.map((p) => (
                    <DropdownMenuItem key={p.code} asChild>
                        <Link href={p.href} data-test={`pick-${p.code}`}>
                            <span className="code-chip">{p.code}</span>
                            <span className="min-w-0 flex-1 [overflow-wrap:anywhere]">
                                {p.name}
                            </span>
                            <strong className="tabular-nums">
                                {formatNumber(p.count, locale)}
                            </strong>
                        </Link>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
