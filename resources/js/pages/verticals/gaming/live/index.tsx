import { Head, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Clock3, Gamepad2, Monitor, Plus, RefreshCw, Square } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type GamingSession = {
    id: number;
    stationId: number;
    status: string;
    revision: number;
    startedAt: string;
    endedAt: string | null;
    elapsedSeconds: number;
    durationSeconds: number | null;
};
type GamingStation = {
    id: number;
    code: string;
    name: string;
    deviceType: string;
    capacity: number;
    status: string;
    revision: number;
    activeSession: GamingSession | null;
};
type GamingEvent = { id: number; stationId?: number; sessionId?: number; fromStatus: string | null; toStatus: string; reason: string | null; actorName: string | null; occurredAt: string };
type PageProps = {
    workspace: { id: number; name: string };
    branch: { id: number; name: string };
    stations: GamingStation[];
    sessions: GamingSession[];
    stationEvents: GamingEvent[];
    sessionEvents: GamingEvent[];
    errors?: Record<string, string>;
};

const requestKey = () => globalThis.crypto?.randomUUID?.() ?? ('gaming-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2));
const stationStatus: Record<string, string> = {
    available: 'آماده',
    busy: 'مشغول',
    needs_review: 'نیازمند بررسی',
    out_of_service: 'خارج از سرویس',
};
const durationLabel = (seconds: number) => {
    const safe = Math.max(0, seconds);
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const rest = safe % 60;
    return [hours, minutes, rest].map((part) => String(part).padStart(2, '0')).join(':');
};

export default function GamingLiveOperations() {
    const props = usePage().props as unknown as PageProps;
    const { workspace, branch, stations, sessions, stationEvents, sessionEvents } = props;
    const base = '/workspaces/' + workspace.id + '/branches/' + branch.id + '/gaming';

    const [code, setCode] = useState('');
    const [name, setName] = useState('');
    const [deviceType, setDeviceType] = useState('pc');
    const [capacity, setCapacity] = useState('1');
    const [selectedStation, setSelectedStation] = useState('');
    const [nextStatus, setNextStatus] = useState('needs_review');
    const [reason, setReason] = useState('');
    const [notice, setNotice] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const selectedStationRecord = stations.find((station) => String(station.id) === selectedStation);
    const allowedTargets = selectedStationRecord
        ? ({ available: ['needs_review'], needs_review: ['available', 'out_of_service'], out_of_service: ['available'] } as Record<string, string[]>)[selectedStationRecord.status] ?? []
        : [];

    function createStation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSubmitting(true);
        router.post(base + '/stations', {
            code,
            name,
            device_type: deviceType,
            capacity: Number(capacity),
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setNotice('ایستگاه پس از تأیید سرور ثبت شد.');
                setCode('');
                setName('');
                setCapacity('1');
            },
            onError: () => setNotice('ثبت ایستگاه انجام نشد؛ خطاهای سرور را بررسی کنید.'),
            onFinish: () => setSubmitting(false),
        });
    }

    function startSession(station: GamingStation) {
        setSubmitting(true);
        router.post(base + '/stations/' + station.id + '/sessions', {
            idempotency_key: requestKey(),
        }, {
            preserveScroll: true,
            onSuccess: () => setNotice('نشست با زمان مرجع سرور آغاز شد.'),
            onError: () => setNotice('شروع نشست رد شد؛ وضعیت ایستگاه را تازه‌سازی کنید.'),
            onFinish: () => setSubmitting(false),
        });
    }

    function endSession(session: GamingSession) {
        setSubmitting(true);
        router.patch(base + '/sessions/' + session.id + '/end', {
            expected_revision: session.revision,
            idempotency_key: requestKey(),
        }, {
            preserveScroll: true,
            onSuccess: () => setNotice('پایان نشست در سرور ثبت شد؛ صورتحسابی صادر یا تسویه نشد.'),
            onError: () => setNotice('پایان نشست رد شد؛ احتمالاً نسخه نشست تغییر کرده است. تازه‌سازی کنید.'),
            onFinish: () => setSubmitting(false),
        });
    }

    function updateStation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const station = stations.find((item) => String(item.id) === selectedStation);
        if (!station || !reason.trim()) return;
        setSubmitting(true);
        router.patch(base + '/stations/' + station.id + '/status', {
            expected_revision: station.revision,
            next_status: nextStatus,
            reason,
            idempotency_key: requestKey(),
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setNotice('وضعیت ایستگاه با ثبت تاریخچه در سرور تغییر کرد.');
                setReason('');
            },
            onError: () => setNotice('تغییر وضعیت رد شد؛ وضعیت ایستگاه را تازه‌سازی کنید.'),
            onFinish: () => setSubmitting(false),
        });
    }

    return (
        <>
            <Head title={'عملیات گیم‌نت | ' + workspace.name + ' | لنیا'} />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold tracking-tight">عملیات گیم‌نت</h1><Badge variant="outline">متصل به سرور</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">{workspace.name} · {branch.name} · زمان نشست از ساعت سرور</p>
                    </div>
                    <Button type="button" variant="outline" onClick={() => router.reload({ preserveScroll: true })}><RefreshCw className="size-4" /> تازه‌سازی اطلاعات</Button>
                </header>

                {notice && <p role="status" aria-live="polite" className="rounded-lg border bg-muted/40 px-4 py-3 text-sm">{notice}</p>}
                {errors.length > 0 && <div role="alert" className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive">{errors.map((error, index) => <p key={index}>{error}</p>)}</div>}

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">کل ایستگاه‌ها</p><p className="mt-1 text-2xl font-bold tabular-nums">{stations.length.toLocaleString('fa-IR')}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">آماده</p><p className="mt-1 text-2xl font-bold tabular-nums">{stations.filter((station) => station.status === 'available').length.toLocaleString('fa-IR')}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">نشست‌های جاری</p><p className="mt-1 text-2xl font-bold tabular-nums">{sessions.filter((session) => session.status === 'active').length.toLocaleString('fa-IR')}</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">نشست‌های پایان‌یافته</p><p className="mt-1 text-2xl font-bold tabular-nums">{sessions.filter((session) => session.status === 'completed').length.toLocaleString('fa-IR')}</p></CardContent></Card>
                </section>

                <section className="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(20rem,0.8fr)]">
                    <Card>
                        <CardHeader><CardTitle>ایستگاه‌ها</CardTitle><CardDescription>فقط ایستگاه‌های همین شعبه؛ وضعیت عملیاتی منبع حقیقت سرور است.</CardDescription></CardHeader>
                        <CardContent>
                            {stations.length === 0 ? <div className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground"><Gamepad2 className="mx-auto mb-2 size-7" />برای این شعبه ایستگاهی ثبت نشده است.</div> : <div className="grid gap-3 sm:grid-cols-2">
                                {stations.map((station) => <article key={station.id} className="rounded-xl border p-4">
                                    <div className="flex items-start justify-between gap-2"><div className="flex items-center gap-2"><span className="rounded-lg bg-muted p-2"><Monitor className="size-4" /></span><div><h3 className="font-semibold">{station.name}</h3><p dir="ltr" className="text-xs text-muted-foreground">{station.code} · {station.deviceType}</p></div></div><Badge variant="outline">{stationStatus[station.status] ?? station.status}</Badge></div>
                                    <p className="mt-3 text-xs text-muted-foreground">ظرفیت: {station.capacity.toLocaleString('fa-IR')} · نسخه: {station.revision}</p>
                                    {station.activeSession ? <p className="mt-2 text-sm">نشست جاری #{station.activeSession.id.toLocaleString('fa-IR')} · {durationLabel(station.activeSession.elapsedSeconds)}</p> : <p className="mt-2 text-sm text-muted-foreground">نشست فعالی ندارد.</p>}
                                    <Button className="mt-3 w-full" size="sm" disabled={submitting || station.status !== 'available'} onClick={() => startSession(station)}>شروع نشست</Button>
                                </article>)}
                            </div>}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>ثبت ایستگاه جدید</CardTitle><CardDescription>کد در محدوده همین شعبه یکتا است.</CardDescription></CardHeader>
                        <CardContent>
                            <form onSubmit={createStation} className="space-y-3">
                                <label className="grid gap-1 text-sm">کد ایستگاه<input required minLength={2} maxLength={32} pattern="[A-Za-z0-9._-]+" value={code} onChange={(event) => setCode(event.target.value)} dir="ltr" className="h-10 rounded-md border bg-background px-3 text-left" /></label>
                                <label className="grid gap-1 text-sm">نام ایستگاه<input required maxLength={120} value={name} onChange={(event) => setName(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label>
                                <label className="grid gap-1 text-sm">نوع دستگاه<select value={deviceType} onChange={(event) => setDeviceType(event.target.value)} className="h-10 rounded-md border bg-background px-3"><option value="pc">کامپیوتر</option><option value="console">کنسول</option><option value="simulator">شبیه‌ساز</option></select></label>
                                <label className="grid gap-1 text-sm">ظرفیت<input required type="number" min={1} max={50} value={capacity} onChange={(event) => setCapacity(event.target.value)} className="h-10 rounded-md border bg-background px-3" /></label>
                                <Button type="submit" className="w-full" disabled={submitting}><Plus className="size-4" /> ثبت ایستگاه</Button>
                            </form>
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle>تغییر وضعیت ایستگاه</CardTitle><CardDescription>دلیل، نسخه مورد انتظار و کلید یکتا به سرور ارسال می‌شوند.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={updateStation} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <select required aria-label="ایستگاه" value={selectedStation} onChange={(event) => {
                                const id = event.target.value;
                                const station = stations.find((item) => String(item.id) === id);
                                const targets = station ? ({ available: ['needs_review'], needs_review: ['available', 'out_of_service'], out_of_service: ['available'] } as Record<string, string[]>)[station.status] ?? [] : [];
                                setSelectedStation(id);
                                setNextStatus(targets[0] ?? '');
                            }} className="h-10 rounded-md border bg-background px-3 text-sm"><option value="">انتخاب ایستگاه</option>{stations.filter((station) => station.status !== 'busy').map((station) => <option key={station.id} value={station.id}>{station.name} · {stationStatus[station.status]}</option>)}</select>
                            <select aria-label="وضعیت مقصد" required value={nextStatus} onChange={(event) => setNextStatus(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm">{allowedTargets.map((status) => <option key={status} value={status}>{stationStatus[status]}</option>)}</select>
                            <input required minLength={2} maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} placeholder="دلیل تغییر وضعیت" className="h-10 rounded-md border bg-background px-3 text-sm" />
                            <Button type="submit" disabled={submitting || !selectedStation || !reason.trim()}>ثبت تغییر وضعیت</Button>
                        </form>
                    </CardContent>
                </Card>

                <section className="grid gap-4 xl:grid-cols-2">
                    <Card>
                        <CardHeader><CardTitle>تاریخچه ایستگاه‌ها</CardTitle><CardDescription>آخرین تغییر وضعیت‌های ثبت‌شده در همین شعبه</CardDescription></CardHeader>
                        <CardContent className="space-y-2">
                            {stationEvents.length === 0 ? <p className="text-sm text-muted-foreground">رویدادی ثبت نشده است.</p> : stationEvents.map((event) => <div key={event.id} className="rounded-lg border p-3 text-sm"><p className="font-medium">ایستگاه #{event.stationId} · {stationStatus[event.fromStatus ?? ''] ?? 'ایجاد'} ← {stationStatus[event.toStatus] ?? event.toStatus}</p><p className="mt-1 text-xs text-muted-foreground">{new Date(event.occurredAt).toLocaleString('fa-IR')} · {event.actorName ?? 'کاربر'}</p>{event.reason && <p className="mt-1 text-xs text-muted-foreground">دلیل: {event.reason}</p>}</div>)}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle>تاریخچه نشست‌ها</CardTitle><CardDescription>شروع و پایان نشست‌ها با زمان ثبت سرور</CardDescription></CardHeader>
                        <CardContent className="space-y-2">
                            {sessionEvents.length === 0 ? <p className="text-sm text-muted-foreground">رویدادی ثبت نشده است.</p> : sessionEvents.map((event) => <div key={event.id} className="rounded-lg border p-3 text-sm"><p className="font-medium">نشست #{event.sessionId} · {event.fromStatus ?? '—'} ← {event.toStatus}</p><p className="mt-1 text-xs text-muted-foreground">{new Date(event.occurredAt).toLocaleString('fa-IR')} · {event.actorName ?? 'کاربر'}</p>{event.reason && <p className="mt-1 text-xs text-muted-foreground">دلیل: {event.reason}</p>}</div>)}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader><CardTitle>نشست‌ها</CardTitle><CardDescription>زمان و مدت از Backend دریافت شده است و با بارگذاری مجدد به‌روز می‌شود.</CardDescription></CardHeader>
                    <CardContent className="space-y-2">
                        {sessions.length === 0 ? <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">نشستی برای این شعبه ثبت نشده است.</p> : sessions.map((session) => {
                            const station = stations.find((item) => item.id === session.stationId);
                            return <div key={session.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
                                <div><p className="font-medium">نشست #{session.id.toLocaleString('fa-IR')} · {station?.name ?? 'ایستگاه'}</p><p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground"><span><Clock3 className="inline size-3.5" /> {durationLabel(session.elapsedSeconds)}</span><span>{new Date(session.startedAt).toLocaleString('fa-IR')}</span><Badge variant="outline">{session.status === 'active' ? 'در حال اجرا' : 'پایان‌یافته'}</Badge></p></div>
                                {session.status === 'active' ? <Button size="sm" variant="outline" disabled={submitting} onClick={() => endSession(session)}><Square className="size-4" /> پایان نشست</Button> : <span className="text-xs text-muted-foreground">مدت ثبت‌شده: {durationLabel(session.durationSeconds ?? 0)}</span>}
                            </div>;
                        })}
                    </CardContent>
                </Card>

                <div className="rounded-xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                    رزرو، صف انتظار، تعرفه و بسته زمانی، خدمات جانبی، صورتحساب و ثبت درآمد هنوز API و سیاست مالی تأییدشده ندارند. پایان نشست فقط زمان/مدت را ثبت می‌کند و هیچ مبلغی محاسبه یا به دفترکل ارسال نمی‌شود.
                </div>
            </main>
        </>
    );
}
