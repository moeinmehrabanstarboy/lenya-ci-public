import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

export default function Register() {
    return (
        <>
            <Head title="ثبت‌نام" />
            <div className="lenya-auth-credentials lenya-auth-credentials--register">
                <Form
                    {...store.form()}
                    resetOnSuccess={['password', 'password_confirmation']}
                    disableWhileProcessing
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">نام</Label>
                                    <Input
                                        id="name"
                                        type="text"
                                        name="name"
                                        required
                                        autoFocus
                                        tabIndex={1}
                                        autoComplete="name"
                                        placeholder="نام و نام خانوادگی"
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="email">ایمیل</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        dir="ltr"
                                        required
                                        tabIndex={2}
                                        autoComplete="email"
                                        placeholder="email@example.com"
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password">رمز عبور</Label>
                                    <Input
                                        id="password"
                                        type="password"
                                        name="password"
                                        dir="ltr"
                                        required
                                        tabIndex={3}
                                        autoComplete="new-password"
                                        placeholder="رمز عبور"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
                                        تکرار رمز عبور
                                    </Label>
                                    <Input
                                        id="password_confirmation"
                                        type="password"
                                        name="password_confirmation"
                                        dir="ltr"
                                        required
                                        tabIndex={4}
                                        autoComplete="new-password"
                                        placeholder="تکرار رمز عبور"
                                    />
                                    <InputError
                                        message={errors.password_confirmation}
                                    />
                                </div>

                                <Button
                                    type="submit"
                                    className="mt-2 w-full"
                                    tabIndex={5}
                                    data-test="register-user-button"
                                >
                                    {processing && <Spinner />}
                                    ساخت حساب
                                </Button>
                            </div>

                            <div className="text-center text-sm text-muted-foreground">
                                قبلاً ثبت‌نام کرده‌ای؟{' '}
                                <TextLink href={login()} tabIndex={6}>
                                    ورود
                                </TextLink>
                            </div>
                        </>
                    )}
                </Form>
            </div>{' '}
        </>
    );
}

Register.layout = {
    title: 'ساخت حساب کاربری',
    description: 'اطلاعات حساب خود را وارد کنید تا ثبت‌نام انجام شود.',
};
