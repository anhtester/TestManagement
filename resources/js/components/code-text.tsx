import { cn } from '@/lib/utils';

/**
 * Mã ngắn tới mức này thì giữ cả cụm trên một dòng, không gãy ở dấu gạch nối (book-api). Khung hẹp hoặc chữ to (24px)
 * mà cụm vẫn dài hơn dòng thì mới gãy bên trong, không tràn ra ngoài (.code-inline--keep).
 */
const SHORT = 24;

/**
 * Hiện một câu dịch có tên file, đường dẫn, lệnh, mã. Phần nằm giữa hai dấu ` trong
 * lang/*.json thành chữ mã có nền (.code-inline); câu không có dấu thì giữ nguyên.
 */
export default function CodeText({ text }: { text: string }) {
    return text.split(/`([^`]+)`/).map((part, i) =>
        i % 2 ? (
            <code
                key={i}
                className={cn(
                    'code-inline',
                    part.length <= SHORT && 'code-inline--keep',
                )}
            >
                {part}
            </code>
        ) : (
            part
        ),
    );
}
