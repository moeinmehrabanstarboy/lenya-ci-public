import { Form, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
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

type Props = {
    canDeleteAccount: boolean;
};

export default function DeleteUser({ canDeleteAccount }: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const passwordInput = useRef<HTMLInputElement>(null);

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

            {canDeleteAccount ? (
                <div className="lenya-account-delete-warning space-y-4 rounded-lg border p-4">
                    <div className="lenya-account-delete-warning-copy relative space-y-0.5">
                        <p className="font-medium">{translate(locale, 'security.delete.warningTitle')}</p>
                        <p className="text-sm">
                            {translate(locale, 'security.delete.warningDescription')}
                        </p>
                    </div>

                    <Dialog>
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

                            <Form
                                {...ProfileController.destroy.form()}
                                options={{ preserveScroll: true }}
                                onError={() => passwordInput.current?.focus()}
                                resetOnSuccess
                                className="space-y-6"
                            >
                                {({
                                    resetAndClearErrors,
                                    processing,
                                    errors,
                                }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor="password"
                                                className="sr-only"
                                            >
{translate(locale, 'security.delete.password')}
                                            </Label>

                                            <PasswordInput
                                                id="password"
                                                name="password"
                                                ref={passwordInput}
                                                placeholder={translate(locale, 'security.delete.passwordPlaceholder')}
                                                autoComplete="current-password"
                                            />

                                            <InputError
                                                message={errors.password}
                                            />
                                            <InputError
                                                message={errors.account}
                                            />
                                        </div>

                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button
                                                    variant="secondary"
                                                    onClick={() =>
                                                        resetAndClearErrors()
                                                    }
                                                >
{translate(locale, 'security.delete.cancel')}
                                                </Button>
                                            </DialogClose>

                                            <Button
                                                variant="destructive"
                                                disabled={processing}
                                                asChild
                                            >
                                                <button
                                                    type="submit"
                                                    data-test="confirm-delete-user-button"
                                                >
{translate(locale, 'security.delete.confirm')}
                                                </button>
                                            </Button>
                                        </DialogFooter>
                                    </>
                                )}
                            </Form>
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
