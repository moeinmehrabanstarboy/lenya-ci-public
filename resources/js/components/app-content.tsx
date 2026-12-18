import { useEffect, useRef } from 'react';
import { usePage } from '@inertiajs/react';
import * as React from 'react';
import { SidebarInset } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import type { AppVariant } from '@/types';

type Props = React.ComponentProps<'main'> & {
    variant?: AppVariant;
};

export function AppContent({
    variant = 'sidebar',
    children,
    className,
    ...props
}: Props) {
    const { url } = usePage();
    const previousUrl = useRef(url);
    const pageAnimation = useRef<Animation | null>(null);
    const contentClassName = cn('lenya-app-content', className);

    useEffect(() => {
        if (previousUrl.current === url) {
            return;
        }

        previousUrl.current = url;

        const content = document.getElementById('main-content');

        if (
            !content ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
            typeof content.animate !== 'function'
        ) {
            return;
        }

        pageAnimation.current?.cancel();
        pageAnimation.current = content.animate(
            [
                {
                    opacity: 0.84,
                    transform: 'translate3d(0, 8px, 0)',
                    filter: 'blur(1px)',
                },
                {
                    opacity: 1,
                    transform: 'translate3d(0, 0, 0)',
                    filter: 'blur(0)',
                },
            ],
            {
                duration: 250,
                easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
            },
        );

        return () => pageAnimation.current?.cancel();
    }, [url]);

    if (variant === 'sidebar') {
        return (
            <SidebarInset
                id="main-content"
                tabIndex={-1}
                className={contentClassName}
                {...props}
            >
                {children}
            </SidebarInset>
        );
    }

    return (
        <main
            id="main-content"
            tabIndex={-1}
            className={cn(
                'lenya-app-content mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-4 rounded-xl',
                className,
            )}
            {...props}
        >
            {children}
        </main>
    );
}
