import ReactMarkdown from 'react-markdown';
import type { Components } from 'react-markdown';
import rehypeSanitize from 'rehype-sanitize';
import { highlight } from '@/lib/highlight';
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

/** Tên thành viên trong comment, mô tả ticket: đổi thành link nội bộ để tô đậm */
const MENTION = '#mention';

/** Địa chỉ web gõ trần: thêm <> để thành link; đã nằm trong link Markdown hoặc trong `mã` thì để nguyên */
function linkUrls(text: string): string {
    return text.replace(
        /(`+)[\s\S]*?\1|(?<![(<["'\w])https?:\/\/[^\s<>()]*[^\s<>().,;:!?'"]/g,
        (match, tick?: string) => (tick ? match : `<${match}>`),
    );
}

function markMentions(text: string, names: string[]): string {
    if (names.length === 0 || !text.includes('@')) {
        return text;
    }

    // tên dài trước, để "@An Bình" không dừng ở "@An"
    const any = [...names]
        .sort((a, b) => b.length - a.length)
        .map((name) => name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))
        .join('|');

    return text.replace(
        new RegExp(
            `(\`+)[\\s\\S]*?\\1|(?<![\\p{L}\\p{N}])@(${any})(?![\\p{L}\\p{N}])`,
            'giu',
        ),
        (match, tick?: string) => (tick ? match : `[${match}](${MENTION})`),
    );
}

const BLOCK: Components = {
    ...BASE,
    // khối ```json, ```sql…: tô màu; `mã` trong câu và khối không ghi ngôn ngữ thì để nguyên
    code: ({ className, children }) => {
        const html =
            typeof children === 'string'
                ? highlight(
                      children.replace(/\n$/, ''),
                      /language-([\w-]+)/.exec(className ?? '')?.[1],
                  )
                : null;

        return html === null ? (
            <code>{children}</code>
        ) : (
            <code dangerouslySetInnerHTML={{ __html: html }} />
        );
    },
    // đường dẫn tương đối trỏ vào file trong repo skills, bấm vào đây sẽ hỏng: để chữ thường
    a: ({ href, children }) =>
        href && EXTERNAL.test(href) ? (
            <a
                href={href}
                target="_blank"
                rel="noopener noreferrer"
                className="text-link text-link--inline"
            >
                {children}
            </a>
        ) : (
            <span className={href === MENTION ? 'mention' : undefined}>
                {children}
            </span>
        ),
};

const heading: Components['p'] = ({ children }) => (
    <p className="md__heading">{children}</p>
);

/** Ticket, comment: người viết trên web dùng tiêu đề thật, nên cho đậm lên */
const RICH: Components = {
    ...BLOCK,
    h1: heading,
    h2: heading,
    h3: heading,
    h4: heading,
    h5: heading,
    h6: heading,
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
    mentions,
}: {
    text: string | null | undefined;
    inline?: boolean;
    className?: string;
    /** Chữ viết trong ticket, comment: họ tên các thành viên nhắc được bằng @ */
    mentions?: string[];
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
            <ReactMarkdown
                rehypePlugins={[rehypeSanitize]}
                components={mentions ? RICH : BLOCK}
            >
                {mentions
                    ? linkUrls(markMentions(cellToMarkdown(text), mentions))
                    : cellToMarkdown(text)}
            </ReactMarkdown>
        </div>
    );
}
