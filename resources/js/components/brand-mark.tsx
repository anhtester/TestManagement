import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';

/** Logo của hệ thống: ảnh Admin tải lên (Quản trị → Cài đặt chung), chưa có thì ô dấu tick mặc định */
export default function BrandMark() {
    const { logo, name } = usePage().props;

    return logo ? (
        <img className="brand-logo" src={logo} alt={name} />
    ) : (
        <span className="brand-mark flex-none" aria-hidden="true">
            <AppLogoIcon className="size-5" />
        </span>
    );
}
