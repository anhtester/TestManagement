import { minLength } from '@/lib/password';

export type Rules = {
    required?: boolean;
    /** type của ô: chỉ email và url có định dạng để kiểm */
    type?: string;
    /** Chuỗi passwordrules của server: "minlength: 12; required: lower; …" */
    password?: string | null;
    /** Khoảng số cho phép, ghi "1-500" ở data-range */
    range?: string | null;
    /** Ô nhập lại: giá trị phải giống ô này */
    same?: string;
};

export type Problem = {
    key: string;
    params?: Record<string, string | number>;
    /** Phần còn thiếu, mỗi phần là một khoá dịch */
    missing?: string[];
};

/** Loại ký tự mật khẩu, cùng cách nhận với Illuminate\Validation\Rules\Password */
const KINDS: Record<string, RegExp> = {
    upper: /\p{Lu}/u,
    lower: /\p{Ll}/u,
    digit: /\p{N}/u,
    special: /[\p{Z}\p{S}\p{P}]/u,
};

function url(value: string): boolean {
    try {
        return ['http:', 'https:'].includes(new URL(value).protocol);
    } catch {
        return false;
    }
}

function password(value: string, rules: string): Problem | null {
    const min = minLength(rules);
    const count = Array.from(value).length;

    if (count < min) {
        return { key: 'check.min', params: { min, count } };
    }

    const missing = [...rules.matchAll(/required:\s*(\w+)/g)]
        .map((m) => m[1])
        .filter((kind) => KINDS[kind] && !KINDS[kind].test(value));

    return missing.length > 0
        ? {
              key: 'check.missing',
              missing: missing.map((kind) => `check.kind.${kind}`),
          }
        : null;
}

/**
 * Lỗi của một ô, tính ngay trên trình duyệt; null là chưa thấy gì sai. Chỉ gồm những luật server cũng áp dụng: server vẫn
 * kiểm tra lại và là nơi quyết định. typing: đang gõ dở, chưa rời ô.
 */
export function fieldProblem(
    value: string,
    rules: Rules,
    typing = false,
): Problem | null {
    const text = value.trim(); // server cũng cắt khoảng trắng hai đầu

    if (text === '') {
        return rules.required ? { key: 'check.required' } : null;
    }

    if (rules.same !== undefined) {
        // đang gõ và phần đã gõ vẫn đúng thì chưa báo
        return value === rules.same || (typing && rules.same.startsWith(value))
            ? null
            : { key: 'check.same' };
    }

    if (rules.type === 'email' && !/^[^\s@]+@[^\s@]+$/.test(text)) {
        return { key: 'check.email' };
    }

    if (rules.type === 'url' && !url(text)) {
        return { key: 'check.url' };
    }

    if (rules.range) {
        const [min, max] = rules.range.split('-').map(Number);
        const number = Number(text);

        if (!Number.isInteger(number) || number < min || number > max) {
            return { key: 'check.range', params: { min, max } };
        }
    }

    return rules.password ? password(value, rules.password) : null;
}
