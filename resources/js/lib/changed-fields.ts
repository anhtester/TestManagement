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
