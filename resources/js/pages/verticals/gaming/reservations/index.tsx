import { Head, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import type { FormDataConvertible } from '@inertiajs/core';
import { useMemo, useState, type FormEvent } from 'react';
import { CalendarClock, RefreshCw, Search, Users } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { VerticalHomeLink } from '@/components/verticals/vertical-home-link';
import { Input } from '@/components/ui/input';
import {
    formatPersianDateTime,
    getTehranTodayGregorianDate,
} from '@/lib/persian-calendar';
import { normalizeLocale, translate } from '@/lib/locale';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Station = {
    id: number;
    code: string;
    name: string;
    device_type: string;
    capacity: number;
    status: string;
};
type Tariff = {
    id: number;
    code: string;
    name: string;
    device_type: string;
    rate_amount: string;
    currency: string;
    billing_unit_minutes: number;
    minimum_units: number;
};
type ReservationEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    stationId: number | null;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type Reservation = {
    id: number;
    guest_name: string;
    contact: string | null;
    device_type: string;
    party_size: number;
    starts_at: string;
    ends_at: string;
    status: string;
    revision: number;
    preferred_station_id: number | null;
    station_id: number | null;
    station_code: string | null;
    station_name: string | null;
    events: ReservationEvent[];
};
type Props = {
    locale?: string;
    workspace: { id: number; name: string; currency: string };
    branch: { id: number; name: string };
    timezone: string;
    canManage: boolean;
    stations: Station[];
    tariffs: Tariff[];
    reservations: Reservation[];
    errors?: Record<string, string>;
};

const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'gaming-reservation-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);
const statusLabels: Record<string, string> = {
    pending: 'در انتظار تخصیص',
    confirmed: 'تأییدشده',
    arrived: 'حاضر',
    in_session: 'در حال نشست',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
    no_show: 'عدم حضور',
};
const deviceLabels: Record<string, string> = {
    pc: 'کامپیوتر',
    console: 'کنسول',
    simulator: 'شبیه‌ساز',
};
const localDate = () => getTehranTodayGregorianDate();
const instant = (value: string) => {
    const normalized = value.includes('T') ? value : value.replace(' ', 'T');
    return new Date(normalized.endsWith('Z') ? normalized : normalized + 'Z');
};
const formatTime = (value: string, timezone: string) => {
    const date = instant(value);
    return Number.isNaN(date.getTime())
        ? value
        : formatPersianDateTime(date.toISOString(), timezone);
};

export default function GamingReservations() {
    const props = usePage().props as unknown as Props;
    const locale = normalizeLocale(props.locale);
    const { workspace, branch, timezone } = props;
    const base =
        '/workspaces/' + workspace.id + '/branches/' + branch.id + '/gaming';
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState('all');
    const [guest, setGuest] = useState('');
    const [contact, setContact] = useState('');
    const [deviceType, setDeviceType] = useState('pc');
    const [partySize, setPartySize] = useState('1');
    const [date, setDate] = useState(localDate());
    const [time, setTime] = useState('19:00');
    const [duration, setDuration] = useState('60');
    const [preferredStation, setPreferredStation] = useState('');
    const [stationAssignments, setStationAssignments] = useState<
        Record<number, string>
    >({});
    const [sessionTariffs, setSessionTariffs] = useState<
        Record<number, string>
    >({});
    const [reasons, setReasons] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');

    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const rows = useMemo(
        () =>
            props.reservations.filter(
                (item) =>
                    (filter === 'all' || item.status === filter) &&
                    (!query.trim() ||
                        [
                            String(item.id),
                            item.guest_name,
                            item.contact ?? '',
                            item.station_name ?? '',
                            item.station_code ?? '',
                            item.device_type,
                        ].some((value) =>
                            value
                                .toLocaleLowerCase()
                                .includes(query.trim().toLocaleLowerCase()),
                        )),
            ),
        [props.reservations, filter, query],
    );

    const counts = {
        pending: props.reservations.filter((item) => item.status === 'pending')
            .length,
        confirmed: props.reservations.filter(
            (item) => item.status === 'confirmed',
        ).length,
        arrived: props.reservations.filter((item) => item.status === 'arrived')
            .length,
        active: props.reservations.filter(
            (item) => item.status === 'in_session',
        ).length,
    };

    function submit(
        path: string,
        data: Record<string, FormDataConvertible>,
        success: string,
        afterSuccess?: () => void,
    ) {
        if (busy) return;
        setBusy(true);
        router.post(base + path, data, {
            preserveScroll: true,
            onSuccess: () => {
                setNotice(success);
                afterSuccess?.();
            },
            onError: () =>
                setNotice(
                    'عملیات انجام نشد؛ وضعیت رزرو، ایستگاه و دسترسی را بررسی کنید.',
                ),
            onFinish: () => setBusy(false),
        });
    }

    function change(
        path: string,
        data: Record<string, FormDataConvertible>,
        success: string,
    ) {
        if (busy) return;
        setBusy(true);
        router.patch(base + path, data, {
            preserveScroll: true,
            onSuccess: () => setNotice(success),
            onError: () =>
                setNotice(
                    'تغییر ثبت نشد؛ احتمالاً نسخه یا وضعیت رزرو عوض شده است.',
                ),
            onFinish: () => setBusy(false),
        });
    }

    function createReservation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        submit(
            '/reservations',
            {
                guest_name: guest,
                contact: contact || null,
                device_type: deviceType,
                party_size: Number(partySize),
                duration_minutes: Number(duration),
                preferred_station_id: preferredStation
                    ? Number(preferredStation)
                    : null,
                starts_at: date + ' ' + time + ':00',
                idempotency_key: key(),
            },
            'درخواست رزرو در وضعیت انتظار ثبت شد.',
            () => {
                setGuest('');
                setContact('');
            },
        );
    }

    function confirm(reservation: Reservation) {
        const stationId = Number(
            stationAssignments[reservation.id] ??
                reservation.preferred_station_id ??
                0,
        );
        if (!stationId) {
            setNotice('برای تأیید رزرو، ایستگاه سازگار را انتخاب کنید.');
            return;
        }
        submit(
            '/reservations/' + reservation.id + '/confirm',
            {
                expected_revision: reservation.revision,
                station_id: stationId,
                idempotency_key: key(),
            },
            'رزرو تأیید شد و ایستگاه به آن اختصاص یافت.',
        );
    }

    function transition(
        reservation: Reservation,
        nextStatus: 'arrived' | 'cancelled' | 'no_show',
    ) {
        const reason = reasons[reservation.id] ?? '';
        if (
            (nextStatus === 'cancelled' || nextStatus === 'no_show') &&
            !reason.trim()
        ) {
            setNotice('برای لغو یا عدم حضور، دلیل الزامی است.');
            return;
        }
        if (
            nextStatus === 'no_show' &&
            instant(reservation.ends_at).getTime() > Date.now()
        ) {
            setNotice('عدم حضور فقط پس از پایان بازه رزرو قابل ثبت است.');
            return;
        }
        change(
            '/reservations/' + reservation.id + '/status',
            {
                expected_revision: reservation.revision,
                next_status: nextStatus,
                reason,
                idempotency_key: key(),
            },
            nextStatus === 'arrived'
                ? 'حضور مهمان ثبت شد.'
                : nextStatus === 'cancelled'
                  ? 'رزرو لغو شد و سابقه آن حفظ شد.'
                  : 'عدم حضور ثبت شد.',
        );
    }

    function startSession(reservation: Reservation) {
        const tariffId = Number(sessionTariffs[reservation.id] ?? 0);
        if (!reservation.station_id || !tariffId) {
            setNotice('برای شروع نشست، تعرفه سازگار را انتخاب کنید.');
            return;
        }
        submit(
            '/stations/' + reservation.station_id + '/sessions',
            {
                tariff_id: tariffId,
                reservation_id: reservation.id,
                idempotency_key: key(),
            },
            'نشست به رزرو متصل و آغاز شد.',
        );
    }

    return (
        <>
            <Head title={'رزروهای گیم‌نت | ' + workspace.name + ' | لنیا'} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--gaming mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>رزرو ایستگاه</>}
                    description={
                        <>
                            {workspace.name} · {branch.name} · منطقه زمانی{' '}
                            {timezone}
                        </>
                    }
                    dataTourTarget="gaming-reservations-overview"
                    actions={
                        <>
                            <div>
                                <VerticalHomeLink
                                    href={base}
                                    label="داشبورد گیم‌نت"
                                />
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="outline">
                                        متصل به سرور
                                    </Badge>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => router.reload()}
                            >
                                <RefreshCw className="size-4" /> تازه‌سازی
                            </Button>
                        </>
                    }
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
                                در انتظار
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.pending}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                تأییدشده
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.confirmed}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                حاضر
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.arrived}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                در حال نشست
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.active}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                <Card data-lenya-tour-target="gaming-reservations-create">
                    <CardHeader>
                        <CardTitle>
                            <CalendarClock className="ml-2 inline size-5" />
                            ثبت درخواست رزرو
                        </CardTitle>
                        <CardDescription>
                            رزرو ابتدا ثبت می‌شود؛ تأیید نهایی، قفل ایستگاه و
                            کنترل هم‌پوشانی در سرور انجام می‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <p
                            id="gaming-reservation-create-guidance"
                            role="note"
                            className="mb-3 text-sm leading-6 text-muted-foreground"
                        >
                            {translate(locale, 'gaming.reservationCreateHint')}
                        </p>
                        <form
                            onSubmit={createReservation}
                            className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                        >
                            <label className="grid gap-1 text-sm">
                                نام مهمان
                                <input
                                    required
                                    maxLength={180}
                                    value={guest}
                                    onChange={(event) =>
                                        setGuest(event.target.value)
                                    }
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                راه ارتباطی
                                <input
                                    maxLength={100}
                                    value={contact}
                                    onChange={(event) =>
                                        setContact(event.target.value)
                                    }
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                نوع دستگاه
                                <select
                                    value={deviceType}
                                    onChange={(event) => {
                                        setDeviceType(event.target.value);
                                        setPreferredStation('');
                                    }}
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    {Object.entries(deviceLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="grid gap-1 text-sm">
                                تعداد نفرات
                                <input
                                    required
                                    type="number"
                                    min={1}
                                    max={50}
                                    value={partySize}
                                    onChange={(event) =>
                                        setPartySize(event.target.value)
                                    }
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                تاریخ
                                <Input
                                    required
                                    type="date"
                                    min={localDate()}
                                    value={date}
                                    onChange={(event) =>
                                        setDate(event.target.value)
                                    }
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                ساعت
                                <Input
                                    required
                                    type="time"
                                    value={time}
                                    onChange={(event) =>
                                        setTime(event.target.value)
                                    }
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                مدت (دقیقه)
                                <input
                                    required
                                    type="number"
                                    min={1}
                                    max={1440}
                                    value={duration}
                                    onChange={(event) =>
                                        setDuration(event.target.value)
                                    }
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                ایستگاه ترجیحی (اختیاری)
                                <select
                                    value={preferredStation}
                                    onChange={(event) =>
                                        setPreferredStation(event.target.value)
                                    }
                                    aria-describedby="gaming-reservation-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <option value="">بدون ترجیح</option>
                                    {props.stations
                                        .filter(
                                            (station) =>
                                                station.device_type ===
                                                    deviceType &&
                                                station.capacity >=
                                                    Number(partySize),
                                        )
                                        .map((station) => (
                                            <option
                                                key={station.id}
                                                value={station.id}
                                            >
                                                {station.name} · ظرفیت{' '}
                                                {station.capacity}
                                            </option>
                                        ))}
                                </select>
                            </label>
                            <Button
                                type="submit"
                                disabled={busy || !props.canManage}
                                className="sm:col-span-2 xl:col-span-4"
                            >
                                <Users className="size-4" /> ثبت درخواست رزرو
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card data-lenya-tour-target="gaming-reservations-list">
                    <CardHeader>
                        <CardTitle>رزروها</CardTitle>
                        <CardDescription>
                            تأیید، حضور و اتصال به نشست از همین صفحه انجام
                            می‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="flex flex-wrap gap-2">
                            <div className="relative min-w-[15rem] flex-1">
                                <Search className="absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <input
                                    aria-label="جست‌وجوی رزروهای گیم‌نت"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="جست‌وجوی کد، مهمان یا ایستگاه"
                                    className="h-11 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </div>
                            <select
                                aria-label="فیلتر وضعیت رزروها"
                                value={filter}
                                onChange={(event) =>
                                    setFilter(event.target.value)
                                }
                                className="h-11 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <option value="all">همه وضعیت‌ها</option>
                                {Object.entries(statusLabels).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>
                        {rows.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                رزروی برای این فیلتر وجود ندارد.
                            </p>
                        ) : (
                            rows.map((reservation) => {
                                const available = props.stations.filter(
                                    (station) =>
                                        station.status === 'available' &&
                                        station.device_type ===
                                            reservation.device_type &&
                                        station.capacity >=
                                            reservation.party_size &&
                                        (!reservation.preferred_station_id ||
                                            station.id ===
                                                reservation.preferred_station_id),
                                );
                                const tariffs = props.tariffs.filter(
                                    (tariff) =>
                                        tariff.device_type ===
                                        reservation.device_type,
                                );
                                return (
                                    <article
                                        key={reservation.id}
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    رزرو #{reservation.id}
                                                </p>
                                                <h3 className="mt-1 font-semibold">
                                                    {reservation.guest_name}
                                                </h3>
                                                <p className="text-sm text-muted-foreground">
                                                    {reservation.contact ??
                                                        'بدون راه ارتباطی'}{' '}
                                                    ·{' '}
                                                    {deviceLabels[
                                                        reservation.device_type
                                                    ] ??
                                                        reservation.device_type}{' '}
                                                    · {reservation.party_size}{' '}
                                                    نفر
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {formatTime(
                                                        reservation.starts_at,
                                                        timezone,
                                                    )}{' '}
                                                    تا{' '}
                                                    {formatTime(
                                                        reservation.ends_at,
                                                        timezone,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="text-left">
                                                <Badge variant="outline">
                                                    {statusLabels[
                                                        reservation.status
                                                    ] ?? reservation.status}
                                                </Badge>
                                                <p className="mt-2 text-xs text-muted-foreground">
                                                    نسخه {reservation.revision}
                                                </p>
                                                {reservation.station_name && (
                                                    <p className="mt-1 text-xs font-medium">
                                                        {
                                                            reservation.station_name
                                                        }{' '}
                                                        ·{' '}
                                                        {
                                                            reservation.station_code
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        {reservation.status === 'pending' &&
                                            props.canManage && (
                                                <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                                                    <select
                                                        aria-label={`انتخاب ایستگاه رزرو ${reservation.id}`}
                                                        value={
                                                            stationAssignments[
                                                                reservation.id
                                                            ] ??
                                                            (reservation.preferred_station_id
                                                                ? String(
                                                                      reservation.preferred_station_id,
                                                                  )
                                                                : '')
                                                        }
                                                        onChange={(event) =>
                                                            setStationAssignments(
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
                                                            انتخاب ایستگاه آزاد
                                                            و سازگار
                                                        </option>
                                                        {available.map(
                                                            (station) => (
                                                                <option
                                                                    key={
                                                                        station.id
                                                                    }
                                                                    value={
                                                                        station.id
                                                                    }
                                                                >
                                                                    {
                                                                        station.name
                                                                    }{' '}
                                                                    · ظرفیت{' '}
                                                                    {
                                                                        station.capacity
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <Button
                                                        type="button"
                                                        disabled={
                                                            busy ||
                                                            available.length ===
                                                                0
                                                        }
                                                        onClick={() =>
                                                            confirm(reservation)
                                                        }
                                                    >
                                                        تأیید رزرو و تخصیص
                                                    </Button>
                                                </div>
                                            )}

                                        {reservation.status === 'confirmed' &&
                                            props.canManage && (
                                                <div className="flex flex-wrap items-end gap-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={
                                                            busy ||
                                                            instant(
                                                                reservation.starts_at,
                                                            ).getTime() >
                                                                Date.now() ||
                                                            instant(
                                                                reservation.ends_at,
                                                            ).getTime() <=
                                                                Date.now()
                                                        }
                                                        onClick={() =>
                                                            transition(
                                                                reservation,
                                                                'arrived',
                                                            )
                                                        }
                                                    >
                                                        ثبت حضور
                                                    </Button>
                                                    <div className="flex min-w-[14rem] flex-1 gap-2">
                                                        <input
                                                            aria-label={`دلیل لغو یا عدم حضور رزرو ${reservation.id}`}
                                                            maxLength={500}
                                                            value={
                                                                reasons[
                                                                    reservation
                                                                        .id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setReasons(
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
                                                                    reasons[
                                                                        reservation
                                                                            .id
                                                                    ] ?? ''
                                                                ).trim()
                                                            }
                                                            onClick={() =>
                                                                transition(
                                                                    reservation,
                                                                    'cancelled',
                                                                )
                                                            }
                                                        >
                                                            لغو
                                                        </Button>
                                                        {instant(
                                                            reservation.ends_at,
                                                        ).getTime() <=
                                                            Date.now() && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    busy ||
                                                                    !(
                                                                        reasons[
                                                                            reservation
                                                                                .id
                                                                        ] ?? ''
                                                                    ).trim()
                                                                }
                                                                onClick={() =>
                                                                    transition(
                                                                        reservation,
                                                                        'no_show',
                                                                    )
                                                                }
                                                            >
                                                                عدم حضور
                                                            </Button>
                                                        )}
                                                    </div>
                                                </div>
                                            )}

                                        {reservation.status === 'arrived' &&
                                            props.canManage && (
                                                <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                                                    <select
                                                        aria-label={`انتخاب تعرفه رزرو ${reservation.id}`}
                                                        value={
                                                            sessionTariffs[
                                                                reservation.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setSessionTariffs(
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
                                                            تعرفه شروع نشست
                                                        </option>
                                                        {tariffs.map(
                                                            (tariff) => (
                                                                <option
                                                                    key={
                                                                        tariff.id
                                                                    }
                                                                    value={
                                                                        tariff.id
                                                                    }
                                                                >
                                                                    {
                                                                        tariff.name
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        tariff.rate_amount
                                                                    }{' '}
                                                                    {
                                                                        tariff.currency
                                                                    }{' '}
                                                                    /{' '}
                                                                    {
                                                                        tariff.billing_unit_minutes
                                                                    }{' '}
                                                                    دقیقه
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <Button
                                                        type="button"
                                                        disabled={
                                                            busy ||
                                                            !reservation.station_id ||
                                                            tariffs.length ===
                                                                0 ||
                                                            !sessionTariffs[
                                                                reservation.id
                                                            ]
                                                        }
                                                        onClick={() =>
                                                            startSession(
                                                                reservation,
                                                            )
                                                        }
                                                    >
                                                        شروع نشست متصل به رزرو
                                                    </Button>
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
                                                                {statusLabels[
                                                                    event
                                                                        .toStatus
                                                                ] ??
                                                                    event.toStatus}{' '}
                                                                ·{' '}
                                                                {formatTime(
                                                                    event.occurredAt,
                                                                    timezone,
                                                                )}{' '}
                                                                ·{' '}
                                                                {event.actorName ??
                                                                    'کاربر'}
                                                                {event.stationId
                                                                    ? ' · ایستگاه #' +
                                                                      event.stationId
                                                                    : ''}
                                                                {event.reason
                                                                    ? ' · ' +
                                                                      event.reason
                                                                    : ''}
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
            </div>
        </>
    );
}
