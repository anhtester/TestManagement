import AppLogoIcon from '@/components/app-logo-icon';

/** Logo trong sidebar: ô màu thương hiệu của sidebar + tên app. Khi thu gọn chỉ còn ô. */
export default function AppLogo() {
    return (
        <>
            <span className="brand-mark flex-none" aria-hidden="true">
                <AppLogoIcon className="size-5" />
            </span>
            <span className="brand-name group-data-[collapsible=icon]:hidden">
                TestManagement
            </span>
        </>
    );
}
