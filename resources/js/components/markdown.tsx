import ReactMarkdown from 'react-markdown';
import type { Components } from 'react-markdown';
import rehypeSanitize from 'rehype-sanitize';
import { cellToMarkdown, isBlank } from '@/lib/markdown';
import { cn } from '@/lib/utils';

const EXTERNAL = /^(https?:|mailto:)/i;

/** Tiêu đề trong dữ liệu không được chen vào dàn ý của trang; ảnh trong repo skills không có trên hệ thống nên chỉ hiện tên */
const BASE: Components = {
    h1: 'p',
    h2: 'p',
    h3: 'p',
    h4: 'p',
    h5: 'p',
    h6: 'p',
    img: ({ alt }) => <span>{alt}</span>,
};

const BLOCK: Components = {
    ...BASE,
    // đường dẫn tương đối trỏ vào file trong repo skills, bấm vào đây sẽ hỏng: để chữ thường
    a: ({ href, children }) =>
        href && EXTERNAL.test(href) ? (
            <a
                href={href}
                target="_blank"
                rel="noopener noreferrer"
                className="text-link"
            >
                {children}
            </a>
        ) : (
            <span>{children}</span>
        ),
};

const INLINE: Components = {
    ...BASE,
    p: ({ children }) => <>{children}</>,
    a: ({ children }) => <>{children}</>,
};

/**
 * Nội dung Markdown lấy từ requirement, test case. HTML trong dữ liệu hiện ra như chữ, không bao giờ chạy
 * (react-markdown không đọc HTML thô, rehype-sanitize lọc thêm một lớp).
 * inline: tiêu đề nằm trong một dòng hoặc trong link, chỉ giữ `mã` và chữ đậm.
 */
export default function Markdown({
    text,
    inline,
    className,
}: {
    text: string | null | undefined;
    inline?: boolean;
    className?: string;
}) {
    if (!text || isBlank(text)) {
        return <span className="text-[var(--muted)]">—</span>;
    }

    if (inline) {
        return (
            <span className={cn('md', className)}>
                <ReactMarkdown
                    rehypePlugins={[rehypeSanitize]}
                    components={INLINE}
                    allowedElements={['p', 'code', 'strong', 'em', 'a']}
                    unwrapDisallowed
                >
                    {text.replace(/<br\s*\/?>/gi, ' ')}
                </ReactMarkdown>
            </span>
        );
    }

    return (
        <div className={cn('md', className)}>
            <ReactMarkdown rehypePlugins={[rehypeSanitize]} components={BLOCK}>
                {cellToMarkdown(text)}
            </ReactMarkdown>
        </div>
    );
}
