import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import LeaveGuard from '@/components/leave-guard';
import LiveValidation from '@/components/live-validation';
import { TourContext, useTour } from '@/components/tour/tour';
import { useBackground } from '@/hooks/use-background';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { tourFor } from '@/lib/tours';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    // tour của trang đang mở (lib/tours.ts): tự chạy lần đầu, nút (i) ở tiêu đề mở lại
    const { component, props } = usePage();
    const isAdmin = Boolean(props.auth.user?.is_admin);
    const tour = useTour(
        useMemo(() => tourFor(component, isAdmin), [component, isAdmin]),
    );

    useBackground();

    return (
        <TourContext.Provider value={tour.start}>
            <AppLayoutTemplate breadcrumbs={breadcrumbs}>
                {children}
            </AppLayoutTemplate>
            {tour.overlay}
            <LiveValidation />
            <LeaveGuard />
        </TourContext.Provider>
    );
}
