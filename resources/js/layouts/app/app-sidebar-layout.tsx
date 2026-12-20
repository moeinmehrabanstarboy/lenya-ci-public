import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';

import { AppContent } from '@/components/app-content';
import { AppMobileNavigation } from '@/components/app-mobile-navigation';
import { AppShell } from '@/components/app-shell';
import { AppTopNavigation } from '@/components/app-top-navigation';
import { AppWorkspaceNavigation } from '@/components/app-workspace-navigation';
import type { AppLayoutProps } from '@/types';
import { localeDirection, translate } from '@/lib/locale';

const MODULE_BY_PATH: Record<string, string> = {
    dashboard: 'dashboard',
    plans: 'subscriptions',
    missions: 'growth',
    rewards: 'growth',
    'personal-finance': 'personal-finance',
    workspace: 'workspace',
    workspaces: 'workspace',
    projects: 'projects',
    store: 'store',
    operations: 'operations',
    manufacturing: 'manufacturing',
    restaurant: 'restaurant',
    hospitality: 'hospitality',
    gaming: 'gaming',
    payroll: 'payroll',
    reports: 'reports',
    settings: 'settings',
    members: 'members',
    branches: 'workspace',
    organization: 'workspace',
    'api-tokens': 'integrations',
    webhooks: 'integrations',
    sms: 'integrations',
};

function PlatformEventTracker() {
    const { url, props } = usePage();
    const lastPath = useRef<string | null>(null);

    useEffect(() => {
        const path = url.split(/[?#]/, 1)[0] || '/';
        if (path === '/' || path === '/admin' || path.startsWith('/admin/'))
            return;
        if (!props.intelligenceAnalyticsEnabled) return;

        const firstSegment = path.split('/').filter(Boolean)[0];
        const module = firstSegment ? MODULE_BY_PATH[firstSegment] : undefined;
        if (!module || lastPath.current === path) return;

        lastPath.current = path;
        const csrfToken = document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content');
        if (!csrfToken || !window.crypto?.randomUUID) return;

        void fetch('/intelligence/events', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                event_uuid: window.crypto.randomUUID(),
                event_name: 'module.viewed',
                module,
            }),
        }).catch(() => undefined);
    }, [url, props.intelligenceAnalyticsEnabled]);

    return null;
}

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const locale = usePage<{ locale?: string }>().props.locale;
    const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
    const [commandOpen, setCommandOpen] = useState(false);

    return (
        <AppShell variant="header">
            <PlatformEventTracker />
            <div
                className={
                    'lenya-workspace-shell' +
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
