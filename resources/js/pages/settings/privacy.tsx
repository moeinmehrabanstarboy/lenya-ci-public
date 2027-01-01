import { Head, Link, usePage } from '@inertiajs/react';
import {
    Activity,
    CheckCircle2,
    Clock3,
    Database,
    Download,
    Fingerprint,
    LockKeyhole,
    ShieldCheck,
    UserRound,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import { PageContextHeader } from '@/components/page-context-header';
import {
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';

type Props = {
    retentionDays: number;
};

export default function PrivacySettings({ retentionDays }: Props) {
    const { locale: localePreference } = usePage<{ locale?: string }>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );

    return (
        <>
            <Head title={translate(locale, 'privacy.page.title')} />
            <div className="space-y-6" dir={direction}>
                <PageContextHeader
                    eyebrow={translate(locale, 'settings.layout.title')}
                    title={translate(locale, 'privacy.page.title')}
                    description={translate(locale, 'privacy.heading.description')}
                />

                <section
                    className="relative overflow-hidden rounded-2xl border bg-card p-5 sm:p-6"
                    data-lenya-tour-target="account-privacy-consent"
                    aria-labelledby="privacy-automatic-collection-title"
                >
                    <div className="pointer-events-none absolute -end-10 -top-12 size-44 rounded-full bg-primary/5 blur-2xl" />
                    <div className="relative flex items-start gap-4">
                        <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-primary/10 text-primary">
                            <Activity className="size-6" aria-hidden="true" />
                        </span>
                        <div className="min-w-0 flex-1 space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id="privacy-automatic-collection-title"
                                    className="text-base font-bold"
                                >
                                    {translate(locale, 'privacy.analytics.title')}
                                </h2>
                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                                    <CheckCircle2 className="size-3.5" aria-hidden="true" />
                                    {translate(locale, 'privacy.analytics.enabled')}
                                </span>
                            </div>
                            <p className="text-sm leading-7 text-muted-foreground">
                                {translate(
                                    locale,
                                    'privacy.analytics.description',
                                )}
                            </p>
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-t pt-3 text-xs text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5">
                                    <Database className="size-4" aria-hidden="true" />
                                    {translate(locale, 'privacy.recorded.event')}
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <Clock3 className="size-4" aria-hidden="true" />
                                    {translate(locale, 'privacy.retention', {
                                        days: numberFormatter.format(retentionDays),
                                    })}
                                </span>
                            </div>
                        </div>
                    </div>
                </section>

                <div className="grid gap-4 md:grid-cols-2">
                    <section className="space-y-4 rounded-2xl border bg-card p-5">
                        <div className="flex items-center gap-3">
                            <span className="grid size-10 place-items-center rounded-xl bg-sky-500/10 text-sky-600 dark:text-sky-400">
                                <Activity className="size-5" aria-hidden="true" />
                            </span>
                            <h2 className="text-sm font-bold">
                                {translate(locale, 'privacy.recorded.title')}
                            </h2>
                        </div>
                        <ul className="space-y-3 text-sm leading-6 text-muted-foreground">
                            <li className="flex gap-2">
                                <CheckCircle2 className="mt-1 size-4 shrink-0 text-emerald-600" aria-hidden="true" />
                                <span>{translate(locale, 'privacy.recorded.event')}</span>
                            </li>
                            <li className="flex gap-2">
                                <Fingerprint className="mt-1 size-4 shrink-0" aria-hidden="true" />
                                <span>{translate(locale, 'privacy.recorded.session')}</span>
                            </li>
                            <li className="flex gap-2">
                                <Clock3 className="mt-1 size-4 shrink-0" aria-hidden="true" />
                                <span>{translate(locale, 'privacy.recorded.context')}</span>
                            </li>
                            <li>{translate(locale, 'privacy.recorded.examples')}</li>
                        </ul>
                    </section>

                    <section className="space-y-4 rounded-2xl border bg-card p-5">
                        <div className="flex items-center gap-3">
                            <span className="grid size-10 place-items-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                <ShieldCheck className="size-5" aria-hidden="true" />
                            </span>
                            <h2 className="text-sm font-bold">
                                {translate(locale, 'privacy.notRecorded.title')}
                            </h2>
                        </div>
                        <ul className="space-y-3 text-sm leading-6 text-muted-foreground">
                            <li className="flex gap-2">
                                <LockKeyhole className="mt-1 size-4 shrink-0" aria-hidden="true" />
                                <span>{translate(locale, 'privacy.notRecorded.credentials')}</span>
                            </li>
                            <li className="flex gap-2">
                                <LockKeyhole className="mt-1 size-4 shrink-0" aria-hidden="true" />
                                <span>{translate(locale, 'privacy.notRecorded.conversations')}</span>
                            </li>
                            <li className="flex gap-2">
                                <LockKeyhole className="mt-1 size-4 shrink-0" aria-hidden="true" />
                                <span>{translate(locale, 'privacy.notRecorded.search')}</span>
                            </li>
                            <li>{translate(locale, 'privacy.notRecorded.ai')}</li>
                        </ul>
                    </section>
                </div>

                <section
                    className="space-y-4 rounded-2xl border bg-card p-5 sm:p-6"
                    data-lenya-tour-target="account-privacy-export"
                >
                    <div className="flex items-start gap-3">
                        <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted text-foreground">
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
                                {translate(locale, 'privacy.export.description')}
                            </p>
                        </div>
                    </div>
                    <Button asChild>
                        <a
                            href="/settings/privacy/export"
                            download
                            aria-describedby="privacy-export-description privacy-export-scope privacy-export-reauth"
                            onClick={(event) => {
                                if (!window.confirm(translate(locale, 'privacy.export.confirm'))) {
                                    event.preventDefault();
                                }
                            }}
                        >
                            <Download className="me-2 size-4" aria-hidden="true" />
                            {translate(locale, 'privacy.export.action')}
                        </a>
                    </Button>
                    <p id="privacy-export-scope" className="text-xs leading-6 text-muted-foreground">
                        {translate(locale, 'privacy.export.scope')}
                    </p>
                    <p id="privacy-export-reauth" className="text-xs leading-6 text-muted-foreground">
                        {translate(locale, 'privacy.export.reauth')}
                    </p>
                </section>

                <section
                    className="grid gap-3 sm:grid-cols-2"
                    data-lenya-tour-target="account-privacy-account-links"
                >
                    <Link
                        href="/settings/security"
                        className="group flex items-center gap-3 rounded-xl border p-4 transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <span className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary">
                            <ShieldCheck className="size-5" aria-hidden="true" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm font-semibold">
                                {translate(locale, 'privacy.sessions.title')}
                            </span>
                            <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                                {translate(locale, 'privacy.sessions.description')}
                            </span>
                        </span>
                    </Link>
                    <Link
                        href="/settings/profile"
                        className="group flex items-center gap-3 rounded-xl border p-4 transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <span className="grid size-10 place-items-center rounded-xl bg-violet-500/10 text-violet-600 dark:text-violet-400">
                            <UserRound className="size-5" aria-hidden="true" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm font-semibold">
                                {translate(locale, 'privacy.account.title')}
                            </span>
                            <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                                {translate(locale, 'privacy.account.description')}
                            </span>
                        </span>
                    </Link>
                </section>
            </div>
        </>
    );
}
