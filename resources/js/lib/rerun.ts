/**
 * Khoá chữ của nút chạy lại, đúng loại sẽ chạy: "Chạy lại 10 mục Fail" đứng cạnh "Fail 8" làm người đọc tưởng đếm sai,
 * vì nút gồm cả mục Blocked.
 */
export function rerunLabel(failed: number, blocked: number): string {
    if (blocked === 0) {
        return 'runs.rerun_failed';
    }

    return failed === 0 ? 'runs.rerun_blocked' : 'runs.rerun_both';
}
