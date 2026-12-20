import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeft, BookOpen, Home, Sparkles } from 'lucide-react';

export default function DocsLayout({ children }: { children: ReactNode }) {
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
            </header>
            {children}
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
