import { usePage } from '@inertiajs/react';
import { PwaStatus } from '@/components/pwa/pwa-status';
import WorkflowReturnBanner from '@/components/workspaces/WorkflowReturnBanner';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

const GROWTH_PAGE_BREADCRUMBS: Record<string, BreadcrumbItem[]> = {
    '/admin/intelligence': [
        { title: 'مدیریت کل لنیا', href: '/admin' },
        { title: 'مرکز هوشمندی', href: '/admin/intelligence' },
    ],
    '/admin/account-deletion-requests': [
        { title: 'مدیریت کل لنیا', href: '/admin' },
        { title: 'درخواست‌های بررسی حذف حساب', href: '/admin/account-deletion-requests' },
    ],
    '/admin/growth': [{ title: 'رشد لنیا', href: '/admin/growth' }],
    '/admin/growth/content': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'مدیریت محتوا', href: '/admin/growth/content' },
    ],
    '/admin/growth/media': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'کتابخانه رسانه', href: '/admin/growth/media' },
    ],
    '/admin/growth/plans': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'پلن‌ها و ظرفیت‌ها', href: '/admin/growth/plans' },
    ],
    '/admin/growth/leads': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'مدیریت سرنخ‌ها', href: '/admin/growth/leads' },
    ],
    '/admin/growth/campaigns': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'کمپین‌ها', href: '/admin/growth/campaigns' },
    ],
    '/admin/growth/experiments': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'آزمایش A/B', href: '/admin/growth/experiments' },
    ],
    '/admin/growth/demos': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'مرکز تجربه Agent', href: '/admin/growth/demos' },
    ],
    '/admin/growth/industries': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'صنایع هدف', href: '/admin/growth/industries' },
    ],
    '/admin/growth/agent': [
        { title: 'رشد لنیا', href: '/admin/growth' },
        { title: 'دستیار بازاریابی', href: '/admin/growth/agent' },
    ],
};

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const { url } = usePage();
    const pathname = url.split('?')[0].replace(/\/+$/, '') || '/';
    const resolvedBreadcrumbs =
        breadcrumbs.length > 0
            ? breadcrumbs
            : pathname.startsWith('/admin/intelligence')
              ? GROWTH_PAGE_BREADCRUMBS['/admin/intelligence']
              : (GROWTH_PAGE_BREADCRUMBS[pathname] ?? []);

    return (
        <>
            <AppLayoutTemplate breadcrumbs={resolvedBreadcrumbs}>
                <WorkflowReturnBanner />
                {children}
            </AppLayoutTemplate>
            <PwaStatus />
        </>
    );
}
