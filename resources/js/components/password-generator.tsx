import { Check, Copy, Info, KeyRound } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { useT } from '@/lib/i18n';
import { generatePassword, minLength, passwordScore } from '@/lib/password';

const MAX = 72;
const LEVELS = ['', 'weak', 'fair', 'good', 'strong'] as const;

/** Bốn vạch độ mạnh, kèm chữ nói cần gì (không chỉ dựa vào màu) */
export function PasswordStrength({
    value,
    rules,
}: {
    value: string;
    /** Chuỗi passwordrules của server, để biết độ dài tối thiểu */
    rules: string;
}) {
    const t = useT();
    const min = minLength(rules);
    const score = passwordScore(value, min);

    return (
        <div className="grid gap-2" data-test="password-strength">
            <div className={`strength is-${score}`} aria-hidden="true">
                {[1, 2, 3, 4].map((n) => (
                    <span
                        key={n}
                        className={n <= score ? 'is-on' : undefined}
                    />
                ))}
            </div>
            <p className="strength__note" aria-live="polite">
                <Info className="size-5 flex-none" aria-hidden="true" />
                <span>
                    {score > 0 && (
                        <strong className="font-semibold">
                            {t(`password.${LEVELS[score]}`)}.{' '}
                        </strong>
                    )}
                    {score === 4
                        ? t('password.ok')
                        : t('password.hint', { min })}
                </span>
            </p>
        </div>
    );
}

/** Nút tạo mật khẩu ngẫu nhiên, theo at-pwgen của AnhTester LMS */
export default function PasswordGenerator({
    value,
    rules,
    onGenerate,
}: {
    /** Mật khẩu đang có trong ô, để sao chép */
    value: string;
    rules: string;
    onGenerate: (password: string) => void;
}) {
    const t = useT();
    const min = minLength(rules);
    const [length, setLength] = useState('16');
    const [made, setMade] = useState('');
    const [copied, copy] = useClipboard();
    const isCopied = copied === value;

    const generate = () => {
        const size = Math.min(MAX, Math.max(min, Number(length) || 16));
        const password = generatePassword(size);
        setLength(String(size));
        setMade(password);
        onGenerate(password);
    };

    return (
        <div className="pwgen">
            <Button
                type="button"
                variant="outline"
                size="sm"
                data-test="generate-password"
                onClick={generate}
            >
                <KeyRound />
                {t('password.generate')}
            </Button>
            <label className="pwgen__length">
                <span>{t('password.length')}</span>
                <Input
                    type="number"
                    inputMode="numeric"
                    min={min}
                    max={MAX}
                    value={length}
                    aria-label={t('password.length_label', { min, max: MAX })}
                    data-test="password-length"
                    onChange={(e) => setLength(e.target.value)}
                    onKeyDown={(e) => {
                        // Enter = tạo luôn, không gửi form
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            generate();
                        }
                    }}
                />
            </label>
            {made !== '' && made === value && (
                <>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        data-test="copy-password"
                        onClick={() => void copy(value)}
                    >
                        {isCopied ? <Check /> : <Copy />}
                        {t(isCopied ? 'common.copied' : 'common.copy')}
                    </Button>
                    <p className="pwgen__note" role="status">
                        {t('password.generated', { count: made.length })}
                    </p>
                </>
            )}
        </div>
    );
}
