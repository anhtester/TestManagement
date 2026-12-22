import { describe, expect, it } from 'vite-plus/test';
import { changeLines } from '@/lib/audit';

/** Bộ chữ tối thiểu: đủ để thấy tra nhầm nhóm */
const WORDS: Record<string, string> = {
    'audit.field.status': 'Trạng thái',
    'audit.field.type': 'Loại',
    'audit.value.open': 'Chờ trả lời',
    'audit.value.active': 'Đang dùng',
    'tickets.status.done': 'Done',
    'runs.status.open': 'Đang chạy',
    'runs.status.done': 'Đã kết thúc',
    'plans.status.active': 'Đang chạy',
    'plans.status.done': 'Đã xong',
    'jobs.status.done': 'Đã xong',
    'changes.status.open': 'Chưa xử lý',
    'checklists.type.smoke': 'Smoke',
    'tickets.type.task': 'Task',
};
const t = (key: string) => WORDS[key] ?? key;
const status = (log: string | undefined, from: string, to: string) =>
    changeLines(
        { attributes: { status: to }, old: { status: from } },
        t,
        'vi',
        log,
    )[0];

describe('changeLines', () => {
    it('đọc trạng thái theo đúng loại đối tượng', () => {
        expect(status('test_run', 'open', 'done')).toMatchObject({
            old: 'Đang chạy',
            value: 'Đã kết thúc',
        });
        expect(status('milestone', 'active', 'done')).toMatchObject({
            old: 'Đang chạy',
            value: 'Đã xong',
        });
        expect(status('runner', 'done', 'done').value).toBe('Đã xong');
        expect(status('change_request', 'open', 'open').value).toBe(
            'Chưa xử lý',
        );
        expect(
            changeLines(
                { attributes: { type: 'smoke' } },
                t,
                'vi',
                'checklist',
            )[0].value,
        ).toBe('Smoke');
    });

    it('các nhóm khác giữ cách đọc cũ', () => {
        expect(status('module_note', 'open', 'open').value).toBe('Chờ trả lời');
        expect(status('requirement', 'active', 'active').value).toBe(
            'Đang dùng',
        );
        expect(status('work_item', 'done', 'done').value).toBe('Done');
        expect(status(undefined, 'open', 'open').value).toBe('Chờ trả lời');
    });
});
