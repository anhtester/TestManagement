import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';

/** Ô vuông: icon Admin tải lên (Quản trị → Cài đặt chung), chưa có thì ô dấu tick mặc định */
export function BrandSquare({ src }: { src: string | null }) {
    const { name } = usePage().props;

    return src ? (
        <img className="brand-logo is-square" src={src} alt={name} />
    ) : (
        <span className="brand-mark flex-none" aria-hidden="true">
            <AppLogoIcon className="size-5" />
        </span>
    );
}

/** Logo của hệ thống kèm tên. Logo ngang đã có chữ thì Admin tắt tên, logo được rộng hơn. */
export default function BrandMark() {
    const { logo, logoName, name } = usePage().props;

    return (
        <>
            {logo ? (
                <img
                    className={`brand-logo ${logoName ? '' : 'is-alone'}`}
                    src={logo}
                    alt={logoName ? '' : name}
                />
            ) : (
                <BrandSquare src={null} />
            )}
            {logoName && <span className="brand-name">{name}</span>}
        </>
    );
}
