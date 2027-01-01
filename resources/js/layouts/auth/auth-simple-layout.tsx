import { Link, usePage } from '@inertiajs/react';
import { Activity, Layers3, ShieldCheck, Sparkles } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import DashboardMeshGradient, {
    DEFAULT_DASHBOARD_BACKGROUND,
    type DashboardBackgroundSettings,
} from '@/components/dashboard/mesh-gradient-background';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

type AuthPageProps = {
    dashboardBackground?: DashboardBackgroundSettings;
};

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const isCredentialEntry =
        title === 'ورود به حساب کاربری' || title === 'ساخت حساب کاربری';
    const { props } = usePage<AuthPageProps>();
    const dashboardBackground =
        props.dashboardBackground ?? DEFAULT_DASHBOARD_BACKGROUND;

    return (
        <main
            lang="fa"
            dir="rtl"
            className={`lenya-auth-shell lenya-auth-shell--immersive flex min-h-svh flex-col items-center justify-center${isCredentialEntry ? ' lenya-auth-shell--credentials' : ''}`}
        >
            {isCredentialEntry ? (
                <DashboardMeshGradient settings={dashboardBackground} />
            ) : null}
            <div className="lenya-auth-frame">
                <header className="lenya-auth-topbar">
                    <Link
                        href={home()}
                        aria-label="Lenya — بازگشت به صفحه اصلی لنیا"
                        className="lenya-auth-brand"
                    >
                        <span className="lenya-auth-brand-mark">
                            <AppLogoIcon className="size-7 fill-current" />
                        </span>
                        <span className="lenya-auth-brand-copy">
                            <strong>Lenya</strong>
                            <span>WORKSPACE OS</span>
                        </span>
                    </Link>

                    <span className="lenya-auth-context">
                        <ShieldCheck className="size-4" aria-hidden="true" />
                        فضای حساب کاربری لنیا
                    </span>
                </header>

                <div className="lenya-auth-grid">
                    <section
                        className={`lenya-auth-panel${isCredentialEntry ? ' lenya-auth-panel--credentials' : ''}`}
                        aria-labelledby="lenya-auth-title"
                    >
                        <header className="lenya-auth-heading">
                            <span className="lenya-auth-heading-kicker">
                                <span aria-hidden="true" />
                                خوش آمدی به لنیا
                            </span>
                            <h1 id="lenya-auth-title">{title}</h1>
                            {description && <p>{description}</p>}
                        </header>
                        {children}
                    </section>

                    <aside
                        className="lenya-auth-showcase"
                        aria-labelledby="lenya-auth-showcase-title"
                    >
                        <div className="lenya-auth-showcase-copy">
                            <span className="lenya-auth-showcase-kicker">
                                <Sparkles
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                LENYA WORKSPACE OS
                            </span>
                            <h2 id="lenya-auth-showcase-title">
                                فضای کاری‌ات،
                                <br />
                                <span>یکپارچه و روان.</span>
                            </h2>
                            <p>
                                از برنامه‌ریزی تا اجرا، ابزارها و جریان‌های کاری‌ات
                                را در یک محیط منسجم کنار هم داشته باش.
                            </p>
                        </div>

                        <div className="lenya-auth-visual" aria-hidden="true">
                            <span className="lenya-auth-visual-orbit lenya-auth-visual-orbit--one" />
                            <span className="lenya-auth-visual-orbit lenya-auth-visual-orbit--two" />

                            <div className="lenya-auth-window">
                                <div className="lenya-auth-window-bar">
                                    <span className="lenya-auth-window-dots">
                                        <i />
                                        <i />
                                        <i />
                                    </span>
                                    <span className="lenya-auth-window-caption">
                                        WORKSPACE OVERVIEW
                                    </span>
                                    <span className="lenya-auth-window-mark">
                                        <AppLogoIcon className="size-3.5 fill-current" />
                                    </span>
                                </div>

                                <div className="lenya-auth-preview-body">
                                    <div className="lenya-auth-preview-heading">
                                        <div>
                                            <span>نمای کلی</span>
                                            <strong>همه‌چیز در جریان است</strong>
                                        </div>
                                        <span className="lenya-auth-preview-live">
                                            <i />
                                            ACTIVE
                                        </span>
                                    </div>

                                    <div className="lenya-auth-preview-layout">
                                        <div className="lenya-auth-preview-main">
                                            <div className="lenya-auth-preview-main-head">
                                                <span>فضای کاری</span>
                                                <strong>مدیریت متمرکز</strong>
                                            </div>
                                            <div className="lenya-auth-preview-flow">
                                                <span />
                                                <i />
                                                <span />
                                                <i />
                                                <span />
                                            </div>
                                            <div className="lenya-auth-preview-bars">
                                                <i />
                                                <i />
                                                <i />
                                                <i />
                                                <i />
                                            </div>
                                        </div>

                                        <div className="lenya-auth-preview-side">
                                            <div className="lenya-auth-preview-mini">
                                                <span className="lenya-auth-preview-mini-icon">
                                                    <Layers3 className="size-4" />
                                                </span>
                                                <span>فضاهای کاری</span>
                                                <i />
                                            </div>
                                            <div className="lenya-auth-preview-mini">
                                                <span className="lenya-auth-preview-mini-icon lenya-auth-preview-mini-icon--blue">
                                                    <Activity className="size-4" />
                                                </span>
                                                <span>جریان فعالیت</span>
                                                <i />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="lenya-auth-float-card lenya-auth-float-card--top">
                                <span className="lenya-auth-float-icon">
                                    <Sparkles className="size-4" />
                                </span>
                                <span>
                                    <strong>همه ابزارها</strong>
                                    <small>در یک مسیر</small>
                                </span>
                                <i />
                            </div>

                            <div className="lenya-auth-float-card lenya-auth-float-card--bottom">
                                <span className="lenya-auth-float-icon lenya-auth-float-icon--blue">
                                    <ShieldCheck className="size-4" />
                                </span>
                                <span>
                                    <strong>کنترل شفاف</strong>
                                    <small>دسترسی متناسب با نقش</small>
                                </span>
                            </div>
                        </div>

                        <div className="lenya-auth-benefits">
                            <div className="lenya-auth-benefit">
                                <span className="lenya-auth-benefit-icon">
                                    <Layers3
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span>
                                    <strong>محیط یکپارچه</strong>
                                    <small>کارها در کنار هم</small>
                                </span>
                            </div>
                            <div className="lenya-auth-benefit">
                                <span className="lenya-auth-benefit-icon lenya-auth-benefit-icon--blue">
                                    <Activity
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span>
                                    <strong>جریان شفاف</strong>
                                    <small>دید روشن از فعالیت‌ها</small>
                                </span>
                            </div>
                        </div>

                        <p className="lenya-auth-showcase-footnote">
                            یک نقطه شروع؛ برای تمام مسیرهای کاری تو.
                        </p>
                    </aside>
                </div>
            </div>
        </main>
    );
}
