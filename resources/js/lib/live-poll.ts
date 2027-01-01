import type { router } from '@inertiajs/react';

type Router = Pick<typeof router, 'on' | 'cancelAll'>;

/**
 * Trang vừa tự hỏi số liệu mới vừa cho đổi mục, đổi bộ lọc: lượt hỏi của mục cũ về sau thì đè mục vừa mở, chấm nhầm test case
 * (Inertia chỉ bỏ trả lời muộn khi sang đường dẫn khác). Người dùng bấm gì thì bỏ lượt hỏi đang chờ, và không hỏi thêm tới khi
 * xong. Nhịp hỏi giữ nguyên nên bấm liên tục vẫn có số mới.
 */
export function holdPolls(router: Router): () => void {
    const visiting = new Set<string>();
    const stops = [
        router.on('before', (event) => {
            const { poll } = event.detail.visit as { poll?: boolean };

            if (poll && visiting.size > 0) {
                event.preventDefault();
            }
        }),
        router.on('start', ({ detail: { visit } }) => {
            if (!visit.async) {
                visiting.add(visit.id);
                router.cancelAll({
                    async: true,
                    prefetch: false,
                    sync: false,
                });
            }
        }),
        router.on('finish', ({ detail: { visit } }) => {
            visiting.delete(visit.id);
        }),
    ];

    return () => stops.forEach((stop) => stop());
}
