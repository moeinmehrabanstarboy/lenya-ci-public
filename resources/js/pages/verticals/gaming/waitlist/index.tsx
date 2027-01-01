import { Head, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import type { FormDataConvertible } from '@inertiajs/core';

import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';
import { useMemo, useState, type FormEvent } from 'react';
import { ListOrdered, Plus, RefreshCw, Search, UserCheck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { VerticalHomeLink } from '@/components/verticals/vertical-home-link';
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
type WaitlistEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    stationId: number | null;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type Entry = {
    id: number;
    guest_name: string;
    contact: string | null;
    device_type: string;
    party_size: number;
    status: string;
    revision: number;
    joined_at: string;
    elapsed_seconds: number;
    station_id: number | null;
    station_code: string | null;
    station_name: string | null;
    events: WaitlistEvent[];
};
type Props = {
    locale?: string;
    workspace: { id: number; name: string };
    branch: { id: number; name: string };
    timezone: string;
    canManage: boolean;
    stations: Station[];
    tariffs: Tariff[];
    entries: Entry[];
    errors?: Record<string, string>;
};

const key = () =>
    globalThis.crypto?.randomUUID?.() ??
    'gaming-waitlist-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);
const states: Record<string, string> = {
    waiting: 'در صف',
    ready: 'آماده تخصیص',
    assigned: 'تخصیص‌یافته',
    in_session: 'در حال نشست',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
};
const devices: Record<string, string> = {
    pc: 'کامپیوتر',
    console: 'کنسول',
    simulator: 'شبیه‌ساز',
};
const formatTime = (value: string, timezone: string) => {
    const normalized = value.includes('T') ? value : value.replace(' ', 'T');
    const date = new Date(
        normalized.endsWith('Z') ? normalized : normalized + 'Z',
    );
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('fa-IR', {
              timeZone: timezone,
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(date);
};

export default function GamingWaitlist() {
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
    const [stations, setStations] = useState<Record<number, string>>({});
    const [tariffs, setTariffs] = useState<Record<number, string>>({});
    const [reasons, setReasons] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const errors = Object.values(props.errors ?? {}).filter(Boolean);

    const rows = useMemo(
        () =>
            props.entries.filter(
                (entry) =>
                    (filter === 'all' || entry.status === filter) &&
                    (!query.trim() ||
                        [
                            String(entry.id),
                            entry.guest_name,
                            entry.contact ?? '',
                            entry.station_name ?? '',
                            entry.device_type,
                        ].some((value) =>
                            value
                                .toLocaleLowerCase()
                                .includes(query.trim().toLocaleLowerCase()),
                        )),
            ),
        [props.entries, filter, query],
    );

    const counts = {
        waiting: props.entries.filter((entry) => entry.status === 'waiting')
            .length,
        ready: props.entries.filter((entry) => entry.status === 'ready').length,
        assigned: props.entries.filter((entry) => entry.status === 'assigned')
            .length,
        inSession: props.entries.filter(
            (entry) => entry.status === 'in_session',
        ).length,
    };

    function post(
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
                    'عملیات انجام نشد؛ وضعیت نوبت، ایستگاه و دسترسی را بررسی کنید.',
                ),
            onFinish: () => setBusy(false),
        });
    }

    function patch(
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
                    'تغییر ثبت نشد؛ احتمالاً نسخه نوبت یا وضعیت ایستگاه تغییر کرده است.',
                ),
            onFinish: () => setBusy(false),
        });
    }

    function createEntry(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(
            '/waitlist',
            {
                guest_name: guest,
                contact: contact || null,
                device_type: deviceType,
                party_size: Number(partySize),
                idempotency_key: key(),
            },
            'مهمان در انتهای صف همین شعبه ثبت شد.',
            () => {
                setGuest('');
                setContact('');
            },
        );
    }

    function transition(
        entry: Entry,
        nextStatus: 'ready' | 'assigned' | 'cancelled',
    ) {
        const stationId =
            nextStatus === 'assigned' ? Number(stations[entry.id] ?? 0) : null;
        const reason = reasons[entry.id] ?? '';
        if (nextStatus === 'assigned' && !stationId) {
            setNotice('برای تخصیص نوبت، ایستگاه آزاد و سازگار را انتخاب کنید.');
            return;
        }
        if (nextStatus === 'cancelled' && !reason.trim()) {
            setNotice('برای لغو نوبت، دلیل الزامی است.');
            return;
        }
        patch(
            '/waitlist/' + entry.id + '/status',
            {
                expected_revision: entry.revision,
                next_status: nextStatus,
                station_id: stationId,
                reason,
                idempotency_key: key(),
            },
            nextStatus === 'ready'
                ? 'نوبت برای تخصیص آماده شد.'
                : nextStatus === 'assigned'
                  ? 'ایستگاه به نوبت تخصیص داده شد.'
                  : 'نوبت لغو و تاریخچه آن حفظ شد.',
        );
    }

    function startSession(entry: Entry) {
        const tariffId = Number(tariffs[entry.id] ?? 0);
        if (!entry.station_id || !tariffId) {
            setNotice('تعرفه سازگار با نوع دستگاه را انتخاب کنید.');
            return;
        }
        post(
            '/stations/' + entry.station_id + '/sessions',
            {
                tariff_id: tariffId,
                waitlist_entry_id: entry.id,
                idempotency_key: key(),
            },
            'نشست از روی صف انتظار آغاز و به همان نوبت متصل شد.',
        );
    }

    return (
        <>
            <Head title={'صف انتظار گیم‌نت | ' + workspace.name + ' | لنیا'} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--gaming mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>صف انتظار گیم‌نت</>}
                    description={
                        <>
                            {workspace.name} · {branch.name} · منطقه زمانی{' '}
                            {timezone}
                        </>
                    }
                    dataTourTarget="gaming-waitlist-overview"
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
                                در صف
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.waiting}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                آماده تخصیص
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.ready}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                تخصیص‌یافته
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.assigned}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                در حال نشست
                            </p>
                            <p className="mt-1 text-2xl font-bold">
                                {counts.inSession}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                <Card data-lenya-tour-target="gaming-waitlist-create">
                    <CardHeader>
                        <CardTitle>
                            <Plus className="ml-2 inline size-5" />
                            ثبت مهمان در صف انتظار
                        </CardTitle>
                        <CardDescription>
                            ترتیب صف و زمان ورود از دیتابیس شعبه خوانده می‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <p
                            id="gaming-waitlist-create-guidance"
                            role="note"
                            className="mb-3 text-sm leading-6 text-muted-foreground"
                        >
                            {translate(locale, 'gaming.waitlistCreateHint')}
                        </p>
                        <form
                            onSubmit={createEntry}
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
                                    aria-describedby="gaming-waitlist-create-guidance"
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
                                    aria-describedby="gaming-waitlist-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <label className="grid gap-1 text-sm">
                                نوع دستگاه
                                <select
                                    value={deviceType}
                                    onChange={(event) =>
                                        setDeviceType(event.target.value)
                                    }
                                    aria-describedby="gaming-waitlist-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    {Object.entries(devices).map(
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
                                    aria-describedby="gaming-waitlist-create-guidance"
                                    className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </label>
                            <Button
                                type="submit"
                                disabled={busy || !props.canManage}
                                className="sm:col-span-2 xl:col-span-4"
                            >
                                <Plus className="size-4" /> افزودن به صف
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card data-lenya-tour-target="gaming-waitlist-queue">
                    <CardHeader>
                        <CardTitle>
                            <ListOrdered className="ml-2 inline size-5" />
                            ترتیب و مدیریت صف
                        </CardTitle>
                        <CardDescription>
                            ترتیب ورود قطعی است؛ تخمین زمان انتظار نمایش داده
                            نمی‌شود چون سیاست زمان‌بندی و مدت‌های متغیر از قرارداد
                            صف فعلی استخراج نمی‌شود.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="flex flex-wrap gap-2">
                            <div className="relative min-w-[15rem] flex-1">
                                <Search className="absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <input
                                    aria-label="جست‌وجو در صف انتظار گیم‌نت"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="جست‌وجوی نوبت، مهمان یا ایستگاه"
                                    className="h-11 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </div>
                            <select
                                aria-label="فیلتر وضعیت صف انتظار"
                                value={filter}
                                onChange={(event) =>
                                    setFilter(event.target.value)
                                }
                                className="h-11 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <option value="all">همه وضعیت‌ها</option>
                                {Object.entries(states).map(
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
                                نوبتی در صف انتظار نیست.
                            </p>
                        ) : (
                            rows.map((entry) => {
                                const stationOptions = props.stations.filter(
                                    (station) =>
                                        station.status === 'available' &&
                                        station.device_type ===
                                            entry.device_type &&
                                        station.capacity >= entry.party_size,
                                );
                                const tariffOptions = props.tariffs.filter(
                                    (tariff) =>
                                        tariff.device_type ===
                                        entry.device_type,
                                );
                                return (
                                    <article
                                        key={entry.id}
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="text-xs text-muted-foreground">
                                                    نوبت #{entry.id}
                                                </p>
                                                <h3 className="mt-1 font-semibold">
                                                    {entry.guest_name}
                                                </h3>
                                                <p className="text-sm text-muted-foreground">
                                                    {entry.contact ??
                                                        'بدون راه ارتباطی'}{' '}
                                                    ·{' '}
                                                    {devices[
                                                        entry.device_type
                                                    ] ?? entry.device_type}{' '}
                                                    · {entry.party_size} نفر
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    ورود به صف:{' '}
                                                    {formatTime(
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
                                                        running={[
                                                            'waiting',
                                                            'ready',
                                                            'assigned',
                                                        ].includes(
                                                            entry.status,
                                                        )}
                                                    />
                                                </p>
                                            </div>
                                            <div className="text-left">
                                                <Badge variant="outline">
                                                    {states[entry.status] ??
                                                        entry.status}
                                                </Badge>
                                                <p className="mt-2 text-xs text-muted-foreground">
                                                    نسخه {entry.revision}
                                                </p>
                                                {entry.station_name && (
                                                    <p className="mt-1 text-xs font-medium">
                                                        {entry.station_name} ·{' '}
                                                        {entry.station_code}
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        {entry.status === 'waiting' &&
                                            props.canManage && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        transition(
                                                            entry,
                                                            'ready',
                                                        )
                                                    }
                                                >
                                                    آماده برای تخصیص
                                                </Button>
                                            )}

                                        {entry.status === 'ready' &&
                                            props.canManage && (
                                                <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                                                    <select
                                                        aria-label={`انتخاب ایستگاه نوبت ${entry.id}`}
                                                        value={
                                                            stations[
                                                                entry.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setStations(
                                                                (current) => ({
                                                                    ...current,
                                                                    [entry.id]:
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
                                                        {stationOptions.map(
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
                                                        size="sm"
                                                        disabled={
                                                            busy ||
                                                            stationOptions.length ===
                                                                0 ||
                                                            !stations[entry.id]
                                                        }
                                                        onClick={() =>
                                                            transition(
                                                                entry,
                                                                'assigned',
                                                            )
                                                        }
                                                    >
                                                        <UserCheck className="size-4" />{' '}
                                                        تخصیص ایستگاه
                                                    </Button>
                                                </div>
                                            )}

                                        {entry.status === 'assigned' &&
                                            props.canManage && (
                                                <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                                                    <select
                                                        aria-label={`انتخاب تعرفه نوبت ${entry.id}`}
                                                        value={
                                                            tariffs[entry.id] ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            setTariffs(
                                                                (current) => ({
                                                                    ...current,
                                                                    [entry.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className="h-11 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                    >
                                                        <option value="">
                                                            انتخاب تعرفه
                                                        </option>
                                                        {tariffOptions.map(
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
                                                        size="sm"
                                                        disabled={
                                                            busy ||
                                                            !entry.station_id ||
                                                            !tariffs[entry.id]
                                                        }
                                                        onClick={() =>
                                                            startSession(entry)
                                                        }
                                                    >
                                                        شروع نشست از صف انتظار
                                                    </Button>
                                                </div>
                                            )}

                                        {(entry.status === 'waiting' ||
                                            entry.status === 'ready') &&
                                            props.canManage && (
                                                <div className="flex gap-2">
                                                    <input
                                                        aria-label={`دلیل لغو نوبت ${entry.id}`}
                                                        maxLength={500}
                                                        value={
                                                            reasons[entry.id] ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            setReasons(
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
                                                                reasons[
                                                                    entry.id
                                                                ] ?? ''
                                                            ).trim()
                                                        }
                                                        onClick={() =>
                                                            transition(
                                                                entry,
                                                                'cancelled',
                                                            )
                                                        }
                                                    >
                                                        لغو نوبت
                                                    </Button>
                                                </div>
                                            )}

                                        {entry.events?.length > 0 && (
                                            <details className="rounded-lg bg-muted/30 p-3 text-xs">
                                                <summary className="cursor-pointer font-medium">
                                                    تاریخچه نوبت (
                                                    {entry.events.length})
                                                </summary>
                                                <ol className="mt-2 space-y-1 border-r pr-3">
                                                    {entry.events.map(
                                                        (event) => (
                                                            <li key={event.id}>
                                                                {states[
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
