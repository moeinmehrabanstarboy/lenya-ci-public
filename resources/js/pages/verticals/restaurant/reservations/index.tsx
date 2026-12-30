import { Head, Link, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import type { FormDataConvertible } from '@inertiajs/core';

import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { useMemo, useState, type FormEvent } from 'react';
import {
    CalendarClock,
    Clock3,
    Plus,
    RefreshCw,
    Search,
    Users,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { normalizeLocale, translate } from '@/lib/locale';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Area = { id: number; name: string };
type DiningTable = {
    id: number;
    area_id: number;
    table_number: string;
    capacity: number;
    status: string;
    revision: number;
};
type ReservationEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    tableId: number | null;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type Reservation = {
    id: number;
    guest_name: string;
    contact: string | null;
    party_size: number;
    starts_at: string;
    ends_at: string;
    status: string;
    revision: number;
    source: string;
    table_id: number | null;
    area_id: number | null;
    area_name: string | null;
    table_number: string | null;
    events: ReservationEvent[];
};
type WaitlistEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type WaitlistEntry = {
    id: number;
    guest_name: string;
    contact: string | null;
    party_size: number;
    area_id: number | null;
    status: string;
    revision: number;
    joined_at: string;
    elapsed_seconds: number;
    area_name: string | null;
    events: WaitlistEvent[];
};
type PageProps = {
    locale?: string;
    workspace: { id: number; name: string; currency: string };
    branch: { id: number; name: string };
    timezone: string;
    canManage: boolean;
    areas: Area[];
    tables: DiningTable[];
    reservations: Reservation[];
    waitlistEntries: WaitlistEntry[];
    errors?: Record<string, string>;
    flash?: { status?: string };
};

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'restaurant-reservation-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);

const reservationStatus: Record<string, string> = {
    pending: 'در انتظار تخصیص میز',
    confirmed: 'تأییدشده',
    arrived: 'حاضر',
    seated: 'میز تحویل سفارش',
    cancelled: 'لغوشده',
    no_show: 'عدم حضور',
};
const waitlistStatus: Record<string, string> = {
    waiting: 'در صف',
    ready: 'آماده تخصیص میز',
    cancelled: 'لغوشده',
};
const sourceLabels: Record<string, string> = {
    direct: 'مستقیم',
    phone: 'تلفنی',
    walk_in: 'حضوری',
    online: 'آنلاین',
};

function formatDateTime(value: string, timezone: string): string {
    const normalized = value.includes('T') ? value : value.replace(' ', 'T');
    const date = new Date(
        normalized.endsWith('Z') ? normalized : normalized + 'Z',
    );
    if (Number.isNaN(date.getTime())) return value;
    return formatPersianDateTime(date.toISOString(), timezone);
}

function isPast(value: string): boolean {
    const normalized = value.includes('T') ? value : value.replace(' ', 'T');
    const date = new Date(
        normalized.endsWith('Z') ? normalized : normalized + 'Z',
    );
    return !Number.isNaN(date.getTime()) && date.getTime() <= Date.now();
}

export default function RestaurantReservations() {
    const props = usePage().props as unknown as PageProps;
    const locale = normalizeLocale(props.locale);
    const { workspace, branch, timezone } = props;
    const base =
        '/workspaces/' +
        workspace.id +
        '/branches/' +
        branch.id +
        '/restaurant';
    const [query, setQuery] = useState('');
    const [reservationFilter, setReservationFilter] = useState('all');
    const [waitlistFilter, setWaitlistFilter] = useState('all');
    const [notice, setNotice] = useState('');
    const [busy, setBusy] = useState(false);

    const [guestName, setGuestName] = useState('');
    const [contact, setContact] = useState('');
    const [partySize, setPartySize] = useState('2');
    const [areaId, setAreaId] = useState('');
    const [date, setDate] = useState('');
    const [startTime, setStartTime] = useState('19:00');
    const [endTime, setEndTime] = useState('20:30');
    const [source, setSource] = useState('direct');

    const [tableAssignments, setTableAssignments] = useState<
        Record<number, string>
    >({});
    const [reservationReasons, setReservationReasons] = useState<
        Record<number, string>
    >({});
    const [waitlistName, setWaitlistName] = useState('');
    const [waitlistContact, setWaitlistContact] = useState('');
    const [waitlistPartySize, setWaitlistPartySize] = useState('2');
    const [waitlistAreaId, setWaitlistAreaId] = useState('');
    const [waitlistReasons, setWaitlistReasons] = useState<
        Record<number, string>
    >({});

    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const visibleReservations = useMemo(
        () =>
            props.reservations.filter(
                (item) =>
                    (reservationFilter === 'all' ||
                        item.status === reservationFilter) &&
                    (!query.trim() ||
                        [
                            String(item.id),
                            item.guest_name,
                            item.contact ?? '',
                            item.area_name ?? '',
                            item.table_number ?? '',
                        ].some((value) =>
                            value
                                .toLocaleLowerCase()
                                .includes(query.trim().toLocaleLowerCase()),
                        )),
            ),
        [props.reservations, reservationFilter, query],
    );

    const visibleWaitlist = useMemo(
        () =>
            props.waitlistEntries.filter(
                (item) =>
                    (waitlistFilter === 'all' ||
                        item.status === waitlistFilter) &&
                    (!query.trim() ||
                        [
                            String(item.id),
                            item.guest_name,
                            item.contact ?? '',
                            item.area_name ?? '',
                        ].some((value) =>
                            value
                                .toLocaleLowerCase()
                                .includes(query.trim().toLocaleLowerCase()),
                        )),
            ),
        [props.waitlistEntries, waitlistFilter, query],
    );

    const reservationCounts = {
        pending: props.reservations.filter((item) => item.status === 'pending')
            .length,
        confirmed: props.reservations.filter(
            (item) => item.status === 'confirmed',
        ).length,
        arrived: props.reservations.filter((item) => item.status === 'arrived')
            .length,
        noShow: props.reservations.filter((item) => item.status === 'no_show')
            .length,
    };
    const waitlistCounts = {
        waiting: props.waitlistEntries.filter(
            (item) => item.status === 'waiting',
        ).length,
        ready: props.waitlistEntries.filter((item) => item.status === 'ready')
            .length,
    };

    function post(
        path: string,
        data: Record<string, FormDataConvertible>,
        success: string,
        reset?: () => void,
    ) {
        if (busy) return;
        setBusy(true);
        router.post(base + path, data, {
            preserveScroll: true,
            onSuccess: () => {
                setNotice(success);
                reset?.();
            },
            onError: () =>
                setNotice(
                    'عملیات انجام نشد؛ وضعیت منابع، دسترسی و خطاهای سرور را بررسی کنید.',
                ),
            onFinish: () => setBusy(false),
        });
    }

    function patch(
        path: string,
        data: Record<string, FormDataConvertible>,
        success: string,
        error: string,
    ) {
        if (busy) return;
        setBusy(true);
        router.patch(base + path, data, {
            preserveScroll: true,
            onSuccess: () => setNotice(success),
            onError: () => setNotice(error),
            onFinish: () => setBusy(false),
        });
    }

    function createReservation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!date || endTime <= startTime) {
            setNotice(
                'تاریخ را انتخاب کنید و زمان پایان را بعد از زمان شروع قرار دهید.',
            );
            return;
        }

        post(
            '/reservations',
            {
                guest_name: guestName,
                contact: contact || null,
                party_size: Number(partySize),
                area_id: areaId ? Number(areaId) : null,
                starts_at: date + ' ' + startTime + ':00',
                ends_at: date + ' ' + endTime + ':00',
                source,
                idempotency_key: requestKey(),
            },
            'درخواست رزرو در وضعیت انتظار ثبت شد؛ تخصیص میز پس از بررسی ظرفیت انجام می‌شود.',
            () => {
                setGuestName('');
                setContact('');
                setPartySize('2');
                setAreaId('');
                setDate('');
                setStartTime('19:00');
                setEndTime('20:30');
                setSource('direct');
            },
        );
    }

    function confirmReservation(reservation: Reservation) {
        const selectedTableId = tableAssignments[reservation.id] ?? '';
        if (!selectedTableId) {
            setNotice('برای تأیید رزرو، یک میز سازگار انتخاب کنید.');
            return;
        }
        post(
            '/reservations/' + reservation.id + '/confirm',
            {
                expected_revision: reservation.revision,
                table_id: Number(selectedTableId),
                idempotency_key: requestKey(),
            },
            'رزرو پس از کنترل ظرفیت و تعارض زمانی به میز متصل شد.',
        );
    }

    function transitionReservation(
        reservation: Reservation,
        nextStatus: 'arrived' | 'cancelled' | 'no_show',
    ) {
        const reason = reservationReasons[reservation.id] ?? '';
        if (['cancelled', 'no_show'].includes(nextStatus) && !reason.trim()) {
            setNotice('برای لغو یا ثبت عدم حضور، دلیل الزامی است.');
            return;
        }
        if (nextStatus === 'no_show' && !isPast(reservation.ends_at)) {
            setNotice('ثبت عدم حضور فقط پس از پایان بازه رزرو ممکن است.');
            return;
        }
        if (
            !window.confirm(
                nextStatus === 'arrived'
                    ? 'حضور مهمان «' + reservation.guest_name + '» ثبت شود؟'
                    : nextStatus === 'no_show'
                      ? 'عدم حضور مهمان ثبت شود؟'
                      : 'رزرو لغو شود؟ سابقه آن حفظ خواهد شد.',
            )
        )
            return;

        patch(
            '/reservations/' + reservation.id + '/status',
            {
                expected_revision: reservation.revision,
                next_status: nextStatus,
                reason,
                idempotency_key: requestKey(),
            },
            'وضعیت رزرو به‌روزرسانی شد و رویداد آن در تاریخچه ثبت شد.',
            'تغییر وضعیت رد شد؛ ممکن است بازه رزرو، سفارش مرتبط یا نسخه آن تغییر کرده باشد.',
        );
    }

    function createWaitlistEntry(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(
            '/waitlist',
            {
                guest_name: waitlistName,
                contact: waitlistContact || null,
                party_size: Number(waitlistPartySize),
                area_id: waitlistAreaId ? Number(waitlistAreaId) : null,
                idempotency_key: requestKey(),
            },
            'مهمان در انتهای صف انتظار همین شعبه ثبت شد.',
            () => {
                setWaitlistName('');
                setWaitlistContact('');
                setWaitlistPartySize('2');
                setWaitlistAreaId('');
            },
        );
    }

    function transitionWaitlist(
        entry: WaitlistEntry,
        nextStatus: 'ready' | 'cancelled',
    ) {
        const reason = waitlistReasons[entry.id] ?? '';
        if (nextStatus === 'cancelled' && !reason.trim()) {
            setNotice('برای لغو نوبت، دلیل الزامی است.');
            return;
        }
        patch(
            '/waitlist/' + entry.id + '/status',
            {
                expected_revision: entry.revision,
                next_status: nextStatus,
                reason,
                idempotency_key: requestKey(),
            },
            nextStatus === 'ready'
                ? 'نوبت برای تخصیص میز آماده شد؛ میز به‌صورت خودکار رزرو یا اشغال نشد.'
                : 'نوبت از صف لغو شد و سابقه آن حفظ شد.',
            'تغییر وضعیت صف انتظار رد شد؛ نسخه فعلی را تازه‌سازی کنید.',
        );
    }

    return (
        <>
            <Head
                title={'رزرو میز و صف انتظار | ' + workspace.name + ' | لنیا'}
            />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--restaurant mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>رزرو میز و صف انتظار</>}
                                    description={<>{workspace.name} · {branch.name} · منطقه زمانی{' '}
                                            {timezone}</>}
                                    backAction={<>
                <Link
                                            href={base}
                                            className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                        >
                                            بازگشت به عملیات رستوران
                                        </Link>
                </>}
                                    dataTourTarget="restaurant-reservations-overview"
                                    actions={<>
                <div>
                                        
                                        <div className="flex flex-wrap items-center gap-2">
                                            
                                            <Badge variant="outline">متصل به سرور</Badge>
                                        </div>
                                        
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => router.reload()}
                                    >
                                        <RefreshCw className="size-4" /> تازه‌سازی اطلاعات
                                    </Button>
                </>}
                                ></PageContextHeader>

                {notice && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {notice}
                    </p>
                )}
                {errors.length > 0 && (
                    <div
                        role="alert"
                        className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                    >
                        {errors.map((error, index) => (
                            <p key={index}>{error}</p>
                        ))}
                    </div>
                )}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                درخواست‌های بررسی‌نشده
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {reservationCounts.pending.toLocaleString(
                                    'fa-IR',
                                )}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                رزروهای تأییدشده
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {reservationCounts.confirmed.toLocaleString(
                                    'fa-IR',
                                )}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                مهمانان حاضر
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {reservationCounts.arrived.toLocaleString(
                                    'fa-IR',
                                )}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                نوبت‌های فعال صف
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {(
                                    waitlistCounts.waiting +
                                    waitlistCounts.ready
                                ).toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                <div className="rounded-xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                    همه تاریخ‌ها بر اساس منطقه زمانی سازمان نمایش داده می‌شوند.
                    درخواست رزرو تا زمان انتخاب میز در وضعیت انتظار است؛ سرور در
                    زمان تأیید ظرفیت و تعارض زمانی را دوباره بررسی می‌کند. آماده
                    شدن نوبت صف به معنی تخصیص یا اشغال میز نیست.
                </div>

                <section className="grid gap-4 xl:grid-cols-2">
                    <Card data-lenya-tour-target="restaurant-reservations-create">
                        <CardHeader>
                            <CardTitle>
                                <CalendarClock className="ml-2 inline size-5" />
                                درخواست رزرو جدید
                            </CardTitle>
                            <CardDescription>
                                میز و ظرفیت در مرحله تأیید نهایی بررسی و به رزرو
                                متصل می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <p
                                id="restaurant-reservation-create-guidance"
                                role="note"
                                className="mb-3 text-sm leading-6 text-muted-foreground"
                            >
                                {translate(
                                    locale,
                                    'restaurant.reservationCreateHint',
                                )}
                            </p>
                            <form
                                onSubmit={createReservation}
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <label className="grid gap-1 text-sm">
                                    نام مهمان
                                    <input
                                        required
                                        maxLength={180}
                                        value={guestName}
                                        onChange={(event) =>
                                            setGuestName(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    راه ارتباطی (اختیاری)
                                    <input
                                        maxLength={100}
                                        value={contact}
                                        onChange={(event) =>
                                            setContact(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    تعداد نفرات
                                    <input
                                        required
                                        type="number"
                                        min={1}
                                        max={100}
                                        value={partySize}
                                        onChange={(event) =>
                                            setPartySize(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    زون ترجیحی
                                    <select
                                        value={areaId}
                                        onChange={(event) =>
                                            setAreaId(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <option value="">بدون ترجیح</option>
                                        {props.areas.map((area) => (
                                            <option
                                                key={area.id}
                                                value={area.id}
                                            >
                                                {area.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="grid gap-1 text-sm">
                                    تاریخ رزرو
                                    <Input
                                        required
                                        type="date"
                                        value={date}
                                        onChange={(event) =>
                                            setDate(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    کانال دریافت درخواست
                                    <select
                                        value={source}
                                        onChange={(event) =>
                                            setSource(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <option value="direct">مستقیم</option>
                                        <option value="phone">تلفنی</option>
                                        <option value="walk_in">حضوری</option>
                                        <option value="online">آنلاین</option>
                                    </select>
                                </label>
                                <label className="grid gap-1 text-sm">
                                    ساعت شروع
                                    <Input
                                        required
                                        type="time"
                                        value={startTime}
                                        onChange={(event) =>
                                            setStartTime(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    ساعت پایان
                                    <Input
                                        required
                                        type="time"
                                        value={endTime}
                                        onChange={(event) =>
                                            setEndTime(event.target.value)
                                        }
                                        aria-describedby="restaurant-reservation-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <Button
                                    type="submit"
                                    disabled={busy || !props.canManage}
                                    className="sm:col-span-2"
                                >
                                    <Plus className="size-4" /> ثبت درخواست رزرو
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>
                                <Users className="ml-2 inline size-5" />
                                ورود به صف انتظار
                            </CardTitle>
                            <CardDescription>
                                جایگاه صف توسط سرور و زمان ورود تعیین می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <p
                                id="restaurant-waitlist-create-guidance"
                                role="note"
                                className="mb-3 text-sm leading-6 text-muted-foreground"
                            >
                                {translate(
                                    locale,
                                    'restaurant.waitlistCreateHint',
                                )}
                            </p>
                            <form
                                onSubmit={createWaitlistEntry}
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <label className="grid gap-1 text-sm">
                                    نام مهمان
                                    <input
                                        required
                                        maxLength={180}
                                        value={waitlistName}
                                        onChange={(event) =>
                                            setWaitlistName(event.target.value)
                                        }
                                        aria-describedby="restaurant-waitlist-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    راه ارتباطی (اختیاری)
                                    <input
                                        maxLength={100}
                                        value={waitlistContact}
                                        onChange={(event) =>
                                            setWaitlistContact(
                                                event.target.value,
                                            )
                                        }
                                        aria-describedby="restaurant-waitlist-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    تعداد نفرات
                                    <input
                                        required
                                        type="number"
                                        min={1}
                                        max={100}
                                        value={waitlistPartySize}
                                        onChange={(event) =>
                                            setWaitlistPartySize(
                                                event.target.value,
                                            )
                                        }
                                        aria-describedby="restaurant-waitlist-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    زون ترجیحی
                                    <select
                                        value={waitlistAreaId}
                                        onChange={(event) =>
                                            setWaitlistAreaId(
                                                event.target.value,
                                            )
                                        }
                                        aria-describedby="restaurant-waitlist-create-guidance"
                                        className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >
                                        <option value="">بدون ترجیح</option>
                                        {props.areas.map((area) => (
                                            <option
                                                key={area.id}
                                                value={area.id}
                                            >
                                                {area.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <Button
                                    type="submit"
                                    disabled={busy || !props.canManage}
                                    className="sm:col-span-2"
                                >
                                    <Plus className="size-4" /> افزودن به صف
                                    انتظار
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                </section>

                <Card data-lenya-tour-target="restaurant-reservations-list">
                    <CardHeader>
                        <CardTitle>فهرست رزروها</CardTitle>
                        <CardDescription>
                            تأیید میز، حضور مهمان و لغو/عدم حضور با ثبت رویداد و
                            کنترل نسخه انجام می‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative">
                            <Search className="absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                aria-label="جست‌وجوی رزرو"
                                value={query}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                                placeholder="کد، نام مهمان، تماس، سالن یا شماره میز"
                                className="h-11 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {[
                                ['all', 'همه'],
                                ['pending', 'در انتظار'],
                                ['confirmed', 'تأییدشده'],
                                ['arrived', 'حاضر'],
                                ['seated', 'میز تحویل سفارش'],
                                ['cancelled', 'لغوشده'],
                                ['no_show', 'عدم حضور'],
                            ].map(([value, label]) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={
                                        reservationFilter === value
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={reservationFilter === value}
                                    onClick={() => setReservationFilter(value)}
                                >
                                    {label}
                                </Button>
                            ))}
                        </div>
                        {visibleReservations.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                رزروی برای این فیلتر وجود ندارد.
                            </p>
                        ) : (
                            visibleReservations.map((reservation) => {
                                const possibleTables = props.tables.filter(
                                    (table) =>
                                        table.status === 'available' &&
                                        table.capacity >=
                                            reservation.party_size &&
                                        (reservation.area_id === null ||
                                            table.area_id ===
                                                reservation.area_id),
                                );
                                return (
                                    <article
                                        key={reservation.id}
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p
                                                    dir="ltr"
                                                    className="text-left text-sm font-semibold"
                                                >
                                                    #
                                                    {reservation.id.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                                </p>
                                                <h3 className="mt-1 font-semibold">
                                                    {reservation.guest_name}
                                                </h3>
                                                <p className="text-sm text-muted-foreground">
                                                    {reservation.contact ??
                                                        'بدون راه ارتباطی'}{' '}
                                                    · {reservation.party_size}{' '}
                                                    نفر ·{' '}
                                                    {reservation.area_name ??
                                                        'بدون ترجیح سالن'}
                                                </p>
                                                <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                    <Clock3 className="size-3.5" />
                                                    {formatDateTime(
                                                        reservation.starts_at,
                                                        timezone,
                                                    )}{' '}
                                                    تا{' '}
                                                    {formatDateTime(
                                                        reservation.ends_at,
                                                        timezone,
                                                    )}{' '}
                                                    ·{' '}
                                                    {sourceLabels[
                                                        reservation.source
                                                    ] ?? reservation.source}
                                                </p>
                                            </div>
                                            <div className="text-left">
                                                <Badge variant="outline">
                                                    {reservationStatus[
                                                        reservation.status
                                                    ] ?? reservation.status}
                                                </Badge>
                                                <p className="mt-2 text-xs text-muted-foreground">
                                                    نسخه {reservation.revision}
                                                </p>
                                                {reservation.table_number && (
                                                    <p className="mt-1 text-xs font-medium">
                                                        میز{' '}
                                                        {
                                                            reservation.table_number
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                        {reservation.status === 'pending' &&
                                            props.canManage && (
                                                <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                                                    <select
                                                        value={
                                                            tableAssignments[
                                                                reservation.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setTableAssignments(
                                                                (current) => ({
                                                                    ...current,
                                                                    [reservation.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className="h-11 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                    >
                                                        <option value="">
                                                            انتخاب میز سازگار
                                                        </option>
                                                        {possibleTables.map(
                                                            (table) => (
                                                                <option
                                                                    key={
                                                                        table.id
                                                                    }
                                                                    value={
                                                                        table.id
                                                                    }
                                                                >
                                                                    میز{' '}
                                                                    {
                                                                        table.table_number
                                                                    }{' '}
                                                                    · ظرفیت{' '}
                                                                    {
                                                                        table.capacity
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <Button
                                                        type="button"
                                                        disabled={
                                                            busy ||
                                                            possibleTables.length ===
                                                                0 ||
                                                            !tableAssignments[
                                                                reservation.id
                                                            ]
                                                        }
                                                        onClick={() =>
                                                            confirmReservation(
                                                                reservation,
                                                            )
                                                        }
                                                    >
                                                        تأیید و تخصیص میز
                                                    </Button>
                                                </div>
                                            )}
                                        {['confirmed', 'arrived'].includes(
                                            reservation.status,
                                        ) &&
                                            props.canManage && (
                                                <div className="flex flex-wrap items-end gap-2">
                                                    {reservation.status ===
                                                        'confirmed' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                transitionReservation(
                                                                    reservation,
                                                                    'arrived',
                                                                )
                                                            }
                                                        >
                                                            ثبت حضور
                                                        </Button>
                                                    )}
                                                    <div className="flex min-w-[15rem] flex-1 gap-2">
                                                        <input
                                                            maxLength={500}
                                                            value={
                                                                reservationReasons[
                                                                    reservation
                                                                        .id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setReservationReasons(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [reservation.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            placeholder="دلیل لغو یا عدم حضور"
                                                            className="h-9 min-w-0 flex-1 rounded-md border bg-background px-3 text-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                        />
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                busy ||
                                                                !(
                                                                    reservationReasons[
                                                                        reservation
                                                                            .id
                                                                    ] ?? ''
                                                                ).trim()
                                                            }
                                                            onClick={() =>
                                                                transitionReservation(
                                                                    reservation,
                                                                    'cancelled',
                                                                )
                                                            }
                                                        >
                                                            لغو رزرو
                                                        </Button>
                                                        {reservation.status ===
                                                            'confirmed' &&
                                                            isPast(
                                                                reservation.ends_at,
                                                            ) && (
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled={
                                                                        busy ||
                                                                        !(
                                                                            reservationReasons[
                                                                                reservation
                                                                                    .id
                                                                            ] ??
                                                                            ''
                                                                        ).trim()
                                                                    }
                                                                    onClick={() =>
                                                                        transitionReservation(
                                                                            reservation,
                                                                            'no_show',
                                                                        )
                                                                    }
                                                                >
                                                                    ثبت عدم حضور
                                                                </Button>
                                                            )}
                                                    </div>
                                                </div>
                                            )}
                                        {reservation.events?.length > 0 && (
                                            <details className="rounded-lg bg-muted/30 p-3 text-xs">
                                                <summary className="cursor-pointer font-medium">
                                                    تاریخچه رزرو (
                                                    {reservation.events.length})
                                                </summary>
                                                <ol className="mt-2 space-y-1 border-r pr-3">
                                                    {reservation.events.map(
                                                        (event) => (
                                                            <li key={event.id}>
                                                                <p>
                                                                    {reservationStatus[
                                                                        event
                                                                            .toStatus
                                                                    ] ??
                                                                        event.toStatus}{' '}
                                                                    ·{' '}
                                                                    {formatDateTime(
                                                                        event.occurredAt,
                                                                        timezone,
                                                                    )}{' '}
                                                                    ·{' '}
                                                                    {event.actorName ??
                                                                        'کاربر'}
                                                                </p>
                                                                {event.tableId && (
                                                                    <p className="text-muted-foreground">
                                                                        میز #
                                                                        {
                                                                            event.tableId
                                                                        }
                                                                    </p>
                                                                )}
                                                                {event.reason && (
                                                                    <p className="text-muted-foreground">
                                                                        دلیل:{' '}
                                                                        {
                                                                            event.reason
                                                                        }
                                                                    </p>
                                                                )}
                                                            </li>
                                                        ),
                                                    )}
                                                </ol>
                                            </details>
                                        )}
                                    </article>
                                );
                            })
                        )}
                    </CardContent>
                </Card>

                <Card data-lenya-tour-target="restaurant-reservations-waitlist">
                    <CardHeader>
                        <CardTitle>صف انتظار و پیگیری نوبت‌ها</CardTitle>
                        <CardDescription>
                            آماده‌سازی نوبت، تخصیص میز را انجام نمی‌دهد و صف را
                            به‌صورت خودکار به سفارش تبدیل نمی‌کند.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="flex flex-wrap gap-2">
                            {[
                                ['all', 'همه'],
                                ['waiting', 'در صف'],
                                ['ready', 'آماده تخصیص'],
                                ['cancelled', 'لغوشده'],
                            ].map(([value, label]) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={
                                        waitlistFilter === value
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={waitlistFilter === value}
                                    onClick={() => setWaitlistFilter(value)}
                                >
                                    {label}
                                </Button>
                            ))}
                        </div>
                        {visibleWaitlist.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                نوبتی در صف انتظار نیست.
                            </p>
                        ) : (
                            visibleWaitlist.map((entry) => (
                                <article
                                    key={entry.id}
                                    className="space-y-2 rounded-lg border p-3"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="font-semibold">
                                                {entry.guest_name} ·{' '}
                                                {entry.party_size} نفر
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {entry.contact ??
                                                    'بدون راه ارتباطی'}{' '}
                                                ·{' '}
                                                {entry.area_name ??
                                                    'بدون ترجیح سالن'}{' '}
                                                · ورود به صف{' '}
                                                {formatDateTime(
                                                    entry.joined_at,
                                                    timezone,
                                                )}
                                            </p>
                                            <p className="mt-1 flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                                                مدت انتظار:{' '}
                                                <LiveElapsedTime
                                                    initialSeconds={
                                                        entry.elapsed_seconds
                                                    }
                                                    running={
                                                        entry.status ===
                                                            'waiting' ||
                                                        entry.status === 'ready'
                                                    }
                                                />
                                            </p>
                                        </div>
                                        <Badge variant="outline">
                                            {waitlistStatus[entry.status] ??
                                                entry.status}
                                        </Badge>
                                    </div>
                                    {props.canManage &&
                                        entry.status !== 'cancelled' && (
                                            <div className="flex flex-wrap items-end gap-2">
                                                {entry.status === 'waiting' && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            transitionWaitlist(
                                                                entry,
                                                                'ready',
                                                            )
                                                        }
                                                    >
                                                        آماده برای تخصیص میز
                                                    </Button>
                                                )}
                                                <div className="flex min-w-[14rem] flex-1 gap-2">
                                                    <input
                                                        maxLength={500}
                                                        value={
                                                            waitlistReasons[
                                                                entry.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setWaitlistReasons(
                                                                (current) => ({
                                                                    ...current,
                                                                    [entry.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        placeholder="دلیل لغو"
                                                        className="h-9 min-w-0 flex-1 rounded-md border bg-background px-3 text-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            busy ||
                                                            !(
                                                                waitlistReasons[
                                                                    entry.id
                                                                ] ?? ''
                                                            ).trim()
                                                        }
                                                        onClick={() =>
                                                            transitionWaitlist(
                                                                entry,
                                                                'cancelled',
                                                            )
                                                        }
                                                    >
                                                        لغو نوبت
                                                    </Button>
                                                </div>
                                            </div>
                                        )}
                                    {entry.events?.length > 0 && (
                                        <details className="rounded-md bg-muted/30 p-2 text-xs">
                                            <summary className="cursor-pointer">
                                                تاریخچه صف (
                                                {entry.events.length})
                                            </summary>
                                            <ol className="mt-2 space-y-1">
                                                {entry.events.map((event) => (
                                                    <li key={event.id}>
                                                        {waitlistStatus[
                                                            event.toStatus
                                                        ] ??
                                                            event.toStatus}{' '}
                                                        ·{' '}
                                                        {formatDateTime(
                                                            event.occurredAt,
                                                            timezone,
                                                        )}{' '}
                                                        ·{' '}
                                                        {event.actorName ??
                                                            'کاربر'}
                                                        {event.reason
                                                            ? ' · ' +
                                                              event.reason
                                                            : ''}
                                                    </li>
                                                ))}
                                            </ol>
                                        </details>
                                    )}
                                </article>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
