import type { ReactNode } from 'react';

type Props = {
    title: string;
    description?: string;
    children: ReactNode;
};

export default function OrganizationSection({ title, description, children }: Props) {
    return (
        <section className="workspace-onboarding-section space-y-5 rounded-xl border bg-card p-4 sm:p-6">
            <div>
                <h2 className="font-semibold">{title}</h2>
                {description && <p className="mt-1 text-sm leading-6 text-muted-foreground">{description}</p>}
            </div>
            {children}
        </section>
    );
}
