import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { ArrowLeft, BookOpen, Home, Sparkles } from 'lucide-react';

const NAVIGATION_FEEDBACK_DELAY = 160;

export default function DocsLayout({ children }: { children: ReactNode }) {
    const { url } = usePage<{ url: string }>();
    const [isNavigating, setIsNavigating] = useState(false);
    const loadingTimer = useRef<number | null>(null);
    const routeKey = url.split(/[?#]/, 1)[0];

    useEffect(() => {
        const clearLoadingTimer = () => {
            if (loadingTimer.current !== null) {
                window.clearTimeout(loadingTimer.current);
                loadingTimer.current = null;
            }
        };

        const removeStartListener = router.on('start', (event) => {
            const { visit } = event.detail;

            if (
                visit.method !== 'get' ||
                !visit.url.pathname.startsWith('/docs')
            ) {
                return;
            }

            clearLoadingTimer();
            setIsNavigating(false);
            loadingTimer.current = window.setTimeout(() => {
                setIsNavigating(true);
                loadingTimer.current = null;
            }, NAVIGATION_FEEDBACK_DELAY);
        });

        const removeFinishListener = router.on('finish', (event) => {
            const { visit } = event.detail;

            if (
                visit.method !== 'get' ||
                !visit.url.pathname.startsWith('/docs')
            ) {
                return;
            }

            clearLoadingTimer();
            setIsNavigating(false);
        });

        return () => {
            removeStartListener();
            removeFinishListener();
            clearLoadingTimer();
        };
    }, []);

    return (
        <div className="lenya-docs" dir="rtl">
            <a className="lenya-docs-skip" href="#docs-main">
                رفتن به محتوای اصلی
            </a>
            <header className="lenya-docs-header">
                <div className="lenya-docs-header-inner">
                    <Link
                        href="/docs"
                        className="lenya-docs-brand"
                        aria-label="Lenya Docs - صفحه اصلی راهنما"
                    >
                        <span className="lenya-docs-brand-mark">
                            <BookOpen className="size-5" />
                        </span>
                        <span className="lenya-docs-brand-copy">
                            <strong>Lenya Docs</strong>
                            <small>مرکز راهنمای رسمی لنیا</small>
                        </span>
                    </Link>
                    <nav
                        className="lenya-docs-header-nav"
                        aria-label="ناوبری مستندات"
                    >
                        <Link href="/docs" className="lenya-docs-header-link">
                            <Sparkles className="size-4" /> مستندات
                        </Link>
                        <Link href="/" className="lenya-docs-header-link">
                            <Home className="size-4" /> صفحه اصلی لنیا
                        </Link>
                        <Link href="/login" className="lenya-docs-header-login">
                            ورود به حساب <ArrowLeft className="size-4" />
                        </Link>
                    </nav>
                </div>
                <div
                    className="lenya-docs-navigation-progress"
                    data-active={isNavigating}
                    aria-hidden="true"
                >
                    <span />
                </div>
                <div
                    className="lenya-docs-navigation-status"
                    data-active={isNavigating}
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                >
                    {isNavigating ? (
                        <>
                            <span aria-hidden="true" />
                            در حال آماده‌سازی راهنما…
                        </>
                    ) : null}
                </div>
            </header>
            <div className="lenya-docs-page-transition" key={routeKey}>
                {children}
            </div>
            <footer className="lenya-docs-footer">
                <div>
                    <strong>Lenya Docs</strong>
                    <span>
                        راهنمای محصول، مسیرهای عملی و پاسخ‌های قابل اتکا.
                    </span>
                </div>
                <Link href="/" className="lenya-docs-footer-link">
                    بازگشت به وب‌سایت لنیا
                </Link>
            </footer>
        </div>
    );
}
