import { TriangleAlert } from 'lucide-react';
import { useT } from '@/lib/i18n';

/** Báo trước khi lưu: gỡ người này thì dự án không còn Project Manager. Admin vẫn làm được. */
export default function NoManagerNote() {
    const t = useT();

    return (
        <div
            className="callout callout-amber"
            role="status"
            data-test="no-manager"
        >
            <TriangleAlert className="i size-5" aria-hidden="true" />
            <span className="min-w-0">{t('projects.no_manager_left')}</span>
        </div>
    );
}
