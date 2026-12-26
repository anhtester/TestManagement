import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useLocale, useT } from '@/lib/i18n';

type Api = {
    ready: (run: () => void) => void;
    render: (host: HTMLElement, options: Record<string, unknown>) => number;
    reset: (id: number) => void;
};

declare global {
    interface Window {
        grecaptcha?: Api;
    }
}

let loading: Promise<Api> | null = null;

function load(locale: string): Promise<Api> {
    loading ??= new Promise<Api>((done, fail) => {
        const script = document.createElement('script');
        script.src = `https://www.google.com/recaptcha/api.js?render=explicit&hl=${locale}`;
        script.async = true;
        script.onload = () =>
            window.grecaptcha
                ? window.grecaptcha.ready(() => done(window.grecaptcha!))
                : fail(new Error('recaptcha'));
        script.onerror = () => fail(new Error('recaptcha'));
        document.head.append(script);
    }).catch((error: unknown) => {
        loading = null; // lần sau thử tải lại

        throw error;
    });

    return loading;
}

/** Trang được tải thẳng từ server hay chuyển tới bằng Inertia (khi đó CSP vẫn là của trang trước, chưa cho Google) */
export function openedDirectly(): boolean {
    const [first] = performance.getEntriesByType('navigation');

    return !first || new URL(first.name).pathname === location.pathname;
}

/** Ô "Tôi không phải là người máy". Mã chỉ dùng được một lần: gửi hỏng thì đổi `attempt` để hiện ô mới. */
export default function Recaptcha({
    siteKey,
    attempt = 0,
    onToken,
}: {
    siteKey: string;
    attempt?: number;
    onToken: (token: string) => void;
}) {
    const t = useT();
    const locale = useLocale();
    const host = useRef<HTMLDivElement>(null);
    const send = useRef(onToken);
    const [failed, setFailed] = useState(false);
    const [retry, setRetry] = useState(0);

    useEffect(() => {
        send.current = onToken;
    });

    useEffect(() => {
        const box = document.createElement('div');
        let gone = false;
        host.current?.append(box);
        send.current('');
        load(locale)
            .then((api) => {
                if (gone) {
                    return;
                }

                api.render(box, {
                    sitekey: siteKey,
                    theme:
                        document.documentElement.dataset.theme === 'dark'
                            ? 'dark'
                            : 'light',
                    // ô thường rộng 304px, không vừa điện thoại nhỏ
                    size:
                        (host.current?.clientWidth ?? 304) < 304
                            ? 'compact'
                            : 'normal',
                    callback: (token: string) => send.current(token),
                    'expired-callback': () => send.current(''),
                    'error-callback': () => setFailed(true),
                });
            })
            .catch(() => {
                if (gone) {
                    return;
                }

                if (openedDirectly()) {
                    setFailed(true);
                } else {
                    location.reload();
                }
            });

        return () => {
            gone = true;
            box.remove();
        };
    }, [siteKey, locale, attempt, retry]);

    return (
        <div className="grid justify-items-start gap-2" data-test="recaptcha">
            <div ref={host} className="w-full" hidden={failed} />
            {failed && (
                <>
                    <p className="error-text">{t('recaptcha.load_failed')}</p>
                    <Button
                        variant="outline"
                        onClick={() => {
                            setFailed(false);
                            setRetry((n) => n + 1);
                        }}
                    >
                        {t('recaptcha.retry')}
                    </Button>
                </>
            )}
        </div>
    );
}
