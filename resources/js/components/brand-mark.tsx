import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';

/** File ảnh không còn (chép cơ sở dữ liệu sang máy khác mà quên thư mục storage) thì về logo mặc định, không hiện ảnh vỡ */
function useImage(src: string | null) {
    const [broken, setBroken] = useState<string | null>(null);

    return {
        src: src === broken ? null : src,
        onError: () => setBroken(src),
    };
}

/** Ô vuông: icon Admin tải lên (Quản trị → Cài đặt chung), chưa có thì ô dấu tick mặc định */
export function BrandSquare({ src }: { src: string | null }) {
    const { name } = usePage().props;
    const image = useImage(src);

    return image.src ? (
        <img
            className="brand-logo is-square"
            src={image.src}
            alt={name}
            onError={image.onError}
        />
    ) : (
        <span className="brand-mark flex-none" aria-hidden="true">
            <AppLogoIcon className="size-5" />
        </span>
    );
}

/** Logo của hệ thống kèm tên. Logo ngang đã có chữ thì Admin tắt tên, logo được rộng hơn. */
export default function BrandMark() {
    const { logo, logoName, name } = usePage().props;
    const image = useImage(logo);
    // logo mặc định không có chữ, nên luôn kèm tên
    const showName = logoName || !image.src;

    return (
        <>
            {image.src ? (
                <img
                    className={`brand-logo ${logoName ? '' : 'is-alone'}`}
                    src={image.src}
                    alt={logoName ? '' : name}
                    onError={image.onError}
                />
            ) : (
                <BrandSquare src={null} />
            )}
            {showName && <span className="brand-name">{name}</span>}
        </>
    );
}
