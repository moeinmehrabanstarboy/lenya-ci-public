import { usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { normalizeLocale, translate } from '@/lib/locale';
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';
import { cn } from '@/lib/utils';

type LocaleProps = {
    locale?: string;
};

export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { props: pageProps } = usePage<LocaleProps>();
    const locale = normalizeLocale(pageProps.locale);
    const { appearance, updateAppearance } = useAppearance();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        {
            value: 'light',
            icon: Sun,
            label: translate(locale, 'appearance.light'),
        },
        {
            value: 'dark',
            icon: Moon,
            label: translate(locale, 'appearance.dark'),
        },
        {
            value: 'system',
            icon: Monitor,
            label: translate(locale, 'appearance.system'),
        },
    ];

    return (
        <div
            role="group"
            aria-label={translate(locale, 'appearance.displayMode')}
            data-lenya-tour-target="appearance-mode"
            className={cn(
                'lenya-appearance-tabs inline-flex flex-wrap gap-1 rounded-xl p-1',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    type="button"
                    aria-pressed={appearance === value}
                    onClick={() => {
                        if (appearance === value) return;
                        updateAppearance(value);
                        void markOnboardingStepCompleted('appearance');
                    }}
                    className={cn(
                        'lenya-appearance-tab flex min-h-11 items-center gap-2 rounded-lg px-3.5 py-1.5 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                        appearance === value
                            ? 'is-active'
                            : 'text-foreground hover:bg-muted',
                    )}
                >
                    <Icon className="size-4" aria-hidden="true" />
                    <span className="text-sm">{label}</span>
                </button>
            ))}
        </div>
    );
}
