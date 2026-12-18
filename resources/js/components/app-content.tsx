import * as React from 'react';
import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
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
    const { component } = usePage();
    const previousComponent = useRef(component);
    const [pageEntering, setPageEntering] = useState(false);

    useEffect(() => {
        if (previousComponent.current === component) return;
        previousComponent.current = component;

        // Keep the assistant/Flame experience completely outside shell motion.
        if (component.startsWith('ai/')) return;

        setPageEntering(true);
        const timeout = window.setTimeout(() => setPageEntering(false), 240);

        return () => window.clearTimeout(timeout);
    }, [component]);

    const contentClassName = cn(
        'lenya-app-content',
        pageEntering && 'is-page-entering',
        className,
    );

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
