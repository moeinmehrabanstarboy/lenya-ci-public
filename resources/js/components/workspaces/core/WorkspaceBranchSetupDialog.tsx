import { router } from '@inertiajs/react';
import { Building2, CheckCircle2 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { WorkspaceSummary } from '@/types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    workspace: WorkspaceSummary | null;
};

export default function WorkspaceBranchSetupDialog({
    open,
    onOpenChange,
    workspace,
}: Props) {
    if (!workspace) return null;

    const branchesUrl = '/workspaces/' + workspace.id + '/branches';
    const canManageBranches =
        workspace.canManageBranches && !workspace.isReadOnly;
    const branchActionLabel = canManageBranches
        ? workspace.branches_count === 0
            ? 'ایجاد اولین شعبه'
            : 'فعال‌سازی یا مدیریت شعب'
        : 'مشاهده وضعیت شعب';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                dir="rtl"
                className="max-h-[calc(100vh-2rem)] overflow-y-auto sm:max-w-lg"
            >
                <DialogHeader className="text-right">
                    <div className="mb-2 flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Building2 aria-hidden="true" className="size-5" />
                    </div>
                    <DialogTitle className="text-right">
                        برای ورود، ابتدا شعبه را آماده کنید
                    </DialogTitle>
                    <DialogDescription className="text-right leading-7">
                        برای استفاده از پنل تخصصی این کسب‌وکار، دست‌کم یک شعبهٔ
                        فعال لازم است. هنوز درخواست ورود به پنل ارسال نشده است.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="rounded-xl border bg-muted/40 p-4">
                        <p className="font-semibold">{workspace.name}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {workspace.branches_count === 0
                                ? 'هنوز شعبه‌ای برای این فضای کاری ثبت نشده است.'
                                : 'شعبه‌ای برای این فضای کاری فعال نیست؛ می‌توانید شعبهٔ موجود را فعال کنید.'}
                        </p>
                    </div>

                    <ol className="space-y-3 text-sm leading-7">
                        <li className="flex items-start gap-2">
                            <CheckCircle2
                                aria-hidden="true"
                                className="mt-1 size-4 shrink-0 text-primary"
                            />
                            <span>وارد بخش «مدیریت شعب» شوید.</span>
                        </li>
                        <li className="flex items-start gap-2">
                            <CheckCircle2
                                aria-hidden="true"
                                className="mt-1 size-4 shrink-0 text-primary"
                            />
                            <span>
                                اگر شعبه‌ای ندارید، یک شعبه بسازید؛ در غیر این
                                صورت یکی از شعب غیرفعال را فعال کنید.
                            </span>
                        </li>
                        <li className="flex items-start gap-2">
                            <CheckCircle2
                                aria-hidden="true"
                                className="mt-1 size-4 shrink-0 text-primary"
                            />
                            <span>
                                پس از فعال‌شدن شعبه، دوباره وارد پنل کسب‌وکار
                                شوید.
                            </span>
                        </li>
                    </ol>

                    {workspace.isReadOnly ? (
                        <p
                            role="note"
                            className="rounded-lg border border-dashed px-3 py-2 text-sm leading-6 text-muted-foreground"
                        >
                            این فضای کاری در حالت فقط مشاهده است. مالک فضا باید
                            ابتدا دسترسی نوشتن اشتراک را فعال کند.
                        </p>
                    ) : !workspace.canViewBranches ? (
                        <p
                            role="note"
                            className="rounded-lg border border-dashed px-3 py-2 text-sm leading-6 text-muted-foreground"
                        >
                            مجوز مشاهده یا مدیریت شعب برای حساب شما فعال نیست.
                            از مالک یا مدیر فضای کاری بخواهید شعبه‌ای ایجاد یا
                            فعال کند.
                        </p>
                    ) : !canManageBranches ? (
                        <p
                            role="note"
                            className="rounded-lg border border-dashed px-3 py-2 text-sm leading-6 text-muted-foreground"
                        >
                            شما می‌توانید وضعیت شعب را مشاهده کنید؛ برای ایجاد یا
                            فعال‌سازی، از مالک یا مدیر فضای کاری کمک بگیرید.
                        </p>
                    ) : null}
                </div>

                <DialogFooter className="gap-2 sm:gap-2">
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            فعلاً نه
                        </Button>
                    </DialogClose>
                    {workspace.canViewBranches && (
                        <Button
                            type="button"
                            onClick={() => {
                                onOpenChange(false);
                                router.visit(branchesUrl, {
                                    preserveScroll: false,
                                    preserveState: false,
                                });
                            }}
                        >
                            {branchActionLabel}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
