import { Form, Head, useForm, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { edit } from '@/routes/security';
/* @chisel-passkeys */
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
/* @end-chisel-passkeys */
/* @chisel-2fa */
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
/* @end-chisel-2fa */

type ActiveSession = {
    reference: string;
    isCurrent: boolean;
    ipAddress: string | null;
    userAgent: string | null;
    lastActiveAt: string;
};

// oxfmt-ignore
type Props = {
    passwordRules: string;
    sessionManagementAvailable: boolean;
    activeSessions: ActiveSession[];
} /* @chisel-passkeys */ & ManagePasskeysProps /* @end-chisel-passkeys */ /* @chisel-2fa */ &
    ManageTwoFactorProps; /* @end-chisel-2fa */

export default function Security(props: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const passwordConfirmationInput = useRef<HTMLInputElement>(null);
    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const passwordValidation = useSmartFormValidation(
        passwordForm.data,
        {
            current_password: {
                label: translate(locale, 'security.password.current'),
                required: true,
            },
            password: {
                label: translate(locale, 'security.password.new'),
                required: true,
            },
            password_confirmation: {
                label: translate(locale, 'security.password.confirm'),
                required: true,
                equals: 'password',
            },
        },
        locale,
    );

    function updatePassword(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (passwordForm.processing) return;

        if (!passwordValidation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#security-password-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        passwordForm.put('/settings/password', {
            preserveScroll: true,
            onSuccess: () => {
                passwordForm.reset();
                passwordValidation.clearErrors();
            },
            onError: (errors) => {
                passwordForm.reset();
                passwordValidation.clearErrors();
                window.requestAnimationFrame(() => {
                    if (errors.current_password) {
                        currentPasswordInput.current?.focus();
                    } else if (errors.password) {
                        passwordInput.current?.focus();
                    } else if (errors.password_confirmation) {
                        passwordConfirmationInput.current?.focus();
                    }
                });
            },
        });
    }

    return (
        <>
            <Head title={translate(locale, 'security.page.title')} />

            <div dir={direction} className="space-y-8">
                <h1 className="sr-only">
                    {translate(locale, 'security.page.title')}
                </h1>

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={translate(locale, 'security.password.title')}
                        description={translate(
                            locale,
                            'security.password.description',
                        )}
                    />

                    <form
                        id="security-password-form"
                        noValidate
                        onSubmit={updatePassword}
                        className="space-y-6"
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="current_password">
                                {translate(locale, 'security.password.current')}
                            </Label>
                            <PasswordInput
                                id="current_password"
                                ref={currentPasswordInput}
                                name="current_password"
                                value={passwordForm.data.current_password}
                                onChange={(event) => {
                                    passwordForm.setData(
                                        'current_password',
                                        event.target.value,
                                    );
                                    passwordForm.clearErrors(
                                        'current_password',
                                    );
                                    passwordValidation.clearFieldError(
                                        'current_password',
                                    );
                                }}
                                onBlur={() =>
                                    passwordValidation.validateField(
                                        'current_password',
                                    )
                                }
                                className="mt-1 block w-full"
                                dir="ltr"
                                autoComplete="current-password"
                                showPasswordLabel={translate(
                                    locale,
                                    'security.password.show',
                                )}
                                hidePasswordLabel={translate(
                                    locale,
                                    'security.password.hide',
                                )}
                                aria-invalid={Boolean(
                                    passwordForm.errors.current_password ??
                                    passwordValidation.errors.current_password,
                                )}
                                aria-describedby={
                                    passwordForm.errors.current_password ||
                                    passwordValidation.errors.current_password
                                        ? 'security-current-password-error'
                                        : undefined
                                }
                                placeholder={translate(
                                    locale,
                                    'security.password.currentPlaceholder',
                                )}
                            />
                            <InputError
                                id="security-current-password-error"
                                role="alert"
                                message={
                                    passwordForm.errors.current_password ??
                                    passwordValidation.errors.current_password
                                }
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">
                                {translate(locale, 'security.password.new')}
                            </Label>
                            <PasswordInput
                                id="password"
                                ref={passwordInput}
                                name="password"
                                value={passwordForm.data.password}
                                onChange={(event) => {
                                    passwordForm.setData(
                                        'password',
                                        event.target.value,
                                    );
                                    passwordForm.clearErrors(
                                        'password',
                                        'password_confirmation',
                                    );
                                    passwordValidation.clearFieldError(
                                        'password',
                                    );
                                    passwordValidation.clearFieldError(
                                        'password_confirmation',
                                    );
                                }}
                                onBlur={() =>
                                    passwordValidation.validateField('password')
                                }
                                className="mt-1 block w-full"
                                dir="ltr"
                                autoComplete="new-password"
                                showPasswordLabel={translate(
                                    locale,
                                    'security.password.show',
                                )}
                                hidePasswordLabel={translate(
                                    locale,
                                    'security.password.hide',
                                )}
                                passwordrules={props.passwordRules}
                                aria-invalid={Boolean(
                                    passwordForm.errors.password ??
                                    passwordValidation.errors.password,
                                )}
                                aria-describedby={
                                    passwordForm.errors.password ||
                                    passwordValidation.errors.password
                                        ? 'security-password-error'
                                        : undefined
                                }
                                placeholder={translate(
                                    locale,
                                    'security.password.newPlaceholder',
                                )}
                            />
                            <InputError
                                id="security-password-error"
                                role="alert"
                                message={
                                    passwordForm.errors.password ??
                                    passwordValidation.errors.password
                                }
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                {translate(locale, 'security.password.confirm')}
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                ref={passwordConfirmationInput}
                                name="password_confirmation"
                                value={passwordForm.data.password_confirmation}
                                onChange={(event) => {
                                    passwordForm.setData(
                                        'password_confirmation',
                                        event.target.value,
                                    );
                                    passwordForm.clearErrors(
                                        'password_confirmation',
                                    );
                                    passwordValidation.clearFieldError(
                                        'password_confirmation',
                                    );
                                }}
                                onBlur={() =>
                                    passwordValidation.validateField(
                                        'password_confirmation',
                                    )
                                }
                                className="mt-1 block w-full"
                                dir="ltr"
                                autoComplete="new-password"
                                showPasswordLabel={translate(
                                    locale,
                                    'security.password.show',
                                )}
                                hidePasswordLabel={translate(
                                    locale,
                                    'security.password.hide',
                                )}
                                passwordrules={props.passwordRules}
                                aria-invalid={Boolean(
                                    passwordForm.errors.password_confirmation ??
                                    passwordValidation.errors
                                        .password_confirmation,
                                )}
                                aria-describedby={
                                    passwordForm.errors.password_confirmation ||
                                    passwordValidation.errors
                                        .password_confirmation
                                        ? 'security-password-confirmation-error'
                                        : undefined
                                }
                                placeholder={translate(
                                    locale,
                                    'security.password.confirmPlaceholder',
                                )}
                            />
                            <InputError
                                id="security-password-confirmation-error"
                                role="alert"
                                message={
                                    passwordForm.errors.password_confirmation ??
                                    passwordValidation.errors
                                        .password_confirmation
                                }
                            />
                        </div>

                        {(Object.keys(passwordForm.errors).length > 0 ||
                            Object.keys(passwordValidation.errors).length >
                                0) && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {translate(locale, 'forms.validation.summary')}
                            </p>
                        )}

                        <div className="flex items-center gap-4">
                            <Button
                                type="submit"
                                disabled={passwordForm.processing}
                                data-test="update-password-button"
                            >
                                {translate(locale, 'security.password.save')}
                            </Button>
                        </div>
                    </form>
                </div>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title={translate(locale, 'security.sessions.title')}
                        description={translate(
                            locale,
                            'security.sessions.description',
                        )}
                    />

                    {props.sessionManagementAvailable ? (
                        <>
                            {props.activeSessions.length > 0 ? (
                                <div className="space-y-3">
                                    {props.activeSessions.map((session) => (
                                        <div
                                            key={session.reference}
                                            className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="min-w-0 space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="font-medium">
                                                        {session.isCurrent
                                                            ? translate(
                                                                  locale,
                                                                  'security.sessions.currentDevice',
                                                              )
                                                            : translate(
                                                                  locale,
                                                                  'security.sessions.signedInDevice',
                                                              )}
                                                    </p>
                                                    {session.isCurrent && (
                                                        <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary">
                                                            {translate(
                                                                locale,
                                                                'security.sessions.current',
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="text-sm break-words text-muted-foreground">
                                                    {session.userAgent ||
                                                        translate(
                                                            locale,
                                                            'security.sessions.unknownDevice',
                                                        )}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {session.ipAddress ||
                                                        translate(
                                                            locale,
                                                            'security.sessions.unknownIp',
                                                        )}{' '}
                                                    ·{' '}
                                                    {translate(
                                                        locale,
                                                        'security.sessions.lastActive',
                                                        {
                                                            date: formatLocaleDateTime(
                                                                session.lastActiveAt,
                                                                locale,
                                                            ),
                                                        },
                                                    )}
                                                </p>
                                            </div>

                                            {!session.isCurrent && (
                                                <details className="text-sm">
                                                    <summary className="cursor-pointer font-medium text-destructive">
                                                        {translate(
                                                            locale,
                                                            'security.sessions.end',
                                                        )}
                                                    </summary>
                                                    <Form
                                                        action={`/settings/sessions/${session.reference}`}
                                                        method="delete"
                                                        options={{
                                                            preserveScroll: true,
                                                        }}
                                                        className="mt-3 space-y-2"
                                                    >
                                                        {({
                                                            processing,
                                                            errors,
                                                        }) => (
                                                            <>
                                                                <Label
                                                                    htmlFor={`session-password-${session.reference}`}
                                                                >
                                                                    {translate(
                                                                        locale,
                                                                        'security.sessions.currentPassword',
                                                                    )}
                                                                </Label>
                                                                <PasswordInput
                                                                    id={`session-password-${session.reference}`}
                                                                    name="current_password"
                                                                    dir="ltr"
                                                                    autoComplete="current-password"
                                                                    showPasswordLabel={translate(
                                                                        locale,
                                                                        'security.password.show',
                                                                    )}
                                                                    hidePasswordLabel={translate(
                                                                        locale,
                                                                        'security.password.hide',
                                                                    )}
                                                                />
                                                                <InputError
                                                                    message={
                                                                        errors.current_password
                                                                    }
                                                                />
                                                                <Button
                                                                    type="submit"
                                                                    variant="outline"
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                >
                                                                    {translate(
                                                                        locale,
                                                                        'security.sessions.confirmEnd',
                                                                    )}
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                </details>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {translate(
                                        locale,
                                        'security.sessions.empty',
                                    )}
                                </p>
                            )}

                            <details className="space-y-3">
                                <summary className="cursor-pointer text-sm font-medium text-destructive">
                                    {translate(
                                        locale,
                                        'security.sessions.logoutAll',
                                    )}
                                </summary>
                                <Form
                                    action="/settings/sessions"
                                    method="delete"
                                    options={{ preserveScroll: true }}
                                    className="space-y-2"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <Label htmlFor="all-sessions-current-password">
                                                {translate(
                                                    locale,
                                                    'security.sessions.currentPassword',
                                                )}
                                            </Label>
                                            <PasswordInput
                                                id="all-sessions-current-password"
                                                name="current_password"
                                                dir="ltr"
                                                autoComplete="current-password"
                                                showPasswordLabel={translate(
                                                    locale,
                                                    'security.password.show',
                                                )}
                                                hidePasswordLabel={translate(
                                                    locale,
                                                    'security.password.hide',
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    errors.current_password
                                                }
                                            />
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={
                                                    processing ||
                                                    props.activeSessions
                                                        .length === 0
                                                }
                                            >
                                                {translate(
                                                    locale,
                                                    'security.sessions.confirmLogoutAll',
                                                )}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                                <p className="text-xs text-muted-foreground">
                                    {translate(
                                        locale,
                                        'security.sessions.logoutWarning',
                                    )}
                                </p>
                            </details>
                        </>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {translate(locale, 'security.sessions.unavailable')}
                        </p>
                    )}
                </section>

                {/* @chisel-2fa */}
                <ManageTwoFactor
                    canManageTwoFactor={props.canManageTwoFactor}
                    requiresConfirmation={props.requiresConfirmation}
                    twoFactorEnabled={props.twoFactorEnabled}
                />
                {/* @end-chisel-2fa */}

                {/* @chisel-passkeys */}
                <ManagePasskeys
                    canManagePasskeys={props.canManagePasskeys}
                    passkeys={props.passkeys}
                />
                {/* @end-chisel-passkeys */}
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'security.page.title',
            href: edit(),
        },
    ],
};
