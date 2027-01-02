export type User = {
    id: number;
    name: string;
    email: string;
    /** URL ký có hạn của ảnh đại diện (User::avatar), null khi chưa tải ảnh */
    avatar?: string | null;
    /** Admin: cao nhất toàn hệ thống */
    is_admin?: boolean;
    /** Xem mọi dự án, chỉ xem */
    can_view_all?: boolean;
    /** Tour đã xem (POST /onboarding): {"seen": {"dashboard": "<iso>"}} */
    onboarding?: { seen?: Record<string, string> } | null;
    phone?: string | null;
    job_title?: string | null;
    department?: string | null;
    bio?: string | null;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
