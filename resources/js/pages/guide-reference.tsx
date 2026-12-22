import { Head } from '@inertiajs/react';
import { Suspense, lazy } from 'react';
import GuideTabs from '@/components/guide-tabs';
import Heading from '@/components/heading';
import { Spinner } from '@/components/ui/spinner';
import { useResolvedTheme } from '@/hooks/use-resolved-theme';
import { useLocale, useT } from '@/lib/i18n';

// Scalar nặng vài MB: chỉ tải khi mở trang này
const ApiReference = lazy(() => import('@/components/api-reference'));

/** Tra cứu và gọi thử REST API ngay trong app, đọc từ docs/openapi.json (App\Support\Guide::openApi). */
export default function GuideReference() {
    const t = useT();
    const locale = useLocale();
    const theme = useResolvedTheme();

    return (
        <>
            <Head title={`${t('guide.reference')} · ${t('nav.guide')}`} />
            <div className="p-4 md:p-6">
                <Heading
                    title={t('nav.guide')}
                    description={t('guide.reference_note')}
                />
                <div className="grid grid-cols-[minmax(0,1fr)] gap-4">
                    <GuideTabs current="reference" />
                    <Suspense
                        fallback={
                            <div
                                className="card grid min-h-60 place-items-center"
                                data-tour-wait
                            >
                                <Spinner />
                            </div>
                        }
                    >
                        {/* Scalar không đổi ngôn ngữ, sáng / tối khi đang chạy: dựng lại */}
                        <ApiReference
                            key={`${locale}-${theme}`}
                            locale={locale}
                            theme={theme}
                        />
                    </Suspense>
                </div>
            </div>
        </>
    );
}

GuideReference.layout = {
    breadcrumbs: [{ title: 'nav.guide', href: '/guides/api' }],
};
