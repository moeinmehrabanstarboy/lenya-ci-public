import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeft, BookOpen, Sparkles } from 'lucide-react';

export default function PublicArticleLayout({
    children,
}: {
    children: ReactNode;
}) {
    return (
        <div
            dir="rtl"
            className="lenya-public-article-shell min-h-screen bg-background text-foreground"
        >
            <header className="lenya-public-article-header sticky top-0 z-30 border-b bg-background/85 backdrop-blur-xl">
                <div className="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                    <Link href="/" className="flex items-center gap-3">
                        <span className="grid size-10 place-items-center rounded-2xl bg-primary text-primary-foreground shadow-lg shadow-primary/20">
                            <Sparkles className="size-5" />
                        </span>
                        <span className="grid leading-tight">
                            <strong className="text-lg font-black tracking-tight">
                                LENYA
                            </strong>
                            <span className="text-[10px] font-bold tracking-[0.2em] text-muted-foreground">
                                IDEAS & STORIES
                            </span>
                        </span>
                    </Link>
                    <nav className="flex items-center gap-2 text-sm font-semibold">
                        <Link
                            href="/articles"
                            className="lenya-public-article-nav-link inline-flex items-center gap-2 rounded-full bg-muted px-4 py-2 transition hover:bg-primary/10 hover:text-primary"
                        >
                            <BookOpen className="size-4" />
                            مجله لنیا
                        </Link>
                        <Link
                            href="/login"
                            className="lenya-public-article-nav-link hidden items-center gap-2 rounded-full px-4 py-2 text-muted-foreground transition hover:text-foreground sm:inline-flex"
                        >
                            ورود به حساب
                            <ArrowLeft className="size-4" />
                        </Link>
                    </nav>
                </div>
            </header>
            {children}
            <footer className="lenya-public-article-footer mt-20 border-t">
                <div className="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                    <span>© لنیا — داستان‌ها، تجربه‌ها و ایده‌های تازه.</span>
                    <Link href="/articles" className="font-bold text-primary">
                        بازگشت به مجله
                    </Link>
                </div>
            </footer>
        </div>
    );
}
