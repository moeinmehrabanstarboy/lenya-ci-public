import { router, usePage } from '@inertiajs/react';
import { Clock3, Crown } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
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
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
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
                                ? translate(
                                      locale,
                                      'ownership.success.accepted',
                                  )
                                : translate(
                                      locale,
                                      'ownership.success.declined',
                                  ),
                        );
                        setResponseTarget(null);
                        setCurrentPassword('');
                        setPasswordError(null);
                    },
                    onError: (errors) => {
                        setPasswordError(errors.current_password ?? null);
                        setFeedback(
                            translate(locale, 'ownership.error.submit'),
                        );
                    },
                    onFinish: () => setPendingId(null),
                },
            );
        };

        setPendingId(transfer.id);
        setFeedback(translate(locale, 'ownership.pending'));

        if (currentTenantId !== transfer.tenantId) {
            router.post(
                '/tenant/switch',
                { tenant_id: transfer.tenantId },
                {
                    preserveScroll: true,
                    onSuccess: submit,
                    onError: () => {
                        setFeedback(
                            translate(locale, 'ownership.error.tenantSwitch'),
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
                translate(locale, 'ownership.confirm.decline', {
                    workspace:
                        transfer.workspaceName ??
                        translate(locale, 'ownership.fallback.workspace'),
                    sender:
                        transfer.senderName ??
                        translate(locale, 'ownership.fallback.owner'),
                }),
            )
        )
            return;

        sendResponse(transfer, false);
    }

    function submitAcceptance(event: FormEvent) {
        event.preventDefault();

        if (!responseTarget || !currentPassword || pendingId !== null) {
            setPasswordError(translate(locale, 'ownership.password.required'));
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
            dir={direction}
            aria-labelledby="ownership-requests-title"
            className="dashboard-ownership-panel space-y-4 rounded-xl border p-5"
        >
            <div className="flex flex-wrap items-center gap-2">
                <Crown aria-hidden="true" className="size-5 text-primary" />
                <h2 id="ownership-requests-title" className="font-semibold">
                    {translate(locale, 'ownership.title')}
                </h2>
                <span className="rounded-full bg-muted px-2 py-0.5 text-xs">
                    {transfers.length}
                </span>
            </div>
            <p className="text-sm leading-6 text-muted-foreground">
                {translate(locale, 'ownership.description')}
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
                            {transfer.workspaceName ??
                                translate(
                                    locale,
                                    'ownership.fallback.workspace',
                                )}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {translate(locale, 'ownership.request.from', {
                                sender:
                                    transfer.senderName ??
                                    translate(
                                        locale,
                                        'ownership.fallback.owner',
                                    ),
                            })}
                        </p>
                        {transfer.tenantName && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                {translate(
                                    locale,
                                    'ownership.request.accountSpace',
                                    { tenant: transfer.tenantName },
                                )}
                            </p>
                        )}
                        <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                            <Clock3 aria-hidden="true" className="size-3" />
                            {translate(
                                locale,
                                'ownership.request.expiresIn',
                            )}{' '}
                            {formatLocaleDateTime(transfer.expiresAt, locale)}
                        </p>
                    </div>
                    <div className="flex shrink-0 flex-wrap gap-2">
                        <Button
                            type="button"
                            disabled={pendingId !== null}
                            onClick={() => respond(transfer, true)}
                        >
                            {pendingId === transfer.id
                                ? translate(
                                      locale,
                                      'ownership.dialog.submitting',
                                  )
                                : translate(locale, 'ownership.action.accept')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={pendingId !== null}
                            onClick={() => respond(transfer, false)}
                        >
                            {translate(locale, 'ownership.action.decline')}
                        </Button>
                    </div>
                </div>
            ))}

            <Dialog
                open={responseTarget !== null}
                onOpenChange={closeAcceptanceDialog}
            >
                <DialogContent dir={direction}>
                    <form onSubmit={submitAcceptance} className="space-y-5">
                        <DialogHeader
                            className={
                                direction === 'rtl' ? 'text-right' : 'text-left'
                            }
                        >
                            <DialogTitle>
                                {translate(locale, 'ownership.dialog.title')}
                            </DialogTitle>
                            <DialogDescription>
                                {translate(
                                    locale,
                                    'ownership.dialog.description',
                                    {
                                        workspace:
                                            responseTarget?.transfer
                                                .workspaceName ??
                                            translate(
                                                locale,
                                                'ownership.fallback.workspace',
                                            ),
                                    },
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="ownership-accept-current-password">
                                {translate(locale, 'ownership.password.label')}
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
                                {translate(locale, 'ownership.dialog.cancel')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    pendingId !== null ||
                                    currentPassword.length === 0
                                }
                            >
                                {pendingId === responseTarget?.transfer.id
                                    ? translate(
                                          locale,
                                          'ownership.dialog.submitting',
                                      )
                                    : translate(
                                          locale,
                                          'ownership.dialog.confirm',
                                      )}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </section>
    );
}
