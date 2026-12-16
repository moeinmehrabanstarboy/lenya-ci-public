import { router } from '@inertiajs/react';
import { Clock3, Crown } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import type { WorkspaceOwnershipTransferSummary } from '@/types';

type Props = {
    transfers: WorkspaceOwnershipTransferSummary[];
    currentTenantId: number | null;
};

type ResponseTarget = {
    transfer: WorkspaceOwnershipTransferSummary;
    accept: boolean;
};

export default function WorkspaceOwnershipRequests({
    transfers,
    currentTenantId,
}: Props) {
    const [pendingId, setPendingId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState<string | null>(null);
    const [responseTarget, setResponseTarget] = useState<ResponseTarget | null>(
        null,
    );
    const [currentPassword, setCurrentPassword] = useState('');
    const [passwordError, setPasswordError] = useState<string | null>(null);

    if (transfers.length === 0) return null;

    function sendResponse(
        transfer: WorkspaceOwnershipTransferSummary,
        accept: boolean,
        password = '',
    ) {
        const submit = () => {
            router.post(
                '/workspace-ownership-transfers/' +
                    transfer.id +
                    (accept ? '/accept' : '/decline'),
                accept ? { current_password: password } : {},
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setFeedback(
                            accept
                                ? 'مالکیت فضای کاری به شما منتقل شد.'
                                : 'درخواست انتقال مالکیت رد شد.',
                        );
                        setResponseTarget(null);
                        setCurrentPassword('');
                        setPasswordError(null);
                    },
                    onError: (errors) => {
                        setPasswordError(errors.current_password ?? null);
                        setFeedback(
                            'ثبت پاسخ انجام نشد. وضعیت درخواست و رمز عبور را بررسی کنید.',
                        );
                    },
                    onFinish: () => setPendingId(null),
                },
            );
        };

        setPendingId(transfer.id);
        setFeedback('در حال ثبت پاسخ...');

        if (currentTenantId !== transfer.tenantId) {
            router.post(
                '/tenant/switch',
                { tenant_id: transfer.tenantId },
                {
                    preserveScroll: true,
                    onSuccess: submit,
                    onError: () => {
                        setFeedback(
                            'فعال‌سازی فضای حساب مربوط به این درخواست انجام نشد.',
                        );
                        setPendingId(null);
                    },
                },
            );
            return;
        }

        submit();
    }

    function respond(
        transfer: WorkspaceOwnershipTransferSummary,
        accept: boolean,
    ) {
        if (pendingId !== null) return;

        if (accept) {
            setCurrentPassword('');
            setPasswordError(null);
            setResponseTarget({ transfer, accept: true });
            return;
        }

        if (
            !window.confirm(
                'درخواست انتقال مالکیت «' +
                    (transfer.workspaceName ?? 'فضای کاری') +
                    '» از طرف ' +
                    (transfer.senderName ?? 'مالک فعلی') +
                    ' رد شود؟ مالکیت فعلی بدون تغییر باقی می‌ماند.',
            )
        )
            return;

        sendResponse(transfer, false);
    }

    function submitAcceptance(event: FormEvent) {
        event.preventDefault();

        if (!responseTarget || !currentPassword || pendingId !== null) {
            setPasswordError('رمز عبور فعلی را وارد کنید.');
            return;
        }

        sendResponse(responseTarget.transfer, true, currentPassword);
    }

    function closeAcceptanceDialog(open: boolean) {
        if (open || pendingId !== null) return;

        setResponseTarget(null);
        setCurrentPassword('');
        setPasswordError(null);
    }

    return (
        <section
            aria-labelledby="ownership-requests-title"
            className="dashboard-ownership-panel space-y-4 rounded-xl border p-5"
        >
            <div className="flex flex-wrap items-center gap-2">
                <Crown aria-hidden="true" className="size-5 text-primary" />
                <h2 id="ownership-requests-title" className="font-semibold">
                    درخواست‌های انتقال مالکیت
                </h2>
                <span className="rounded-full bg-muted px-2 py-0.5 text-xs">
                    {transfers.length}
                </span>
            </div>
            <p className="text-sm leading-6 text-muted-foreground">
                مالکیت هیچ فضایی بدون تأیید شما و ورود دوباره رمز عبور تغییر
                نمی‌کند. درخواست‌ها پس از ۷۲ ساعت منقضی می‌شوند.
            </p>
            {feedback && (
                <p
                    role="status"
                    aria-live="polite"
                    className="text-sm text-muted-foreground"
                >
                    {feedback}
                </p>
            )}
            {transfers.map((transfer) => (
                <div
                    key={transfer.id}
                    className="dashboard-ownership-request flex flex-col gap-3 rounded-xl border bg-muted/20 p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div className="min-w-0">
                        <p className="font-medium">
                            {transfer.workspaceName ?? 'فضای کاری'}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            درخواست از طرف {transfer.senderName ?? 'مالک فعلی'}
                        </p>
                        {transfer.tenantName && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                فضای حساب: {transfer.tenantName}
                            </p>
                        )}
                        <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                            <Clock3 aria-hidden="true" className="size-3" />
                            مهلت پاسخ:{' '}
                            {formatPersianDateTime(transfer.expiresAt)}
                        </p>
                    </div>
                    <div className="flex shrink-0 flex-wrap gap-2">
                        <Button
                            type="button"
                            disabled={pendingId !== null}
                            onClick={() => respond(transfer, true)}
                        >
                            {pendingId === transfer.id
                                ? 'در حال ثبت...'
                                : 'پذیرش مالکیت'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={pendingId !== null}
                            onClick={() => respond(transfer, false)}
                        >
                            رد درخواست
                        </Button>
                    </div>
                </div>
            ))}

            <Dialog
                open={responseTarget !== null}
                onOpenChange={closeAcceptanceDialog}
            >
                <DialogContent>
                    <form onSubmit={submitAcceptance} className="space-y-5">
                        <DialogHeader>
                            <DialogTitle>
                                تأیید هویت برای پذیرش مالکیت
                            </DialogTitle>
                            <DialogDescription>
                                با پذیرش، شما مالک «
                                {responseTarget?.transfer.workspaceName ??
                                    'فضای کاری'}
                                » می‌شوید و مالک قبلی مدیر باقی می‌ماند. مالکیت
                                Tenant و اشتراک آن تغییر نمی‌کند.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="ownership-accept-current-password">
                                رمز عبور فعلی شما
                            </Label>
                            <PasswordInput
                                id="ownership-accept-current-password"
                                name="current_password"
                                value={currentPassword}
                                onChange={(event) => {
                                    setCurrentPassword(event.target.value);
                                    setPasswordError(null);
                                }}
                                autoComplete="current-password"
                                autoFocus
                                aria-invalid={Boolean(passwordError)}
                                disabled={pendingId !== null}
                            />
                            <InputError message={passwordError ?? undefined} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={pendingId !== null}
                                onClick={() => closeAcceptanceDialog(false)}
                            >
                                انصراف
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    pendingId !== null ||
                                    currentPassword.length === 0
                                }
                            >
                                {pendingId === responseTarget?.transfer.id
                                    ? 'در حال ثبت...'
                                    : 'تأیید هویت و پذیرش'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </section>
    );
}
