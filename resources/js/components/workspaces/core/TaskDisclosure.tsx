import { ChevronDown } from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Card } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

type TaskDisclosureProps = {
    title: string;
    description: string;
    icon: ReactNode;
    meta?: string;
    children: ReactNode;
    defaultOpen?: boolean;
    forceOpen?: boolean;
};

export default function TaskDisclosure({
    title,
    description,
    icon,
    meta,
    children,
    defaultOpen = false,
    forceOpen = false,
}: TaskDisclosureProps) {
    const [open, setOpen] = useState<boolean | null>(null);
    const isOpen = open ?? (defaultOpen || forceOpen);

    return (
        <Collapsible
            open={isOpen}
            onOpenChange={setOpen}
            className="min-w-0"
        >
            <Card
                className={
                    'h-fit overflow-hidden border-border/70 bg-card/95 shadow-sm transition-all duration-200 ' +
                    (isOpen
                        ? 'border-primary/30 shadow-md'
                        : 'hover:border-primary/25')
                }
            >
                <CollapsibleTrigger asChild>
                    <button
                        type="button"
                        className="group flex min-h-20 w-full items-center gap-3 p-4 text-start transition-colors hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring"
                    >
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary ring-1 ring-inset ring-primary/10">
                            {icon}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="flex flex-wrap items-center gap-2">
                                <span className="text-sm font-semibold sm:text-base">
                                    {title}
                                </span>
                                {meta && (
                                    <span className="rounded-full bg-secondary px-2.5 py-1 text-[11px] font-medium text-secondary-foreground">
                                        {meta}
                                    </span>
                                )}
                            </span>
                            <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                                {description}
                            </span>
                        </span>
                        <span className="inline-flex shrink-0 items-center gap-2 text-muted-foreground">
                            <span className="hidden text-xs font-medium sm:inline">
                                {isOpen ? 'بستن فرم' : 'باز کردن فرم'}
                            </span>
                            <span
                                className={
                                    'flex size-8 items-center justify-center rounded-full bg-muted transition-colors ' +
                                    (isOpen
                                        ? 'bg-primary/10 text-primary'
                                        : '')
                                }
                            >
                                <ChevronDown
                                    className={
                                        'size-4 transition-transform duration-200 ' +
                                        (isOpen ? 'rotate-180' : '')
                                    }
                                />
                            </span>
                        </span>
                    </button>
                </CollapsibleTrigger>
                <CollapsibleContent className="overflow-hidden border-t border-border/70 bg-muted/10">
                    <div className="p-4 sm:p-5">{children}</div>
                </CollapsibleContent>
            </Card>
        </Collapsible>
    );
}
