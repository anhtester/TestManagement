import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { useT } from '@/lib/i18n';

/** Hộp hỏi lại trước khi làm việc nguy hiểm hoặc không quay lại được. Hiện khi được vẽ ra. */
export default function ConfirmDialog({
    title,
    description,
    confirm,
    variant = 'destructive',
    disabled,
    children,
    onConfirm,
    onClose,
}: {
    title: string;
    description: string;
    confirm: string;
    /** success: việc cần cân nhắc nhưng không mất dữ liệu */
    variant?: 'destructive' | 'success';
    disabled?: boolean;
    /** Phần thêm dưới lời giải thích: ô gõ xác nhận, bảng số liệu */
    children?: React.ReactNode;
    onConfirm: () => void;
    onClose: () => void;
}) {
    const t = useT();
    // tiêu đề nào cũng là câu hỏi, dù chữ lấy chung với nhãn của nút (Xoá nhãn backend → Xoá nhãn backend?)
    const question = /[?!.…]$/.test(title) ? title : `${title}?`;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogTitle>{question}</DialogTitle>
                <DialogDescription>
                    <CodeText text={description} />
                </DialogDescription>
                {children}
                <DialogFooter className="gap-2">
                    <Button variant="neutral" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        variant={variant}
                        data-test="confirm"
                        disabled={disabled}
                        onClick={onConfirm}
                    >
                        {confirm}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
