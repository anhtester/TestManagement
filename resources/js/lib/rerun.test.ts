import { expect, test } from 'vite-plus/test';
import { rerunLabel } from '@/lib/rerun';

test('nút chạy lại ghi đúng loại sẽ chạy', () => {
    expect(rerunLabel(8, 0)).toBe('runs.rerun_failed');
    expect(rerunLabel(0, 2)).toBe('runs.rerun_blocked');
    expect(rerunLabel(8, 2)).toBe('runs.rerun_both');
});
