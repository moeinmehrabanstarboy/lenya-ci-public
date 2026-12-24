import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useLenyaPalette, type LenyaPalette } from '@/hooks/use-lenya-palette';
import { normalizeLocale, translate } from '@/lib/locale';
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';

type LocaleProps = {
    locale?: string;
};

export default function AppearancePalette() {
    const { props } = usePage<LocaleProps>();
    const locale = normalizeLocale(props.locale);
    const { palette, updatePalette } = useLenyaPalette();
    const [isSaving, setIsSaving] = useState(false);
    const [syncStatus, setSyncStatus] = useState<'saved' | 'local' | null>(
        null,
    );

    const options: {
        value: LenyaPalette;
        label: string;
        description: string;
    }[] = [
        {
            value: 'default',
            label: translate(locale, 'palette.default'),
            description: translate(locale, 'palette.defaultDescription'),
        },
        {
            value: 'orange',
            label: translate(locale, 'palette.orange'),
            description: translate(locale, 'palette.orangeDescription'),
        },
        {
            value: 'blue',
            label: translate(locale, 'palette.blue'),
            description: translate(locale, 'palette.blueDescription'),
        },
        {
            value: 'green',
            label: translate(locale, 'palette.green'),
            description: translate(locale, 'palette.greenDescription'),
        },
        {
            value: 'red',
            label: translate(locale, 'palette.red'),
            description: translate(locale, 'palette.redDescription'),
        },
    ];

    const selectPalette = async (value: LenyaPalette): Promise<void> => {
        if (value === palette || isSaving) {
            return;
        }

        setIsSaving(true);
        setSyncStatus(null);

        const saved = await updatePalette(value);

        setSyncStatus(saved ? 'saved' : 'local');
        if (saved) {
            void markOnboardingStepCompleted('appearance');
        }
        setIsSaving(false);
    };

    return (
        <section
            className="lenya-palette-section"
            aria-labelledby="lenya-palette-title"
            data-lenya-tour-target="appearance-palette"
            dir={locale === 'fa' ? 'rtl' : 'ltr'}
        >
            <header className="lenya-palette-heading">
                <div>
                    <h2 id="lenya-palette-title">
                        {translate(locale, 'palette.title')}
                    </h2>
                    <p>{translate(locale, 'palette.description')}</p>
                </div>
            </header>

            <div
                className="lenya-palette-options"
                role="group"
                aria-label={translate(locale, 'palette.label')}
                aria-busy={isSaving}
            >
                {options.map((option) => {
                    const selected = palette === option.value;

                    return (
                        <button
                            key={option.value}
                            type="button"
                            className="lenya-palette-option"
                            data-palette={option.value}
                            aria-label={`${translate(locale, 'palette.select')}: ${option.label}`}
                            aria-pressed={selected}
                            disabled={isSaving}
                            onClick={() => void selectPalette(option.value)}
                        >
                            <span
                                className="lenya-palette-swatch"
                                data-palette={option.value}
                                aria-hidden="true"
                            />
                            <span className="lenya-palette-option-copy">
                                <strong>{option.label}</strong>
                                <span>{option.description}</span>
                            </span>
                            <span
                                className="lenya-palette-check"
                                aria-hidden="true"
                            >
                                {selected && <Check className="size-4" />}
                            </span>
                        </button>
                    );
                })}
            </div>

            <p
                className="text-sm text-muted-foreground"
                role="status"
                aria-live="polite"
            >
                {syncStatus === 'saved'
                    ? translate(locale, 'palette.saved')
                    : syncStatus === 'local'
                      ? translate(locale, 'palette.local')
                      : ''}
            </p>
        </section>
    );
}
