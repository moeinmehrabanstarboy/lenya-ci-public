import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';
import { normalizeLocale, translate, type LenyaLocale } from '@/lib/locale';

const options: { value: LenyaLocale; label: string }[] = [
    { value: 'fa', label: 'فارسی' },
    { value: 'en', label: 'English' },
    { value: 'zh', label: '中文' },
    { value: 'fr', label: 'Français' },
    { value: 'ru', label: 'Русский' },
];

type LocalePageProps = {
    locale?: string;
};

export default function AppearanceLanguageSelector() {
    const { props } = usePage<LocalePageProps>();
    const locale = normalizeLocale(props.locale);
    const [saving, setSaving] = useState(false);
    const [status, setStatus] = useState<'failed' | null>(null);

    const changeLocale = async (value: string): Promise<void> => {
        if (
            saving ||
            value === locale ||
            !options.some((item) => item.value === value)
        ) {
            return;
        }

        const csrfToken = document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content');

        if (!csrfToken) {
            setStatus('failed');
            return;
        }

        setSaving(true);
        setStatus(null);

        try {
            const response = await window.fetch(
                '/settings/preferences/locale',
                {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ locale: value }),
                },
            );

            if (!response.ok) {
                throw new Error('Locale preference update failed.');
            }

            await markOnboardingStepCompleted('appearance');
            window.location.reload();
        } catch {
            setStatus('failed');
            setSaving(false);
        }
    };

    return (
        <section
            className="lenya-palette-section"
            aria-labelledby="lenya-language-title"
            data-lenya-tour-target="appearance-language"
            dir={locale === 'fa' ? 'rtl' : 'ltr'}
        >
            <header className="lenya-palette-heading">
                <div>
                    <h2
                        id="lenya-language-title"
                        className="flex items-center gap-2"
                    >
                        <Languages className="size-4" aria-hidden="true" />
                        {translate(locale, 'language.title')}
                    </h2>
                    <p>{translate(locale, 'language.description')}</p>
                </div>
            </header>

            <div className="grid gap-2">
                <label
                    htmlFor="lenya-interface-language"
                    className="text-sm font-medium"
                >
                    {translate(locale, 'language.label')}
                </label>
                <select
                    id="lenya-interface-language"
                    value={locale}
                    disabled={saving}
                    onChange={(event) => void changeLocale(event.target.value)}
                    className="min-h-11 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60 sm:max-w-sm"
                >
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            </div>

            <p
                className="min-h-5 text-sm text-muted-foreground"
                role="status"
                aria-live="polite"
            >
                {saving
                    ? translate(locale, 'language.saving')
                    : status === 'failed'
                      ? translate(locale, 'language.failed')
                      : ''}
            </p>
        </section>
    );
}
