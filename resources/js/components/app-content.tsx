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

const ROUTE_PROGRESS_MIN_DURATION_MS = 620;
const ROUTE_SKELETON_DELAY_MS = 180;
const ROUTE_SKELETON_MIN_VISIBLE_MS = 680;
const PAGE_ENTER_DURATION_MS = 2100;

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
    const isDashboardRoute = currentPath.replace(/\/+$/, '') === '/dashboard';
    const navigationContext = useRef({ component, currentPath });
    navigationContext.current = { component, currentPath };
    const previousPage = useRef({ component, url });
    const pendingVisit = useRef<string | null>(null);
    const loadingTimer = useRef<number | null>(null);
    const feedbackClearTimer = useRef<number | null>(null);
    const navigationStartedAt = useRef<number | null>(null);
    const skeletonVisibleAt = useRef<number | null>(null);
    const [pageEntering, setPageEntering] = useState(false);
    const [navigationPending, setNavigationPending] = useState(false);
    const [contentBusy, setContentBusy] = useState(false);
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
            if (feedbackClearTimer.current !== null) {
                window.clearTimeout(feedbackClearTimer.current);
                feedbackClearTimer.current = null;
            }
            pendingVisit.current = null;
            navigationStartedAt.current = null;
            skeletonVisibleAt.current = null;
            setNavigationPending(false);
            setContentBusy(false);
            setLoadingSkeletonVisible(false);
        };
        const completeNavigationFeedback = () => {
            if (pendingVisit.current === null) return;

            // Assistive technology should wait only for the actual Inertia
            // response, not for the visual progress/skeleton minimum duration.
            setContentBusy(false);
            clearLoadingTimer();
            if (feedbackClearTimer.current !== null) return;

            const now = window.performance.now();
            const progressElapsed =
                navigationStartedAt.current === null
                    ? ROUTE_PROGRESS_MIN_DURATION_MS
                    : now - navigationStartedAt.current;
            const progressRemaining = Math.max(
                0,
                ROUTE_PROGRESS_MIN_DURATION_MS - progressElapsed,
            );
            const skeletonRemaining =
                skeletonVisibleAt.current === null
                    ? 0
                    : Math.max(
                          0,
                          ROUTE_SKELETON_MIN_VISIBLE_MS -
                              (now - skeletonVisibleAt.current),
                      );
            const remaining = Math.max(progressRemaining, skeletonRemaining);

            if (remaining === 0) {
                clearNavigationFeedback();
                return;
            }

            // Keep the visual feedback on screen for a minimum interval even
            // when the server responds immediately. The actual visit is never
            // delayed; only the handoff animation is allowed to finish.
            feedbackClearTimer.current = window.setTimeout(() => {
                feedbackClearTimer.current = null;
                clearNavigationFeedback();
            }, remaining);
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
            const { currentPath, component: currentComponent } =
                navigationContext.current;
            if (
                destination.origin !== window.location.origin ||
                destination.pathname === currentPath ||
                currentComponent.startsWith('ai/') ||
                destination.pathname === '/ai' ||
                destination.pathname.startsWith('/ai/')
            ) {
                return;
            }

            clearLoadingTimer();
            if (feedbackClearTimer.current !== null) {
                window.clearTimeout(feedbackClearTimer.current);
                feedbackClearTimer.current = null;
            }
            pendingVisit.current = destination.href;
            setContentBusy(true);
            navigationStartedAt.current = window.performance.now();
            skeletonVisibleAt.current = null;
            setLoadingSkeletonVisible(false);
            setNavigationPending(true);

            // The skeleton begins after a brief grace period to avoid flashing
            // on fast interactions, then remains visible long enough to read.
            loadingTimer.current = window.setTimeout(() => {
                if (pendingVisit.current !== destination.href) return;
                skeletonVisibleAt.current = window.performance.now();
                setLoadingSkeletonVisible(true);
                loadingTimer.current = null;
            }, ROUTE_SKELETON_DELAY_MS);
        });

        const removeFinishListener = router.on('finish', (event) => {
            if (pendingVisit.current !== String(event.detail.visit.url)) return;
            completeNavigationFeedback();
        });
        const removeNavigateListener = router.on(
            'navigate',
            completeNavigationFeedback,
        );

        return () => {
            clearLoadingTimer();
            if (feedbackClearTimer.current !== null) {
                window.clearTimeout(feedbackClearTimer.current);
                feedbackClearTimer.current = null;
            }
            removeStartListener();
            removeFinishListener();
            removeNavigateListener();
        };
    }, []);

    useEffect(() => {
        const previous = previousPage.current;
        const previousPath = pathnameOf(previous.url);
        const hasRouteChanged =
            previous.component !== component || previousPath !== currentPath;
        previousPage.current = { component, url };

        if (!hasRouteChanged) return;

        const isAssistantRoute =
            previous.component.startsWith('ai/') || component.startsWith('ai/');

        // Give assistive technology a reliable landing point after an SPA
        // navigation. Preserve focus when the new page has already focused a
        // field/control, or when a modal owns focus.
        let firstFrame = 0;
        let secondFrame = 0;
        let stopElementAnimations = () => {};

        firstFrame = window.requestAnimationFrame(() => {
            secondFrame = window.requestAnimationFrame(() => {
                const mainContent = document.getElementById('main-content');
                if (!mainContent) return;

                const focusedElement = document.activeElement;
                const focusIsInsidePage =
                    focusedElement instanceof HTMLElement &&
                    focusedElement !== mainContent &&
                    mainContent.contains(focusedElement);
                const dialogIsOpen =
                    document.querySelector<HTMLElement>(
                        '[role="dialog"]:not([aria-hidden="true"])',
                    ) !== null;

                if (!focusIsInsidePage && !dialogIsOpen) {
                    const pageHeading = mainContent.querySelector<HTMLElement>(
                        'h1, [data-page-heading]',
                    );
                    const target = pageHeading ?? mainContent;

                    if (
                        target !== mainContent &&
                        !target.hasAttribute('tabindex')
                    ) {
                        target.setAttribute('tabindex', '-1');
                        target.dataset.lenyaRouteFocusTemporaryTabindex =
                            'true';
                    }

                    target.classList.add('lenya-route-focus-target');

                    const restoreFocusTarget = () => {
                        target.classList.remove('lenya-route-focus-target');

                        if (
                            target.dataset.lenyaRouteFocusTemporaryTabindex ===
                            'true'
                        ) {
                            target.removeAttribute('tabindex');
                            delete target.dataset
                                .lenyaRouteFocusTemporaryTabindex;
                        }
                    };

                    target.addEventListener('blur', restoreFocusTarget, {
                        once: true,
                    });
                    target.focus({ preventScroll: true });
                }

                // Flame keeps its own motion and interaction model.
                if (!isAssistantRoute) {
                    stopElementAnimations = animatePageElements(mainContent);
                }
            });
        });

        if (isAssistantRoute) {
            setPageEntering(false);

            return () => {
                window.cancelAnimationFrame(firstFrame);
                window.cancelAnimationFrame(secondFrame);
                stopElementAnimations();
            };
        }

        setPageEntering(true);
        const timeout = window.setTimeout(
            () => setPageEntering(false),
            PAGE_ENTER_DURATION_MS,
        );

        return () => {
            window.cancelAnimationFrame(firstFrame);
            window.cancelAnimationFrame(secondFrame);
            window.clearTimeout(timeout);
            stopElementAnimations();
        };
    }, [component, currentPath, url]);

    const contentClassName = cn(
        'lenya-app-content',
        isDashboardRoute && 'is-dashboard-route',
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
                aria-busy={contentBusy}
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
                aria-busy={contentBusy}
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
            aria-busy={contentBusy}
            className={cn(
                contentClassName,
                isDashboardRoute
                    ? 'mx-0 flex h-full w-full max-w-none flex-1 flex-col gap-0 rounded-none'
                    : 'mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-4 rounded-xl',
            )}
            {...props}
        >
            {routeProgress}
            {children}
        </main>
    );
}
