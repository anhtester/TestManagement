import { useState } from 'react';
import InputError from '@/components/input-error';
import Recaptcha from '@/components/recaptcha';

/** Ô reCAPTCHA trong form đăng nhập và Quên mật khẩu: gửi mã ở trường `captcha`. Đổi `attempt` sau mỗi lần gửi để hiện ô mới. */
export default function CaptchaField({
    siteKey,
    attempt,
    error,
}: {
    /** null là Admin không bật */
    siteKey?: string | null;
    attempt: number;
    error?: string;
}) {
    const [token, setToken] = useState('');

    if (!siteKey) {
        return null;
    }

    return (
        <div className="grid gap-2">
            <Recaptcha siteKey={siteKey} attempt={attempt} onToken={setToken} />
            <input type="hidden" name="captcha" value={token} />
            <InputError message={error} />
        </div>
    );
}
