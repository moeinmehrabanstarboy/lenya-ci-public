import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title="تنظیمات ظاهر" />

            <h1 className="sr-only">تنظیمات ظاهر</h1>

            <div className="space-y-6" dir="rtl">
                <Heading
                    variant="small"
                    title="تنظیمات ظاهر"
                    description="نحوه نمایش لنیا را در این حساب انتخاب کنید."
                />
                <AppearanceTabs aria-label="انتخاب حالت نمایش" />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'تنظیمات ظاهر',
            href: editAppearance(),
        },
    ],
};
