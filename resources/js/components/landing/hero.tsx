import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { register } from '@/routes';

export default function Hero({ canRegister }: { canRegister: boolean }) {
    return (
        <section className="landing-hero mx-auto max-w-6xl px-4 py-20 text-center md:py-32">
            <span className="landing-hero-eyebrow inline-block rounded-full border px-3 py-1 text-xs">
                نسخه جدید لنیا
            </span>

            <h1 className="landing-hero-title mx-auto mt-6 max-w-3xl text-4xl leading-tight font-bold md:text-6xl md:leading-tight">
                مدیریت کسب‌وکار و امور مالی، ساده‌تر و سریع‌تر
            </h1>

            <p className="landing-hero-description mx-auto mt-6 max-w-2xl text-lg leading-8">
                لنیا بستری یکپارچه برای مدیریت امور مالی شخصی و کسب‌وکارهاست؛ همه
                ابزارهای موردنیازت را در یک محیط منظم و ساده در اختیار داشته
                باش.
            </p>

            <div className="landing-hero-actions mt-10 flex flex-wrap justify-center gap-3">
                {canRegister && (
                    <Button asChild size="lg">
                        <Link href={register()}>
                            شروع رایگان
                            <ArrowLeft className="size-4" />
                        </Link>
                    </Button>
                )}

                <Button asChild size="lg" variant="outline">
                    <Link href="/pricing">مشاهده تعرفه‌ها</Link>
                </Button>

                <Button asChild size="lg" variant="ghost">
                    <a href="#features">مشاهده امکانات</a>
                </Button>
            </div>
        </section>
    );
}
