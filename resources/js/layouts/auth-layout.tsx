import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';
import { useT } from '@/lib/i18n';

/**
 * title / description là KHOÁ DỊCH (vd 'auth.login.title'), khai trong Page.layout của từng trang;
 * dịch ở đây theo ngôn ngữ hiện tại (rule song-ngu).
 */
export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const t = useT();

    return (
        <AuthLayoutTemplate
            title={title ? t(title) : ''}
            description={description ? t(description) : ''}
        >
            {children}
        </AuthLayoutTemplate>
    );
}
