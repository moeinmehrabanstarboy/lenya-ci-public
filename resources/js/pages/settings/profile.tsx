import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import DeleteUser from '@/components/delete-user';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';

type PageProps = {
    auth: Auth;
    mustVerifyEmail: boolean;
    status?: string | null;
    canDeleteAccount: boolean;
    canRequestDeletionReview: boolean;
    accountDeletionRequest: {
        id: number;
        status: string;
        requestedAt: string | null;
    } | null;
    locale?: string;
};

export default function Profile() {
    const {
        auth,
        mustVerifyEmail,
        status,
        canDeleteAccount,
        canRequestDeletionReview,
        accountDeletionRequest,
        locale: localePreference,
    } = usePage<PageProps>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const accountDeletionStatusLabel = accountDeletionRequest
        ? ((
              {
                  pending: translate(
                      locale,
                      'accountDeletion.review.status.pending',
                  ),
                  in_review: translate(
                      locale,
                      'accountDeletion.review.status.in_review',
                  ),
                  approved_for_manual_processing: translate(
                      locale,
                      'accountDeletion.review.status.approved',
                  ),
              } as Record<string, string>
          )[accountDeletionRequest.status] ?? accountDeletionRequest.status)
        : null;
    const verificationForm = useForm({});
    const deletionRequestForm = useForm({});
    const deletionRequestErrors = deletionRequestForm.errors as Record<
        string,
        string | undefined
    >;
    const profileForm = useForm({
        name: auth.user.name,
        email: auth.user.email,
        current_password: '',
    });
    const profileValidation = useSmartFormValidation(
        profileForm.data,
        {
            name: {
                label: translate(locale, 'profile.field.name'),
                required: true,
                maxLength: 255,
            },
            email: {
                label: translate(locale, 'profile.field.email'),
                type: 'email',
                required: true,
                maxLength: 255,
            },
            current_password: {
                label: translate(locale, 'profile.field.currentPassword'),
                required: profileForm.data.email !== auth.user.email,
            },
        },
        locale,
    );

    function updateProfile(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (profileForm.processing) return;

        if (!profileValidation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#profile-update-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        profileForm.patch('/settings/profile', {
            preserveScroll: true,
            onSuccess: () => {
                void markOnboardingStepCompleted('profile');
                profileForm.setData('current_password', '');
                profileValidation.clearErrors();
            },
            onError: (errors) => {
                if (errors.current_password) {
                    profileForm.setData('current_password', '');
                    profileValidation.clearFieldError('current_password');
                    window.requestAnimationFrame(() => {
                        document.getElementById('current_password')?.focus();
                    });
                }
            },
        });
    }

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

                <form
                    id="profile-update-form"
                    data-lenya-tour-target="account-profile-form"
                    noValidate
                    onSubmit={updateProfile}
                    className="space-y-6"
                >
                    <div
                        className="grid gap-2"
                        data-lenya-tour-target="account-profile-fields"
                    >
                        <Label htmlFor="name">
                            {translate(locale, 'profile.field.name')}
                        </Label>
                        <Input
                            id="name"
                            dir={direction}
                            className="mt-1 block w-full"
                            value={profileForm.data.name}
                            onChange={(event) => {
                                profileForm.setData('name', event.target.value);
                                profileForm.clearErrors('name');
                                profileValidation.clearFieldError('name');
                            }}
                            onBlur={() =>
                                profileValidation.validateField('name')
                            }
                            name="name"
                            required
                            autoComplete="name"
                            aria-invalid={Boolean(
                                profileForm.errors.name ??
                                profileValidation.errors.name,
                            )}
                            aria-describedby={
                                profileForm.errors.name ||
                                profileValidation.errors.name
                                    ? 'profile-name-error'
                                    : undefined
                            }
                            placeholder={translate(
                                locale,
                                'profile.field.namePlaceholder',
                            )}
                        />
                        <InputError
                            id="profile-name-error"
                            role="alert"
                            className="mt-2"
                            message={
                                profileForm.errors.name ??
                                profileValidation.errors.name
                            }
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
                            value={profileForm.data.email}
                            onChange={(event) => {
                                profileForm.setData(
                                    'email',
                                    event.target.value,
                                );
                                profileForm.clearErrors(
                                    'email',
                                    'current_password',
                                );
                                profileValidation.clearFieldError('email');
                                profileValidation.clearFieldError(
                                    'current_password',
                                );
                            }}
                            onBlur={() =>
                                profileValidation.validateField('email')
                            }
                            name="email"
                            required
                            autoComplete="username"
                            aria-invalid={Boolean(
                                profileForm.errors.email ??
                                profileValidation.errors.email,
                            )}
                            aria-describedby={
                                profileForm.errors.email ||
                                profileValidation.errors.email
                                    ? 'profile-email-error'
                                    : undefined
                            }
                            placeholder="name@example.com"
                        />
                        <InputError
                            id="profile-email-error"
                            role="alert"
                            className="mt-2"
                            message={
                                profileForm.errors.email ??
                                profileValidation.errors.email
                            }
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="current_password">
                            {translate(locale, 'profile.field.currentPassword')}
                        </Label>
                        <Input
                            id="current_password"
                            dir="ltr"
                            type="password"
                            value={profileForm.data.current_password}
                            onChange={(event) => {
                                profileForm.setData(
                                    'current_password',
                                    event.target.value,
                                );
                                profileForm.clearErrors('current_password');
                                profileValidation.clearFieldError(
                                    'current_password',
                                );
                            }}
                            onBlur={() =>
                                profileValidation.validateField(
                                    'current_password',
                                )
                            }
                            name="current_password"
                            autoComplete="current-password"
                            required={
                                profileForm.data.email !== auth.user.email
                            }
                            aria-invalid={Boolean(
                                profileForm.errors.current_password ??
                                profileValidation.errors.current_password,
                            )}
                            aria-describedby={
                                profileForm.errors.current_password ||
                                profileValidation.errors.current_password
                                    ? 'profile-current-password-error'
                                    : undefined
                            }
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
                            id="profile-current-password-error"
                            role="alert"
                            className="mt-2"
                            message={
                                profileForm.errors.current_password ??
                                profileValidation.errors.current_password
                            }
                        />
                    </div>

                    {(Object.keys(profileForm.errors).length > 0 ||
                        Object.keys(profileValidation.errors).length > 0) && (
                        <p role="alert" className="text-sm text-destructive">
                            {translate(locale, 'forms.validation.summary')}
                        </p>
                    )}

                    <div
                        className="flex items-center gap-4"
                        data-lenya-tour-target="account-profile-save"
                    >
                        <Button
                            type="submit"
                            disabled={profileForm.processing}
                            data-test="update-profile-button"
                        >
                            {translate(locale, 'profile.action.save')}
                        </Button>
                    </div>
                </form>
            </div>

            {(!canDeleteAccount || accountDeletionRequest) && (
                <section
                    className="space-y-3 rounded-lg border p-4"
                    aria-labelledby="account-deletion-review-title"
                >
                    <div className="space-y-1">
                        <h2
                            id="account-deletion-review-title"
                            className="font-medium"
                        >
                            {translate(locale, 'accountDeletion.review.title')}
                        </h2>
                        <p className="text-sm leading-6 text-muted-foreground">
                            {translate(
                                locale,
                                'accountDeletion.review.description',
                            )}
                        </p>
                    </div>
                    {accountDeletionRequest ? (
                        <div className="space-y-2 rounded-md bg-muted/40 p-3">
                            <p className="text-sm font-medium">
                                {translate(
                                    locale,
                                    'accountDeletion.review.status.label',
                                )}
                                : {accountDeletionStatusLabel}
                            </p>
                            {accountDeletionRequest.requestedAt && (
                                <p className="text-xs text-muted-foreground">
                                    {translate(
                                        locale,
                                        'accountDeletion.review.requestedAt',
                                    )}
                                    :{' '}
                                    {formatLocaleDateTime(
                                        accountDeletionRequest.requestedAt,
                                        locale,
                                    )}
                                </p>
                            )}
                            {accountDeletionRequest.status === 'pending' && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={deletionRequestForm.processing}
                                    onClick={() =>
                                        deletionRequestForm.delete(
                                            '/settings/profile/deletion-request',
                                            {
                                                preserveScroll: true,
                                            },
                                        )
                                    }

                                    className="min-h-11"
                                >
                                    {translate(
                                        locale,
                                        'accountDeletion.review.cancel',
                                    )}
                                </Button>
                            )}
                        </div>
                    ) : canRequestDeletionReview ? (
                        <Button
                            type="button"
                            disabled={deletionRequestForm.processing}
                            onClick={() =>
                                deletionRequestForm.post(
                                    '/settings/profile/deletion-request',
                                    {
                                        preserveScroll: true,
                                    },
                                )
                            }
                        >
                            {deletionRequestForm.processing
                                ? translate(
                                      locale,
                                      'accountDeletion.review.submitting',
                                  )
                                : translate(
                                      locale,
                                      'accountDeletion.review.submit',
                                  )}
                        </Button>
                    ) : null}
                    {deletionRequestErrors.account && (
                        <p role="alert" className="text-sm text-destructive">
                            {deletionRequestErrors.account}
                        </p>
                    )}
                </section>
            )}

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
