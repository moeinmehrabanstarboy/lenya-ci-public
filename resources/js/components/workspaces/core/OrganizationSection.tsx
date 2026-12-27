import type { ReactNode } from 'react';

import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Props = {
    title: string;
    description?: string;
    tourTarget?: string;
    children: ReactNode;
};

export default function OrganizationSection({
    title,
    description,
    tourTarget,
    children,
}: Props) {
    return (
        <Card
            data-lenya-tour-target={tourTarget}
            forceCollapsible
            className="workspace-onboarding-section space-y-5 rounded-xl border bg-card p-4 sm:p-6"
        >
            <CardHeader className="p-0">
                <CardTitle className="font-semibold">{title}</CardTitle>
                {description && (
                    <CardDescription className="mt-1 text-sm leading-6">
                        {description}
                    </CardDescription>
                )}
            </CardHeader>
            <CardContent className="px-0">{children}</CardContent>
        </Card>
    );
}
