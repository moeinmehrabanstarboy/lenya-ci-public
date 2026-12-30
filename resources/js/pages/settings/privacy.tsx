import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import {
    Activity,
    CheckCircle2,
    Download,
    Clock3,
    LockKeyhole,
    ShieldCheck,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import { PageContextHeader } from '@/components/page-context-header';
import {
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';

type Props = {
    analyticsEnabled: boolean;
    consentedAt: string | null;
    retentionDays: number;
};

export default function PrivacySettings({
    analyticsEnabled,
    consentedAt,
    retentionDays,
}: Props) {
    const { locale: localePreference } = usePage<{ locale?: string }>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const enableForm = useForm({ analytics_consent: true });
    const disableForm = useForm({ analytics_consent: false });
    const [consentFeedback, setConsentFeedback] = useState<{
        type: 'success' | 'error';
        message: string;
    } | null>(null);
    const consentSaving = enableForm.processing || disableForm.processing;

    const consentDate = useMemo(
        () => (consentedAt ? formatLocaleDateTime(consentedAt, locale) : null),
        [consentedAt, locale],
    );

    const setConsent = (enabled: boolean) => {
        if (consentSaving) return;

        const form = enabled ? enableForm : disableForm;
        setConsentFeedback(null);
        form.patch('/settings/privacy/intelligence-consent', {
            preserveScroll: true,
            onSuccess: () => {
                setConsentFeedback({
                    type: 'success',
                    message: translate(
                        locale,
                        enabled
                            ? 'privacy.action.savedEnabled'
                            : 'privacy.action.savedDisabled',
                    ),
                });
            },
            onError: () => {
                setConsentFeedback({
                    type: 'error',
                    message: translate(locale, 'privacy.action.failed'),
                });
            },
        });
    };

    return (
        <>
            <Head title={translate(locale, 'privacy.page.title')} />
            <PageContextHeader
                eyebrow={translate(locale, 'settings.layout.title')}
                title={translate(locale, 'privacy.page.title')}
                description={translate(locale, 'privacy.heading.description')}
            />
            <div className="space-y-7" dir={direction}>

                <section
                    className="space-y-4 rounded-2xl border bg-card p-5 sm:p-6"
                    data-lenya-tour-target="account-privacy-consent"
                >
                    <div className="flex items-start gap-3">
                        <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted">
                            <ShieldCheck
                                className="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <div className="min-w-0 flex-1 space-y-1">
                            <h2 className="text-base font-bold">
                                {translate(locale, 'privacy.analytics.title')}
                            </h2>
                            <p className="text-sm leading-7 text-muted-foreground">
                                {translate(
                                    locale,
                                    'privacy.analytics.description',
                                )}
                            </p>
                        </div>
                    </div>

                    <div
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4"
                        aria-live="polite"
                    >
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            {analyticsEnabled ? (
                                <>
                                    <CheckCircle2
                                        className="size-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                    {translate(
                                        locale,
                                        'privacy.analytics.enabled',
                                    )}
                                </>
                            ) : (
                                <>
                                    <LockKeyhole
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {translate(
                                        locale,
                                        'privacy.analytics.disabled',
                                    )}
                                </>
                            )}
                        </div>

                        {analyticsEnabled ? (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={consentSaving}
                                onClick={() => setConsent(false)}
                            >
                                {disableForm.processing
                                    ? translate(locale, 'privacy.action.saving')
                                    : translate(
                                          locale,
                                          'privacy.action.disable',
                                      )}
                            </Button>
                        ) : (
                            <Button
                                type="button"
                                disabled={consentSaving}
                                onClick={() => setConsent(true)}
                            >
                                {enableForm.processing
                                    ? translate(locale, 'privacy.action.saving')
                                    : translate(
                                          locale,
                                          'privacy.action.enable',
                                      )}
                            </Button>
                        )}
                    </div>

                    {consentDate ? (
                        <p className="text-xs text-muted-foreground">
                            {translate(locale, 'privacy.consentDate', {
                                date: consentDate,
                            })}
                        </p>
                    ) : null}
                    {consentFeedback ? (
                        <p
                            role={
                                consentFeedback.type === 'error'
                                    ? 'alert'
                                    : 'status'
                            }
                            aria-live="polite"
                            className={
                                consentFeedback.type === 'error'
                                    ? 'text-sm text-destructive'
                                    : 'text-sm text-muted-foreground'
                            }
                        >
                            {consentFeedback.message}
                        </p>
                    ) : null}
                </section>

                <section className="space-y-3 rounded-2xl border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-2">
                        <Activity
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 className="text-sm font-bold">
                            {translate(locale, 'privacy.recorded.title')}
                        </h2>
                    </div>
                    <ul className="list-inside list-disc space-y-2 text-sm leading-7 text-muted-foreground">
                        <li>{translate(locale, 'privacy.recorded.event')}</li>
                        <li>{translate(locale, 'privacy.recorded.context')}</li>
                        <li>{translate(locale, 'privacy.recorded.session')}</li>
                        <li>
                            {translate(locale, 'privacy.recorded.examples')}
                        </li>
                    </ul>
                    <div className="flex items-center gap-2 border-t pt-3 text-xs text-muted-foreground">
                        <Clock3 className="size-4" aria-hidden="true" />
                        {translate(locale, 'privacy.retention', {
                            days: numberFormatter.format(retentionDays),
                        })}
                    </div>
                </section>

                <section className="space-y-3 rounded-2xl border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-2">
                        <LockKeyhole className="size-4" aria-hidden="true" />
                        <h2 className="text-sm font-bold">
                            {translate(locale, 'privacy.notRecorded.title')}
                        </h2>
                    </div>
                    <ul className="list-inside list-disc space-y-2 text-sm leading-7 text-muted-foreground">
                        <li>
                            {translate(
                                locale,
                                'privacy.notRecorded.conversations',
                            )}
                        </li>
                        <li>
                            {translate(
                                locale,
                                'privacy.notRecorded.credentials',
                            )}
                        </li>
                        <li>
                            {translate(locale, 'privacy.notRecorded.search')}
                        </li>
                        <li>{translate(locale, 'privacy.notRecorded.ai')}</li>
                    </ul>
                </section>

                <section
                    className="space-y-4 rounded-2xl border bg-card p-5 sm:p-6"
                    data-lenya-tour-target="account-privacy-export"
                >
                    <div className="flex items-start gap-3">
                        <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted">
                            <Download className="size-5" aria-hidden="true" />
                        </span>
                        <div className="min-w-0 flex-1 space-y-1">
                            <h2 className="text-base font-bold">
                                {translate(locale, 'privacy.export.title')}
                            </h2>
                            <p
                                id="privacy-export-description"
                                className="text-sm leading-7 text-muted-foreground"
                            >
                                {translate(
                                    locale,
                                    'privacy.export.description',
                                )}
                            </p>
                        </div>
                    </div>
                    <Button asChild>
                        <a
                            href="/settings/privacy/export"
                            download
                            aria-describedby="privacy-export-description privacy-export-scope privacy-export-reauth"
                            onClick={(event) => {
                                if (
                                    !window.confirm(
                                        translate(
                                            locale,
                                            'privacy.export.confirm',
                                        ),
                                    )
                                ) {
                                    event.preventDefault();
                                }
                            }}
                        >
                            <Download
                                className="me-2 size-4"
                                aria-hidden="true"
                            />
                            {translate(locale, 'privacy.export.action')}
                        </a>
                    </Button>
                    <p
                        id="privacy-export-scope"
                        className="text-xs leading-6 text-muted-foreground"
                    >
                        {translate(locale, 'privacy.export.scope')}
                    </p>
                    <p
                        id="privacy-export-reauth"
                        className="text-xs leading-6 text-muted-foreground"
                    >
                        {translate(locale, 'privacy.export.reauth')}
                    </p>
                </section>

                <section
                    className="grid gap-4 lg:grid-cols-2"
                    data-lenya-tour-target="account-privacy-account-links"
                >
                    <article className="space-y-3 rounded-2xl border bg-card p-5 sm:p-6">
                        <div className="flex items-start gap-3">
                            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted">
                                <ShieldCheck
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="min-w-0 flex-1 space-y-1">
                                <h2 className="text-base font-bold">
                                    {translate(
                                        locale,
                                        'privacy.sessions.title',
                                    )}
                                </h2>
                                <p className="text-sm leading-7 text-muted-foreground">
                                    {translate(
                                        locale,
                                        'privacy.sessions.description',
                                    )}
                                </p>
                            </div>
                        </div>
                        <Link
                            href="/settings/security"
                            className="inline-flex min-h-11 items-center rounded-lg border px-3 py-2 text-sm font-semibold transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            {translate(locale, 'privacy.sessions.action')}
                        </Link>
                    </article>

                    <article className="space-y-3 rounded-2xl border bg-card p-5 sm:p-6">
                        <div className="flex items-start gap-3">
                            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted">
                                <LockKeyhole
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="min-w-0 flex-1 space-y-1">
                                <h2 className="text-base font-bold">
                                    {translate(locale, 'privacy.account.title')}
                                </h2>
                                <p className="text-sm leading-7 text-muted-foreground">
                                    {translate(
                                        locale,
                                        'privacy.account.description',
                                    )}
                                </p>
                            </div>
                        </div>
                        <Link
                            href="/settings/profile"
                            className="inline-flex min-h-11 items-center rounded-lg border px-3 py-2 text-sm font-semibold transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            {translate(locale, 'privacy.account.action')}
                        </Link>
                    </article>
                </section>

                <p className="text-xs leading-6 text-muted-foreground">
                    {translate(locale, 'privacy.disableNotice')}
                </p>
            </div>
        </>
    );
}
