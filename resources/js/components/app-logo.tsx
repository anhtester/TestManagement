import { usePage } from '@inertiajs/react';
import BrandMark from '@/components/brand-mark';

/** Logo trong sidebar: ô màu thương hiệu của sidebar + tên app. Khi thu gọn chỉ còn ô. */
export default function AppLogo() {
    return (
        <>
            <BrandMark />
            <span className="brand-name group-data-[collapsible=icon]:hidden">
                {usePage().props.name}
            </span>
        </>
    );
}
