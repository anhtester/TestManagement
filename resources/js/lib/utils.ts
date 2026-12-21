import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/** Bề rộng tối thiểu của bảng, tính ở cỡ chữ 16px; chữ to hơn thì bảng rộng theo để cột không bị ép */
export function tableWidth(px: number): string {
    return `calc(${px / 16} * var(--fs-base))`;
}
