import { Form, Head, Link, useForm, usePage } from '@inertiajs/react';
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
            <Head title="Profile settings" />

            <h1 className="sr-only">Profile settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Profile"
                    description="Update your name and email address"
                />

                {mustVerifyEmail && !auth.user.email_verified_at && (
                    <section className="space-y-3 rounded-lg border border-amber-500/30 bg-amber-500/5 p-4">
                        <h2 className="font-medium">
                            ایمیل حساب هنوز تأیید نشده است
                        </h2>
                        <p className="text-sm leading-6 text-muted-foreground">
                            برای دسترسی به فضای کاری، پیوند تأیید را از ایمیل
                            خود باز کنید. در صورت نیاز می‌توانید پیوند تازه‌ای
                            ارسال کنید.
                        </p>
                        {status === 'verification-link-sent' && (
                            <p role="status" className="text-sm text-primary">
                                پیوند تأیید تازه ارسال شد.
                            </p>
                        )}
                        <form onSubmit={resendVerification}>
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
                                <Label htmlFor="name">Name</Label>

                                <Input
                                    id="name"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder="Full name"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>

                                <Input
                                    id="email"
                                    type="email"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.email}
                                    name="email"
                                    required
                                    autoComplete="username"
                                    placeholder="Email address"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    Current password
                                </Label>
                                <Input
                                    id="current_password"
                                    type="password"
                                    name="current_password"
                                    autoComplete="current-password"
                                    placeholder="Required only when changing your email"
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
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <section className="space-y-2 rounded-xl border p-4">
                <h2 className="font-semibold">مالکیت حساب</h2>
                <p className="text-sm text-muted-foreground">
                    اعضای Tenant و انتقال مالکیت حساب را بدون تغییر مالکیت مستقل
                    Workspaceها مدیریت کنید.
                </p>
                <Link
                    href="/settings/tenant-ownership"
                    className="inline-flex rounded-md border px-3 py-2 text-sm font-medium hover:bg-muted"
                >
                    مدیریت مالکیت Tenant
                </Link>
            </section>

            <DeleteUser canDeleteAccount={canDeleteAccount} />
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
