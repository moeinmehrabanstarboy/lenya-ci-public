import { useState } from 'react';

import { AppContent } from '@/components/app-content';
import { AppMobileNavigation } from '@/components/app-mobile-navigation';
import { AppShell } from '@/components/app-shell';
import { AppTopNavigation } from '@/components/app-top-navigation';
import { AppWorkspaceNavigation } from '@/components/app-workspace-navigation';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
    const [commandOpen, setCommandOpen] = useState(false);

    return (
        <AppShell variant="header">
            <div
                className={
                    'lenya-workspace-shell' +
                    (sidebarCollapsed ? ' is-sidebar-collapsed' : '')
                }
                dir="rtl"
            >
                <aside
                    className="lenya-workspace-sidebar"
                    aria-label="ناوبری فضای کاری"
                >
                    <AppWorkspaceNavigation
                        collapsed={sidebarCollapsed}
                        onToggleCollapsed={() =>
                            setSidebarCollapsed((current) => !current)
                        }
                        onOpenCommandCenter={() => setCommandOpen(true)}
                    />
                </aside>
                <div className="lenya-workspace-main">
                    <AppTopNavigation
                        breadcrumbs={breadcrumbs}
                        commandOpen={commandOpen}
                        onCommandOpenChange={setCommandOpen}
                    />
                    <AppContent
                        variant="header"
                        className="min-w-0 overflow-x-clip px-4 py-6 sm:px-6 lg:px-8"
                    >
                        {children}
                    </AppContent>
                </div>
                <AppMobileNavigation
                    onOpenCommandCenter={() => setCommandOpen(true)}
                />
            </div>
        </AppShell>
    );
}
