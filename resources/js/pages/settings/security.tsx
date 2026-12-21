import { Form, Head, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatLocaleDateTime, localeDirection, normalizeLocale, translate } from '@/lib/locale';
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

    return (
        <>
            <Head title={translate(locale, 'security.page.title')} />

            <div dir={direction} className="space-y-8">
                <h1 className="sr-only">{translate(locale, 'security.page.title')}</h1>

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={translate(locale, 'security.password.title')}
                        description={translate(locale, 'security.password.description')}
                    />

                    <Form
                        {...SecurityController.update.form()}
                        options={{
                            preserveScroll: true,
                        }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        onError={(errors) => {
                            if (errors.password) {
                                passwordInput.current?.focus();
                            }

                            if (errors.current_password) {
                                currentPasswordInput.current?.focus();
                            }
                        }}
                        className="space-y-6"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="current_password">
{translate(locale, 'security.password.current')}
                                    </Label>

                                    <PasswordInput
                                        id="current_password"
                                        ref={currentPasswordInput}
                                        name="current_password"
                                        className="mt-1 block w-full"
                                        dir="ltr"
                                        autoComplete="current-password"
                                        placeholder={translate(locale, 'security.password.currentPlaceholder')}
                                    />

                                    <InputError
                                        message={errors.current_password}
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
                                        className="mt-1 block w-full"
                                        dir="ltr"
                                        autoComplete="new-password"
                                        placeholder={translate(locale, 'security.password.newPlaceholder')}
                                        passwordrules={props.passwordRules}
                                    />

                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
{translate(locale, 'security.password.confirm')}
                                    </Label>

                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        className="mt-1 block w-full"
                                        dir="ltr"
                                        autoComplete="new-password"
                                        placeholder={translate(locale, 'security.password.confirmPlaceholder')}
                                        passwordrules={props.passwordRules}
                                    />

                                    <InputError
                                        message={errors.password_confirmation}
                                    />
                                </div>

                                <div className="flex items-center gap-4">
                                    <Button
                                        disabled={processing}
                                        data-test="update-password-button"
                                    >
{translate(locale, 'security.password.save')}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </div>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title={translate(locale, 'security.sessions.title')}
                        description={translate(locale, 'security.sessions.description')}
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
                                                            ? translate(locale, 'security.sessions.currentDevice')
                                                            : translate(locale, 'security.sessions.signedInDevice')}
                                                    </p>
                                                    {session.isCurrent && (
                                                        <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary">
{translate(locale, 'security.sessions.current')}
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="text-sm break-words text-muted-foreground">
                                                    {session.userAgent ||
                                                        translate(locale, 'security.sessions.unknownDevice')}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {session.ipAddress ||
                                                        translate(locale, 'security.sessions.unknownIp')}{' '}
                                                    ·{' '}
                                                    {translate(locale, 'security.sessions.lastActive', { date: formatLocaleDateTime(session.lastActiveAt, locale) })}
                                                </p>
                                            </div>

                                            {!session.isCurrent && (
                                                <details className="text-sm">
                                                    <summary className="cursor-pointer font-medium text-destructive">
{translate(locale, 'security.sessions.end')}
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
{translate(locale, 'security.sessions.currentPassword')}
                                                                </Label>
                                                                <PasswordInput
                                                                    id={`session-password-${session.reference}`}
                                                                    name="current_password"
                                                                    dir="ltr"
                                                                    autoComplete="current-password"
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
{translate(locale, 'security.sessions.confirmEnd')}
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
{translate(locale, 'security.sessions.empty')}
                                </p>
                            )}

                            <details className="space-y-3">
                                <summary className="cursor-pointer text-sm font-medium text-destructive">
{translate(locale, 'security.sessions.logoutAll')}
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
{translate(locale, 'security.sessions.currentPassword')}
                                            </Label>
                                            <PasswordInput
                                                id="all-sessions-current-password"
                                                name="current_password"
                                                dir="ltr"
                                                autoComplete="current-password"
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
{translate(locale, 'security.sessions.confirmLogoutAll')}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                                <p className="text-xs text-muted-foreground">
{translate(locale, 'security.sessions.logoutWarning')}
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
