import { ApiReferenceReact } from '@scalar/api-reference-react';
import type { AnyApiReferenceConfiguration } from '@scalar/api-reference-react';
import '@scalar/api-reference-react/style.css';
import '../../css/scalar.css';
import { useMemo, useState } from 'react';
import type { Locale } from '@/types/preferences';
import vi from '../../../lang/vi/scalar.json';

/**
 * Trang tra cứu API của Scalar (chọn 23-12-2026 thay Swagger UI). Màu, cỡ chữ theo UI Kit ở resources/css/scalar.css.
 * Mặc định Scalar có chat AI, quảng cáo và nút mở ra trang ngoài: tắt hết, tài liệu và token không rời khỏi hệ thống.
 */
export default function ApiReference({
    locale,
    theme,
}: {
    locale: Locale;
    theme: 'light' | 'dark';
}) {
    const [ready, setReady] = useState(false);
    const configuration = useMemo<AnyApiReferenceConfiguration>(
        () => ({
            url: '/guides/openapi.json',
            onLoaded: () => setReady(true),
            // không gửi gì ra ngoài
            telemetry: false,
            agent: { disabled: true },
            mcp: { disabled: true },
            showDeveloperTools: 'never',
            hideClientButton: true,
            hideOpenInAiLinks: true,
            withDefaultFonts: false,
            // token chỉ nằm trong trang đang mở, tải lại là mất
            persistAuth: false,
            authentication: { preferredSecurityScheme: 'token' },
            theme: 'none',
            forceDarkModeState: theme,
            hideDarkModeToggle: true,
            searchHotKey: 'i', // Ctrl+K là Tìm nhanh của app
            defaultHttpClient: { targetKey: 'shell', clientKey: 'curl' },
            orderSchemaPropertiesBy: 'preserve',
            localization:
                locale === 'vi'
                    ? { locale: 'vi', translations: vi }
                    : { locale: 'en' },
        }),
        [locale, theme],
    );

    return (
        <div
            className="scalar-frame"
            data-test="api-reference"
            data-tour-wait={ready ? undefined : ''}
        >
            <ApiReferenceReact configuration={configuration} />
        </div>
    );
}
