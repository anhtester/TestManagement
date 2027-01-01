/** Phần người chấm gõ, tích cho một mục của lần chạy */
export type ResultDraft = {
    failed_step: string;
    actual: string;
    note: string;
    steps: Record<string, 'pass' | 'fail'>;
};

/**
 * Còn chữ đã gõ hay bước đã tích mà chưa lưu, để hỏi trước khi sang mục khác. Mới bấm Fail mà chưa gõ gì thì không tính: bấm lại
 * không mất công, và chấm nhanh không bị hỏi.
 */
export function resultUnsaved(saved: ResultDraft, now: ResultDraft): boolean {
    return (
        (['failed_step', 'actual', 'note'] as const).some(
            (name) => now[name].trim() !== saved[name].trim(),
        ) ||
        Object.keys({ ...saved.steps, ...now.steps }).some(
            (no) => saved.steps[no] !== now.steps[no],
        )
    );
}
