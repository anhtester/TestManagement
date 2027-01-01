/** Kết quả tìm kèm đúng câu đã hỏi */
export type Lookup<T> = { q: string; rows: T };

/**
 * Kết quả của đúng chữ đang gõ, null khi còn là của câu cũ: gõ mã rồi Enter ngay thì không được chọn nhầm mục đầu của danh
 * sách trước đó.
 */
export const answerOf = <T>(found: Lookup<T> | null, typed: string): T | null =>
    found?.q === typed.trim() ? found.rows : null;
