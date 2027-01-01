import * as React from 'react';

import BusinessTaskCard from '@/components/workspaces/core/BusinessTaskCard';
import { cn } from '@/lib/utils';

type CardProps = React.ComponentProps<'div'> & {
    defaultOpen?: boolean;
    forceCollapsible?: boolean;
    disableAutoCollapse?: boolean;
    icon?: React.ReactNode;
    meta?: React.ReactNode;
    taskTitle?: React.ReactNode;
    taskDescription?: React.ReactNode;
};

function Card({
    className,
    defaultOpen,
    forceCollapsible,
    disableAutoCollapse,
    icon,
    meta,
    taskTitle,
    taskDescription,
    ...props
}: CardProps) {
    return (
        <BusinessTaskCard
            {...props}
            defaultOpen={defaultOpen}
            forceCollapsible={forceCollapsible}
            disableAutoCollapse={disableAutoCollapse}
            icon={icon}
            meta={meta}
            taskTitle={taskTitle}
            taskDescription={taskDescription}
            className={className}
            normalClassName={cn(
                'bg-card text-card-foreground flex flex-col gap-6 rounded-xl border py-6 shadow-sm',
                className,
            )}
        />
    );
}

function CardHeader({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-header"
            className={cn('flex flex-col gap-1.5 px-6', className)}
            {...props}
        />
    );
}

function CardTitle({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-title"
            className={cn('leading-none font-semibold', className)}
            {...props}
        />
    );
}

function CardDescription({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-description"
            className={cn('text-muted-foreground text-sm', className)}
            {...props}
        />
    );
}

function CardContent({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-content"
            className={cn('px-6', className)}
            {...props}
        />
    );
}

function CardFooter({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-footer"
            className={cn('flex items-center px-6', className)}
            {...props}
        />
    );
}

Object.assign(Card, { displayName: 'Card' });
Object.assign(CardHeader, { displayName: 'CardHeader' });
Object.assign(CardTitle, { displayName: 'CardTitle' });
Object.assign(CardDescription, { displayName: 'CardDescription' });
Object.assign(CardContent, { displayName: 'CardContent' });

export { Card, CardHeader, CardFooter, CardTitle, CardDescription, CardContent };
