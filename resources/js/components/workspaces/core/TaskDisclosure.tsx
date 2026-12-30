import { ClipboardList, ChevronDown } from 'lucide-react';
import {
    useEffect,
    useId,
    useState,
    type HTMLAttributes,
    type ReactNode,
} from 'react';

import { cn } from '@/lib/utils';
import {
    Collapsible,
    CollapsibleContent,
} from '@/components/ui/collapsible';

type TaskDisclosureProps = {
    title: ReactNode;
    description?: ReactNode;
    icon?: ReactNode;
    meta?: ReactNode;
    headerActions?: ReactNode;
    children: ReactNode;
    defaultOpen?: boolean;
    forceOpen?: boolean;
    className?: string;
    contentClassName?: string;
    cardProps?: HTMLAttributes<HTMLDivElement>;
};

export default function TaskDisclosure({
    title,
    description,
    icon,
    meta,
    headerActions,
    children,
    defaultOpen = false,
    forceOpen = false,
    className,
    contentClassName,
    cardProps,
}: TaskDisclosureProps) {
    const [open, setOpen] = useState(defaultOpen || forceOpen);
    const contentId = useId();
    const isOpen = open;

    useEffect(() => {
        if (forceOpen) setOpen(true);
    }, [forceOpen]);

    return (
        <Collapsible open={isOpen} onOpenChange={setOpen} className="min-w-0">
            <div
                {...cardProps}
                data-slot="card"
                className={cn(
                    'h-fit overflow-hidden rounded-xl border border-border/70 bg-card/95 p-0 text-card-foreground shadow-sm transition-[border-color,box-shadow] duration-300 ease-out motion-reduce:transition-none',
                    isOpen
                        ? 'border-primary/30 shadow-md'
                        : 'hover:border-primary/25',
                    className,
                )}
            >
                <div className="flex min-w-0 items-center gap-2">
                    <button
                        type="button"
                        aria-expanded={isOpen}
                        aria-controls={contentId}
                        data-state={isOpen ? 'open' : 'closed'}
                        onClick={() => setOpen((current) => !current)}
                        className="lenya-task-disclosure__trigger group flex min-h-20 min-w-0 flex-1 items-center gap-3 p-4 text-start transition-colors duration-300 ease-out hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset motion-reduce:transition-none"
                        >
                            <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary ring-1 ring-primary/10 transition-[transform,background-color] duration-300 ease-out ring-inset group-hover:scale-[1.04] group-active:scale-[0.98] motion-reduce:transition-none">
                                {icon ?? <ClipboardList className="size-5" />}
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
                                    {description ??
                                        'برای انجام این عملیات، فرم را باز کنید.'}
                                </span>
                            </span>
                            <span className="inline-flex shrink-0 items-center gap-2 text-muted-foreground">
                                <span className="hidden text-xs font-medium sm:inline">
                                    {isOpen ? 'بستن فرم' : 'باز کردن فرم'}
                                </span>
                                <span
                                    className={cn(
                                        'flex size-8 items-center justify-center rounded-full bg-muted transition-colors',
                                        isOpen && 'bg-primary/10 text-primary',
                                    )}
                                >
                                    <ChevronDown
                                        className={cn(
                                            'lenya-task-disclosure__chevron size-4 transition-transform duration-300 ease-out motion-reduce:transition-none',
                                        )}
                                    />
                                </span>
                            </span>
                    </button>
                    {headerActions ? (
                        <div className="flex shrink-0 items-center gap-2 px-3">
                            {headerActions}
                        </div>
                    ) : null}
                </div>
                <CollapsibleContent
                    forceMount
                    id={contentId}
                    data-state={isOpen ? 'open' : 'closed'}
                    hidden={!isOpen}
                    aria-hidden={!isOpen}
                    className="lenya-task-disclosure__content overflow-hidden border-t border-border/70 bg-muted/10"
                >
                    <div className={cn('p-4 sm:p-5', contentClassName)}>
                        {children}
                    </div>
                </CollapsibleContent>
            </div>
        </Collapsible>
    );
}
