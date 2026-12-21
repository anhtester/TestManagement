import { Check, Copy } from 'lucide-react';
import { useClipboard } from '@/hooks/use-clipboard';
import { highlight, languageLabel } from '@/lib/highlight';
import { useT } from '@/lib/i18n';

/** Khung mã (UI Kit .codebox) có nút sao chép nằm trong khung: lệnh, cấu hình, token */
export default function CopyBox({
    text,
    test,
    language,
}: {
    text: string;
    test?: string;
    /** bash, json, env…: hiện tên và tô màu; bỏ trống với giá trị một dòng như token */
    language?: string;
}) {
    const t = useT();
    const [copied, copy] = useClipboard();
    const html = highlight(text, language);
    const done = copied === text;
    const button = (
        <button
            type="button"
            className="codebox__copy"
            onClick={() => void copy(text)}
        >
            {done ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />}
            {t(done ? 'common.copied' : 'common.copy')}
        </button>
    );

    return (
        <div className={language ? 'codebox' : 'codebox codebox--line'}>
            {language && (
                <div className="codebox__bar">
                    <span>{languageLabel(language)}</span>
                    {button}
                </div>
            )}
            <pre>
                <code
                    data-test={test}
                    {...(html === null
                        ? { children: text }
                        : { dangerouslySetInnerHTML: { __html: html } })}
                />
            </pre>
            {!language && button}
        </div>
    );
}
