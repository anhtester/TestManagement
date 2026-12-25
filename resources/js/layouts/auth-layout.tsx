import LiveValidation from '@/components/live-validation';
import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';
import { useT } from '@/lib/i18n';
import type { AuthLayoutProps } from '@/types';

/**
 * title / description là KHOÁ DỊCH (vd 'auth.login.title'), khai trong Page.layout của từng trang;
 * dịch ở đây theo ngôn ngữ hiện tại (rule song-ngu).
 */
export default function AuthLayout({
    title = '',
    description = '',
    back,
    wide,
    children,
}: {
    title?: string;
    description?: string;
    back?: AuthLayoutProps['back'];
    wide?: boolean;
    children: React.ReactNode;
}) {
    const t = useT();

    return (
        <AuthLayoutTemplate
            title={title ? t(title) : ''}
            description={description ? t(description) : ''}
            back={back}
            wide={wide}
        >
            {children}
            <LiveValidation />
        </AuthLayoutTemplate>
    );
}
