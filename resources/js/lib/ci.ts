import { usePage } from '@inertiajs/react';
import { useT } from '@/lib/i18n';

export type CiProvider = 'github' | 'gitlab';

/** Chữ của trang Tự lấy từ CI: GitLab dùng câu riêng (automation.gitlab.*) nếu có, không thì dùng chung câu với GitHub */
export function useCiText(provider: CiProvider) {
    const t = useT();
    const { translations } = usePage().props;

    return (key: string, params?: Record<string, string | number>) => {
        const own = `automation.${provider}.${key}`;

        return t(
            own in translations ? own : `automation.github.${key}`,
            params,
        );
    };
}

/** Trang tạo fine-grained token của GitHub, điền sẵn tên và quyền; người dùng chỉ còn chọn repo */
export const githubTokenLink = (permissions: string) =>
    `https://github.com/settings/personal-access-tokens/new?name=TestManagement&${permissions}`;

export const CI_TOKEN_LINK: Record<CiProvider, string> = {
    github: githubTokenLink('actions=read'),
    gitlab: 'https://gitlab.com/-/user_settings/personal_access_tokens',
};
