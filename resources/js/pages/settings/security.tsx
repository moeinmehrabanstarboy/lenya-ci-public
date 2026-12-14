import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatPersianDateTime } from '@/lib/persian-calendar';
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
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="تنظیمات امنیت" />

            <div dir="rtl" className="space-y-8">
                <h1 className="sr-only">تنظیمات امنیت</h1>

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="تغییر رمز عبور"
                        description="برای محافظت از حساب، از رمز عبوری طولانی و غیرقابل حدس استفاده کنید."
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
                                        رمز عبور فعلی
                                    </Label>

                                    <PasswordInput
                                        id="current_password"
                                        ref={currentPasswordInput}
                                        name="current_password"
                                        className="mt-1 block w-full"
                                        dir="ltr"
                                        autoComplete="current-password"
                                        placeholder="رمز عبور فعلی"
                                    />

                                    <InputError
                                        message={errors.current_password}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        رمز عبور جدید
                                    </Label>

                                    <PasswordInput
                                        id="password"
                                        ref={passwordInput}
                                        name="password"
                                        className="mt-1 block w-full"
                                        dir="ltr"
                                        autoComplete="new-password"
                                        placeholder="رمز عبور جدید"
                                        passwordrules={props.passwordRules}
                                    />

                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
                                        تکرار رمز عبور
                                    </Label>

                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        className="mt-1 block w-full"
                                        dir="ltr"
                                        autoComplete="new-password"
                                        placeholder="تکرار رمز عبور"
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
                                        ذخیره رمز عبور
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </div>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title="نشست‌های فعال"
                        description="دستگاه‌های واردشده به حساب را بررسی کنید و نشست‌های ناشناس را خاتمه دهید."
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
                                                            ? 'این دستگاه'
                                                            : 'دستگاه واردشده'}
                                                    </p>
                                                    {session.isCurrent && (
                                                        <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary">
                                                            نشست فعلی
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="text-sm break-words text-muted-foreground">
                                                    {session.userAgent ||
                                                        'دستگاه ناشناس'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {session.ipAddress ||
                                                        'نشانی IP نامشخص'}{' '}
                                                    ·{' '}
                                                    {formatPersianDateTime(
                                                        session.lastActiveAt,
                                                    )}
                                                </p>
                                            </div>

                                            {!session.isCurrent && (
                                                <details className="text-sm">
                                                    <summary className="cursor-pointer font-medium text-destructive">
                                                        خاتمه نشست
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
                                                                    رمز عبور
                                                                    فعلی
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
                                                                    Confirm
                                                                    revocation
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
                                    نشست فعال مبتنی بر پایگاه داده‌ای پیدا نشد.
                                </p>
                            )}

                            <details className="space-y-3">
                                <summary className="cursor-pointer text-sm font-medium text-destructive">
                                    خروج از همه دستگاه‌ها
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
                                                رمز عبور فعلی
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
                                                تأیید خروج از همه دستگاه‌ها
                                            </Button>
                                        </>
                                    )}
                                </Form>
                                <p className="text-xs text-muted-foreground">
                                    این عملیات شما را از دستگاه فعلی نیز خارج
                                    می‌کند. برای ادامه، رمز عبور فعلی لازم است.
                                </p>
                            </details>
                        </>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            مدیریت نشست در این محیط در دسترس نیست؛ زیرا از
                            درایور نشست پایگاه داده Laravel استفاده نمی‌شود.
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
            title: 'تنظیمات امنیت',
            href: edit(),
        },
    ],
};
