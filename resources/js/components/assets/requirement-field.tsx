import TokenField from '@/components/assets/token-field';
import { useJson } from '@/hooks/use-json';

/** Ô nhập nhiều REQ ID; gợi ý tải khi ô hiện ra, không gửi kèm trang (dự án lớn có vài nghìn requirement) */
export default function RequirementField({
    project,
    ...props
}: {
    id: string;
    project: string;
    value: string[];
    invalid?: boolean;
    onChange: (next: string[]) => void;
}) {
    // không tải được (không có quyền xem requirement) thì vẫn gõ mã bằng tay được
    const { data } = useJson<{ key: string; title: string | null }[]>(
        `/projects/${project}/requirements/options`,
    );

    return (
        <TokenField
            {...props}
            suggestions={(data ?? []).map((r) => ({
                value: r.key,
                label: r.title,
            }))}
            normalize={(v) => v.trim().toUpperCase()}
            complete={/^REQ(-[A-Z0-9]+)+-\d+$/}
            placeholder="REQ-LOGIN-01"
        />
    );
}
