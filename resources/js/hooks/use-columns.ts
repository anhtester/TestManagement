import type { ReactNode } from 'react';
import { useSyncExternalStore } from 'react';
import { useColumnLayout } from '@/hooks/use-column-layout';
import type { SortDir, SortValue } from '@/hooks/use-sort';

export type Pin = 'left' | 'right';

export type Column<T> = {
    id: string;
    label: string;
    cell: (row: T) => ReactNode;
    /** Class cho cả ô tiêu đề và ô dữ liệu */
    className?: string;
    headClass?: string;
    cellClass?: (row: T) => string | undefined;
    /**
     * Bấm tiêu đề để sắp xếp. true: server sắp (bảng phân trang, mã cột phải có trong danh sách cho phép của server);
     * hàm: bảng đã nạp đủ dòng, sắp theo giá trị hàm trả về.
     */
    sort?: boolean | ((row: T) => SortValue);
    /** Chiều của lần bấm đầu, mặc định tăng dần */
    sortFirst?: SortDir;
    /** Cột rộng: mặc định chỉ hiện ở màn rất rộng, người dùng vẫn bật lên được */
    wideOnly?: boolean;
    /** Chưa dòng nào có dữ liệu ở cột này: không hiện, cũng không có trong menu; lựa chọn đã lưu vẫn giữ */
    empty?: boolean;
};

type Layout = {
    order: string[];
    hidden: string[];
    pins: Record<string, Pin>;
};

export type PlacedColumn<T> = Column<T> & { pin?: Pin };

const VERY_WIDE = '(min-width: 1536px)';

const subscribe = (callback: () => void) => {
    const query = window.matchMedia(VERY_WIDE);
    query.addEventListener('change', callback);

    return () => query.removeEventListener('change', callback);
};

const strings = (value: unknown): string[] =>
    Array.isArray(value) ? value.filter((v) => typeof v === 'string') : [];

/** Bản lưu có thể cũ hơn bảng hiện tại: bỏ cột không còn, thêm cột mới vào cuối */
function sanitize(saved: unknown, ids: string[], hidden: string[]): Layout {
    if (typeof saved !== 'object' || saved === null) {
        return { order: ids, hidden, pins: {} };
    }

    const { order, hidden: off, pins } = saved as Record<string, unknown>;
    const known = [...new Set(strings(order))].filter((id) => ids.includes(id));

    return {
        order: [...known, ...ids.filter((id) => !known.includes(id))],
        hidden: strings(off).filter((id) => ids.includes(id)),
        pins: Object.fromEntries(
            Object.entries(pins ?? {}).filter(
                ([id, pin]) =>
                    ids.includes(id) && (pin === 'left' || pin === 'right'),
            ),
        ),
    };
}

/**
 * Cột của một bảng theo ý từng người: thứ tự, ẩn / hiện, ghim trái / phải. Lưu vào tài khoản, máy nào đăng nhập cũng thấy.
 * Cột đầu là tên dòng: luôn hiện, luôn đứng đầu, không nằm trong menu.
 */
export function useColumns<T>(table: string, columns: Column<T>[]) {
    const [saved, save] = useColumnLayout(table);
    const veryWide = useSyncExternalStore(
        subscribe,
        () => window.matchMedia(VERY_WIDE).matches,
        () => true,
    );
    const [first, ...rest] = columns;
    const layout = sanitize(
        saved,
        rest.map((c) => c.id),
        veryWide ? [] : rest.filter((c) => c.wideOnly).map((c) => c.id),
    );
    const ordered = layout.order.flatMap(
        (id) => rest.find((c) => c.id === id) ?? [],
    );
    const shown: PlacedColumn<T>[] = ordered
        .filter((c) => !c.empty && !layout.hidden.includes(c.id))
        .map((c) => ({ ...c, pin: layout.pins[c.id] }));
    const left = shown.filter((c) => c.pin === 'left');

    return {
        /** Các cột trong menu, theo thứ tự đã chọn */
        items: ordered
            .filter((c) => !c.empty)
            .map((c) => ({
                id: c.id,
                label: c.label,
                hidden: layout.hidden.includes(c.id),
                pin: layout.pins[c.id],
            })),
        /** Các cột hiện trong bảng: tên dòng, ghim trái, thường, ghim phải */
        shown: [
            // có cột ghim trái thì tên dòng đứng yên cùng, để không bị cột ghim che mất
            { ...first, pin: left.length ? ('left' as const) : undefined },
            ...left,
            ...shown.filter((c) => !c.pin),
            ...shown.filter((c) => c.pin === 'right'),
        ] as PlacedColumn<T>[],
        total: columns.length,
        customized: saved !== null,
        pinned: Object.keys(layout.pins).length > 0,
        reset: () => save(null),
        unpin: () => save({ ...layout, pins: {} }),
        // menu không liệt kê cột trống: sắp xong vẫn giữ chỗ cho nó
        reorder: (order: string[]) =>
            save({
                ...layout,
                order: [
                    ...order,
                    ...layout.order.filter((id) => !order.includes(id)),
                ],
            }),
        toggle: (id: string) =>
            save({
                ...layout,
                hidden: layout.hidden.includes(id)
                    ? layout.hidden.filter((h) => h !== id)
                    : [...layout.hidden, id],
            }),
        /** Bấm lại đúng bên đang ghim thì bỏ ghim */
        pin: (id: string, side: Pin) => {
            const { [id]: current, ...others } = layout.pins;
            save({
                ...layout,
                pins: current === side ? others : { ...others, [id]: side },
            });
        },
    };
}

export type Columns<T> = ReturnType<typeof useColumns<T>>;
