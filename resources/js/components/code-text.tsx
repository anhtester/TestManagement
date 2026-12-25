import { Fragment } from 'react';
import { cn } from '@/lib/utils';

/**
 * Mã ngắn tới mức này thì giữ cả cụm trên một dòng, không gãy ở dấu gạch nối (book-api). Khung hẹp hoặc chữ to (24px)
 * mà cụm vẫn dài hơn dòng thì mới gãy bên trong, không tràn ra ngoài (.code-inline--keep).
 */
const SHORT = 24;

/** Dấu câu đứng sát ngay sau mã */
const GLUED = /^[.,;:!?)\]…]+/;

/**
 * Hiện một câu dịch có tên file, đường dẫn, lệnh, mã. Phần nằm giữa hai dấu ` trong
 * lang/*.json thành chữ mã có nền (.code-inline); câu không có dấu thì giữ nguyên.
 */
export default function CodeText({ text }: { text: string }) {
    const parts = text.split(/`([^`]+)`/);

    return parts.map((part, i) => {
        if (i % 2 === 0) {
            // dấu câu sát sau mã đã đi cùng mã (bên dưới)
            return i > 0 ? part.replace(GLUED, '') : part;
        }

        const short = part.length <= SHORT;
        const mark = (parts[i + 1] ?? '').match(GLUED)?.[0] ?? '';
        const code = (
            <code className={cn('code-inline', short && 'code-inline--keep')}>
                {part}
            </code>
        );

        // mã ngắn là một khối riêng nên trình duyệt cho xuống dòng ngay sau nó: dấu chấm, phẩy rơi một mình xuống dòng dưới
        return short && mark ? (
            <span key={i} className="whitespace-nowrap">
                {code}
                {mark}
            </span>
        ) : (
            <Fragment key={i}>
                {code}
                {mark}
            </Fragment>
        );
    });
}
