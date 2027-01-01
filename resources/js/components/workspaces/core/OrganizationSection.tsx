import type { ReactNode } from 'react';

type Props = {
    title: string;
    description?: string;
    tourTarget?: string;
    children: ReactNode;
};

export default function OrganizationSection({
    title,
    description,
    tourTarget,
    children,
}: Props) {
    return (
        <section
            data-lenya-tour-target={tourTarget}
            data-form-section="inline"
            className="workspace-onboarding-section min-w-0 border-b border-border/60 pb-6 last:border-b-0 last:pb-0"
        >
            <header className="mb-4 min-w-0 space-y-1.5">
                <h3 className="text-sm leading-6 font-semibold text-foreground sm:text-base">
                    {title}
                </h3>
                {description ? (
                    <p className="text-sm leading-6 text-muted-foreground">
                        {description}
                    </p>
                ) : null}
            </header>
            <div className="min-w-0">{children}</div>
        </section>
    );
}
