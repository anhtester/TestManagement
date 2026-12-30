import type { KeyboardEvent } from 'react';

/** Ô tên dài xuống dòng thay vì bị cắt, nhưng tên vẫn là một dòng: Enter gửi form như ô một dòng */
export const oneLine = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter') {
        e.preventDefault();
        e.currentTarget.form?.requestSubmit();
    }
};
