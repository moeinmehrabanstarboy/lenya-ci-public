import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const links = [
    { href: '#features', label: 'امکانات' },
    { href: '/pricing', label: 'تعرفه‌ها' },
    { href: '#how', label: 'نحوه کار' },
    { href: '#faq', label: 'سوالات متداول' },
];

export default function Header({ canRegister }: { canRegister: boolean }) {
    const { auth } = usePage().props;
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    return (
        <header className="landing-site-header sticky top-0 z-50 border-b bg-background/80 backdrop-blur">
            <div className="landing-site-header-inner mx-auto flex h-16 max-w-6xl items-center justify-between px-4">
                <Link href="/" className="landing-site-brand text-xl font-bold">
                    لنیا
                </Link>

                <nav
                    aria-label="ناوبری اصلی"
                    className="landing-site-nav hidden gap-6 text-sm md:flex"
                >
                    {links.map((link) => (
                        <a
                            key={link.href}
                            href={link.href}
                            className="landing-site-nav-link transition-colors hover:text-foreground"
                        >
                            {link.label}
                        </a>
                    ))}
                </nav>

                <div className="landing-site-header-actions flex items-center gap-2">
                    <button
                        type="button"
                        className="landing-mobile-menu-trigger md:hidden"
                        aria-label={
                            mobileMenuOpen
                                ? 'بستن منوی ناوبری'
                                : 'بازکردن منوی ناوبری'
                        }
                        aria-expanded={mobileMenuOpen}
                        aria-controls="landing-mobile-nav"
                        onClick={() => setMobileMenuOpen((open) => !open)}
                    >
                        {mobileMenuOpen ? (
                            <X aria-hidden="true" />
                        ) : (
                            <Menu aria-hidden="true" />
                        )}
                    </button>
                    {auth.user ? (
                        <Button asChild size="sm">
                            <Link href={dashboard()}>داشبورد</Link>
                        </Button>
                    ) : (
                        <>
                            <Button asChild variant="ghost" size="sm">
                                <Link href={login()}>ورود</Link>
                            </Button>

                            {canRegister && (
                                <Button asChild size="sm">
                                    <Link href={register()}>ثبت‌نام</Link>
                                </Button>
                            )}
                        </>
                    )}
                </div>
            </div>
            <nav
                id="landing-mobile-nav"
                aria-label="ناوبری اصلی"
                className={`landing-mobile-nav md:hidden ${mobileMenuOpen ? 'is-open' : ''}`}
                hidden={!mobileMenuOpen}
                onKeyDown={(event) => {
                    if (event.key === 'Escape') {
                        setMobileMenuOpen(false);
                    }
                }}
            >
                {links.map((link) => (
                    <a
                        key={link.href}
                        href={link.href}
                        onClick={() => setMobileMenuOpen(false)}
                    >
                        {link.label}
                    </a>
                ))}
            </nav>
        </header>
    );
}
