import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';

/**
 * Ô mật khẩu có nút mắt theo UI Kit (.password): nút nằm giữa chiều cao ô,
 * dùng được bằng bàn phím, giữ con trỏ trong ô khi bấm bằng chuột.
 * Ô khoá, token để mặc định `new-password`: Chrome bỏ qua `off` ở ô mật khẩu và tự điền tài khoản đăng nhập đã lưu vào.
 */
export default function PasswordInput({
    className,
    ref,
    visible,
    onVisibleChange,
    autoComplete = 'new-password',
    ...props
}: Omit<ComponentProps<'input'>, 'type' | 'autoComplete'> & {
    autoComplete?: 'current-password' | 'new-password';
    ref?: Ref<HTMLInputElement>;
    /** Trang cha tự giữ trạng thái hiện / ẩn (hiện luôn mật khẩu vừa tạo) */
    visible?: boolean;
    onVisibleChange?: (visible: boolean) => void;
}) {
    const t = useT();
    const [own, setOwn] = useState(false);
    const showPassword = visible ?? own;
    const label = t(showPassword ? 'auth.hide_password' : 'auth.show_password');

    return (
        <div className="password">
            <Input
                type={showPassword ? 'text' : 'password'}
                className={className}
                ref={ref}
                autoComplete={autoComplete}
                {...props}
            />
            <button
                type="button"
                className="password__toggle"
                onMouseDown={(event) => event.preventDefault()}
                onClick={() => {
                    setOwn(!showPassword);
                    onVisibleChange?.(!showPassword);
                }}
                aria-label={label}
                aria-pressed={showPassword}
            >
                {showPassword ? (
                    <EyeOff className="size-5" />
                ) : (
                    <Eye className="size-5" />
                )}
            </button>
        </div>
    );
}
