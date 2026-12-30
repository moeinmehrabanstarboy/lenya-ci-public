import { Head, Link, router } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';

type DeletionRequest = {
    id: number;
    userId: number | null;
    userName: string | null;
    userEmail: string | null;
    status: string;
    requestedAt: string | null;
    reviewStartedAt: string | null;
    reviewedAt: string | null;
    reviewerName: string | null;
    reviewNote: string | null;
    events: {
        id: number;
        eventKey: string;
        fromStatus: string | null;
        toStatus: string;
        actorName: string | null;
        note: string | null;
        createdAt: string | null;
    }[];
};

type Props = {
    requests: {
        data: DeletionRequest[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

function statusLabel(status: string): string {
    return (
        (
            {
                pending: 'در انتظار بررسی',
                in_review: 'در حال بررسی',
                rejected: 'رد شده',
                cancelled: 'لغو شده',
                approved_for_manual_processing: 'تأیید برای رسیدگی دستی',
            } as Record<string, string>
        )[status] ?? status
    );
}

export default function AccountDeletionRequestsIndex({ requests }: Props) {
    function review(item: DeletionRequest, decision: string) {
        const note = window.prompt(
            'توضیح بررسی (حداکثر ۲۰۰۰ نویسه؛ بدون رمز یا اطلاعات حساس):',
        );
        if (note === null) return;
        if (decision !== 'in_review' && note.trim() === '') return;

        router.patch(
            '/admin/account-deletion-requests/' + item.id,
            {
                decision,
                review_note: note.trim(),
            },
            { preserveScroll: true },
        );
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'مدیریت کل لنیا', href: '/admin' },
                {
                    title: 'درخواست‌های بررسی حذف حساب',
                    href: '/admin/account-deletion-requests',
                },
            ]}
        >
            <Head title="درخواست‌های بررسی حذف حساب" />
            <main className="mx-auto w-full max-w-6xl space-y-6 p-4" dir="rtl">
                <PageContextHeader
                    title={<>درخواست‌های بررسی حذف حساب</>}
                    description={
                        <>
                            تأیید دستی به معنی حذف فوری نیست. پیش از هر
                            ناشناس‌سازی یا پاک‌سازی، مالکیت‌ها، سوابق مالی و
                            داده‌های مشترک باید جداگانه تعیین تکلیف شوند.
                        </>
                    }
                ></PageContextHeader>
                <div className="space-y-3">
                    {requests.data.map((item) => (
                        <section
                            key={item.id}
                            className="space-y-3 rounded-xl border p-4"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="font-medium">
                                        {item.userName ?? 'حساب در دسترس نیست'}
                                    </p>
                                    <p
                                        dir="ltr"
                                        className="text-sm text-muted-foreground"
                                    >
                                        {item.userEmail ?? '—'}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        شناسه درخواست: {item.id}
                                    </p>
                                </div>
                                <span className="rounded-full border px-3 py-1 text-xs">
                                    {statusLabel(item.status)}
                                </span>
                            </div>
                            {item.reviewNote && (
                                <p className="text-sm">{item.reviewNote}</p>
                            )}
                            {item.events.length > 0 && (
                                <ol className="space-y-2 border-r pr-3 text-xs text-muted-foreground">
                                    {item.events.map((event) => (
                                        <li
                                            key={event.id}
                                            className="space-y-1"
                                        >
                                            <p className="font-medium text-foreground">
                                                {statusLabel(event.toStatus)}
                                                {event.actorName
                                                    ? ' · ' + event.actorName
                                                    : ''}
                                            </p>
                                            {event.note && <p>{event.note}</p>}
                                            {event.createdAt && (
                                                <time
                                                    dateTime={event.createdAt}
                                                >
                                                    {new Date(
                                                        event.createdAt,
                                                    ).toLocaleString('fa-IR')}
                                                </time>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            )}
                            {item.status === 'pending' && (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            review(item, 'in_review')
                                        }
                                    >
                                        شروع بررسی
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => review(item, 'rejected')}
                                    >
                                        رد درخواست
                                    </Button>
                                </div>
                            )}
                            {item.status === 'in_review' && (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            review(
                                                item,
                                                'approved_for_manual_processing',
                                            )
                                        }
                                    >
                                        تأیید برای رسیدگی دستی
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => review(item, 'rejected')}
                                    >
                                        رد درخواست
                                    </Button>
                                </div>
                            )}
                        </section>
                    ))}
                    {requests.data.length === 0 && (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            درخواستی ثبت نشده است.
                        </p>
                    )}
                </div>
                {(requests.prev_page_url || requests.next_page_url) && (
                    <nav
                        aria-label="صفحه‌بندی درخواست‌ها"
                        className="flex items-center justify-between border-t pt-4 text-sm"
                    >
                        {requests.prev_page_url ? (
                            <Link
                                className="underline underline-offset-4"
                                href={requests.prev_page_url}
                            >
                                صفحه قبل
                            </Link>
                        ) : (
                            <span />
                        )}
                        <span className="text-muted-foreground">
                            صفحه {requests.current_page.toLocaleString('fa-IR')}{' '}
                            از {requests.last_page.toLocaleString('fa-IR')}
                        </span>
                        {requests.next_page_url ? (
                            <Link
                                className="underline underline-offset-4"
                                href={requests.next_page_url}
                            >
                                صفحه بعد
                            </Link>
                        ) : (
                            <span />
                        )}
                    </nav>
                )}
            </main>
        </AppLayout>
    );
}
