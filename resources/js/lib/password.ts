/** Bỏ ký tự dễ nhầm khi đọc hoặc gõ lại: O 0 I l 1 */
const SETS = [
    'ABCDEFGHJKLMNPQRSTUVWXYZ',
    'abcdefghijkmnopqrstuvwxyz',
    '23456789',
    '!@#$%^&*-_=+?',
];

/** Số ngẫu nhiên 0…n-1 bằng bộ sinh an toàn; bỏ phần dư để mọi số có cơ hội như nhau */
function randomInt(n: number): number {
    const limit = Math.floor(0x100000000 / n) * n;
    const buffer = new Uint32Array(1);

    do {
        crypto.getRandomValues(buffer);
    } while (buffer[0] >= limit);

    return buffer[0] % n;
}

const pick = (set: string) => set[randomInt(set.length)];

/** Luôn có chữ hoa, chữ thường, chữ số và ký tự đặc biệt */
export function generatePassword(length: number): string {
    const all = SETS.join('');
    const chars = SETS.map(pick);

    while (chars.length < length) {
        chars.push(pick(all));
    }

    for (let i = chars.length - 1; i > 0; i--) {
        const j = randomInt(i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }

    return chars.join('');
}

/** Độ dài tối thiểu ghi trong chuỗi passwordrules: "minlength: 12; required: lower; …" */
export function minLength(rules: string): number {
    return Number(/minlength:\s*(\d+)/.exec(rules)?.[1] ?? 8);
}

/** 0 = trống · 1 yếu · 2 trung bình · 3 khá · 4 mạnh */
export function passwordScore(value: string, min: number): 0 | 1 | 2 | 3 | 4 {
    if (value === '') {
        return 0;
    }

    const kinds = [/\p{Lu}/u, /\p{Ll}/u, /\d/, /[^\p{L}\d\s]/u].filter((r) =>
        r.test(value),
    ).length;

    if (value.length < min || kinds < 2) {
        return 1;
    }

    return kinds === 4 && value.length >= 12 ? 4 : kinds >= 3 ? 3 : 2;
}
