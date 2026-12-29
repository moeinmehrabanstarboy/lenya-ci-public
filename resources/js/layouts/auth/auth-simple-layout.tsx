import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <main
            lang="fa"
            dir="rtl"
            className="lenya-auth-shell flex min-h-svh flex-col items-center justify-center"
        >
            <div className="lenya-auth-frame">
                <Link
                    href={home()}
                    aria-label="Lenya — بازگشت به صفحه اصلی لنیا"
                    className="lenya-auth-brand"
                >
                    <span className="lenya-auth-brand-mark">
                        <AppLogoIcon className="size-7 fill-current" />
                    </span>
                    <span className="text-lg font-bold tracking-tight">
                        Lenya
                    </span>
                </Link>

                <section
                    className="lenya-auth-panel"
                    aria-labelledby="lenya-auth-title"
                >
                    <header className="lenya-auth-heading">
                        <h1 id="lenya-auth-title">{title}</h1>
                        {description && <p>{description}</p>}
                    </header>
                    {children}
                </section>
            </div>
        </main>
    );
}
