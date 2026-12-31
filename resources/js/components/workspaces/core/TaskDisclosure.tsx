import { ArrowRight, ClipboardList } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import {
    useEffect,
    useState,
    type HTMLAttributes,
    type ReactNode,
} from 'react';

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { localeDirection, normalizeLocale } from '@/lib/locale';

import '../../../../css/task-workspace-panel.css';

type TaskDisclosureProps = {
    title: ReactNode;
    description?: ReactNode;
    icon?: ReactNode;
    meta?: ReactNode;
    headerActions?: ReactNode;
    children: ReactNode;
    /** Legacy accordion option. Launchers never open a modal automatically. */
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
    forceOpen = false,
    className,
    contentClassName,
    cardProps,
}: TaskDisclosureProps) {
    // A former accordion's defaultOpen value must not open a modal on page load.
    // Only validation recovery is allowed to open the focused workspace automatically.
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const [open, setOpen] = useState(forceOpen);
    const supportingText =
        description ?? 'برای مدیریت این بخش، وارد فضای کاری اختصاصی شوید.';

    useEffect(() => {
        if (forceOpen) setOpen(true);
    }, [forceOpen]);

    return (
        <Dialog modal={false} open={open} onOpenChange={setOpen}>
            <div
                {...cardProps}
                data-slot="card"
                data-task-launcher="true"
                data-task-launcher-open={open ? 'true' : 'false'}
                className={cn(
                    className,
                    'group relative h-28 w-full min-w-0 self-start overflow-hidden rounded-2xl border border-border/70 bg-card/85 p-0 text-card-foreground shadow-sm transition-[border-color,box-shadow,transform,background-color] duration-200 ease-out hover:-translate-y-0.5 hover:border-primary/25 hover:bg-card hover:shadow-lg focus-within:border-primary/35 motion-reduce:transform-none motion-reduce:transition-none',
                    open && 'border-primary/35 shadow-md',
                )}
            >
                <div className="flex h-full min-w-0 items-stretch">
                    <DialogTrigger asChild>
                        <button
                            type="button"
                            className="lenya-task-launcher__trigger group/trigger flex h-full min-h-0 min-w-0 flex-1 items-center gap-3 p-4 text-start transition-colors duration-200 ease-out hover:bg-muted/25 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset motion-reduce:transition-none sm:gap-4 sm:px-5"
                        >
                            <span
                                aria-hidden="true"
                                className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-primary/15 via-primary/10 to-primary/5 text-primary ring-1 ring-inset ring-primary/15 transition-[transform,box-shadow] duration-200 ease-out group-hover/trigger:scale-[1.04] group-hover/trigger:shadow-sm group-active/trigger:scale-[0.98] motion-reduce:transition-none"
                            >
                                {icon ?? (
                                    <ClipboardList className="size-5" />
                                )}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="flex min-w-0 flex-wrap items-center gap-2">
                                    <span className="line-clamp-2 min-w-0 break-words text-sm leading-5 font-semibold sm:text-base">
                                        {title}
                                    </span>
                                    {meta ? (
                                        <span className="max-w-full shrink-0 truncate rounded-full border border-border/60 bg-muted/65 px-2.5 py-1 text-[11px] leading-4 font-medium text-muted-foreground">
                                            {meta}
                                        </span>
                                    ) : null}
                                </span>
                                <span className="mt-1 block line-clamp-1 text-xs leading-5 text-muted-foreground">
                                    {supportingText}
                                </span>
                            </span>
                            <span className="inline-flex shrink-0 items-center gap-2 text-muted-foreground">
                                <span className="hidden text-xs font-semibold sm:inline">
                                    ورود به بخش
                                </span>
                                <span className="flex size-9 items-center justify-center rounded-full border border-border/60 bg-background/70 transition-[background-color,border-color,color,transform] duration-200 ease-out group-hover/trigger:border-primary/25 group-hover/trigger:bg-primary/10 group-hover/trigger:text-primary group-active/trigger:scale-95 motion-reduce:transition-none">
                                    <ArrowRight className="size-4 rtl:rotate-180" />
                                </span>
                            </span>
                        </button>
                    </DialogTrigger>
                    {headerActions ? (
                        <div className="flex h-full shrink-0 items-center gap-2 border-s border-border/50 px-3">
                            {headerActions}
                        </div>
                    ) : null}
                </div>
            </div>

            <DialogContent
                dir={direction}
                forceMount
                showOverlay={false}
                className="lenya-task-workspace-panel data-[state=closed]:hidden flex min-h-0 flex-col gap-0 overflow-hidden rounded-[1.5rem] border-border/70 bg-card/95 p-0 shadow-2xl ring-1 ring-border/60 backdrop-blur-2xl duration-200 motion-reduce:animate-none motion-reduce:transition-none"
            >
                <div className="shrink-0 border-b border-border/60 bg-gradient-to-br from-background/95 via-card/90 to-primary/[0.04] px-4 py-4 pe-14 sm:px-6 sm:py-5">
                    <div className="flex min-w-0 items-start gap-4">
                        <span
                            aria-hidden="true"
                            className="mt-0.5 flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary ring-1 ring-inset ring-primary/15"
                        >
                            {icon ?? <ClipboardList className="size-5" />}
                        </span>
                        <DialogHeader className="min-w-0 flex-1 gap-2 text-start sm:text-start">
                            <div className="flex flex-wrap items-center gap-2">
                                <DialogTitle className="text-base leading-7 font-semibold sm:text-lg">
                                    {title}
                                </DialogTitle>
                                {meta ? (
                                    <span className="rounded-full border border-border/60 bg-muted/65 px-2.5 py-1 text-[11px] leading-4 font-medium text-muted-foreground">
                                        {meta}
                                    </span>
                                ) : null}
                            </div>
                            <DialogDescription className="text-start text-xs leading-5 sm:text-sm">
                                {supportingText}
                            </DialogDescription>
                        </DialogHeader>
                    </div>
                </div>
                <div
                    className={cn(
                        'min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 sm:p-5 lg:p-6',
                        contentClassName,
                    )}
                >
                    {children}
                </div>
            </DialogContent>
        </Dialog>
    );
}
