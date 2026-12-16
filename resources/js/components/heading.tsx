import { cn } from '@/lib/utils';

export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header
            className={cn(
                'lenya-section-heading',
                variant === 'small' ? 'is-small' : 'mb-8 space-y-0.5',
            )}
        >
            <h2
                className={
                    variant === 'small'
                        ? 'lenya-section-heading-title mb-0.5 text-base font-medium'
                        : 'lenya-section-heading-title text-xl font-semibold tracking-tight'
                }
            >
                {title}
            </h2>
            {description && (
                <p className="lenya-section-heading-description text-sm text-muted-foreground">
                    {description}
                </p>
            )}
        </header>
    );
}
