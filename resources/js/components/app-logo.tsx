import { usePage } from '@inertiajs/react';
import BrandMark, { BrandSquare } from '@/components/brand-mark';

/** Logo trong sidebar; thu gọn thì chỉ còn ô vuông. */
export default function AppLogo() {
    return (
        <>
            <span className="contents group-data-[collapsible=icon]:hidden">
                <BrandMark />
            </span>
            <span className="hidden group-data-[collapsible=icon]:contents">
                <BrandSquare src={usePage().props.logoSquare} />
            </span>
        </>
    );
}
