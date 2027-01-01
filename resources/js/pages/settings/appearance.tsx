import { Head, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import AppearanceTabs from '@/components/appearance-tabs';
import AppearancePalette from '@/components/appearance-palette';
import AppearanceDashboardBackground from '@/components/appearance-dashboard-background';
import AppearanceDensity from '@/components/appearance-density';
import AppearanceLanguageSelector from '@/components/appearance-language-selector';
import { normalizeLocale, localeDirection, translate } from '@/lib/locale';
import { edit as editAppearance } from '@/routes/appearance';

type LocaleProps = {
    locale?: string;
};

export default function Appearance() {
    const { props } = usePage<LocaleProps>();
    const locale = normalizeLocale(props.locale);
    const title = translate(locale, 'appearance.title');

    return (
        <>
            <Head title={title} />

            <PageContextHeader
                eyebrow={translate(locale, 'settings.layout.title')}
                title={title}
                description={translate(locale, 'appearance.description')}
            />

            <div className="space-y-6" dir={localeDirection(locale)}>
                <AppearanceTabs
                    aria-label={translate(locale, 'appearance.displayMode')}
                />
                <AppearancePalette />
                <AppearanceDashboardBackground />
                <AppearanceDensity />
                <AppearanceLanguageSelector />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'appearance.title',
            href: editAppearance(),
        },
    ],
};
