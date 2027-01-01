import { router, usePage } from '@inertiajs/react';
import { Check, LoaderCircle, Lock, Palette, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

import { normalizeLocale, translate } from '@/lib/locale';

type DashboardTheme = {
    id: string;
    nameKey: string;
    tier: string;
    cost: number;
    colors: string[];
    unlocked: boolean;
    selected: boolean;
};

type Props = {
    locale?: string;
    dashboardThemeStore?: {
        balance: number;
        selected: string;
        themes: DashboardTheme[];
    };
};

const points = (value: number, locale: string) =>
    new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : locale).format(value);

export default function AppearanceDashboardBackground() {
    const { props } = usePage<Props>();
    const locale = normalizeLocale(props.locale);
    const store = props.dashboardThemeStore;
    const [pendingTheme, setPendingTheme] = useState<string | null>(null);

    const selectTheme = (theme: DashboardTheme): void => {
        if (pendingTheme || !theme.unlocked || theme.selected) return;

        router.patch(
            '/settings/preferences/dashboard-background',
            { theme: theme.id },
            {
                preserveScroll: true,
                onStart: () => setPendingTheme(theme.id),
                onFinish: () => setPendingTheme(null),
                onError: () => toast.error(translate(locale, 'dashboardTheme.failed')),
            },
        );
    };

    const unlockTheme = (theme: DashboardTheme): void => {
        if (pendingTheme || theme.unlocked) return;

        if (store && store.balance < theme.cost) {
            toast.error(translate(locale, 'dashboardTheme.insufficient'));
            return;
        }

        router.post(
            '/settings/preferences/dashboard-background/unlock',
            { theme: theme.id },
            {
                preserveScroll: true,
                onStart: () => setPendingTheme(theme.id),
                onFinish: () => setPendingTheme(null),
                onError: () => toast.error(translate(locale, 'dashboardTheme.failed')),
            },
        );
    };

    return (
        <section
            className="space-y-4 rounded-2xl border border-border/70 bg-card/60 p-4 shadow-sm sm:p-6"
            aria-labelledby="dashboard-theme-title"
            aria-busy={pendingTheme !== null}
            dir={locale === 'fa' ? 'rtl' : 'ltr'}
            data-lenya-tour-target="appearance-dashboard-background"
        >
            <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div className="flex items-start gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Palette className="size-5" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 id="dashboard-theme-title" className="text-lg font-bold">
                            {translate(locale, 'dashboardTheme.title')}
                        </h2>
                        <p className="mt-1 max-w-2xl text-sm leading-6 text-muted-foreground">
                            {translate(locale, 'dashboardTheme.description')}
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-2 rounded-xl border bg-background/80 px-3 py-2 text-sm">
                    <Sparkles className="size-4 text-amber-500" aria-hidden="true" />
                    <span>{translate(locale, 'dashboardTheme.balance')}</span>
                    <strong className="tabular-nums">
                        {points(store?.balance ?? 0, locale)}
                    </strong>
                </div>
            </header>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {(store?.themes ?? []).map((theme) => {
                    const busy = pendingTheme === theme.id;
                    const actionLabel = theme.selected
                        ? translate(locale, 'dashboardTheme.selected')
                        : theme.unlocked
                          ? translate(locale, 'dashboardTheme.select')
                          : translate(locale, 'dashboardTheme.unlock');

                    return (
                        <article
                            key={theme.id}
                            className={
                                'overflow-hidden rounded-xl border bg-background transition-colors' +
                                (theme.selected ? ' border-primary ring-1 ring-primary/30' : '')
                            }
                        >
                            <div
                                className="relative h-24 overflow-hidden"
                                aria-hidden="true"
                                style={{
                                    background: 'linear-gradient(125deg, ' + theme.colors.join(', ') + ')',
                                }}
                            >
                                <div className="absolute inset-0 bg-gradient-to-t from-black/25 to-transparent" />
                                {theme.selected ? (
                                    <span className="absolute end-3 top-3 inline-flex items-center gap-1 rounded-full bg-black/40 px-2 py-1 text-xs font-semibold text-white backdrop-blur">
                                        <Check className="size-3.5" />
                                        {translate(locale, 'dashboardTheme.selected')}
                                    </span>
                                ) : null}
                                {!theme.unlocked ? (
                                    <span className="absolute end-3 top-3 rounded-full bg-black/40 p-2 text-white backdrop-blur">
                                        <Lock className="size-4" />
                                    </span>
                                ) : null}
                            </div>

                            <div className="space-y-3 p-4">
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="font-bold">
                                        {translate(locale, theme.nameKey)}
                                    </h3>
                                    <span className="rounded-full bg-muted px-2 py-1 text-[11px] font-semibold text-muted-foreground">
                                        {translate(locale, 'dashboardTheme.tier.' + theme.tier)}
                                    </span>
                                </div>

                                <p className="text-xs text-muted-foreground">
                                    {theme.cost === 0
                                        ? translate(locale, 'dashboardTheme.free')
                                        : points(theme.cost, locale) + ' ' + translate(locale, 'dashboardTheme.points')}
                                </p>

                                <button
                                    type="button"
                                    className="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground transition hover:brightness-105 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                                    aria-pressed={theme.selected}
                                    disabled={busy || pendingTheme !== null || theme.selected}
                                    onClick={() => {
                                        if (theme.unlocked) selectTheme(theme);
                                        else unlockTheme(theme);
                                    }}
                                >
                                    {busy ? (
                                        <LoaderCircle className="size-4 animate-spin" aria-hidden="true" />
                                    ) : theme.selected ? (
                                        <Check className="size-4" aria-hidden="true" />
                                    ) : theme.unlocked ? (
                                        <Palette className="size-4" aria-hidden="true" />
                                    ) : (
                                        <Lock className="size-4" aria-hidden="true" />
                                    )}
                                    {busy
                                        ? translate(locale, 'dashboardTheme.processing')
                                        : actionLabel}
                                </button>
                            </div>
                        </article>
                    );
                })}
            </div>
        </section>
    );
}
