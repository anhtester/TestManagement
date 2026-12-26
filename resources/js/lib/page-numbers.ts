/**
 * Các số trang hiện trên thanh phân trang: luôn có trang đầu, trang cuối, trang đang xem và hai trang bên cạnh; null là chỗ
 * bỏ qua (dấu …). Từ 7 trang trở xuống thì hiện hết. Bỏ qua đúng một trang thì hiện luôn trang đó thay cho dấu ….
 */
export function pageNumbers(current: number, last: number): (number | null)[] {
    const near = new Set(
        last <= 7
            ? Array.from({ length: last }, (_, i) => i + 1)
            : [1, last, current - 1, current, current + 1],
    );
    const shown = [...near]
        .filter((n) => n >= 1 && n <= last)
        .sort((a, b) => a - b);

    return shown.flatMap((n, i) => {
        const gap = i === 0 ? 1 : n - shown[i - 1];

        return gap === 1 ? [n] : gap === 2 ? [n - 1, n] : [null, n];
    });
}

/** Địa chỉ của trang n, dựng từ địa chỉ trang trước hoặc sau nên giữ đủ bộ lọc và cách sắp xếp */
export function pageUrl(sample: string, n: number): string {
    return sample.replace(/([?&]page=)\d+/, `$1${n}`);
}
