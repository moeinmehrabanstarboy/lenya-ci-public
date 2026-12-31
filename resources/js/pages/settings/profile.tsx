import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { PageContextHeader } from '@/components/page-context-header';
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
    const [initialFirstName = '', ...initialLastNameParts] = auth.user.name
        .trim()
        .split(/\s+/);
    const profileForm = useForm({
        first_name: initialFirstName,
        last_name: initialLastNameParts.join(' '),
        email: auth.user.email,
        current_password: '',
    });
    const profileServerErrors = profileForm.errors as Record<
        string,
        string | undefined
    >;
    const profileValidation = useSmartFormValidation(
        profileForm.data,
        {
            first_name: {
                label: translate(locale, 'profile.field.firstName'),
                required: true,
                maxLength: 120,
            },
            last_name: {
                label: translate(locale, 'profile.field.lastName'),
                required: true,
                maxLength: 134,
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

        profileForm.transform((data) => ({
            name: [data.first_name.trim(), data.last_name.trim()]
                .filter(Boolean)
                .join(' '),
            email: data.email.trim(),
            current_password: data.current_password,
        }));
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

            <PageContextHeader
                eyebrow={translate(locale, 'settings.layout.title')}
                title={translate(locale, 'profile.heading.title')}
                description={translate(locale, 'profile.heading.description')}
            />

            <div className="space-y-6" dir={direction}>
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
                    className="mx-auto w-full max-w-md space-y-5"
                >
                    <div
                        className="grid gap-3 sm:grid-cols-2"
                        data-lenya-tour-target="account-profile-fields"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="name">
                                {translate(locale, 'profile.field.firstName')}
                            </Label>
                            <Input
                                id="name"
                                dir={direction}
                                className="h-10 min-h-10 w-full text-sm"
                                value={profileForm.data.first_name}
                                onChange={(event) => {
                                    profileForm.setData(
                                        'first_name',
                                        event.target.value,
                                    );
                                    profileForm.clearErrors(
                                        'first_name',
                                        'name' as keyof typeof profileForm.data,
                                    );
                                    profileValidation.clearFieldError(
                                        'first_name',
                                    );
                                }}
                                onBlur={() =>
                                    profileValidation.validateField(
                                        'first_name',
                                    )
                                }
                                name="first_name"
                                required
                                maxLength={120}
                                autoComplete="given-name"
                                aria-invalid={Boolean(
                                    profileForm.errors.first_name ??
                                    profileServerErrors.name ??
                                    profileValidation.errors.first_name,
                                )}
                                aria-describedby={
                                    profileForm.errors.first_name ||
                                    profileServerErrors.name ||
                                    profileValidation.errors.first_name
                                        ? 'profile-first-name-error'
                                        : undefined
                                }
                                placeholder={translate(
                                    locale,
                                    'profile.field.firstNamePlaceholder',
                                )}
                            />
                            <InputError
                                id="profile-first-name-error"
                                role="alert"
                                className="mt-1"
                                message={
                                    profileForm.errors.first_name ??
                                    profileServerErrors.name ??
                                    profileValidation.errors.first_name
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="last_name">
                                {translate(locale, 'profile.field.lastName')}
                            </Label>
                            <Input
                                id="last_name"
                                dir={direction}
                                className="h-10 min-h-10 w-full text-sm"
                                value={profileForm.data.last_name}
                                onChange={(event) => {
                                    profileForm.setData(
                                        'last_name',
                                        event.target.value,
                                    );
                                    profileForm.clearErrors('last_name');
                                    profileValidation.clearFieldError(
                                        'last_name',
                                    );
                                }}
                                onBlur={() =>
                                    profileValidation.validateField('last_name')
                                }
                                name="last_name"
                                required
                                maxLength={134}
                                autoComplete="family-name"
                                aria-invalid={Boolean(
                                    profileForm.errors.last_name ??
                                    profileValidation.errors.last_name,
                                )}
                                aria-describedby={
                                    profileForm.errors.last_name ||
                                    profileValidation.errors.last_name
                                        ? 'profile-last-name-error'
                                        : undefined
                                }
                                placeholder={translate(
                                    locale,
                                    'profile.field.lastNamePlaceholder',
                                )}
                            />
                            <InputError
                                id="profile-last-name-error"
                                role="alert"
                                className="mt-1"
                                message={
                                    profileForm.errors.last_name ??
                                    profileValidation.errors.last_name
                                }
                            />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="email">
                            {translate(locale, 'profile.field.email')}
                        </Label>
                        <Input
                            id="email"
                            dir="ltr"
                            type="email"
                            className="h-10 min-h-10 w-full text-left text-sm"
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
                            className="h-10 min-h-10 w-full text-sm"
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
