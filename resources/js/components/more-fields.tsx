import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useStored } from '@/hooks/use-stored';
import { useT } from '@/lib/i18n';

/**
 * Các trường ít dùng của một form, gập lại dưới chữ "Thêm trường" (người dùng yêu cầu 31-12-2026: ẩn bớt chứ không bỏ). Đang có
 * dữ liệu hay có lỗi thì mở sẵn để không ai tưởng là mất. Form tạo mới (remember) nhớ lần mở, gập gần nhất của từng người.
 */
export default function MoreFields({
    name,
    filled,
    error = false,
    remember = false,
    children,
}: {
    /** Tên để nhớ, mỗi form một tên */
    name: string;
    /** Lúc mở form đã có trường nào bên trong có dữ liệu chưa */
    filled: boolean;
    error?: boolean;
    remember?: boolean;
    children: ReactNode;
}) {
    const t = useT();
    const [stored, setStored] = useStored(`more-${name}`);
    const [chosen, setChosen] = useState(
        () => filled || (remember && stored === true),
    );
    const open = chosen || error;

    return (
        <details
            className="more"
            open={open}
            data-test={`more-${name}`}
            onToggle={(e) => {
                const next = e.currentTarget.open;

                // trình duyệt báo lại trạng thái lúc vừa dựng, không phải người dùng bấm
                if (next !== open) {
                    setChosen(next);

                    if (remember) {
                        setStored(next);
                    }
                }
            }}
        >
            <summary>
                {t('common.more_fields')}
                <ChevronDown aria-hidden="true" />
            </summary>
            <div className="grid gap-5 pt-3">{children}</div>
        </details>
    );
}
