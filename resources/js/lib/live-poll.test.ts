import { describe, expect, it, vi } from 'vite-plus/test';
import { holdPolls } from '@/lib/live-poll';

type Visit = { id: string; async?: boolean; poll?: boolean };

function setup() {
    const on = new Map<string, (event: never) => void>();
    const cancelAll = vi.fn();
    const router = {
        on: (name: string, run: (event: never) => void) => {
            on.set(name, run);

            return () => on.delete(name);
        },
        cancelAll,
    } as unknown as Parameters<typeof holdPolls>[0];
    const stop = holdPolls(router);
    /** true: lượt này bị chặn */
    const fire = (name: string, visit: Visit) => {
        const preventDefault = vi.fn();
        on.get(name)?.({ detail: { visit }, preventDefault } as never);

        return preventDefault.mock.calls.length > 0;
    };

    return { on, cancelAll, stop, fire };
}

const poll: Visit = { id: 'p', async: true, poll: true };

describe('tự hỏi số liệu mới trong lúc người dùng đổi mục', () => {
    it('đổi mục thì bỏ lượt hỏi đang chờ, chỉ bỏ lượt chạy ngầm', () => {
        const { fire, cancelAll } = setup();
        fire('start', { id: 'a' });

        expect(cancelAll).toHaveBeenCalledWith({
            async: true,
            prefetch: false,
            sync: false,
        });
    });

    it('đang đổi mục thì không hỏi thêm, xong thì hỏi tiếp', () => {
        const { fire } = setup();
        expect(fire('before', poll)).toBe(false);
        fire('start', { id: 'a' });
        expect(fire('before', poll)).toBe(true);
        // bấm tiếp mục khác: lượt đầu bị cắt ngang báo xong, lượt sau vẫn đang chạy
        fire('start', { id: 'b' });
        fire('finish', { id: 'a' });
        expect(fire('before', poll)).toBe(true);
        fire('finish', { id: 'b' });
        expect(fire('before', poll)).toBe(false);
    });

    it('lượt hỏi ngầm không tự chặn mình, và không chặn việc người dùng bấm', () => {
        const { fire, cancelAll } = setup();
        fire('start', poll);
        expect(cancelAll).not.toHaveBeenCalled();
        fire('start', { id: 'a' });
        expect(fire('before', { id: 'b' })).toBe(false);
    });

    it('rời trang thì thôi nghe', () => {
        const { on, stop } = setup();
        stop();
        expect(on.size).toBe(0);
    });
});
