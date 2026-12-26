import {
    PanelLeftClose,
    PanelLeftOpen,
    PanelRightClose,
    PanelRightOpen,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useStored } from '@/hooks/use-stored';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type Fold = { id: string; folded: boolean; toggle: () => void };

/**
 * Thu gọn cột bên của trang chia cột (người dùng yêu cầu 26-12-2026: trang nào có thêm cột thì có nút thu gọn). Nhớ trên
 * trình duyệt, riêng từng tài khoản. Khung chia cột thêm class `is-folded` khi folded, cột thêm class `fold` và đặt
 * `FoldHead` làm con đầu tiên. Màn hẹp các cột xếp chồng thì không có nút và cột luôn mở (components.css, mục Thu gọn cột).
 */
export function useFold(id: string): Fold {
    const [stored, save] = useStored(`fold-${id}`);
    const folded = stored === true;

    return { id, folded, toggle: () => save(folded ? null : true) };
}

/** Đầu cột: tên cột (nếu cột cần tên) và nút thu gọn / mở lại */
export function FoldHead({
    fold,
    name,
    title = false,
    side = 'left',
}: {
    fold: Fold;
    /** Tên cột, dùng cho nhãn của nút */
    name: string;
    /** Hiện tên cột cạnh nút */
    title?: boolean;
    /** Cột nằm bên nào của trang */
    side?: 'left' | 'right';
}) {
    const t = useT();
    const label = t(fold.folded ? 'assets.tree_open' : 'assets.tree_close', {
        name,
    });
    const icons =
        side === 'left'
            ? [PanelLeftClose, PanelLeftOpen]
            : [PanelRightClose, PanelRightOpen];
    const Icon = icons[fold.folded ? 1 : 0];

    return (
        <div
            className={cn(
                'fold__head',
                !title && 'fold__head--bare',
                side === 'right' && 'fold__head--right',
            )}
        >
            {title && <strong>{name}</strong>}
            <Button
                variant="ghost"
                size="icon-sm"
                className="fold__btn"
                aria-label={label}
                data-tip={label}
                aria-expanded={!fold.folded}
                data-test={`fold-${fold.id}`}
                onClick={fold.toggle}
            >
                <Icon />
            </Button>
        </div>
    );
}
