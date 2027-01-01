/**
 * Bộ lọc vừa gửi mà server chưa trả lời. Đổi tiếp ô khác lúc này phải tính từ đây: trang vẫn giữ bộ lọc cũ, và lượt gửi sau cắt
 * ngang lượt trước, nên tính từ trang thì ô đổi trước mất. Trả lời xong thì lại theo trang (kể cả khi bấm Back).
 */
export function createPendingFilters<T extends object>() {
    let waiting: T | null = null;

    return {
        /** Bộ lọc để gửi: những gì đang chờ, hoặc đang thấy trên trang, cộng thay đổi này */
        next: (shown: T, change: Partial<T>): T => {
            waiting = { ...(waiting ?? shown), ...change };

            return waiting;
        },
        /** Lượt gửi này xong hoặc bị huỷ; lượt mới hơn đang chờ thì giữ */
        done: (sent: T): void => {
            if (waiting === sent) {
                waiting = null;
            }
        },
    };
}
