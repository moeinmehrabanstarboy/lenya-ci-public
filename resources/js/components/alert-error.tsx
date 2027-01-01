import { AlertCircleIcon } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import { normalizeLocale, translate } from '@/lib/locale';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

export default function AlertError({
    errors,
    title,
}: {
    errors: string[];
    title?: string;
}) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);

    return (
        <Alert variant="destructive">
            <AlertCircleIcon />
            <AlertTitle>{title || translate(locale, 'common.error.title')}</AlertTitle>
            <AlertDescription>
                <ul className="list-inside list-disc text-sm">
                    {Array.from(new Set(errors)).map((error, index) => (
                        <li key={index}>{error}</li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
