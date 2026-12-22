import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';

type Props = {
    canDeleteAccount: boolean;
    pendingDeletionRequest: { public_id: string; status: 'pending_review' | 'needs_resolution' | 'approved_for_deletion' | 'rejected'; requested_at: string } | null;
};

export default function DeleteUser({
    canDeleteAccount,
    pendingDeletionRequest,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const passwordInput = useRef<HTMLInputElement>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    const deleteForm = useForm({ password: '' });
    const requestForm = useForm({ password: '' });
    const cancelRequestForm = useForm({});
    const validation = useSmartFormValidation(
        deleteForm.data,
        {
            password: {
                label: translate(locale, 'security.delete.password'),
                required: true,
            },
        },
        locale,
    );
    const requestValidation = useSmartFormValidation(
        requestForm.data,
        {
            password: {
                label: translate(locale, 'security.delete.password'),
                required: true,
            },
        },
        locale,
    );
    const canSubmitDeletion =
        canDeleteAccount &&
        (!pendingDeletionRequest ||
            pendingDeletionRequest.status === 'approved_for_deletion');
    const accountError = (deleteForm.errors as Record<string, string | undefined>)
        .account;

    function resetDeleteForm(): void {
        deleteForm.reset();
        deleteForm.clearErrors();
        validation.clearErrors();
    }

    function submitDeletion(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!canSubmitDeletion || deleteForm.processing) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => passwordInput.current?.focus());
            return;
        }

        deleteForm.delete('/settings/profile', {
            preserveScroll: true,
            onError: () => {
                deleteForm.reset();
                validation.clearErrors();
                window.requestAnimationFrame(() =>
                    passwordInput.current?.focus(),
                );
            },
        });
    }

    function submitDeletionRequest(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (canDeleteAccount || pendingDeletionRequest || requestForm.processing) return;

        if (!requestValidation.validate()) {
            window.requestAnimationFrame(() => passwordInput.current?.focus());
            return;
        }

        requestForm.post('/settings/profile/deletion-request', {
            preserveScroll: true,
            onSuccess: () => {
                requestForm.reset();
                requestValidation.clearErrors();
            },
            onError: () => {
                requestForm.reset();
                requestValidation.clearErrors();
                window.requestAnimationFrame(() => passwordInput.current?.focus());
            },
        });
    }

    function cancelDeletionRequest(): void {
        if (!pendingDeletionRequest || cancelRequestForm.processing) return;

        cancelRequestForm.delete(
            '/settings/profile/deletion-request/' + pendingDeletionRequest.public_id,
            { preserveScroll: true },
        );
    }

    return (
        <div dir={direction} className="space-y-6">
            <Heading
                variant="small"
                title={translate(locale, 'security.delete.title')}
                description={
                    canDeleteAccount
                        ? translate(locale, 'security.delete.descriptionAllowed')
                        : translate(locale, 'security.delete.descriptionBlocked')
                }
            />

            {canSubmitDeletion ? (
                <div className="space-y-4">
                    {pendingDeletionRequest?.status === 'approved_for_deletion' && (
                        <div className="rounded-lg border bg-muted/40 p-3" role="status" aria-live="polite">
                            <p className="text-sm font-semibold">
                                {translate(locale, 'security.delete.requestApprovedTitle')}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(locale, 'security.delete.requestApprovedDescription')}
                            </p>
                        </div>
                    )}
                    <div className="lenya-account-delete-warning space-y-4 rounded-lg border p-4">
                    <div className="lenya-account-delete-warning-copy relative space-y-0.5">
                        <p className="font-medium">{translate(locale, 'security.delete.warningTitle')}</p>
                        <p className="text-sm">
                            {translate(locale, 'security.delete.warningDescription')}
                        </p>
                    </div>

                    <Dialog
                        open={dialogOpen}
                        onOpenChange={(open) => {
                            if (!open && deleteForm.processing) return;
                            setDialogOpen(open);
                            if (!open) resetDeleteForm();
                        }}
                    >
                        <DialogTrigger asChild>
                            <Button
                                variant="destructive"
                                data-test="delete-user-button"
                            >
{translate(locale, 'security.delete.action.open')}
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>
{translate(locale, 'security.delete.dialog.title')}
                            </DialogTitle>
                            <DialogDescription className="text-foreground">
{translate(locale, 'security.delete.dialog.description')}
                            </DialogDescription>

                            <form
                                noValidate
                                onSubmit={submitDeletion}
                                className="space-y-6"
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="delete-account-password">
                                        {translate(
                                            locale,
                                            'security.delete.password',
                                        )}
                                    </Label>

                                    <PasswordInput
                                        id="delete-account-password"
                                        name="password"
                                        ref={passwordInput}
                                        value={deleteForm.data.password}
                                        onChange={(event) => {
                                            deleteForm.setData(
                                                'password',
                                                event.target.value,
                                            );
                                            deleteForm.clearErrors();
                                            validation.clearFieldError('password');
                                        }}
                                        onBlur={() =>
                                            validation.validateField('password')
                                        }
                                        placeholder={translate(
                                            locale,
                                            'security.delete.passwordPlaceholder',
                                        )}
                                        autoComplete="current-password"
                                        required
                                        showPasswordLabel={translate(
                                            locale,
                                            'security.password.show',
                                        )}
                                        hidePasswordLabel={translate(
                                            locale,
                                            'security.password.hide',
                                        )}
                                        aria-invalid={Boolean(
                                            deleteForm.errors.password ??
                                                validation.errors.password,
                                        )}
                                        aria-describedby={
                                            deleteForm.errors.password ||
                                            validation.errors.password
                                                ? 'delete-account-password-error'
                                                : undefined
                                        }
                                    />

                                    <InputError
                                        id="delete-account-password-error"
                                        role="alert"
                                        message={
                                            deleteForm.errors.password ??
                                            validation.errors.password
                                        }
                                    />
                                    <InputError
                                        role="alert"
                                        message={accountError}
                                    />
                                </div>

                                {(Object.keys(deleteForm.errors).length > 0 ||
                                    Object.keys(validation.errors).length > 0) && (
                                    <p role="alert" className="text-sm text-destructive">
                                        {translate(locale, 'forms.validation.summary')}
                                    </p>
                                )}

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            disabled={deleteForm.processing}
                                            onClick={resetDeleteForm}
                                        >
                                            {translate(
                                                locale,
                                                'security.delete.cancel',
                                            )}
                                        </Button>
                                    </DialogClose>

                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={deleteForm.processing}
                                        data-test="confirm-delete-user-button"
                                    >
                                        {translate(
                                            locale,
                                            'security.delete.confirm',
                                        )}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                    </div>
                </div>
            ) : (
                <div className="lenya-account-delete-blocked space-y-4 rounded-lg border p-4">
                    <div className="space-y-1">
                        <p className="font-medium">
                            {translate(locale, 'security.delete.blocked.title')}
                        </p>
                        <p className="text-sm leading-6 text-muted-foreground">
                            {translate(locale, 'security.delete.blocked.description')}
                        </p>
                    </div>

                    {pendingDeletionRequest ? (
                        <div className="space-y-3 rounded-md bg-muted/50 p-3">
                            <div className="space-y-1" role="status" aria-live="polite">
                                <p className="text-sm font-medium">
                                    {translate(
                                        locale,
                                        pendingDeletionRequest.status === 'approved_for_deletion'
                                            ? 'security.delete.requestApprovedTitle'
                                            : pendingDeletionRequest.status === 'needs_resolution'
                                              ? 'security.delete.requestNeedsResolutionTitle'
                                              : pendingDeletionRequest.status === 'rejected'
                                                ? 'security.delete.requestRejectedTitle'
                                                : 'security.delete.requestPendingTitle',
                                    )}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {translate(
                                        locale,
                                        pendingDeletionRequest.status === 'approved_for_deletion'
                                            ? 'security.delete.requestApprovedDescription'
                                            : pendingDeletionRequest.status === 'needs_resolution'
                                              ? 'security.delete.requestNeedsResolutionDescription'
                                              : pendingDeletionRequest.status === 'rejected'
                                                ? 'security.delete.requestRejectedDescription'
                                                : 'security.delete.requestPendingDescription',
                                    )}
                                </p>
                            </div>
                            {pendingDeletionRequest.status !== 'rejected' && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={cancelRequestForm.processing}
                                    onClick={cancelDeletionRequest}
                                    data-test="cancel-account-deletion-request"
                                >
                                    {translate(locale, 'security.delete.requestCancel')}
                                </Button>
                            )}
                        </div>
                    ) : (
                        <form
                            noValidate
                            onSubmit={submitDeletionRequest}
                            className="space-y-3"
                        >
                            <p className="text-sm leading-6 text-muted-foreground">
                                {translate(locale, 'security.delete.requestDescription')}
                            </p>
                            <div className="grid gap-2">
                                <Label htmlFor="request-account-deletion-password">
                                    {translate(locale, 'security.delete.password')}
                                </Label>
                                <PasswordInput
                                    id="request-account-deletion-password"
                                    name="password"
                                    ref={passwordInput}
                                    value={requestForm.data.password}
                                    onChange={(event) => {
                                        requestForm.setData('password', event.target.value);
                                        requestForm.clearErrors('password', 'account');
                                        requestValidation.clearFieldError('password');
                                    }}
                                    onBlur={() => requestValidation.validateField('password')}
                                    placeholder={translate(locale, 'security.delete.passwordPlaceholder')}
                                    autoComplete="current-password"
                                    required
                                    showPasswordLabel={translate(locale, 'security.password.show')}
                                    hidePasswordLabel={translate(locale, 'security.password.hide')}
                                    aria-invalid={Boolean(
                                        requestForm.errors.password ??
                                        requestValidation.errors.password,
                                    )}
                                    aria-describedby={
                                        requestForm.errors.password ??
                                        requestValidation.errors.password
                                            ? 'request-account-deletion-password-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="request-account-deletion-password-error"
                                    role="alert"
                                    message={
                                        requestForm.errors.password ??
                                        requestValidation.errors.password
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={requestForm.errors.account}
                                />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={requestForm.processing}
                                data-test="request-account-deletion"
                            >
                                {translate(locale, 'security.delete.requestAction')}
                            </Button>
                        </form>
                    )}
                </div>
            )}
        </div>
    );
}
