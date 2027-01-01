import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button, buttonVariants } from '@/components/ui/button';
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
};

export default function DeleteUser({ canDeleteAccount }: Props) {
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
    const accountError = (
        deleteForm.errors as Record<string, string | undefined>
    ).account;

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
                              'security.delete.descriptionAllowed',
                          )
                        : translate(
                              locale,
                              'security.delete.descriptionBlocked',
                          )
                }
            />

            {canDeleteAccount ? (
                <div className="lenya-account-delete-warning space-y-4 rounded-lg border p-4">
                    <div className="lenya-account-delete-warning-copy relative space-y-0.5">
                        <p className="font-medium">
                            {translate(locale, 'security.delete.warningTitle')}
                        </p>
                        <p className="text-sm">
                            {translate(
                                locale,
                                'security.delete.warningDescription',
                            )}
                        </p>
                    </div>

                    <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                        <DialogTrigger asChild>
                            <Button
                                variant="destructive"
                                data-test="delete-user-button"
                            >
                                {translate(
                                    locale,
                                    'security.delete.action.open',
                                )}
                            </Button>
                        </DialogTrigger>
                        <DialogContent
                            onCloseAutoFocus={resetDeleteForm}
                            onEscapeKeyDown={(event) => {
                                if (deleteForm.processing)
                                    event.preventDefault();
                            }}
                            onPointerDownOutside={(event) => {
                                if (deleteForm.processing)
                                    event.preventDefault();
                            }}
                        >
                            <DialogTitle>
                                {translate(
                                    locale,
                                    'security.delete.dialog.title',
                                )}
                            </DialogTitle>
                            <DialogDescription className="text-foreground">
                                {translate(
                                    locale,
                                    'security.delete.dialog.description',
                                )}
                            </DialogDescription>

                            <form
                                id="delete-account-form"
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
                                            validation.clearFieldError(
                                                'password',
                                            );
                                        }}
                                        onBlur={(event) => {
                                            const nextFocus =
                                                event.relatedTarget;

                                            if (
                                                nextFocus instanceof
                                                    HTMLElement &&
                                                nextFocus.closest(
                                                    '[data-test="delete-account-cancel"]',
                                                )
                                            ) {
                                                return;
                                            }

                                            validation.validateField(
                                                'password',
                                            );
                                        }}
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
                                    Object.keys(validation.errors).length >
                                        0) && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {translate(
                                            locale,
                                            'forms.validation.summary',
                                        )}
                                    </p>
                                )}
                            </form>
                            <DialogFooter className="gap-2">
                                <DialogClose
                                    type="button"
                                    className={buttonVariants({
                                        variant: 'secondary',
                                    })}
                                    disabled={deleteForm.processing}
                                    data-test="delete-account-cancel"
                                >
                                    {translate(
                                        locale,
                                        'security.delete.cancel',
                                    )}
                                </DialogClose>

                                <Button
                                    type="submit"
                                    form="delete-account-form"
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
                        </DialogContent>
                    </Dialog>
                </div>
            ) : (
                <div className="lenya-account-delete-blocked rounded-lg border p-4">
                    <p className="font-medium">
                        {translate(locale, 'security.delete.blocked.title')}
                    </p>
                    <p className="mt-1 text-sm leading-6 text-muted-foreground">
                        {translate(
                            locale,
                            'security.delete.blocked.description',
                        )}
                    </p>
                </div>
            )}
        </div>
    );
}
