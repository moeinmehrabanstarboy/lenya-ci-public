import { Link } from '@inertiajs/react';
import { LayoutDashboard } from 'lucide-react';

import { Button } from '@/components/ui/button';

type VerticalHomeLinkProps = {
    href: string;
    label: string;
};

export function VerticalHomeLink({ href, label }: VerticalHomeLinkProps) {
    return (
        <Button type="button" size="sm" variant="outline" asChild>
            <Link href={href} className="gap-2">
                <LayoutDashboard className="size-4" aria-hidden="true" />
                <span>{label}</span>
            </Link>
        </Button>
    );
}
