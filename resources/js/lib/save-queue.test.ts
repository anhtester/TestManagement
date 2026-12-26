import { describe, expect, it } from 'vite-plus/test';
import { saveQueue } from '@/lib/save-queue';

const tick = () => new Promise((done) => setTimeout(done));

describe('lưu ngầm lần lượt', () => {
    it('đang gửi thì chờ, chỉ gửi giá trị mới nhất của mỗi mục', async () => {
        const sent: string[] = [];
        const finish: (() => void)[] = [];
        const save = saveQueue<number>((key, value) => {
            sent.push(`${key}=${value}`);

            return new Promise<void>((done) => finish.push(done));
        });

        save('a', 1);
        save('a', 2);
        save('b', 5);
        save('a', 3);
        expect(sent).toEqual(['a=1']);

        finish[0]();
        await tick();
        finish[1]();
        await tick();
        expect(sent).toEqual(['a=1', 'a=3', 'b=5']);
    });

    it('một lần lưu hỏng không chặn các lần sau', async () => {
        const sent: number[] = [];
        const save = saveQueue<number>((_, value) => {
            sent.push(value);

            return value === 1
                ? Promise.reject(new Error())
                : Promise.resolve();
        });

        save('a', 1);
        await tick();
        save('a', 2);
        await tick();
        expect(sent).toEqual([1, 2]);
    });
});
