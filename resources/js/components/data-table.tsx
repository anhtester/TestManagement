import { useLayoutEffect, useRef } from 'react';
import type { ComponentProps, CSSProperties } from 'react';
import type { Columns } from '@/hooks/use-columns';
import { cn, tableWidth } from '@/lib/utils';

/**
 * Bảng theo UI Kit với cột do useColumns sắp: ẩn, đổi thứ tự, ghim khi cuộn ngang.
 * compact: ở điện thoại không ép bề rộng tối thiểu (trang tự ẩn bớt cột bằng className).
 */
export default function DataTable<T extends { id: number | string }>({
    columns,
    rows,
    minWidth,
    compact = false,
    rowProps,
    ...bodyProps
}: {
    columns: Columns<T>;
    rows: T[];
    /** Bề rộng tối thiểu khi hiện đủ cột; ẩn bớt cột thì giảm theo */
    minWidth: number;
    compact?: boolean;
    rowProps?: (row: T) => ComponentProps<'tr'>;
} & Omit<ComponentProps<'tbody'>, 'children'>) {
    const table = useRef<HTMLTableElement>(null);
    const { shown, total } = columns;
    const lastLeft = shown.findLastIndex((c) => c.pin === 'left');
    const firstRight = shown.findIndex((c) => c.pin === 'right');
    const placing = shown.map((c) => `${c.id}:${c.pin ?? ''}`).join('|');

    // cột ghim đứng cách mép đúng bằng tổng bề rộng các cột ghim trước nó; đo lại khi bảng co giãn
    useLayoutEffect(() => {
        const el = table.current;
        const heads = [...(el?.tHead?.rows[0].cells ?? [])];

        if (!el || !heads.some((h) => h.dataset.pin)) {
            return;
        }

        const place = () => {
            for (const side of ['left', 'right']) {
                let offset = 0;

                for (const head of side === 'left'
                    ? heads
                    : heads.toReversed()) {
                    if (head.dataset.pin === side) {
                        el.style.setProperty(
                            `--pin-${head.cellIndex}`,
                            `${offset}px`,
                        );
                        offset += head.getBoundingClientRect().width;
                    }
                }
            }
        };
        const observer = new ResizeObserver(place);
        place();
        heads.forEach((h) => observer.observe(h));

        return () => observer.disconnect();
    }, [placing]);

    const pinProps = (i: number) => {
        const { pin } = shown[i];

        return pin
            ? {
                  'data-pin': pin,
                  'data-pin-edge':
                      i === lastLeft || i === firstRight ? '' : undefined,
                  style: { [pin]: `var(--pin-${i})` } as CSSProperties,
              }
            : {};
    };

    return (
        <div className="table-wrap">
            <table
                ref={table}
                className={cn(
                    'table',
                    compact
                        ? 'md:min-w-[var(--table-min)]'
                        : 'min-w-[var(--table-min)]',
                )}
                style={
                    {
                        '--table-min': tableWidth(
                            (minWidth * shown.length) / total,
                        ),
                    } as CSSProperties
                }
            >
                <thead>
                    <tr>
                        {shown.map((c, i) => (
                            <th
                                key={c.id}
                                scope="col"
                                className={cn(c.className, c.headClass)}
                                {...pinProps(i)}
                            >
                                {c.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody {...bodyProps}>
                    {rows.map((row) => (
                        <tr key={row.id} {...rowProps?.(row)}>
                            {shown.map((c, i) => (
                                <td
                                    key={c.id}
                                    className={cn(
                                        c.className,
                                        c.cellClass?.(row),
                                    )}
                                    {...pinProps(i)}
                                >
                                    {c.cell(row)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
