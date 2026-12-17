import { PwaStatus } from '@/components/pwa/pwa-status';
import WorkflowReturnBanner from '@/components/workspaces/WorkflowReturnBanner';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    return (
        <>
            <AppLayoutTemplate breadcrumbs={breadcrumbs}>
                <WorkflowReturnBanner />
                {children}
            </AppLayoutTemplate>
            <PwaStatus />
        </>
    );
}
