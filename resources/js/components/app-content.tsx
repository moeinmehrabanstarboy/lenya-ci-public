import * as React from 'react';
import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { animatePageElements } from '@/lib/page-motion';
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
            const visitMeta = visit as typeof visit & { prefetch?: boolean };
            if (visitMeta.prefetch === true) return;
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

            clearLoadingTimer();
            pendingVisit.current = destination.href;
            setLoadingSkeletonVisible(false);
            setNavigationPending(true);

            // Keep the real page geometry in place for a short beat. Only
            // slower visits turn the existing DOM into a layout-perfect shimmer.
            loadingTimer.current = window.setTimeout(() => {
                setLoadingSkeletonVisible(true);
                loadingTimer.current = null;
            }, 260);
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
        let firstFrame = 0;
        let secondFrame = 0;
        let stopElementAnimations = () => {};

        firstFrame = window.requestAnimationFrame(() => {
            secondFrame = window.requestAnimationFrame(() => {
                const mainContent = document.getElementById('main-content');
                if (mainContent) {
                    stopElementAnimations = animatePageElements(mainContent);
                }
            });
        });

        const timeout = window.setTimeout(() => setPageEntering(false), 1600);

        return () => {
            window.cancelAnimationFrame(firstFrame);
            window.cancelAnimationFrame(secondFrame);
            window.clearTimeout(timeout);
            stopElementAnimations();
        };
    }, [component, currentPath, url]);

    const contentClassName = cn(
        'lenya-app-content',
        pageEntering && 'is-page-entering',
        loadingSkeletonVisible && 'is-route-skeletonizing',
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
