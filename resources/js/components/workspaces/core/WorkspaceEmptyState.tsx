import { Link } from '@inertiajs/react';
import { ArrowLeft, Building2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Props = {
    title: string;
    description: string;
    actionHref?: string;
    actionLabel?: string;
};

export default function WorkspaceEmptyState({
    title,
    description,
    actionHref,
    actionLabel,
}: Props) {
    return (
        <section
            aria-labelledby="workspace-empty-title"
            className="lenya-empty-state rounded-2xl border border-dashed bg-card px-5 py-12 text-center"
        >
            <div className="lenya-empty-state-icon mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                <Building2 aria-hidden="true" className="size-7" />
            </div>
            <h2
                id="workspace-empty-title"
                className="mt-4 text-lg font-semibold"
            >
                {title}
            </h2>
            <p className="mx-auto mt-2 max-w-xl text-sm leading-7 text-muted-foreground">
                {description}
            </p>
            {actionHref && actionLabel && (
                <Button asChild className="mt-5">
                    <Link href={actionHref}>
                        {actionLabel}
                        <ArrowLeft aria-hidden="true" className="mr-2 size-4" />
                    </Link>
                </Button>
            )}
        </section>
    );
}
