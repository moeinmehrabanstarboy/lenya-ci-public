import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <div className="lenya-app-logo-mark flex aspect-square size-8 items-center justify-center rounded-xl bg-sidebar-primary text-sidebar-primary-foreground">
                <AppLogoIcon
                    className="size-5 fill-current"
                    aria-hidden="true"
                />
            </div>
            <div className="lenya-app-logo-name me-1 grid flex-1 text-right text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}
