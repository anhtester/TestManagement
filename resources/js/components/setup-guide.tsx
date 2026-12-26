import { Info } from 'lucide-react';
import { useId, useState } from 'react';
import CodeText from '@/components/code-text';
import ExternalLink from '@/components/external-link';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';
import { SETUP_GUIDES } from '@/lib/setup-guides';
import type { SetupGuideName } from '@/lib/setup-guides';

/**
 * Nút info cạnh tên dịch vụ (hoặc nhãn ô token): bấm thì mở các bước lấy khoá ngay bên dưới, bấm lần nữa thì đóng. Không dùng
 * khung nổi, để vừa đọc vừa điền được các ô. Đặt trong khung `.guide-head` hoặc `.notify-channel__head`.
 */
export default function SetupGuide({
    name,
    href,
    need,
}: {
    name: SetupGuideName;
    /** Trang lấy khoá khác mặc định: GitLab tự dựng, token GitHub điền sẵn quyền */
    href?: string;
    /** Quyền token phải có, chữ ở `setup_guide.need.*` */
    need?: string;
}) {
    const t = useT();
    const id = useId();
    const [open, setOpen] = useState(false);
    const guide = SETUP_GUIDES[name];

    return (
        <>
            <Button
                variant="ghost"
                size="icon-sm"
                aria-label={t('setup_guide.open')}
                data-tip={t('setup_guide.open')}
                aria-expanded={open}
                aria-controls={open ? id : undefined}
                data-test={`guide-${name}`}
                onClick={() => setOpen(!open)}
            >
                <Info className="i" aria-hidden="true" />
            </Button>
            {open && (
                <div
                    id={id}
                    className="setup-guide"
                    data-test={`guide-${name}-steps`}
                >
                    <ol className="chat-steps">
                        {Array.from({ length: guide.steps }, (_, i) => (
                            <li key={i}>
                                <CodeText
                                    text={t(`setup_guide.${name}.${i + 1}`, {
                                        host: location.hostname,
                                        origin: location.origin,
                                        need: need
                                            ? t(`setup_guide.need.${need}`)
                                            : '',
                                    })}
                                />
                            </li>
                        ))}
                    </ol>
                    <span>
                        <ExternalLink href={href ?? guide.href}>
                            {t(guide.link)}
                        </ExternalLink>
                    </span>
                </div>
            )}
        </>
    );
}
