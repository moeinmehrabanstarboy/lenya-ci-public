import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SidebarProvider } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';
import ContextualHelp from '@/components/contextual-help';
import DashboardMeshGradient, {
    type DashboardBackgroundSettings,
} from '@/components/dashboard/mesh-gradient-background';

type Props = {
    children: ReactNode;
    variant?: AppVariant;
};

export function AppShell({ children, variant = 'sidebar' }: Props) {
    const page = usePage<{
        dashboardBackground?: DashboardBackgroundSettings;
        sidebarOpen?: boolean;
    }>();
    const isOpen = page.props.sidebarOpen;
    const dashboardBackground = page.props.dashboardBackground;

    if (variant === 'header') {
        return (
            <div
                className={
                    'lenya-app-shell flex min-h-screen w-full flex-col' +
                    (dashboardBackground?.enabled
                        ? ' has-dashboard-background'
                        : '')
                }
            >
                {dashboardBackground?.enabled ? (
                    <DashboardMeshGradient settings={dashboardBackground} />
                ) : null}
                {children}
                <ContextualHelp />
            </div>
        );
    }

    return (
        <SidebarProvider defaultOpen={isOpen}>
            {children}
            <ContextualHelp />
        </SidebarProvider>
    );
}
