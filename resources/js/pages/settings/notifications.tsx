import { Head, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    Bell,
    CreditCard,
    ShieldCheck,
    Sparkles,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type Preferences = {
    product: boolean;
    workspace: boolean;
    billing: boolean;
};

type Props = {
    notificationPreferences: Preferences;
    locale?: string;
};

type Category = keyof Preferences;

const categories: { key: Category; icon: LucideIcon }[] = [
    { key: 'product', icon: Sparkles },
    { key: 'workspace', icon: Users },
    { key: 'billing', icon: CreditCard },
];

export default function NotificationSettings({
    notificationPreferences,
}: Props) {
    const locale = normalizeLocale(usePage<Props>().props.locale);
    const direction = localeDirection(locale);
    const form = useForm({ notification_preferences: notificationPreferences });
    const [feedback, setFeedback] = useState<'success' | 'error' | null>(null);
    const fieldErrors = form.errors as unknown as Record<
        string,
        string | undefined
    >;
    const preferenceError = fieldErrors.notification_preferences;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (form.processing) return;

        setFeedback(null);
        form.patch('/settings/preferences/notifications', {
            preserveScroll: true,
            onSuccess: () => setFeedback('success'),
            onError: () => setFeedback('error'),
        });
    }

    return (
        <>
            <Head
                title={translate(locale, 'notificationsSettings.page.title')}
            />
            <PageContextHeader
                eyebrow={translate(locale, 'settings.layout.title')}
                title={translate(locale, 'notificationsSettings.page.title')}
                description={translate(
                    locale,
                    'notificationsSettings.page.description',
                )}
                dataTourTarget="notification-settings-overview"
            />
            <div className="space-y-7" dir={direction}>
                <form onSubmit={submit} className="space-y-4">
                    <section
                        data-lenya-tour-target="notification-settings-options"
                        className="space-y-4 rounded-2xl border bg-card p-5 sm:p-6"
                        aria-labelledby="notification-preferences-heading"
                    >
                        <div className="flex items-start gap-3">
                            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted">
                                <Bell className="size-5" aria-hidden="true" />
                            </span>
                            <div className="min-w-0 flex-1 space-y-1">
                                <h2
                                    id="notification-preferences-heading"
                                    className="text-base font-bold"
                                >
                                    {translate(
                                        locale,
                                        'notificationsSettings.section.title',
                                    )}
                                </h2>
                                <p className="text-sm leading-7 text-muted-foreground">
                                    {translate(
                                        locale,
                                        'notificationsSettings.section.description',
                                    )}
                                </p>
                            </div>
                        </div>

                        {preferenceError ? (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {preferenceError}
                            </p>
                        ) : null}

                        {categories.map(({ key, icon: Icon }) => {
                            const id = 'notification-category-' + key;
                            const error =
                                fieldErrors['notification_preferences.' + key];

                            return (
                                <div
                                    key={key}
                                    className="flex items-start gap-3 rounded-xl border p-4"
                                >
                                    <Checkbox
                                        id={id}
                                        checked={
                                            form.data.notification_preferences[
                                                key
                                            ]
                                        }
                                        disabled={form.processing}
                                        aria-invalid={Boolean(error)}
                                        aria-describedby={
                                            error ? id + '-error' : undefined
                                        }
                                        onCheckedChange={(checked) => {
                                            setFeedback(null);
                                            form.setData(
                                                'notification_preferences',
                                                {
                                                    ...form.data
                                                        .notification_preferences,
                                                    [key]: checked === true,
                                                },
                                            );
                                        }}
                                        className="mt-1"
                                    />
                                    <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-muted">
                                        <Icon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <Label
                                            htmlFor={id}
                                            className="cursor-pointer font-semibold"
                                        >
                                            {translate(
                                                locale,
                                                'notificationsSettings.category.' +
                                                    key +
                                                    '.title',
                                            )}
                                        </Label>
                                        <p className="text-sm leading-6 text-muted-foreground">
                                            {translate(
                                                locale,
                                                'notificationsSettings.category.' +
                                                    key +
                                                    '.description',
                                            )}
                                        </p>
                                        {error ? (
                                            <p
                                                id={id + '-error'}
                                                role="alert"
                                                className="text-xs text-destructive"
                                            >
                                                {error}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>
                            );
                        })}

                        <div className="flex items-start gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4">
                            <Checkbox
                                id="notification-category-security"
                                checked
                                disabled
                                aria-label={translate(
                                    locale,
                                    'notificationsSettings.category.security.title',
                                )}
                                className="mt-1"
                            />
                            <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-background">
                                <ShieldCheck
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="min-w-0 flex-1 space-y-1">
                                <Label
                                    htmlFor="notification-category-security"
                                    className="font-semibold"
                                >
                                    {translate(
                                        locale,
                                        'notificationsSettings.category.security.title',
                                    )}
                                </Label>
                                <p className="text-sm leading-6 text-muted-foreground">
                                    {translate(
                                        locale,
                                        'notificationsSettings.category.security.description',
                                    )}
                                </p>
                                <span className="inline-flex rounded-full bg-background px-2.5 py-1 text-xs font-semibold text-primary">
                                    {translate(
                                        locale,
                                        'notificationsSettings.mandatory',
                                    )}
                                </span>
                            </div>
                        </div>
                    </section>

                    {feedback ? (
                        <p
                            role={feedback === 'error' ? 'alert' : 'status'}
                            aria-live="polite"
                            className={
                                feedback === 'error'
                                    ? 'text-sm text-destructive'
                                    : 'text-sm text-muted-foreground'
                            }
                        >
                            {translate(
                                locale,
                                feedback === 'error'
                                    ? 'notificationsSettings.action.failed'
                                    : 'notificationsSettings.action.saved',
                            )}
                        </p>
                    ) : null}

                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? translate(
                                      locale,
                                      'notificationsSettings.action.saving',
                                  )
                                : translate(
                                      locale,
                                      'notificationsSettings.action.save',
                                  )}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
