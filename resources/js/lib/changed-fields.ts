/**
 * Các ô người dùng đã sửa so với lúc mở form. Chỉ gửi những ô này, để không đè lên phần người khác hay AI vừa đổi ở ô khác.
 */
export function changedFields<T extends object>(
    opened: T,
    now: T,
): (keyof T)[] {
    return (Object.keys(now) as (keyof T)[]).filter(
        (name) => JSON.stringify(now[name]) !== JSON.stringify(opened[name]),
    );
}

/** Giữ lại các ô đã sửa trong nội dung sắp gửi */
export const pickFields = (
    body: Record<string, unknown>,
    names: PropertyKey[],
): Record<string, unknown> =>
    Object.fromEntries(
        Object.entries(body).filter(([name]) => names.includes(name)),
    );

/** Dấu vết từng ô do server cấp lúc mở form (App\Support\EditGuard) */
export type Seen = Record<string, string>;

/**
 * Phần gửi kèm form sửa: ô nào đã sửa, và dấu vết lúc mở form, để server không đè phần người khác vừa đổi. Tạo mới thì không có.
 */
export const editMarks = <T extends object>(
    opened: T,
    now: T,
    seen: Seen | null | undefined,
): { seen?: Seen; changed?: (keyof T)[] } =>
    seen ? { seen, changed: changedFields(opened, now) } : {};
