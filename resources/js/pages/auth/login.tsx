import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */
import { store } from '@/routes/login';
import { request } from '@/routes/password';
/* @chisel-passkeys */
import PasskeyVerify from '@/components/passkey-verify';
/* @end-chisel-passkeys */

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="ورود به حساب کاربری" />
            <div className="lenya-auth-credentials lenya-auth-credentials--login">
                {/* @chisel-passkeys */}
                <PasskeyVerify
                    label="ورود با کلید عبور"
                    loadingLabel="در حال احراز هویت..."
                    separator="یا با ایمیل و رمز عبور ادامه دهید"
                />
                {/* @end-chisel-passkeys */}

                <Form
                    {...store.form()}
                    resetOnSuccess={['password']}
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6">
                                <div className="grid gap-2">
                                    <Label htmlFor="email">ایمیل</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        dir="ltr"
                                        name="email"
                                        required
                                        autoFocus
                                        tabIndex={1}
                                        autoComplete="email"
                                        placeholder="email@example.com"
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                <div className="grid gap-2">
                                    <div className="flex items-center">
                                        <Label htmlFor="password">
                                            رمز عبور
                                        </Label>
                                        {canResetPassword && (
                                            <TextLink
                                                href={request()}
                                                className="me-auto text-sm"
                                                tabIndex={5}
                                            >
                                                رمز عبور را فراموش کرده‌اید؟
                                            </TextLink>
                                        )}
                                    </div>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        dir="ltr"
                                        required
                                        tabIndex={2}
                                        autoComplete="current-password"
                                        placeholder="رمز عبور"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <div className="flex items-center gap-3">
                                    <Checkbox
                                        id="remember"
                                        name="remember"
                                        tabIndex={3}
                                    />
                                    <Label htmlFor="remember">
                                        مرا به خاطر بسپار
                                    </Label>
                                </div>

                                <Button
                                    type="submit"
                                    className="mt-4 w-full"
                                    tabIndex={4}
                                    disabled={processing}
                                    data-test="login-button"
                                >
                                    {processing && <Spinner />}
                                    ورود
                                </Button>
                            </div>

                            {/* @chisel-registration */}
                            <div className="text-center text-sm text-muted-foreground">
                                حساب کاربری ندارید؟{' '}
                                <TextLink href={register()} tabIndex={5}>
                                    ثبت‌نام
                                </TextLink>
                            </div>
                            {/* @end-chisel-registration */}
                        </>
                    )}
                </Form>

                {status && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="lenya-auth-status mb-4 text-center text-sm font-medium"
                    >
                        {status}
                    </div>
                )}
            </div>{' '}
        </>
    );
}

Login.layout = {
    title: 'ورود به حساب کاربری',
    description: 'برای ادامه، ایمیل و رمز عبور حساب خود را وارد کنید.',
};
