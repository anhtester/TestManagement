import { usePage } from '@inertiajs/react';
import { useState } from 'react';

function read(key: string): unknown {
    try {
        return JSON.parse(window.localStorage.getItem(key) ?? 'null');
    } catch {
        return null; // trình duyệt chặn lưu trữ, hoặc giá trị cũ bị hỏng
    }
}

/**
 * Nhớ một lựa chọn trên trình duyệt này, riêng từng tài khoản.
 * Giá trị đọc ra có thể là bản cũ hoặc bị sửa tay: nơi dùng phải tự kiểm lại.
 */
export function useStored(name: string): [unknown, (value: unknown) => void] {
    const { auth } = usePage().props;
    const key = `tm:${auth.user?.id ?? 0}:${name}`;
    const [value, setValue] = useState<unknown>(() =>
        typeof window === 'undefined' ? null : read(key),
    );

    const save = (next: unknown) => {
        setValue(next);

        try {
            if (next === null) {
                window.localStorage.removeItem(key);
            } else {
                window.localStorage.setItem(key, JSON.stringify(next));
            }
        } catch {
            // không lưu được thì vẫn dùng được trong lần mở này
        }
    };

    return [value, save];
}
