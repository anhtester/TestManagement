import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import type { ComponentProps } from 'react';
import { useSort } from '@/hooks/use-sort';
import type { SortDir } from '@/hooks/use-sort';

/** Ô tiêu đề cột bấm được để sắp xếp (.sort của UI Kit). local: bảng nạp đủ dòng, không hỏi server. */
export default function SortTh({
    column,
    first = 'asc',
    local = false,
    children,
    ...props
}: {
    column: string;
    /** Chiều của lần bấm đầu: mức độ, ngày thì thường muốn lớn / mới trước */
    first?: SortDir;
    local?: boolean;
} & ComponentProps<'th'>) {
    const sort = useSort();
    const active = sort.key === column;
    const direction = sort.dir === 'asc' ? 'ascending' : 'descending';
    const Icon = !active
        ? ChevronsUpDown
        : sort.dir === 'asc'
          ? ArrowUp
          : ArrowDown;

    return (
        <th scope="col" {...props} aria-sort={active ? direction : undefined}>
            <button
                type="button"
                className="sort"
                // UI Kit tô màu cột đang sắp theo thuộc tính trên nút
                aria-sort={active ? direction : undefined}
                data-test={`sort-${column}`}
                onClick={() => sort.toggle(column, first, local)}
            >
                {children}
                <Icon aria-hidden="true" />
            </button>
        </th>
    );
}
