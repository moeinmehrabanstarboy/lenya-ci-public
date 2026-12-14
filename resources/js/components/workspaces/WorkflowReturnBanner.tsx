import { useEffect, useState } from 'react';
import { ArrowRight, CornerUpLeft, X } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    dismissWorkflowReturn,
    readWorkflowReturnContext,
    requestWorkflowReturn,
    type WorkflowReturnContext,
} from '@/lib/workflow-return';

export default function WorkflowReturnBanner() {
    const [context, setContext] = useState<WorkflowReturnContext | null>(null);

    useEffect(() => {
        setContext(readWorkflowReturnContext());
    }, []);

    if (!context) return null;

    return (
        <section
            dir="rtl"
            role="status"
            aria-live="polite"
            aria-label="مسیر بازگشت به عملیات قبلی"
            className="sticky top-2 z-40 mb-5 flex flex-col gap-3 rounded-2xl border border-primary/20 bg-gradient-to-l from-primary/10 via-background to-indigo-500/5 p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-5"
        >
            <div className="flex min-w-0 items-start gap-3">
                <span className="grid size-11 shrink-0 place-items-center rounded-2xl border border-primary/15 bg-background/80 text-primary shadow-sm">
                    <CornerUpLeft className="size-5" />
                </span>
                <div className="min-w-0 space-y-1.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant="outline"
                            className="border-primary/20 bg-background/70"
                        >
                            مسیر بازگشت فعال است
                        </Badge>
                        <h2 className="font-semibold">ادامهٔ عملیات قبلی</h2>
                    </div>
                    <p className="text-sm leading-6 text-muted-foreground">
                        پس از تکمیل «{context.destinationLabel}»، برای ادامه
                        همان کار به صفحهٔ قبلی برگردید. تب قبلی باز مانده و فرم
                        نیمه‌تمام، فیلترها و محل فعلی شما حفظ شده‌اند.
                    </p>
                </div>
            </div>

            <div className="flex shrink-0 items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    onClick={() => requestWorkflowReturn(context)}
                >
                    بازگشت به عملیات قبلی
                    <ArrowRight className="mr-2 size-4" />
                </Button>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    aria-label="بستن راهنمای بازگشت"
                    title="بستن راهنمای بازگشت"
                    onClick={() => {
                        dismissWorkflowReturn(context);
                        setContext(null);
                    }}
                >
                    <X className="size-4" />
                </Button>
            </div>
        </section>
    );
}
