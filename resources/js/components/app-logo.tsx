import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div aria-hidden="true">
                <div className="lenya-app-logo-mark flex aspect-square size-8 items-center justify-center rounded-xl bg-sidebar-primary text-sidebar-primary-foreground">
                    <AppLogoIcon className="size-5 fill-current" />
                </div>
                <div className="lenya-app-logo-name me-1 grid text-right">
                    <span className="lenya-app-logo-title">LENYA</span>
                    <span className="lenya-app-logo-subtitle">
                        WORKSPACE OS
                    </span>
                </div>
            </div>
            <span className="sr-only">LENYA WORKSPACE OS</span>
        </>
    );
}
