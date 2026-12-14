import { useState } from 'react';

import {
    ArrowLeft,
    CheckCircle2,
    CircleAlert,
    ClipboardCheck,
    ListChecks,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { openWorkflowDestination } from '@/lib/workflow-return';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type ManufacturingGuideStep = {
    id: string;
    title: string;
    description: string;
    status: 'ready' | 'missing' | 'recommended';
    actionLabel?: string;
    href?: string;
    onAction?: () => void;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    steps: ManufacturingGuideStep[];
    footerNote?: string;
};

const statusLabel: Record<ManufacturingGuideStep['status'], string> = {
    ready: 'آماده',
    missing: 'نیازمند تکمیل',
    recommended: 'پیشنهادی',
};

export default function ManufacturingPrerequisiteGuideDialog({
    open,
    onOpenChange,
    title,
    description,
    steps,
    footerNote = 'پس از تکمیل موارد لازم، به همین صفحه برگردید و عملیات را ادامه دهید.',
}: Props) {
    const [launchError, setLaunchError] = useState(false);
    const missingCount = steps.filter(
        (step) => step.status === 'missing',
    ).length;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                dir="rtl"
                className="max-h-[88dvh] w-[calc(100%-1.25rem)] max-w-2xl gap-0 overflow-y-auto rounded-3xl border-border/70 p-0 shadow-2xl"
            >
                <div className="relative overflow-hidden border-b bg-gradient-to-br from-sky-500/10 via-indigo-500/10 to-violet-500/10 px-5 pt-6 pb-5 sm:px-7 sm:pt-7">
                    <div className="pointer-events-none absolute -top-16 -left-12 size-44 rounded-full bg-sky-400/10 blur-3xl" />
                    <div className="relative flex items-start gap-4">
                        <span className="grid size-12 shrink-0 place-items-center rounded-2xl border border-primary/15 bg-background/80 text-primary shadow-sm">
                            <ClipboardCheck className="size-6" />
                        </span>
                        <div className="min-w-0 space-y-2 pl-7">
                            <Badge
                                variant="outline"
                                className="gap-1.5 border-primary/20 bg-background/70"
                            >
                                <ListChecks className="size-3.5" />
                                راهنمای آماده‌سازی عملیات
                            </Badge>
                            <DialogHeader className="gap-2 text-right">
                                <DialogTitle className="text-xl leading-8 font-bold sm:text-2xl">
                                    {title}
                                </DialogTitle>
                                <DialogDescription className="text-sm leading-7 text-muted-foreground">
                                    {description}
                                </DialogDescription>
                            </DialogHeader>
                            <div className="flex flex-wrap items-center gap-2 pt-1 text-xs">
                                <Badge
                                    variant={
                                        missingCount > 0
                                            ? 'secondary'
                                            : 'default'
                                    }
                                >
                                    {missingCount > 0
                                        ? `${missingCount.toLocaleString('fa-IR')} پیش‌نیاز باقی‌مانده`
                                        : 'پیش‌نیاز ضروری باقی نمانده'}
                                </Badge>
                                <span className="text-muted-foreground">
                                    این راهنما شما را به محل ثبت هر مورد هدایت
                                    می‌کند.
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="space-y-3 px-5 py-5 sm:px-7">
                    {steps.map((step, index) => {
                        const ready = step.status === 'ready';
                        const recommended = step.status === 'recommended';

                        return (
                            <section
                                key={step.id}
                                className="flex flex-col gap-3 rounded-2xl border bg-card p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                            >
                                <div className="flex min-w-0 items-start gap-3">
                                    <span
                                        className={
                                            ready
                                                ? 'mt-0.5 grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-500/10 text-emerald-600'
                                                : recommended
                                                  ? 'mt-0.5 grid size-9 shrink-0 place-items-center rounded-xl bg-sky-500/10 text-sky-600'
                                                  : 'mt-0.5 grid size-9 shrink-0 place-items-center rounded-xl bg-amber-500/10 text-amber-600'
                                        }
                                    >
                                        {ready ? (
                                            <CheckCircle2 className="size-5" />
                                        ) : (
                                            <CircleAlert className="size-5" />
                                        )}
                                    </span>
                                    <div className="min-w-0 space-y-1.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-xs font-semibold text-muted-foreground tabular-nums">
                                                {(index + 1).toLocaleString(
                                                    'fa-IR',
                                                    {
                                                        minimumIntegerDigits: 2,
                                                        useGrouping: false,
                                                    },
                                                )}
                                            </span>
                                            <h3 className="font-semibold">
                                                {step.title}
                                            </h3>
                                            <Badge
                                                variant={
                                                    ready
                                                        ? 'default'
                                                        : recommended
                                                          ? 'outline'
                                                          : 'secondary'
                                                }
                                            >
                                                {statusLabel[step.status]}
                                            </Badge>
                                        </div>
                                        <p className="text-sm leading-6 text-muted-foreground">
                                            {step.description}
                                        </p>
                                    </div>
                                </div>

                                {step.actionLabel && step.href ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={ready ? 'outline' : 'default'}
                                        className="shrink-0"
                                        onClick={() => {
                                            const opened =
                                                openWorkflowDestination(
                                                    step.href!,
                                                    step.title,
                                                );

                                            if (opened) {
                                                setLaunchError(false);
                                                onOpenChange(false);
                                            } else {
                                                setLaunchError(true);
                                            }
                                        }}
                                    >
                                        {step.actionLabel}
                                        <ArrowLeft className="mr-1 size-4" />
                                    </Button>
                                ) : step.actionLabel && step.onAction ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={ready ? 'outline' : 'default'}
                                        className="shrink-0"
                                        onClick={() => {
                                            step.onAction?.();
                                            onOpenChange(false);
                                        }}
                                    >
                                        {step.actionLabel}
                                        <ArrowLeft className="mr-1 size-4" />
                                    </Button>
                                ) : null}
                            </section>
                        );
                    })}

                    <div className="space-y-2 rounded-2xl border border-dashed bg-muted/30 px-4 py-3 text-sm leading-6 text-muted-foreground">
                        <p>{footerNote}</p>
                        <p>
                            مقصد در برگهٔ جدید باز می‌شود؛ صفحهٔ فعلی و اطلاعات
                            واردشده حفظ می‌شوند. پس از ساخت، دکمهٔ «بازگشت به
                            عملیات قبلی» را در بالای صفحهٔ مقصد بزنید.
                        </p>
                        {launchError && (
                            <p
                                role="alert"
                                className="rounded-xl border border-destructive/20 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                            >
                                برگهٔ مقصد باز نشد. اجازهٔ بازشدن برگهٔ جدید را در
                                مرورگر بررسی کنید و دوباره تلاش کنید؛ صفحهٔ فعلی و
                                اطلاعات شما دست‌نخورده می‌ماند.
                            </p>
                        )}
                    </div>
                </div>

                <DialogFooter className="border-t bg-muted/20 px-5 py-4 sm:px-7">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        متوجه شدم
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
