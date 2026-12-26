/**
 * Lưu ngầm lần lượt: mỗi lúc một yêu cầu, đổi liên tiếp cùng một mục thì chỉ gửi giá trị mới nhất.
 * Gửi song song thì lần đổi cũ có thể tới server sau và đè lần mới.
 */
export function saveQueue<T>(
    send: (key: string, value: T) => Promise<unknown>,
) {
    const waiting = new Map<string, T>();
    let busy = false;

    const run = async () => {
        busy = true;

        for (const [key, value] of waiting) {
            waiting.delete(key);

            try {
                await send(key, value);
            } catch {
                // mất mạng: lựa chọn vẫn dùng được tới khi đóng tab, lần đổi sau lưu lại
            }
        }

        busy = false;
    };

    return (key: string, value: T) => {
        waiting.set(key, value);

        if (!busy) {
            void run();
        }
    };
}
