import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppTopNavigation } from '@/components/app-top-navigation';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="header">
            <AppTopNavigation breadcrumbs={breadcrumbs} />
            <AppContent variant="header" className="min-w-0 overflow-x-clip px-4 py-6 sm:px-6 lg:px-8">
                {children}
            </AppContent>
        </AppShell>
    );
}
