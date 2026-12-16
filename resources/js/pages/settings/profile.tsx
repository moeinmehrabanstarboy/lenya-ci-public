import { Form, Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
    mustVerifyEmail: boolean;
    status?: string | null;
    canDeleteAccount: boolean;
};

export default function Profile() {
    const { auth, mustVerifyEmail, status, canDeleteAccount } =
        usePage<PageProps>().props;
    const verificationForm = useForm({});

    function resendVerification(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        verificationForm.post('/email/verification-notification');
    }

    return (
        <>
            <Head title="تنظیمات پروفایل" />

            <h1 className="sr-only">تنظیمات پروفایل</h1>

            <div className="space-y-6" dir="rtl">
                <Heading
                    variant="small"
                    title="اطلاعات پروفایل"
                    description="نام و نشانی ایمیل حساب خود را مدیریت کنید."
                />

                {mustVerifyEmail && !auth.user.email_verified_at && (
                    <section
                        className="space-y-3 rounded-lg border border-amber-500/30 bg-amber-500/5 p-4"
                        aria-labelledby="email-verification-heading"
                    >
                        <h2
                            id="email-verification-heading"
                            className="font-medium"
                        >
                            ایمیل حساب هنوز تأیید نشده است
                        </h2>
                        <p className="text-sm leading-6 text-muted-foreground">
                            برای دسترسی به فضای کاری، پیوند تأیید را از ایمیل
                            خود باز کنید. در صورت نیاز می‌توانید پیوند تازه‌ای
                            ارسال کنید.
                        </p>
                        {status === 'verification-link-sent' && (
                            <p
                                role="status"
                                aria-live="polite"
                                className="lenya-auth-status text-sm"
                            >
                                پیوند تأیید تازه ارسال شد.
                            </p>
                        )}
                        <form
                            onSubmit={resendVerification}
                            aria-label="ارسال دوباره ایمیل تأیید"
                        >
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={verificationForm.processing}
                            >
                                ارسال دوباره پیوند تأیید
                            </Button>
                        </form>
                    </section>
                )}

                <Form
                    {...ProfileController.update.form()}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">نام</Label>
                                <Input
                                    id="name"
                                    dir="rtl"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder="نام و نام خانوادگی"
                                />
                                <InputError
                                    className="mt-2"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">ایمیل</Label>
                                <Input
                                    id="email"
                                    dir="ltr"
                                    type="email"
                                    className="mt-1 block w-full text-left"
                                    defaultValue={auth.user.email}
                                    name="email"
                                    required
                                    autoComplete="username"
                                    placeholder="name@example.com"
                                />
                                <InputError
                                    className="mt-2"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    رمز عبور فعلی
                                </Label>
                                <Input
                                    id="current_password"
                                    dir="ltr"
                                    type="password"
                                    name="current_password"
                                    autoComplete="current-password"
                                    placeholder="رمز عبور فعلی"
                                />
                                <p className="text-sm text-muted-foreground">
                                    برای تغییر ایمیل، رمز عبور فعلی لازم است.
                                </p>
                                <InputError
                                    className="mt-2"
                                    message={errors.current_password}
                                />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    ذخیره تغییرات
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <DeleteUser canDeleteAccount={canDeleteAccount} />
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'تنظیمات پروفایل',
            href: edit(),
        },
    ],
};
