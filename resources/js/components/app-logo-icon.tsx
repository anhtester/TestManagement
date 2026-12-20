import type { SVGAttributes } from 'react';

/** Dấu tick của TestManagement (cùng hình với .brand-mark trong UI Kit). */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={2.5}
            strokeLinecap="round"
            strokeLinejoin="round"
            xmlns="http://www.w3.org/2000/svg"
            {...props}
        >
            <path d="M5 12.5l4.5 4.5L19 7.5" />
        </svg>
    );
}
