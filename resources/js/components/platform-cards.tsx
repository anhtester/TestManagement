import { Globe, Smartphone, Webhook } from 'lucide-react';
import { useT } from '@/lib/i18n';
import type { Platform } from '@/types/asset';

const PLATFORMS = [
    ['web', Globe],
    ['mobile', Smartphone],
    ['api', Webhook],
] as const;

/** Chọn một trong ba nền tảng bằng thẻ (UI Kit .select-card) */
export default function PlatformCards({
    value,
    onChange,
}: {
    value: Platform;
    onChange: (platform: Platform) => void;
}) {
    const t = useT();

    return (
        <fieldset className="grid gap-2">
            <legend className="label mb-2">{t('audit.field.platform')}</legend>
            <div className="select-cards">
                {PLATFORMS.map(([platform, Icon]) => (
                    <label key={platform} className="select-card">
                        <input
                            type="radio"
                            name="platform"
                            value={platform}
                            checked={value === platform}
                            data-test={`platform-${platform}`}
                            onChange={() => onChange(platform)}
                        />
                        <span className="select-card__icon" aria-hidden="true">
                            <Icon />
                        </span>
                        <span className="select-card__name">
                            {t(`assets.platform.${platform}`)}
                        </span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
