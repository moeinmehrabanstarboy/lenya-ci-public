import { Head, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { AlertTriangle, BellRing, Megaphone, Send, Users } from 'lucide-react';
import { type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type AnnouncementCategory = 'product' | 'workspace' | 'billing' | 'security';
type Announcement = {
    id: number;
    title: string;
    body: string;
    category: AnnouncementCategory;
    created_at: string;
    recipients_count: number;
    creator: { id: number; name: string } | null;
};
type Props = {
    announcementHistory: {
        data: Announcement[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    stats: { announcements: number; users: number };
    setupRequired: boolean;
};

export default function AdminAnnouncementsIndex({
    announcementHistory,
    stats,
    setupRequired,
}: Props) {
    const form = useForm({
        title: '',
        body: '',
        category: 'product' as AnnouncementCategory,
    });
    const categoryLabels: Record<AnnouncementCategory, string> = {
        product: 'محصول و به‌روزرسانی‌ها',
        workspace: 'فعالیت فضای کاری',
        billing: 'اشتراک و پرداخت',
        security: 'امنیت حساب (همیشه برای همه ارسال می‌شود)',
    };
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/admin/growth/announcements', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title="مدیریت اعلانات" />
            <div className="mx-auto max-w-6xl space-y-6" dir="rtl">
                {setupRequired && (
                    <div
                        role="alert"
                        className="flex items-start gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm leading-7"
                    >
                        <AlertTriangle className="mt-1 size-5 shrink-0 text-amber-600" />
                        <div>
                            <strong className="block">
                                پایگاه داده اعلان‌ها هنوز آماده نیست
                            </strong>
                            <span>
                                برای فعال‌شدن این بخش، در پوشه پروژه دستور{' '}
                            </span>
                            <code
                                dir="ltr"
                                className="rounded bg-background px-2 py-1"
                            >
                                php artisan migrate
                            </code>
                            <span>
                                {' '}
                                را اجرا کنید؛ سپس صفحه را تازه‌سازی کنید.
                            </span>
                        </div>
                    </div>
                )}
                <PageContextHeader
                    title={<>مدیریت اعلانات</>}
                    description={
                        <>ارسال اطلاعیه متنی به صندوق اعلانات همه کاربران.</>
                    }
                    eyebrow={<>PLATFORM COMMUNICATION</>}
                >
                    <div className="rounded-[1.7rem] border bg-card p-6 shadow-sm sm:p-8">
                        <div className="flex items-center gap-3">
                            <span className="flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                <Megaphone className="size-6" />
                            </span>
                        </div>
                        <div className="mt-6 grid gap-3 sm:grid-cols-2">
                            <Card>
                                <CardContent className="flex items-center gap-3 p-4">
                                    <Users className="size-5 text-primary" />
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            دریافت‌کنندگان هر اعلان
                                        </p>
                                        <p className="text-xl font-black">
                                            {stats.users.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="flex items-center gap-3 p-4">
                                    <BellRing className="size-5 text-primary" />
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            اعلان‌های ارسال‌شده
                                        </p>
                                        <p className="text-xl font-black">
                                            {stats.announcements.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </p>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </PageContextHeader>
                <Card>
                    <CardHeader>
                        <CardTitle>ارسال اعلان جدید</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label
                                    htmlFor="announcement-title"
                                    className="mb-2 block text-sm font-bold"
                                >
                                    عنوان اعلان
                                </label>
                                <input
                                    id="announcement-title"
                                    value={form.data.title}
                                    onChange={(event) =>
                                        form.setData(
                                            'title',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={180}
                                    required
                                    className="h-12 w-full rounded-xl border bg-background px-4 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15"
                                    placeholder="مثلاً: به‌روزرسانی جدید لنیا"
                                />
                                {form.errors.title && (
                                    <p className="mt-1 text-xs text-destructive">
                                        {form.errors.title}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label
                                    htmlFor="announcement-category"
                                    className="mb-2 block text-sm font-bold"
                                >
                                    دسته‌بندی اعلان
                                </label>
                                <select
                                    id="announcement-category"
                                    value={form.data.category}
                                    onChange={(event) =>
                                        form.setData(
                                            'category',
                                            event.target
                                                .value as AnnouncementCategory,
                                        )
                                    }
                                    className="h-12 w-full rounded-xl border bg-background px-4 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/15"
                                >
                                    {(
                                        [
                                            'product',
                                            'workspace',
                                            'billing',
                                            'security',
                                        ] as const
                                    ).map((category) => (
                                        <option key={category} value={category}>
                                            {categoryLabels[category]}
                                        </option>
                                    ))}
                                </select>
                                {form.errors.category && (
                                    <p className="mt-1 text-xs text-destructive">
                                        {form.errors.category}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label
                                    htmlFor="announcement-body"
                                    className="mb-2 block text-sm font-bold"
                                >
                                    متن اعلان
                                </label>
                                <textarea
                                    id="announcement-body"
                                    value={form.data.body}
                                    onChange={(event) =>
                                        form.setData('body', event.target.value)
                                    }
                                    maxLength={5000}
                                    required
                                    rows={5}
                                    className="w-full resize-y rounded-xl border bg-background p-4 text-sm leading-7 outline-none focus:border-primary focus:ring-2 focus:ring-primary/15"
                                    placeholder="متن اطلاعیه را بنویس..."
                                />
                                <div className="mt-1 flex justify-between text-xs text-muted-foreground">
                                    <span>{form.errors.body ?? ''}</span>
                                    <span>
                                        {form.data.body.length.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        / ۵۰۰۰
                                    </span>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-muted/60 p-3 text-xs text-muted-foreground">
                                <span>
                                    ارسال بر اساس ترجیحات هر حساب انجام می‌شود؛
                                    اعلان‌های امنیتی همیشه به همه کاربران تحویل
                                    می‌شوند.
                                </span>
                                <Button
                                    type="submit"
                                    disabled={
                                        setupRequired ||
                                        form.processing ||
                                        form.data.title.trim().length < 3 ||
                                        form.data.body.trim().length < 5
                                    }
                                    className="gap-2"
                                >
                                    <Send className="size-4" />
                                    {form.processing
                                        ? 'در حال ارسال...'
                                        : 'ارسال به همه کاربران'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-black">سوابق ارسال</h2>
                        <span className="text-xs text-muted-foreground">
                            {announcementHistory.total.toLocaleString('fa-IR')}{' '}
                            مورد
                        </span>
                    </div>
                    {announcementHistory.data.map((item) => (
                        <article
                            key={item.id}
                            className="rounded-2xl border bg-card p-4 sm:p-5"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h3 className="font-extrabold">
                                            {item.title}
                                        </h3>
                                        <span className="rounded-full bg-muted px-2.5 py-1 text-[0.7rem] font-semibold text-muted-foreground">
                                            {categoryLabels[item.category]}
                                        </span>
                                    </div>
                                    <p className="mt-2 text-sm leading-7 whitespace-pre-wrap text-muted-foreground">
                                        {item.body}
                                    </p>
                                </div>
                                <span className="shrink-0 rounded-full bg-primary/10 px-3 py-1 text-xs font-bold text-primary">
                                    {item.recipients_count.toLocaleString(
                                        'fa-IR',
                                    )}{' '}
                                    دریافت‌کننده
                                </span>
                            </div>
                            <div className="mt-3 flex flex-wrap gap-3 border-t pt-3 text-xs text-muted-foreground">
                                <time dateTime={item.created_at}>
                                    {new Date(item.created_at).toLocaleString(
                                        'fa-IR',
                                    )}
                                </time>
                                <span>
                                    ارسال‌کننده: {item.creator?.name ?? 'مدیر'}
                                </span>
                            </div>
                        </article>
                    ))}
                    {announcementHistory.links.length > 3 && (
                        <nav className="flex justify-center gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={!announcementHistory.links[0]?.url}
                                onClick={() =>
                                    announcementHistory.links[0]?.url &&
                                    router.visit(
                                        announcementHistory.links[0].url,
                                    )
                                }
                            >
                                قبلی
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={
                                    !announcementHistory.links.at(-1)?.url
                                }
                                onClick={() =>
                                    announcementHistory.links.at(-1)?.url &&
                                    router.visit(
                                        announcementHistory.links.at(-1)!.url!,
                                    )
                                }
                            >
                                بعدی
                            </Button>
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}
