import { useEffect, useRef, useState } from 'react';

const TYPING_MS = 350;

/**
 * Ô tìm của bộ lọc nằm trên địa chỉ trang: ngừng gõ một nhịp mới lọc.
 * - Chỉ người gõ mới hẹn giờ, nên lượt hẹn cũ không ghi đè lên Bỏ lọc.
 * - Server đổi từ khoá (tạo mục mới, bấm số ở báo cáo) thì ô đổi theo, không giữ chữ cũ.
 * So sau khi bỏ khoảng trắng hai đầu vì server cắt chúng đi: đang gõ "đăng " không bị mất dấu cách.
 */
export function useSearchBox(value: string, search: (q: string) => void) {
    const [q, setText] = useState(value);
    const sent = useRef(value);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const latest = useRef(search);

    useEffect(() => {
        latest.current = search;
    });
    useEffect(() => () => clearTimeout(timer.current), []);
    useEffect(() => {
        if (value.trim() !== sent.current.trim()) {
            clearTimeout(timer.current);
            sent.current = value;
            setText(value);
        }
    }, [value]);

    /** Gõ vào ô: hẹn giờ rồi mới lọc */
    const type = (next: string) => {
        clearTimeout(timer.current);
        setText(next);

        if (next.trim() !== sent.current.trim()) {
            timer.current = setTimeout(() => {
                sent.current = next;
                latest.current(next);
            }, TYPING_MS);
        }
    };

    /** Từ khoá này đi ngay (đổi bộ lọc khác, bấm Enter, Bỏ lọc): bỏ lượt hẹn */
    const send = (next: string) => {
        clearTimeout(timer.current);
        sent.current = next;
        setText(next);
    };

    return { q, type, send };
}
