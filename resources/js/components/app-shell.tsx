import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SidebarProvider } from '@/components/ui/sidebar';
import DashboardMeshGradient, {
    type DashboardBackgroundSettings,
} from '@/components/dashboard/mesh-gradient-background';
import type { AppVariant } from '@/types';
import ContextualHelp from '@/components/contextual-help';

type AppShellPageProps = {
    sidebarOpen?: boolean;
    dashboardBackground?: DashboardBackgroundSettings;
};

type Props = {
    children: ReactNode;
    variant?: AppVariant;
};

export function AppShell({ children, variant = 'sidebar' }: Props) {
    const page = usePage<AppShellPageProps>();
    const isOpen = page.props.sidebarOpen;
    const isDashboardPage =
        page.url.split(/[?#]/, 1)[0].replace(/\/+$/, '') === '/dashboard';
    const dashboardBackground =
        variant === 'header' && isDashboardPage
            ? page.props.dashboardBackground
            : undefined;
    const showDashboardBackground = dashboardBackground?.enabled === true;

    if (variant === 'header') {
        return (
            <div
                className="lenya-app-shell flex min-h-screen w-full flex-col"
                data-dashboard-background={
                    showDashboardBackground ? 'true' : undefined
                }
            >
                {showDashboardBackground && dashboardBackground ? (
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
