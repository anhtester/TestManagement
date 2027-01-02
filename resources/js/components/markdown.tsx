import { Link } from '@inertiajs/react';
import ReactMarkdown from 'react-markdown';
import type { Components } from 'react-markdown';
import rehypeSanitize from 'rehype-sanitize';
import remarkGfm from 'remark-gfm';
import type { PluggableList } from 'unified';
import { useLinkContext } from '@/hooks/use-link-context';
import { toEditor as keepTags } from '@/lib/editor-markdown';
import { hrefOf } from '@/lib/href';
import { highlight } from '@/lib/highlight';
import { rehypeItemLinks } from '@/lib/item-links';
import {
    cellToMarkdown,
    isBlank,
    keepDashes,
    keepSigns,
    markCellBreaks,
} from '@/lib/markdown';
import { rehypeCellBreaks, rehypeFitColumns } from '@/lib/markdown-table';
import { cn } from '@/lib/utils';

/** Bảng, ô tick, ~~gạch ngang~~; một dấu ~ vẫn là chữ thường */
const GFM: PluggableList = [[remarkGfm, { singleTilde: false }]];

const EXTERNAL = /^(https?:|mailto:)/i;

/** Trang của dự án: mã đã đổi thành link, hoặc link hệ thống tự ghi vào nội dung (bug tạo từ kết quả automation) */
const OWN_PAGE = /^\/projects\/[^/]+\/(?!attachments\/)/;

/** Ảnh dán vào comment: file đính kèm của hệ thống, mở qua URL ký (InlineImages) */
const OWN_IMAGE = /^\/projects\/[^/]+\/attachments\/\d+\?/;

/** Tiêu đề trong dữ liệu không được chen vào dàn ý của trang; ảnh trong repo skills không có trên hệ thống nên chỉ hiện tên */
const BASE: Components = {
    h1: 'p',
    h2: 'p',
    h3: 'p',
    h4: 'p',
    h5: 'p',
    h6: 'p',
    img: ({ alt, src }) =>
        typeof src === 'string' && OWN_IMAGE.test(src) ? (
            <a
                href={src}
                target="_blank"
                rel="noreferrer"
                className="md__img-link"
            >
                <img
                    src={src}
                    alt={alt ?? ''}
                    className="md__img"
                    loading="lazy"
                />
            </a>
        ) : (
            <span>{alt}</span>
        ),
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
    table: ({ children }) => (
        <div className="md__table">
            <table>{children}</table>
        </div>
    ),
    // ô tick trong danh sách việc: chỉ để xem
    input: ({ checked }) => (
        <input
            type="checkbox"
            className="tick"
            checked={!!checked}
            disabled
            readOnly
        />
    ),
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
            <code className={className}>{children}</code>
        ) : (
            <code dangerouslySetInnerHTML={{ __html: html }} />
        );
    },
    // đường dẫn tương đối trỏ vào file trong repo skills, bấm vào đây sẽ hỏng: để chữ thường
    a: ({ href, children }) =>
        href && EXTERNAL.test(href) ? (
            <a
                // chữ là một địa chỉ thì mở đúng địa chỉ đang hiện
                href={
                    typeof children === 'string' ? hrefOf(children, href) : href
                }
                target="_blank"
                rel="noopener noreferrer"
                className="text-link text-link--inline"
            >
                {children}
            </a>
        ) : href && OWN_PAGE.test(href) ? (
            <Link href={href} className="text-link text-link--inline">
                {children}
            </Link>
        ) : (
            <span className={href === MENTION ? 'mention' : undefined}>
                {children}
            </span>
        ),
};

/** Tiêu đề người viết đặt: to nhỏ theo cấp, nhưng không chen vào dàn ý của trang */
const heading =
    (level: 1 | 2 | 3): Components['p'] =>
    ({ children }) => <p className={`md__h${level}`}>{children}</p>;

/** Nội dung viết trên web (ticket, comment, bug, ghi chú): đủ định dạng như trong trình soạn thảo */
const RICH: Components = {
    ...BLOCK,
    h1: heading(1),
    h2: heading(2),
    h3: heading(3),
    h4: heading(3),
    h5: heading(3),
    h6: heading(3),
};

const INLINE: Components = {
    ...BASE,
    p: ({ children }) => <>{children}</>,
    a: ({ children }) => <>{children}</>,
};

/** Một dòng không nằm trong link khác: mã REQ, TC, ticket bấm được */
const INLINE_LINKED: Components = { ...INLINE, a: BLOCK.a };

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
    linked = !inline,
    rich = mentions !== undefined,
}: {
    text: string | null | undefined;
    inline?: boolean;
    className?: string;
    /** Chữ viết trong ticket, comment: họ tên các thành viên nhắc được bằng @ */
    mentions?: string[];
    /**
     * Mã REQ, TC, AMB, RISK, ticket, lần chạy thành link (lib/item-links.ts). Khối nội dung thì mặc định có; inline phải bật,
     * vì tiêu đề hay nằm sẵn trong một link hoặc nút.
     */
    linked?: boolean;
    /** Trường soạn bằng RichText: hiện cả tiêu đề, và link gõ trần */
    rich?: boolean;
}) {
    const context = useLinkContext();
    const at = linked ? context : null;

    if (!text || isBlank(text)) {
        return <span className="text-[var(--muted)]">-</span>;
    }

    if (inline) {
        return (
            <span className={cn('md', className)}>
                <ReactMarkdown
                    rehypePlugins={[rehypeSanitize, [rehypeItemLinks, at]]}
                    components={linked ? INLINE_LINKED : INLINE}
                    allowedElements={['p', 'code', 'strong', 'em', 'a']}
                    unwrapDisallowed
                >
                    {keepTags(text.replace(/<br\s*\/?>/gi, ' '))}
                </ReactMarkdown>
            </span>
        );
    }

    // <TOKEN>, <b>… trong nội dung là chữ người viết gõ, phải hiện ra chứ không được mất
    const lines = keepDashes(cellToMarkdown(text));
    // chữ của repo skills (không phải bài viết có định dạng): > và [x]: đầu dòng là chữ thường
    const content = keepTags(markCellBreaks(rich ? lines : keepSigns(lines)));

    return (
        <div className={cn('md', className)}>
            <ReactMarkdown
                remarkPlugins={GFM}
                rehypePlugins={[
                    rehypeSanitize,
                    [rehypeItemLinks, at],
                    rehypeFitColumns,
                    rehypeCellBreaks,
                ]}
                components={rich ? RICH : BLOCK}
            >
                {rich
                    ? linkUrls(markMentions(content, mentions ?? []))
                    : content}
            </ReactMarkdown>
        </div>
    );
}
