import type { ReactNode } from 'react';

/** Khối có tiêu đề và nút thêm ở bên phải */
export default function Block({
    title,
    action,
    children,
}: {
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-base font-semibold text-[var(--muted)]">
                    {title}
                </h3>
                {action}
            </div>
            {children}
        </section>
    );
}
