import { ExternalLink as ExternalIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/**
 * Link tới trang ngoài nằm trong câu hướng dẫn (Google Cloud, GitHub, BotFather…): mở tab mới, có icon mũi tên ra ngoài
 * để người dùng biết sẽ rời app. Không gửi Referer (trang ngoài không cần biết địa chỉ nội bộ của hệ thống).
 */
export default function ExternalLink({
    href,
    children,
    test,
}: {
    href: string;
    children: ReactNode;
    test?: string;
}) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noreferrer noopener"
            className="text-link text-link--inline external-link"
            data-test={test}
        >
            {children}
            <ExternalIcon className="external-link__icon" aria-hidden="true" />
        </a>
    );
}
