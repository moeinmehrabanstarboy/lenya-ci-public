import * as React from 'react';
import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { SidebarInset } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import type { AppVariant } from '@/types';

type Props = React.ComponentProps<'main'> & {
    variant?: AppVariant;
};

function pathnameOf(url: string) {
    return url.split(/[?#]/, 1)[0] || '/';
}

export function AppContent({
    variant = 'sidebar',
    children,
    className,
    ...props
}: Props) {
    const { component, url } = usePage();
    const currentPath = pathnameOf(url);
    const previousPage = useRef({ component, url });
    const pendingVisit = useRef<string | null>(null);
    const [pageEntering, setPageEntering] = useState(false);
    const [navigationPending, setNavigationPending] = useState(false);

    useEffect(() => {
        const removeStartListener = router.on('start', (event) => {
            const visit = event.detail.visit;

            // Only full GET route changes should display navigation feedback.
            // Filters, partial reloads and form mutations keep their normal UI.
            if (String(visit.method).toLowerCase() !== 'get') return;

            const destination = new URL(
                String(visit.url),
                window.location.origin,
            );

            if (
                destination.origin !== window.location.origin ||
                destination.pathname === currentPath ||
                component.startsWith('ai/') ||
                destination.pathname === '/ai' ||
                destination.pathname.startsWith('/ai/')
            ) {
                return;
            }

            pendingVisit.current = destination.href;
            setNavigationPending(true);
        });

        const removeFinishListener = router.on('finish', (event) => {
            const finishedUrl = String(event.detail.visit.url);

            // An older cancelled request must not hide a newer route's progress.
            if (pendingVisit.current !== finishedUrl) return;

            pendingVisit.current = null;
            setNavigationPending(false);
        });

        const removeNavigateListener = router.on('navigate', () => {
            pendingVisit.current = null;
            setNavigationPending(false);
        });

        return () => {
            removeStartListener();
            removeFinishListener();
            removeNavigateListener();
        };
    }, [component, currentPath]);

    useEffect(() => {
        const previous = previousPage.current;
        const previousPath = pathnameOf(previous.url);
        const hasRouteChanged =
            previous.component !== component || previousPath !== currentPath;

        previousPage.current = { component, url };

        if (!hasRouteChanged) return;

        // Flame keeps its own motion and interaction model, including
        // transitions into or out of the assistant workspace.
        if (
            previous.component.startsWith('ai/') ||
            component.startsWith('ai/')
        ) {
            setPageEntering(false);
            return;
        }

        setPageEntering(true);
        const timeout = window.setTimeout(() => setPageEntering(false), 480);

        return () => window.clearTimeout(timeout);
    }, [component, currentPath, url]);

    const contentClassName = cn(
        'lenya-app-content',
        pageEntering && 'is-page-entering',
        className,
    );

    const routeProgress = (
        <div
            className="lenya-route-progress"
            data-active={navigationPending}
            aria-hidden="true"
        >
            <span className="lenya-route-progress__bar" />
        </div>
    );

    if (variant === 'sidebar') {
        return (
            <SidebarInset
                id="main-content"
                tabIndex={-1}
                aria-busy={navigationPending}
                className={contentClassName}
                {...props}
            >
                {routeProgress}
                {children}
            </SidebarInset>
        );
    }

    return (
        <main
            id="main-content"
            tabIndex={-1}
            aria-busy={navigationPending}
            className={cn(
                contentClassName,
                'mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-4 rounded-xl',
            )}
            {...props}
        >
            {routeProgress}
            {children}
        </main>
    );
}
