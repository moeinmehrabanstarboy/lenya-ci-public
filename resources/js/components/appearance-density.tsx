import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';

import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type Density = 'comfortable' | 'compact';

type AppearanceDensityPageProps = {
    locale?: string;
    uxPreferences?: {
        density?: Density;
    };
};

export default function AppearanceDensity() {
    const { props } = usePage<AppearanceDensityPageProps>();
    const locale = normalizeLocale(props.locale);
    const initialDensity: Density =
        props.uxPreferences?.density === 'compact' ? 'compact' : 'comfortable';
    const [density, setDensity] = useState<Density>(initialDensity);
    const [isSaving, setIsSaving] = useState(false);
    const [syncStatus, setSyncStatus] = useState<'saved' | 'failed' | null>(
        null,
    );

    const options: {
        value: Density;
        label: string;
        description: string;
    }[] = [
        {
            value: 'comfortable',
            label: translate(locale, 'appearance.densityComfortable'),
            description: translate(locale, 'appearance.densityComfortableDescription'),
        },
        {
            value: 'compact',
            label: translate(locale, 'appearance.densityCompact'),
            description: translate(locale, 'appearance.densityCompactDescription'),
        },
    ];

    const selectDensity = async (value: Density): Promise<void> => {
        if (value === density || isSaving) return;

        setIsSaving(true);
        setSyncStatus(null);

        try {
            const csrfToken = document
                .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.getAttribute('content');
            if (!csrfToken) throw new Error('Missing CSRF token');

            const response = await window.fetch('/settings/preferences/density', {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ density: value }),
            });

            if (!response.ok || response.redirected) {
                throw new Error('Density preference could not be saved');
            }

            const payload = (await response.json()) as {
                preferences?: { density?: unknown };
            };
            if (payload.preferences?.density !== value) {
                throw new Error('The saved preference did not match the selection');
            }

            setDensity(value);
            setSyncStatus('saved');
            void markOnboardingStepCompleted('appearance');
        } catch {
            setSyncStatus('failed');
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <section
            className="lenya-density-section"
            aria-labelledby="lenya-density-title"
            dir={localeDirection(locale)}
        >
            <header className="lenya-density-heading">
                <div>
                    <h2 id="lenya-density-title">
                        {translate(locale, 'appearance.densityTitle')}
                    </h2>
                    <p>{translate(locale, 'appearance.densityDescription')}</p>
                </div>
            </header>
            <div
                className="lenya-density-options"
                role="group"
                aria-label={translate(locale, 'appearance.densityLabel')}
                aria-busy={isSaving}
            >
                {options.map((option) => {
                    const selected = density === option.value;
                    return (
                        <button
                            key={option.value}
                            type="button"
                            className="lenya-density-option"
                            aria-pressed={selected}
                            disabled={isSaving}
                            onClick={() => void selectDensity(option.value)}
                        >
                            <span className="lenya-density-option-copy">
                                <strong>{option.label}</strong>
                                <span>{option.description}</span>
                            </span>
                            <span className="lenya-density-check" aria-hidden="true">
                                {selected && <Check className="size-4" />}
                            </span>
                        </button>
                    );
                })}
            </div>
            <p className="text-sm text-muted-foreground" role="status" aria-live="polite">
                {syncStatus === 'saved'
                    ? translate(locale, 'appearance.densitySaved')
                    : syncStatus === 'failed'
                      ? translate(locale, 'appearance.densityFailed')
                      : ''}
            </p>
        </section>
    );
}
