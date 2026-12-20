import { usePreferences } from '@/hooks/use-preferences';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Locale } from '@/types/preferences';

const LABELS: Record<Locale, string> = { vi: 'VI', en: 'EN' };

/** Chọn đoạn VI / EN (rule song-ngu). Dùng ở trang đăng nhập và thanh trên cùng. */
export default function LanguageSwitch({ className }: { className?: string }) {
    const t = useT();
    const { preferences, update } = usePreferences();

    return (
        <div
            className={cn('seg', className)}
            role="group"
            aria-label={t('preferences.language')}
        >
            {(Object.keys(LABELS) as Locale[]).map((lang) => (
                <button
                    key={lang}
                    type="button"
                    lang={lang}
                    aria-pressed={preferences.lang === lang}
                    aria-label={t(`preferences.lang.${lang}`)}
                    onClick={() =>
                        preferences.lang !== lang && update({ lang })
                    }
                    data-test={`lang-${lang}`}
                >
                    {LABELS[lang]}
                </button>
            ))}
        </div>
    );
}
