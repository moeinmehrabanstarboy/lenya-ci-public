import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppTopNavigation } from '@/components/app-top-navigation';
import { AppWorkspaceNavigation } from '@/components/app-workspace-navigation';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="header">
            <div className="lenya-workspace-shell" dir="rtl">
                <aside
                    className="lenya-workspace-sidebar"
                    aria-label="ناوبری فضای کاری"
                >
                    <AppWorkspaceNavigation />
                </aside>
                <div className="lenya-workspace-main">
                    <AppTopNavigation breadcrumbs={breadcrumbs} />
                    <AppContent
                        variant="header"
                        className="min-w-0 overflow-x-clip px-4 py-6 sm:px-6 lg:px-8"
                    >
                        {children}
                    </AppContent>
                </div>
            </div>
        </AppShell>
    );
}
