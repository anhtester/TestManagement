import { Suspense, lazy, useRef } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import type { Member } from '@/types/ticket';

export type RichTextProps = {
    id: string;
    /** Markdown */
    value: string;
    onChange: (markdown: string) => void;
    rows?: number;
    maxLength?: number;
    placeholder?: string;
    /** Có thì gõ @ để nhắc tên */
    members?: Member[];
    onMention?: (id: number) => void;
    /** Có thì dán ảnh, file vào ô là đính kèm */
    onFiles?: (files: File[]) => void;
    /** Có thì ảnh dán / kéo vào nằm ngay trong nội dung: trả về địa chỉ xem tạm (blob:) của ảnh */
    onImage?: (file: File) => string;
    invalid?: boolean;
    autoFocus?: boolean;
    /**
     * Bản gọn: chữ đậm, nghiêng, mã, link, danh sách. Cho ô của bảng Markdown (test case, requirement): tiêu đề, bảng,
     * khối mã trong một ô bảng sẽ làm file xuất ra không nhập lại nguyên vẹn được.
     */
    basic?: boolean;
    /**
     * Nội dung là cả một file Markdown (kho Tài liệu, đồng bộ với repo): file nào trình soạn thảo sẽ viết lại khác đi thì
     * mở sẵn ở chế độ gõ thẳng Markdown.
     */
    exact?: boolean;
};

// thư viện soạn thảo khá nặng: chỉ tải khi có ô cần tới
const RichEditor = lazy(() => import('@/components/editor/rich-editor'));

/**
 * Ô nhập nội dung dài: nhãn, trình soạn thảo có định dạng, lỗi. Đọc và ghi Markdown, nên dùng thay <Textarea> ở mọi trường
 * hiện ra bằng <Markdown>. Trường một dòng hoặc chữ thường (mô tả dự án, giới thiệu) thì vẫn là <Textarea>.
 */
export default function RichText({
    label,
    error,
    ...props
}: RichTextProps & { label: string; error?: string }) {
    const labelId = `${props.id}-label`;
    const focusTimer = useRef<number | undefined>(undefined);

    return (
        <div className="field">
            <Label
                id={labelId}
                // ô soạn thảo không phải <textarea> nên htmlFor không đưa con trỏ vào được. Đợi một nhịp: bấm đúp, kéo chuột
                // để bôi đen copy nhãn thì không đưa con trỏ vào ô (đưa vào sẽ mất phần đang bôi đen)
                onClick={(e) => {
                    window.clearTimeout(focusTimer.current);

                    if (e.detail > 1) {
                        return;
                    }

                    focusTimer.current = window.setTimeout(() => {
                        if (!window.getSelection()?.toString()) {
                            document.getElementById(props.id)?.focus();
                        }
                    }, 250);
                }}
            >
                {label}
            </Label>
            <Suspense
                fallback={
                    <div
                        className="editor"
                        aria-busy="true"
                        style={{ minHeight: (props.rows ?? 4) * 24 + 76 }}
                    />
                }
            >
                <RichEditor
                    {...props}
                    labelId={labelId}
                    invalid={props.invalid ?? !!error}
                />
            </Suspense>
            <InputError message={error} />
        </div>
    );
}
