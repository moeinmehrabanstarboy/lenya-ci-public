import { router } from '@inertiajs/react';
import { Clock3, Crown } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import type { WorkspaceOwnershipTransferSummary } from '@/types';

type Props = {
    transfers: WorkspaceOwnershipTransferSummary[];
    currentTenantId: number | null;
};

export default function WorkspaceOwnershipRequests({ transfers, currentTenantId }: Props) {
    const [pendingId, setPendingId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState<string | null>(null);

    if (transfers.length === 0) return null;

    function respond(transfer: WorkspaceOwnershipTransferSummary, accept: boolean) {
        if (pendingId !== null) return;

        const action = accept ? 'پذیرش' : 'رد';
        if (!window.confirm(
            action + ' درخواست مالکیت «' + (transfer.workspaceName ?? 'فضای کاری') + '» از طرف ' +
            (transfer.senderName ?? 'مالک فعلی') + '؟ ' +
            (accept
                ? 'پس از پذیرش، شما مالک Workspace می‌شوید و مالک قبلی مدیر باقی می‌ماند.'
                : 'با رد درخواست، مالکیت فعلی بدون تغییر باقی می‌ماند.'),
        )) return;

        setPendingId(transfer.id);
        setFeedback('در حال ثبت پاسخ...');

        const submitResponse = () => {
            router.post(
                '/workspace-ownership-transfers/' + transfer.id + (accept ? '/accept' : '/decline'),
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => setFeedback(accept ? 'مالکیت Workspace به شما منتقل شد.' : 'درخواست انتقال مالکیت رد شد.'),
                    onError: () => setFeedback('ثبت پاسخ انجام نشد. وضعیت درخواست را دوباره بررسی کنید.'),
                    onFinish: () => setPendingId(null),
                },
            );
        };

        if (currentTenantId !== transfer.tenantId) {
            router.post('/tenant/switch', { tenant_id: transfer.tenantId }, {
                preserveScroll: true,
                onSuccess: submitResponse,
                onError: () => {
                    setFeedback('فعال‌سازی فضای حساب مربوط به این درخواست انجام نشد.');
                    setPendingId(null);
                },
            });
            return;
        }

        submitResponse();
    }

    return (
        <section aria-labelledby="ownership-requests-title" className="space-y-3 rounded-xl border p-5">
            <div className="flex items-center gap-2">
                <Crown aria-hidden="true" className="size-5 text-primary" />
                <h2 id="ownership-requests-title" className="font-semibold">درخواست‌های انتقال مالکیت</h2>
                <span className="rounded-full bg-muted px-2 py-0.5 text-xs">{transfers.length}</span>
            </div>
            <p className="text-sm leading-6 text-muted-foreground">
                مالکیت هیچ فضایی بدون تأیید شما تغییر نمی‌کند. درخواست‌ها پس از ۷۲ ساعت منقضی می‌شوند.
            </p>
            {feedback && <p role="status" aria-live="polite" className="text-sm text-muted-foreground">{feedback}</p>}
            {transfers.map((transfer) => (
                <div key={transfer.id} className="flex flex-col gap-3 rounded-lg border bg-muted/20 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                        <p className="font-medium">{transfer.workspaceName ?? 'فضای کاری'}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            درخواست از طرف {transfer.senderName ?? 'مالک فعلی'}
                        </p>
                        {transfer.tenantName && (
                            <p className="mt-1 text-xs text-muted-foreground">فضای حساب: {transfer.tenantName}</p>
                        )}
                        <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                            <Clock3 aria-hidden="true" className="size-3" />
                            مهلت پاسخ: {new Date(transfer.expiresAt).toLocaleString('fa-IR')}
                        </p>
                    </div>
                    <div className="flex shrink-0 gap-2">
                        <Button type="button" disabled={pendingId !== null} onClick={() => respond(transfer, true)}>
                            {pendingId === transfer.id ? 'در حال ثبت...' : 'پذیرش مالکیت'}
                        </Button>
                        <Button type="button" variant="outline" disabled={pendingId !== null} onClick={() => respond(transfer, false)}>
                            رد درخواست
                        </Button>
                    </div>
                </div>
            ))}
        </section>
    );
}
