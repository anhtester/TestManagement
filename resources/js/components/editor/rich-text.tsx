import { Suspense, lazy } from 'react';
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
    invalid?: boolean;
    autoFocus?: boolean;
    /**
     * Bản gọn: chữ đậm, nghiêng, mã, link, danh sách. Cho ô của bảng Markdown (test case, requirement): tiêu đề, bảng,
     * khối mã trong một ô bảng sẽ làm file xuất ra không nhập lại nguyên vẹn được.
     */
    basic?: boolean;
    /**
     * Ô ngắn (comment, ghi chú): thanh công cụ gọn, ô cao một dòng khi trống rồi tự cao dần theo nội dung
     * (người dùng yêu cầu 22-12-2026: khung comment "thấp lại, có thể dài ra chứ đừng có cao như hiện tại").
     */
    compact?: boolean;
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

    return (
        <div className="field">
            <Label
                id={labelId}
                // ô soạn thảo không phải <textarea> nên htmlFor không đưa con trỏ vào được
                onClick={() => document.getElementById(props.id)?.focus()}
            >
                {label}
            </Label>
            <Suspense
                fallback={
                    <div
                        className={
                            props.compact ? 'editor editor--compact' : 'editor'
                        }
                        aria-busy="true"
                        style={{
                            minHeight: props.compact
                                ? 'calc(var(--control-md) * 2)'
                                : (props.rows ?? 4) * 24 + 76,
                        }}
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
