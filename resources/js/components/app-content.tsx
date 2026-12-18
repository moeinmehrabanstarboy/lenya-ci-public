import * as React from 'react';
import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    PageLoadingSkeleton,
    getPageLoadingVariant,
} from '@/components/ui/page-loading-skeleton';
import { SidebarInset } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import type { AppVariant } from '@/types';

type ContentVariant = AppVariant | 'standalone';
type Props = React.ComponentPropsWithoutRef<'main'> & {
    variant?: ContentVariant;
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
    const loadingTimer = useRef<number | null>(null);
    const [pageEntering, setPageEntering] = useState(false);
    const [navigationPending, setNavigationPending] = useState(false);
    const [loadingSkeletonVisible, setLoadingSkeletonVisible] = useState(false);
    const [loadingVariant, setLoadingVariant] = useState(
        getPageLoadingVariant(currentPath),
    );

    useEffect(() => {
        const clearLoadingTimer = () => {
            if (loadingTimer.current !== null) {
                window.clearTimeout(loadingTimer.current);
                loadingTimer.current = null;
            }
        };
        const clearNavigationFeedback = () => {
            clearLoadingTimer();
            pendingVisit.current = null;
            setNavigationPending(false);
            setLoadingSkeletonVisible(false);
        };

        const removeStartListener = router.on('start', (event) => {
            const visit = event.detail.visit;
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
            )
                return;

            clearLoadingTimer();
            pendingVisit.current = destination.href;
            setLoadingVariant(getPageLoadingVariant(destination.pathname));
            setLoadingSkeletonVisible(false);
            setNavigationPending(true);
            // Fast visits only show the progress beam; slower visits reveal a
            // destination-shaped preview without flashing on quick navigation.
            loadingTimer.current = window.setTimeout(() => {
                setLoadingSkeletonVisible(true);
                loadingTimer.current = null;
            }, 180);
        });

        const removeFinishListener = router.on('finish', (event) => {
            if (pendingVisit.current !== String(event.detail.visit.url)) return;
            clearNavigationFeedback();
        });
        const removeNavigateListener = router.on(
            'navigate',
            clearNavigationFeedback,
        );

        return () => {
            clearLoadingTimer();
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

        // Flame keeps its own motion and interaction model.
        if (
            previous.component.startsWith('ai/') ||
            component.startsWith('ai/')
        ) {
            setPageEntering(false);
            return;
        }

        setPageEntering(true);
        const timeout = window.setTimeout(() => setPageEntering(false), 600);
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
            <span className="lenya-route-progress__track" />
            <span className="lenya-route-progress__bar" />
        </div>
    );
    const routeLoadingSurface = (
        <div
            className="lenya-route-loading-surface"
            data-visible={loadingSkeletonVisible}
            role="status"
            aria-live="polite"
            aria-label="در حال آماده‌سازی صفحه"
        >
            <span className="sr-only">در حال بارگذاری محتوای صفحه...</span>
            <PageLoadingSkeleton variant={loadingVariant} />
        </div>
    );

    if (variant === 'standalone') {
        return (
            <div
                id="main-content"
                tabIndex={-1}
                aria-busy={navigationPending}
                className={contentClassName}
                {...props}
            >
                {routeProgress}
                {routeLoadingSurface}
                {children}
            </div>
        );
    }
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
                {routeLoadingSurface}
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
            {routeLoadingSurface}
            {children}
        </main>
    );
}
