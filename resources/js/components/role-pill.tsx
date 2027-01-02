import { useT } from '@/lib/i18n';

const TONE: Record<string, string> = {
    project_manager: 'pill-orange',
    qa: 'pill-green',
    developer: 'pill-indigo',
    ba: 'pill-purple',
    admin: 'pill-red',
    view_all: 'pill-teal',
};

/** Nhãn vai trò: mỗi vai trò một màu cố định để nhận ra nhanh trong bảng. */
export default function RolePill({ role }: { role: string }) {
    const t = useT();

    return (
        <span className={`pill pill-no-dot ${TONE[role] ?? 'pill-blue'}`}>
            {t(`roles.${role}`)}
        </span>
    );
}
