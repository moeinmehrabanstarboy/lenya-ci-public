import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;

    return (
        <div
            dir="rtl"
            className="lenya-auth-shell lenya-auth-split-shell relative grid min-h-svh flex-col items-center justify-center px-8 sm:px-0 lg:max-w-none lg:grid-cols-2 lg:px-0"
        >
            <div className="lenya-auth-split-aside relative hidden h-full min-h-svh flex-col p-10 lg:flex">
                <div className="lenya-auth-split-orbit absolute inset-0" />
                <Link
                    href={home()}
                    aria-label="بازگشت به صفحه اصلی لنیا"
                    className="lenya-auth-brand relative z-20 justify-start text-lg font-medium"
                >
                    <AppLogoIcon className="lenya-auth-split-logo mr-2 size-8 fill-current" />
                    {name}
                </Link>
            </div>
            <div className="lenya-auth-split-content w-full lg:p-8">
                <div className="lenya-auth-split-panel mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[350px]">
                    <Link
                        href={home()}
                        aria-label="بازگشت به صفحه اصلی لنیا"
                        className="lenya-auth-brand relative z-20 justify-center lg:hidden"
                    >
                        <AppLogoIcon className="lenya-auth-split-logo h-10 fill-current sm:h-12" />
                    </Link>
                    <div className="lenya-auth-heading lenya-auth-split-heading flex flex-col items-start gap-2 text-right sm:items-center sm:text-center">
                        <h1 className="text-xl font-medium">{title}</h1>
                        <p className="text-sm text-balance text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
