import { githubTokenLink } from '@/lib/ci';

/** Trang lấy khoá OAuth của từng nhà cung cấp đăng nhập */
export const OAUTH_LINK = {
    google: 'https://console.cloud.google.com/auth/clients',
    microsoft:
        'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
    github: 'https://github.com/settings/developers',
    gitlab: 'https://gitlab.com/-/user_settings/applications',
};

type Guide = {
    /** Số bước; chữ ở `setup_guide.<tên>.1` … trong lang/*.json, tên trang ở `link` */
    steps: number;
    href: string;
    link: string;
};

/**
 * Các bước lấy khoá, token ở dịch vụ ngoài, hiện bằng nút info (components/setup-guide.tsx). Tên nút, tên mục viết đúng như
 * trên trang của họ, đã đối chiếu tài liệu chính thức ngày 26-12-2026; họ đổi giao diện thì sửa chữ ở đây.
 */
export const SETUP_GUIDES = {
    recaptcha: {
        steps: 5,
        href: 'https://www.google.com/recaptcha/admin/create',
        link: 'recaptcha.link',
    },
    sso_google: {
        steps: 6,
        href: OAUTH_LINK.google,
        link: 'link.google_console',
    },
    sso_microsoft: {
        steps: 6,
        href: OAUTH_LINK.microsoft,
        link: 'link.microsoft_entra',
    },
    sso_github: {
        steps: 5,
        href: OAUTH_LINK.github,
        link: 'link.github_oauth',
    },
    sso_gitlab: {
        steps: 5,
        href: OAUTH_LINK.gitlab,
        link: 'link.gitlab_oauth',
    },
    mail: {
        steps: 5,
        href: 'https://myaccount.google.com/apppasswords',
        link: 'link.google_app_password',
    },
    telegram: {
        steps: 4,
        href: 'https://t.me/BotFather',
        link: 'link.botfather',
    },
    slack: {
        steps: 4,
        href: 'https://api.slack.com/apps',
        link: 'link.slack_apps',
    },
    jira_token: {
        steps: 4,
        href: 'https://id.atlassian.com/manage-profile/security/api-tokens',
        link: 'link.jira_token',
    },
    gitlab_token: {
        steps: 4,
        href: 'https://gitlab.com/-/user_settings/personal_access_tokens',
        link: 'link.gitlab_token',
    },
    github_token: {
        steps: 5,
        href: githubTokenLink('contents=read'),
        link: 'link.github_token',
    },
} satisfies Record<string, Guide>;

export type SetupGuideName = keyof typeof SETUP_GUIDES;
