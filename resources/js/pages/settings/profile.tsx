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
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type PageProps = {
    auth: Auth;
    mustVerifyEmail: boolean;
    status?: string | null;
    canDeleteAccount: boolean;
    locale?: string;
};

export default function Profile() {
    const {
        auth,
        mustVerifyEmail,
        status,
        canDeleteAccount,
        locale: localePreference,
    } = usePage<PageProps>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const verificationForm = useForm({});

    function resendVerification(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        verificationForm.post('/email/verification-notification');
    }

    return (
        <>
            <Head title={translate(locale, 'profile.page.title')} />

            <h1 className="sr-only">
                {translate(locale, 'profile.page.title')}
            </h1>

            <div className="space-y-6" dir={direction}>
                <Heading
                    variant="small"
                    title={translate(locale, 'profile.heading.title')}
                    description={translate(
                        locale,
                        'profile.heading.description',
                    )}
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
                            {translate(locale, 'profile.verification.title')}
                        </h2>
                        <p className="text-sm leading-6 text-muted-foreground">
                            {translate(
                                locale,
                                'profile.verification.description',
                            )}
                        </p>
                        {status === 'verification-link-sent' && (
                            <p
                                role="status"
                                aria-live="polite"
                                className="lenya-auth-status text-sm"
                            >
                                {translate(locale, 'profile.verification.sent')}
                            </p>
                        )}
                        <form
                            onSubmit={resendVerification}
                            aria-label={translate(
                                locale,
                                'profile.verification.aria',
                            )}
                        >
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={verificationForm.processing}
                            >
                                {translate(
                                    locale,
                                    'profile.verification.resend',
                                )}
                            </Button>
                        </form>
                    </section>
                )}

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                        onSuccess: () => {
                            void markOnboardingStepCompleted('profile');
                        },
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    {translate(locale, 'profile.field.name')}
                                </Label>
                                <Input
                                    id="name"
                                    dir={direction}
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder={translate(
                                        locale,
                                        'profile.field.namePlaceholder',
                                    )}
                                />
                                <InputError
                                    className="mt-2"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {translate(locale, 'profile.field.email')}
                                </Label>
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
                                    {translate(
                                        locale,
                                        'profile.field.currentPassword',
                                    )}
                                </Label>
                                <Input
                                    id="current_password"
                                    dir="ltr"
                                    type="password"
                                    name="current_password"
                                    autoComplete="current-password"
                                    placeholder={translate(
                                        locale,
                                        'profile.field.currentPasswordPlaceholder',
                                    )}
                                />
                                <p className="text-sm text-muted-foreground">
                                    {translate(
                                        locale,
                                        'profile.field.currentPasswordHelp',
                                    )}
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
                                    {translate(locale, 'profile.action.save')}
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
            title: 'profile.page.title',
            href: edit(),
        },
    ],
};
