/** Ngày dạng yyyy-mm-dd theo giờ máy người dùng (toISOString lệch ngày vì đổi sang UTC) */
export function toIso(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function parseIso(value: string): Date | null {
    return /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T00:00:00`)
        : null;
}

/** Hôm nay cộng thêm số ngày */
export function daysFromToday(days: number, now = new Date()): string {
    return toIso(
        new Date(now.getFullYear(), now.getMonth(), now.getDate() + days),
    );
}

/** Từ hôm nay đến ngày đó còn mấy ngày; tính theo UTC để ngày đổi giờ mùa hè không làm lệch */
export function daysUntil(value: string, now = new Date()): number {
    const day = (iso: string) => Date.parse(`${iso}T00:00:00Z`) / 86_400_000;

    return day(value) - day(toIso(now));
}
