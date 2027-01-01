import { useState } from 'react';
import { usePage } from '@inertiajs/react';

import { AppContent } from '@/components/app-content';
import { AppMobileNavigation } from '@/components/app-mobile-navigation';
import { AppShell } from '@/components/app-shell';
import { AppTopNavigation } from '@/components/app-top-navigation';
import { AppWorkspaceNavigation } from '@/components/app-workspace-navigation';
import { PageContextHeaderProvider } from '@/components/page-context-header';
import { localeDirection, translate } from '@/lib/locale';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const locale = usePage<{ locale?: string }>().props.locale;
    const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
    const [commandOpen, setCommandOpen] = useState(false);

    return (
        <AppShell variant="header">
            <PageContextHeaderProvider>
                <div
                    className={
                        'lenya-workspace-shell min-w-0 w-full max-w-full' +
                        (sidebarCollapsed ? ' is-sidebar-collapsed' : '')
                    }
                    dir={localeDirection(locale)}
                >
                    <aside
                        className="lenya-workspace-sidebar"
                        aria-label={translate(locale, 'navigation.workspace')}
                    >
                        <AppWorkspaceNavigation
                            collapsed={sidebarCollapsed}
                            onToggleCollapsed={() =>
                                setSidebarCollapsed((current) => !current)
                            }
                            onOpenCommandCenter={() => setCommandOpen(true)}
                        />
                    </aside>
                    <div className="lenya-workspace-main min-w-0 max-w-full overflow-x-clip">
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
            </PageContextHeaderProvider>
        </AppShell>
    );
}
