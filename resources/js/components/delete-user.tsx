import { router, useForm, usePage } from '@inertiajs/react';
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
    deletionRequiresReview: boolean;
    accountDeletionRequest: { id: number; status: string; requestedAt: string | null } | null;
};

export default function DeleteUser({ canDeleteAccount, deletionRequiresReview, accountDeletionRequest }: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const passwordInput = useRef<HTMLInputElement>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    const deleteForm = useForm({ password: '' });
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
    const accountError = (deleteForm.errors as Record<string, string | undefined>)
        .account;

    function resetDeleteForm(): void {
        deleteForm.reset();
        deleteForm.clearErrors();
        validation.clearErrors();
    }

    function submitDeletion(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!canDeleteAccount || deleteForm.processing) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => passwordInput.current?.focus());
            return;
        }

        deleteForm.delete('/settings/profile', {
            preserveScroll: true,
            onSuccess: () => {
                deleteForm.reset();
                deleteForm.clearErrors();
                validation.clearErrors();
            },
            onError: () => {
                deleteForm.reset();
                validation.clearErrors();
                window.requestAnimationFrame(() =>
                    passwordInput.current?.focus(),
                );
            },
        });
    }

    return (
        <div dir={direction} className="space-y-6">
            <Heading
                variant="small"
                title={translate(locale, 'security.delete.title')}
                description={
                    canDeleteAccount
                        ? translate(
                            locale,
                            deletionRequiresReview
                                ? 'security.delete.descriptionReview'
                                : 'security.delete.descriptionAllowed',
                        )
                        : translate(locale, 'security.delete.descriptionBlocked')
                }
            />

            {accountDeletionRequest ? (
                <div className="rounded-lg border p-4 space-y-3" role="status">
                    <p className="font-medium">
                        {translate(locale, accountDeletionRequest.status === 'pending'
                            ? 'security.delete.request.pending'
                            : accountDeletionRequest.status === 'in_review'
                              ? 'security.delete.request.review'
                              : 'security.delete.request.approved')}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {translate(locale, 'security.delete.request.noAutomaticRemoval')}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {translate(locale, 'security.delete.request.reference')} #{accountDeletionRequest.id}
                        {accountDeletionRequest.requestedAt && (
                            <>
                                {' · '}
                                <time dateTime={accountDeletionRequest.requestedAt}>
                                    {new Date(accountDeletionRequest.requestedAt).toLocaleString(locale)}
                                </time>
                            </>
                        )}
                    </p>
                    {accountDeletionRequest.status === 'pending' && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.post('/settings/profile/deletion-request/cancel')}
                        >
                            {translate(locale, 'security.delete.request.cancel')}
                        </Button>
                    )}
                </div>
            ) : canDeleteAccount ? (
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
            ) : (
                <div className="lenya-account-delete-blocked rounded-lg border p-4">
                    <p className="font-medium">
{translate(locale, 'security.delete.blocked.title')}
                    </p>
                    <p className="mt-1 text-sm leading-6 text-muted-foreground">
{translate(locale, 'security.delete.blocked.description')}
                    </p>
                </div>
            )}
        </div>
    );
}
