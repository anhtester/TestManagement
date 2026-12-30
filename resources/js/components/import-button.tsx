import { Link, usePage } from '@inertiajs/react';
import { FileInput } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import CodeText from '@/components/code-text';
import ImportPanel from '@/components/import-panel';
import type { TemplateKind } from '@/components/template-links';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useT } from '@/lib/i18n';
import type { ProjectSummary } from '@/types/project';

/**
 * Nút Nhập từ file: chọn file, xem trước, ghi ngay trong hộp thoại, xong thì ở lại trang đang mở và danh sách tự có mục mới
 * (người dùng yêu cầu 30-12-2026). Đặt ở mọi trang có dữ liệu nhập được; trang của dự án nào cũng có prop project.
 */
export default function ImportButton({
    label,
    help,
    templates = [],
    accept,
    variant = 'outline',
}: {
    /** Chữ trên nút, mặc định "Nhập từ file" */
    label?: string;
    /** Câu nói rõ trang này nhận file nào */
    help: string;
    templates?: TemplateKind[];
    accept?: string;
    variant?: ComponentProps<typeof Button>['variant'];
}) {
    const t = useT();
    const { project } = usePage<{ project: ProjectSummary }>().props;
    const [open, setOpen] = useState(false);
    const title = label ?? t('imports.new');

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant={variant} data-test="import-open">
                    <FileInput />
                    {title}
                </Button>
            </DialogTrigger>
            <DialogContent
                className="max-h-[92svh] sm:max-w-4xl"
                data-test="import-dialog"
                // đang xem trước mà lỡ bấm ra ngoài thì không phải chọn lại file
                onInteractOutside={(e) => e.preventDefault()}
            >
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>
                    <CodeText text={help} />{' '}
                    <Link
                        href={`/projects/${project.code}/imports/new`}
                        className="text-link text-link--inline"
                    >
                        <CodeText text={t('imports.whole_project')} />
                    </Link>
                </DialogDescription>
                {open && (
                    <ImportPanel
                        embedded
                        project={project.code}
                        limits={project.limits}
                        accept={accept}
                        templates={templates}
                        onDone={() => setOpen(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
