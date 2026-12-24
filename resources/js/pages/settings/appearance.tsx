import { Head, usePage } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import AppearancePalette from '@/components/appearance-palette';
import AppearanceDensity from '@/components/appearance-density';
import AppearanceLanguageSelector from '@/components/appearance-language-selector';
import Heading from '@/components/heading';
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

            <h1 className="sr-only">{title}</h1>

            <div className="space-y-6" dir={localeDirection(locale)}>
                <Heading
                    variant="small"
                    title={title}
                    description={translate(locale, 'appearance.description')}
                />
                <AppearanceTabs
                    aria-label={translate(locale, 'appearance.displayMode')}
                />
                <AppearancePalette />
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
