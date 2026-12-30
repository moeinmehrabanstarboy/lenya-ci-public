import type { ComponentProps, ReactNode } from 'react';

import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';

type BusinessTaskSectionProps = {
    title: ReactNode;
    description?: ReactNode;
    children: ReactNode;
    className?: string;
    defaultOpen?: boolean;
    contentClassName?: string;
    headerClassName?: string;
} & Omit<ComponentProps<'div'>, 'children' | 'className' | 'title'>;

export default function BusinessTaskSection({
    title,
    description,
    children,
    className,
    defaultOpen = false,
    contentClassName,
    headerClassName,
    ...cardProps
}: BusinessTaskSectionProps) {
    return (
        <Card defaultOpen={defaultOpen} {...cardProps} className={cn('min-w-0', className)}>
            <CardHeader
                className={cn('flex flex-col gap-1.5', headerClassName)}
            >
                <CardTitle className="text-base font-semibold">
                    {title}
                </CardTitle>
                {description ? (
                    <CardDescription className="text-sm leading-6">
                        {description}
                    </CardDescription>
                ) : null}
            </CardHeader>
            <CardContent className={cn('min-w-0', contentClassName)}>
                {children}
            </CardContent>
        </Card>
    );
}
