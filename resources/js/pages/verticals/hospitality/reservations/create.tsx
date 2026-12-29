import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BedDouble,
    CalendarDays,
    Check,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Clock3,
    LoaderCircle,
    Minus,
    Plus,
    ShieldCheck,
    UserRound,
    Users,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import './create.css';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    daysInPersianMonth,
    formatPersianDate,
    getTehranTodayGregorianDate,
    gregorianToPersianParts,
    persianToGregorianDate,
    toPersianDigits,
} from '@/lib/persian-calendar';

type Workspace = {
    id: number;
    name: string;
    currency: string;
    timezone: string;
};

type FinancialAccount = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};

type WizardProps = {
    workspace: Workspace;
    branch: { id: number; name: string };
    canManage: boolean;
    canSettle: boolean;
    canViewFinance: boolean;
    financialAccounts: FinancialAccount[];
    errors?: Record<string, string>;
};

type AvailableRate = {
    id: number;
    name: string;
    nightlyRate: string;
    currency: string;
    minimumNights: number;
    maxOccupancy: number;
};

type AvailableRoom = {
    id: number;
    roomTypeId: number;
    roomNumber: string;
    floor: string | null;
    roomTypeName: string;
    capacity: number;
    rates: AvailableRate[];
};

type AvailabilityPayload = {
    workspace: Workspace;
    branch: { id: number; name: string };
    arrivalDate: string;
    departureDate: string;
    nights: number;
    guestCount: number;
    rooms: AvailableRoom[];
};

type PersianMonth = { year: number; month: number };

const monthNames = [
    'فروردین',
    'اردیبهشت',
    'خرداد',
    'تیر',
    'مرداد',
    'شهریور',
    'مهر',
    'آبان',
    'آذر',
    'دی',
    'بهمن',
    'اسفند',
];

const weekDays = [
    'شنبه',
    'یکشنبه',
    'دوشنبه',
    'سه‌شنبه',
    'چهارشنبه',
    'پنجشنبه',
    'جمعه',
];

const stages = [
    { title: 'تاریخ اقامت', short: 'تاریخ', icon: CalendarDays },
    { title: 'جزئیات اقامت', short: 'اتاق و مهمان', icon: BedDouble },
    { title: 'رزروکننده', short: 'اطلاعات', icon: UserRound },
    { title: 'بازبینی', short: 'تأیید', icon: ClipboardCheck },
    { title: 'ثبت نهایی', short: 'پایان', icon: CheckCircle2 },
];

function shiftMonth(value: PersianMonth, amount: number): PersianMonth {
    let year = value.year;
    let month = value.month + amount;

    while (month < 1) {
        month += 12;
        year -= 1;
    }

    while (month > 12) {
        month -= 12;
        year += 1;
    }

    return { year, month };
}

function dateInTimezone(timeZone: string): string {
    try {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(new Date());
        const values = Object.fromEntries(
            parts
                .filter((part) => part.type !== 'literal')
                .map((part) => [part.type, part.value]),
        );

        return (
            String(values.year) +
            '-' +
            String(values.month) +
            '-' +
            String(values.day)
        );
    } catch {
        return getTehranTodayGregorianDate();
    }
}

function nightsBetween(arrival: string, departure: string): number {
    if (!arrival || !departure) return 0;
    const start = Date.parse(arrival + 'T00:00:00Z');
    const end = Date.parse(departure + 'T00:00:00Z');
    return Math.max(0, Math.round((end - start) / 86_400_000));
}

function PersianDateRangeCalendar({
    arrival,
    departure,
    today,
    timezone,
    base,
    guestCount,
    onSelect,
}: {
    arrival: string;
    departure: string;
    today: string;
    timezone: string;
    base: string;
    guestCount: number;
    onSelect: (date: string) => void;
}) {
    const initial = gregorianToPersianParts(arrival || today) ?? {
        year: 1405,
        month: 1,
        day: 1,
    };
    const [visibleMonth, setVisibleMonth] = useState<PersianMonth>({
        year: initial.year,
        month: initial.month,
    });
    const nextMonth = shiftMonth(visibleMonth, 1);
    const visibleMonths = [visibleMonth, nextMonth];
    const [blockedDates, setBlockedDates] = useState<Set<string>>(
        () => new Set(),
    );
    const [calendarAvailabilityStatus, setCalendarAvailabilityStatus] =
        useState<'loading' | 'ready' | 'error'>('loading');

    useEffect(() => {
        const startDate = persianToGregorianDate(
            visibleMonth.year,
            visibleMonth.month,
            1,
        );
        const endDate = persianToGregorianDate(
            nextMonth.year,
            nextMonth.month,
            daysInPersianMonth(nextMonth.year, nextMonth.month),
        );

        if (!startDate || !endDate) {
            setBlockedDates(new Set());
            setCalendarAvailabilityStatus('error');
            return;
        }

        let active = true;
        const query = new URLSearchParams({
            start_date: startDate,
            end_date: endDate,
            guest_count: String(guestCount),
        });

        setBlockedDates(new Set());
        setCalendarAvailabilityStatus('loading');

        void fetch(base + '/availability/calendar?' + query.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (response) => {
                const payload = (await response.json()) as {
                    blockedDates?: string[];
                    message?: string;
                    errors?: Record<string, string[]>;
                };

                if (!response.ok) {
                    const message = payload.errors
                        ? Object.values(payload.errors).flat()[0]
                        : payload.message;
                    throw new Error(message || 'بررسی ظرفیت تقویم انجام نشد.');
                }

                if (!active) return;
                setBlockedDates(new Set(payload.blockedDates ?? []));
                setCalendarAvailabilityStatus('ready');
            })
            .catch(() => {
                if (!active) return;
                setBlockedDates(new Set());
                setCalendarAvailabilityStatus('error');
            });

        return () => {
            active = false;
        };
    }, [base, guestCount, visibleMonth.year, visibleMonth.month]);

    return (
        <div className="overflow-hidden rounded-[1.65rem] border border-border/70 bg-card shadow-sm">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 px-4 py-4 sm:px-6">
                <div>
                    <p className="font-semibold">انتخاب تاریخ ورود و خروج</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        ابتدا روز ورود و سپس روز خروج را انتخاب کنید.
                    </p>
                    {calendarAvailabilityStatus === 'loading' && (
                        <p
                            role="status"
                            className="mt-2 text-xs text-muted-foreground"
                        >
                            در حال بررسی ظرفیت شبانه اتاق‌ها…
                        </p>
                    )}
                    {calendarAvailabilityStatus === 'error' && (
                        <p
                            role="status"
                            className="mt-2 text-xs text-amber-800 dark:text-amber-300"
                        >
                            وضعیت ظرفیت تقویم دریافت نشد؛ ظرفیت بازه در مرحله
                            بعد دوباره بررسی می‌شود.
                        </p>
                    )}
                </div>
                <div className="flex items-center gap-2">
                    <button
                        type="button"
                        onClick={() =>
                            setVisibleMonth((current) =>
                                shiftMonth(current, -1),
                            )
                        }
                        aria-label="ماه قبل"
                        className="flex size-10 items-center justify-center rounded-xl border border-border bg-background transition hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ChevronRight className="size-4" />
                    </button>
                    <button
                        type="button"
                        onClick={() =>
                            setVisibleMonth((current) => shiftMonth(current, 1))
                        }
                        aria-label="ماه بعد"
                        className="flex size-10 items-center justify-center rounded-xl border border-border bg-background transition hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ChevronLeft className="size-4" />
                    </button>
                </div>
            </div>

            <div className="grid gap-6 p-4 sm:p-6 md:grid-cols-2">
                {visibleMonths.map((month, monthIndex) => {
                    const firstGregorian = persianToGregorianDate(
                        month.year,
                        month.month,
                        1,
                    );
                    const totalDays = daysInPersianMonth(
                        month.year,
                        month.month,
                    );
                    const offset = firstGregorian
                        ? (new Date(firstGregorian + 'T00:00:00Z').getUTCDay() +
                              1) %
                          7
                        : 0;
                    const cellCount = Math.ceil((offset + totalDays) / 7) * 7;

                    return (
                        <section
                            key={String(month.year) + '-' + String(month.month)}
                            className={
                                monthIndex === 1 ? 'hidden md:block' : ''
                            }
                            aria-label={
                                monthNames[month.month - 1] +
                                ' ' +
                                toPersianDigits(month.year)
                            }
                        >
                            <div className="mb-4 text-center">
                                <p className="text-base font-bold">
                                    {monthNames[month.month - 1]}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {toPersianDigits(month.year)}
                                </p>
                            </div>
                            <div className="grid grid-cols-7 gap-1">
                                {weekDays.map((day) => (
                                    <div
                                        key={day}
                                        className="pb-2 text-center text-[0.65rem] font-medium text-muted-foreground sm:text-xs"
                                    >
                                        {day}
                                    </div>
                                ))}
                                {Array.from(
                                    { length: cellCount },
                                    (_, index) => {
                                        const day = index - offset + 1;
                                        if (day < 1 || day > totalDays) {
                                            return (
                                                <span
                                                    key={'empty-' + index}
                                                    className="aspect-square"
                                                />
                                            );
                                        }

                                        const date = persianToGregorianDate(
                                            month.year,
                                            month.month,
                                            day,
                                        );
                                        if (!date) {
                                            return (
                                                <span
                                                    key={'invalid-' + day}
                                                    className="aspect-square"
                                                />
                                            );
                                        }

                                        const isPast = date < today;
                                        const isStart = date === arrival;
                                        const isEnd = date === departure;
                                        const isInside = Boolean(
                                            arrival &&
                                            departure &&
                                            date > arrival &&
                                            date < departure,
                                        );
                                        const isSelectingDeparture = Boolean(
                                            arrival &&
                                            !departure &&
                                            date > arrival,
                                        );
                                        const isNightBlocked =
                                            blockedDates.has(date);
                                        const blockedNightInCandidateStay =
                                            isSelectingDeparture &&
                                            [...blockedDates].some(
                                                (blockedDate) =>
                                                    blockedDate >= arrival &&
                                                    blockedDate < date,
                                            );
                                        const isBlocked = isSelectingDeparture
                                            ? blockedNightInCandidateStay
                                            : isNightBlocked;
                                        const isToday = date === today;
                                        const selected = isStart || isEnd;

                                        return (
                                            <button
                                                key={date}
                                                type="button"
                                                disabled={isPast || isBlocked}
                                                aria-label={
                                                    formatPersianDate(
                                                        date,
                                                        timezone,
                                                    ) +
                                                    (isNightBlocked
                                                        ? '؛ ظرفیت شب اقامت تکمیل است'
                                                        : blockedNightInCandidateStay
                                                          ? '؛ این بازه شامل شبی بدون ظرفیت است'
                                                          : '')
                                                }
                                                aria-pressed={selected}
                                                aria-current={
                                                    isToday ? 'date' : undefined
                                                }
                                                onClick={() => onSelect(date)}
                                                className={[
                                                    'relative flex aspect-square min-h-11 items-center justify-center rounded-xl text-sm tabular-nums transition duration-150 focus-visible:z-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-11',
                                                    selected
                                                        ? 'z-[1] bg-primary font-bold text-primary-foreground shadow-sm'
                                                        : isNightBlocked
                                                          ? 'border border-destructive/25 bg-destructive/5 font-semibold text-destructive'
                                                          : isInside
                                                            ? 'rounded-none bg-primary/10 font-semibold text-primary'
                                                            : isToday
                                                              ? 'border border-primary/50 bg-primary/5 font-semibold text-primary hover:bg-primary/10'
                                                              : 'hover:bg-muted',
                                                    isPast || isBlocked
                                                        ? 'cursor-not-allowed text-muted-foreground/30 opacity-50'
                                                        : '',
                                                ].join(' ')}
                                            >
                                                {toPersianDigits(day)}
                                                {isToday && !selected && (
                                                    <span className="absolute bottom-1 size-1 rounded-full bg-primary" />
                                                )}
                                            </button>
                                        );
                                    },
                                )}
                            </div>
                        </section>
                    );
                })}
            </div>

            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-border/70 bg-muted/20 px-4 py-3 text-xs text-muted-foreground sm:px-6">
                <span className="inline-flex items-center gap-2">
                    <span className="size-2.5 rounded-full bg-primary" />
                    ورود و خروج
                </span>
                <span className="inline-flex items-center gap-2">
                    <span className="size-2.5 rounded-sm bg-primary/20" />
                    بازه اقامت
                </span>
                <span className="inline-flex items-center gap-2">
                    <span className="size-2.5 rounded-full border border-primary/50" />
                    امروز
                </span>
                <span className="inline-flex items-center gap-2">
                    <span className="size-2.5 rounded-full bg-muted-foreground/20" />
                    روزهای گذشته
                </span>
                <span className="inline-flex items-center gap-2">
                    <span className="size-2.5 rounded-full border border-destructive/30 bg-destructive/10" />
                    ظرفیت شب تکمیل
                </span>
            </div>
        </div>
    );
}

function toScaled(value: string): bigint | null {
    const normalized = value.trim().replace(/,/g, '');
    const match = normalized.match(/^(0|[1-9]\d{0,15})(?:\.(\d{1,4}))?$/);
    if (!match) return null;
    return BigInt(match[1] + (match[2] ?? '').padEnd(4, '0'));
}

function fromScaled(value: bigint): string {
    const digits = value.toString().padStart(5, '0');
    const whole = digits.slice(0, -4);
    const fraction = digits.slice(-4).replace(/0+$/, '');
    return fraction ? whole + '.' + fraction : whole;
}

function formatMoney(value: string, currency: string): string {
    const parts = value.split('.');
    const whole = parts[0] || '0';
    const fraction = parts[1] || '';
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '٬');
    const formatted = fraction ? grouped + '٫' + fraction : grouped;
    return toPersianDigits(formatted) + ' ' + currency;
}

function requestKey(): string {
    return (
        globalThis.crypto?.randomUUID?.() ??
        'hospitality-' +
            Date.now().toString(36) +
            '-' +
            Math.random().toString(36).slice(2)
    );
}

export default function HospitalityReservationWizard() {
    const props = usePage().props as unknown as WizardProps;
    const { workspace, branch } = props;
    const base =
        '/workspaces/' +
        workspace.id +
        '/branches/' +
        branch.id +
        '/hospitality';
    const today = useMemo(
        () => dateInTimezone(workspace.timezone),
        [workspace.timezone],
    );

    const [step, setStep] = useState(0);
    const [arrivalDate, setArrivalDate] = useState('');
    const [departureDate, setDepartureDate] = useState('');
    const [guestCount, setGuestCount] = useState(1);
    const [arrivalTime, setArrivalTime] = useState('');
    const [departureTime, setDepartureTime] = useState('');
    const [availability, setAvailability] =
        useState<AvailabilityPayload | null>(null);
    const [availabilityGuestCount, setAvailabilityGuestCount] = useState<
        number | null
    >(null);
    const [selectedRoomId, setSelectedRoomId] = useState('');
    const [selectedRateId, setSelectedRateId] = useState('');
    const [guestName, setGuestName] = useState('');
    const [guestPhone, setGuestPhone] = useState('');
    const [guestEmail, setGuestEmail] = useState('');
    const [taxRate, setTaxRate] = useState('0');
    const [depositAmount, setDepositAmount] = useState('0');
    const [depositAccountId, setDepositAccountId] = useState('');
    const [checkingAvailability, setCheckingAvailability] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [notice, setNotice] = useState('');
    const [success, setSuccess] = useState(false);
    const availabilitySequence = useRef(0);
    const idempotencyAttempt = useRef<{
        fingerprint: string;
        key: string;
    } | null>(null);
    const stepRegionRef = useRef<HTMLElement | null>(null);
    const activeStep = success ? 4 : step;

    useEffect(() => {
        if (activeStep > 0) {
            stepRegionRef.current?.focus();
        }
    }, [activeStep]);

    const nights = nightsBetween(arrivalDate, departureDate);
    const bookableRooms =
        availability?.rooms.filter((room) => room.rates.length > 0) ?? [];
    const selectedRoom = bookableRooms.find(
        (room) => String(room.id) === selectedRoomId,
    );
    const selectedRate = selectedRoom?.rates.find(
        (rate) => String(rate.id) === selectedRateId,
    );
    const depositAccounts = props.financialAccounts.filter(
        (account) =>
            account.currency === workspace.currency &&
            (account.branch_id === null || account.branch_id === branch.id),
    );

    const estimate = useMemo(() => {
        if (!selectedRate || nights < 1) return null;
        const nightly = toScaled(selectedRate.nightlyRate);
        const tax = toScaled(props.canSettle ? taxRate || '0' : '0');
        if (nightly === null || tax === null) return null;

        const subtotal = nightly * BigInt(nights);
        const taxDenominator = BigInt(1_000_000);
        const taxAmount =
            (subtotal * tax + taxDenominator / BigInt(2)) / taxDenominator;

        return {
            subtotal: fromScaled(subtotal),
            tax: fromScaled(taxAmount),
            total: fromScaled(subtotal + taxAmount),
            totalUnits: subtotal + taxAmount,
        };
    }, [selectedRate, nights, props.canSettle, taxRate]);

    async function loadAvailability(
        nextGuestCount = guestCount,
    ): Promise<boolean> {
        if (
            !arrivalDate ||
            !departureDate ||
            departureDate <= arrivalDate ||
            arrivalDate < today
        ) {
            setNotice('تاریخ ورود و خروج را به‌شکل معتبر انتخاب کنید.');
            return false;
        }

        const sequence = ++availabilitySequence.current;
        setCheckingAvailability(true);
        setNotice('');
        setAvailability(null);
        setAvailabilityGuestCount(null);
        setSelectedRoomId('');
        setSelectedRateId('');

        try {
            const query = new URLSearchParams({
                arrival_date: arrivalDate,
                departure_date: departureDate,
                guest_count: String(nextGuestCount),
            });
            const response = await fetch(
                base + '/availability?' + query.toString(),
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );
            const body = (await response.json()) as AvailabilityPayload & {
                message?: string;
                errors?: Record<string, string[]>;
            };

            if (!response.ok) {
                const message = body.errors
                    ? Object.values(body.errors).flat()[0]
                    : body.message;
                throw new Error(
                    message || 'بررسی ظرفیت انجام نشد. دوباره تلاش کنید.',
                );
            }

            if (sequence !== availabilitySequence.current) return false;
            setAvailability(body);
            setAvailabilityGuestCount(nextGuestCount);
            return true;
        } catch (error) {
            if (sequence === availabilitySequence.current) {
                setNotice(
                    error instanceof Error
                        ? error.message
                        : 'ارتباط با سامانه برای بررسی ظرفیت برقرار نشد.',
                );
            }
            return false;
        } finally {
            if (sequence === availabilitySequence.current) {
                setCheckingAvailability(false);
            }
        }
    }

    function chooseDate(date: string) {
        setNotice('');
        availabilitySequence.current += 1;
        setCheckingAvailability(false);
        setAvailability(null);
        setAvailabilityGuestCount(null);
        setSelectedRoomId('');
        setSelectedRateId('');

        if (!arrivalDate || departureDate || date <= arrivalDate) {
            setArrivalDate(date);
            setDepartureDate('');
            return;
        }

        setDepartureDate(date);
    }

    function changeGuestCount(next: number) {
        const bounded = Math.min(300, Math.max(1, next));
        setGuestCount(bounded);
        availabilitySequence.current += 1;
        setCheckingAvailability(false);
        setAvailability(null);
        setAvailabilityGuestCount(null);
        setSelectedRoomId('');
        setSelectedRateId('');
        if (arrivalDate && departureDate) {
            void loadAvailability(bounded);
        } else {
            setNotice('ابتدا تاریخ ورود و خروج را انتخاب کنید.');
        }
    }

    async function continueStep() {
        setNotice('');

        if (step === 0) {
            if (
                !arrivalDate ||
                !departureDate ||
                departureDate <= arrivalDate
            ) {
                setNotice('تاریخ ورود و خروج را روی تقویم انتخاب کنید.');
                return;
            }
            if (arrivalDate < today) {
                setNotice('تاریخ ورود نمی‌تواند در گذشته باشد.');
                return;
            }
            const loaded = await loadAvailability();
            if (loaded) {
                setStep(1);
            }
            return;
        }

        if (step === 1) {
            if (!availability || availabilityGuestCount !== guestCount) {
                setNotice('برای تعداد مهمان فعلی، ابتدا ظرفیت را بررسی کنید.');
                return;
            }
            if (!selectedRoom || !selectedRate) {
                setNotice(
                    'یک اتاق آزاد و تعرفه معتبر برای تمام شب‌ها انتخاب کنید.',
                );
                return;
            }
            setStep(2);
            return;
        }

        if (step === 2) {
            if (!guestName.trim()) {
                setNotice('نام و نام خانوادگی رزروکننده را وارد کنید.');
                return;
            }
            if (
                guestEmail.trim() &&
                !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(guestEmail.trim())
            ) {
                setNotice('نشانی ایمیل واردشده معتبر نیست.');
                return;
            }
            setStep(3);
        }
    }

    function submitReservation() {
        if (!props.canManage || !selectedRoom || !selectedRate || !estimate) {
            setNotice('اطلاعات رزرو کامل نیست یا دسترسی ثبت رزرو ندارید.');
            return;
        }

        const normalizedTax = props.canSettle ? taxRate.trim() || '0' : '0';
        const taxUnits = toScaled(normalizedTax);
        const depositUnits = toScaled(depositAmount.trim() || '0');

        if (
            taxUnits === null ||
            taxUnits > BigInt(1_000_000) ||
            depositUnits === null
        ) {
            setNotice('نرخ مالیات یا مبلغ پیش‌پرداخت معتبر نیست.');
            return;
        }
        if (depositUnits > estimate.totalUnits) {
            setNotice('پیش‌پرداخت نمی‌تواند از مبلغ کل رزرو بیشتر باشد.');
            return;
        }
        if (
            depositUnits > BigInt(0) &&
            (!props.canSettle || !depositAccountId)
        ) {
            setNotice(
                'برای دریافت پیش‌پرداخت، دسترسی مالی و انتخاب حساب معتبر لازم است.',
            );
            return;
        }
        if (
            depositAccountId &&
            !depositAccounts.some(
                (account) => String(account.id) === depositAccountId,
            )
        ) {
            setNotice(
                'حساب مالی انتخاب‌شده برای این شعبه یا واحد پول معتبر نیست.',
            );
            return;
        }

        const payload: Record<string, string | number> = {
            arrival_date: arrivalDate,
            departure_date: departureDate,
            guest_count: guestCount,
            room_id: selectedRoom.id,
            rate_id: selectedRate.id,
            guest_name: guestName.trim(),
            guest_email: guestEmail.trim(),
            guest_phone: guestPhone.trim(),
            tax_rate: normalizedTax,
            deposit_amount: depositAmount.trim() || '0',
        };
        if (arrivalTime) payload.arrival_time = arrivalTime;
        if (departureTime) payload.departure_time = departureTime;
        if (depositUnits > BigInt(0)) {
            payload.deposit_financial_account_id = Number(depositAccountId);
        }

        const fingerprint = JSON.stringify(payload);
        const key =
            idempotencyAttempt.current?.fingerprint === fingerprint
                ? idempotencyAttempt.current.key
                : requestKey();
        idempotencyAttempt.current = { fingerprint, key };

        router.post(
            base + '/reservations',
            { ...payload, idempotency_key: key },
            {
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onError: (errors) => {
                    const entries = Object.entries(errors);
                    const firstMessage = entries
                        .map(([, message]) => message)
                        .find(Boolean);
                    setNotice(
                        firstMessage ||
                            'ثبت رزرو انجام نشد؛ اطلاعات را بررسی کنید.',
                    );

                    if (
                        entries.some(([field]) =>
                            ['arrival_date', 'departure_date'].includes(field),
                        )
                    ) {
                        setStep(0);
                        return;
                    }
                    if (
                        entries.some(([field]) =>
                            ['guest_count', 'room_id', 'rate_id'].includes(
                                field,
                            ),
                        )
                    ) {
                        setAvailability(null);
                        setStep(1);
                        return;
                    }
                    if (
                        entries.some(([field]) =>
                            [
                                'guest_name',
                                'guest_email',
                                'guest_phone',
                            ].includes(field),
                        )
                    ) {
                        setStep(2);
                        return;
                    }
                    setStep(3);
                },
                onSuccess: () => {
                    setNotice('');
                    setSuccess(true);
                    setStep(4);
                    idempotencyAttempt.current = null;
                },
                onFinish: () => setSubmitting(false),
            },
        );
    }

    const stepError =
        notice || Object.values(props.errors ?? {}).find(Boolean) || '';

    return (
        <>
            <Head title="ثبت رزرو اقامتگاه" />
            <div className="mx-auto w-full max-w-7xl space-y-6 px-3 pt-5 pb-12 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href={base + '/reservations'}
                        className="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    >
                        <ArrowRight className="size-4" />
                        بازگشت به رزروها
                    </Link>
                    <span className="inline-flex items-center gap-2 rounded-full border border-border/70 bg-card px-3 py-2 text-xs text-muted-foreground">
                        <ShieldCheck className="size-4 text-primary" />
                        ثبت امن در فضای کاری {workspace.name}
                    </span>
                </div>

                <header
                    className="overflow-hidden rounded-[1.8rem] border border-primary/10 bg-gradient-to-br from-primary/10 via-card to-card p-5 shadow-sm sm:p-7"
                    data-lenya-tour-target="hospitality-reservation-wizard-overview"
                >
                    <div className="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                        <div className="max-w-2xl">
                            <p className="mb-2 text-xs font-bold tracking-wide text-primary">
                                LENYA · HOSPITALITY
                            </p>
                            <h1 className="text-2xl font-black tracking-tight sm:text-3xl">
                                رزرو اقامتگاه، ساده و مرحله‌به‌مرحله
                            </h1>
                            <p className="mt-3 text-sm leading-7 text-muted-foreground">
                                تاریخ‌ها را انتخاب کنید، ظرفیت واقعی را ببینید و
                                پیش از ثبت نهایی، تمام جزئیات اقامت را مرور
                                کنید.
                            </p>
                        </div>
                        <div className="rounded-2xl border border-border/70 bg-background/80 px-4 py-3 text-sm">
                            <p className="text-xs text-muted-foreground">
                                شعبه فعال
                            </p>
                            <p className="mt-1 font-semibold">{branch.name}</p>
                        </div>
                    </div>
                </header>

                <nav
                    aria-label="مراحل ثبت رزرو"
                    data-lenya-tour-target="hospitality-reservation-wizard-steps"
                    className="rounded-2xl border border-border/70 bg-card p-3 shadow-sm sm:p-4"
                >
                    <div className="mb-3 hidden h-1.5 overflow-hidden rounded-full bg-muted sm:block">
                        <div
                            className="h-full rounded-full bg-primary transition-all duration-300"
                            style={{
                                width:
                                    ((activeStep + 1) / stages.length) * 100 +
                                    '%',
                            }}
                        />
                    </div>
                    <ol className="grid grid-cols-5 gap-1 sm:gap-3">
                        {stages.map((stage, index) => {
                            const Icon = stage.icon;
                            const completed = index < activeStep;
                            const current = index === activeStep;
                            return (
                                <li key={stage.title}>
                                    <button
                                        type="button"
                                        disabled={
                                            index >= activeStep || success
                                        }
                                        onClick={() => setStep(index)}
                                        aria-current={
                                            current ? 'step' : undefined
                                        }
                                        className={[
                                            'flex w-full flex-col items-center gap-2 rounded-xl px-1 py-2 text-center transition',
                                            current
                                                ? 'bg-primary/8 text-primary'
                                                : completed
                                                  ? 'text-foreground'
                                                  : 'text-muted-foreground/70',
                                            index < activeStep && !success
                                                ? 'cursor-pointer hover:bg-muted'
                                                : 'cursor-default',
                                        ].join(' ')}
                                    >
                                        <span
                                            className={[
                                                'flex size-9 items-center justify-center rounded-full border text-xs font-bold transition sm:size-10',
                                                current
                                                    ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                                    : completed
                                                      ? 'border-primary/20 bg-primary/10 text-primary'
                                                      : 'border-border bg-muted/40',
                                            ].join(' ')}
                                        >
                                            {completed ? (
                                                <Check className="size-4" />
                                            ) : (
                                                <Icon className="size-4" />
                                            )}
                                        </span>
                                        <span className="hidden text-xs font-semibold sm:block">
                                            {stage.title}
                                        </span>
                                        <span className="text-[0.62rem] font-semibold sm:hidden">
                                            {stage.short}
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ol>
                </nav>

                {!props.canManage && (
                    <div
                        role="status"
                        className="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 text-sm leading-7"
                    >
                        دسترسی ثبت رزرو برای این حساب فعال نیست. برای ادامه با
                        مدیر فضای کاری تماس بگیرید.
                    </div>
                )}

                {stepError && !success && (
                    <div
                        role="alert"
                        aria-live="polite"
                        className="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm leading-6 text-destructive"
                    >
                        {stepError}
                    </div>
                )}

                {success ? (
                    <section
                        ref={stepRegionRef}
                        tabIndex={-1}
                        aria-label="ثبت رزرو با موفقیت انجام شد"
                        data-lenya-tour-target="hospitality-reservation-wizard-current-step"
                        className="hospitality-reservation-step mx-auto max-w-2xl rounded-[1.8rem] border border-emerald-500/20 bg-card p-6 text-center shadow-sm sm:p-10"
                    >
                        <span className="mx-auto flex size-16 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-600">
                            <CheckCircle2 className="size-9" />
                        </span>
                        <h2 className="mt-5 text-2xl font-black">
                            رزرو با موفقیت ثبت شد
                        </h2>
                        <p className="mx-auto mt-3 max-w-lg text-sm leading-7 text-muted-foreground">
                            اطلاعات رزرو در سامانه ثبت شد. وضعیت ظرفیت و مبلغ
                            نهایی در سمت سرور کنترل شده است.
                        </p>
                        <div className="mt-7 flex flex-col justify-center gap-2 sm:flex-row">
                            <Button asChild>
                                <Link href={base + '/reservations'}>
                                    مشاهده رزروها
                                    <ArrowLeft className="size-4" />
                                </Link>
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.visit(base + '/reservations/new')
                                }
                            >
                                ثبت رزرو دیگر
                            </Button>
                        </div>
                    </section>
                ) : (
                    <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
                        <main
                            key={step}
                            ref={stepRegionRef}
                            tabIndex={-1}
                            aria-label={'مرحله ' + stages[activeStep]?.title}
                            data-lenya-tour-target="hospitality-reservation-wizard-current-step"
                            className="hospitality-reservation-step min-w-0 space-y-5"
                        >
                            {step === 0 && (
                                <section className="space-y-5">
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div
                                            className={
                                                'rounded-2xl border p-4 transition ' +
                                                (arrivalDate
                                                    ? 'border-primary/40 bg-primary/5'
                                                    : 'border-border bg-card')
                                            }
                                        >
                                            <p className="text-xs text-muted-foreground">
                                                تاریخ ورود
                                            </p>
                                            <p className="mt-2 text-lg font-bold tabular-nums">
                                                {arrivalDate
                                                    ? formatPersianDate(
                                                          arrivalDate,
                                                          workspace.timezone,
                                                      )
                                                    : 'انتخاب نشده'}
                                            </p>
                                        </div>
                                        <div
                                            className={
                                                'rounded-2xl border p-4 transition ' +
                                                (departureDate
                                                    ? 'border-primary/40 bg-primary/5'
                                                    : 'border-border bg-card')
                                            }
                                        >
                                            <p className="text-xs text-muted-foreground">
                                                تاریخ خروج
                                            </p>
                                            <p className="mt-2 text-lg font-bold tabular-nums">
                                                {departureDate
                                                    ? formatPersianDate(
                                                          departureDate,
                                                          workspace.timezone,
                                                      )
                                                    : 'انتخاب نشده'}
                                            </p>
                                        </div>
                                    </div>
                                    <PersianDateRangeCalendar
                                        arrival={arrivalDate}
                                        departure={departureDate}
                                        today={today}
                                        timezone={workspace.timezone}
                                        base={base}
                                        guestCount={guestCount}
                                        onSelect={chooseDate}
                                    />
                                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border/70 bg-card p-4">
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                مدت اقامت
                                            </p>
                                            <p className="mt-1 text-xl font-black">
                                                {nights > 0
                                                    ? toPersianDigits(nights) +
                                                      ' شب'
                                                    : 'پس از انتخاب تاریخ خروج'}
                                            </p>
                                        </div>
                                        <p className="max-w-sm text-xs leading-6 text-muted-foreground">
                                            روزهای گذشته قابل انتخاب نیستند. با
                                            تغییر تاریخ، ظرفیت و تعرفه دوباره از
                                            سرور بررسی می‌شوند.
                                        </p>
                                    </div>
                                </section>
                            )}

                            {step === 1 && (
                                <section className="space-y-5">
                                    <div className="rounded-2xl border border-border/70 bg-card p-4 sm:p-5">
                                        <div className="flex items-center gap-3">
                                            <span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                                <Users className="size-5" />
                                            </span>
                                            <div>
                                                <h2 className="font-bold">
                                                    تعداد مهمانان
                                                </h2>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    ظرفیت بر اساس تعداد کل
                                                    مهمانان بررسی می‌شود.
                                                </p>
                                            </div>
                                        </div>
                                        <div className="mt-4 flex flex-wrap items-center justify-between gap-4">
                                            <div className="flex items-center gap-3">
                                                <button
                                                    type="button"
                                                    disabled={guestCount <= 1}
                                                    onClick={() =>
                                                        changeGuestCount(
                                                            guestCount - 1,
                                                        )
                                                    }
                                                    aria-label="کاهش تعداد مهمان"
                                                    className="flex size-11 items-center justify-center rounded-xl border border-border bg-background transition hover:bg-muted disabled:opacity-40"
                                                >
                                                    <Minus className="size-4" />
                                                </button>
                                                <span className="min-w-12 text-center text-2xl font-black tabular-nums">
                                                    {toPersianDigits(
                                                        guestCount,
                                                    )}
                                                </span>
                                                <button
                                                    type="button"
                                                    disabled={guestCount >= 300}
                                                    onClick={() =>
                                                        changeGuestCount(
                                                            guestCount + 1,
                                                        )
                                                    }
                                                    aria-label="افزایش تعداد مهمان"
                                                    className="flex size-11 items-center justify-center rounded-xl border border-border bg-background transition hover:bg-muted disabled:opacity-40"
                                                >
                                                    <Plus className="size-4" />
                                                </button>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={checkingAvailability}
                                                onClick={() =>
                                                    void loadAvailability()
                                                }
                                            >
                                                {checkingAvailability ? (
                                                    <LoaderCircle className="size-4 animate-spin" />
                                                ) : (
                                                    <CalendarDays className="size-4" />
                                                )}
                                                بررسی دوباره ظرفیت
                                            </Button>
                                        </div>
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-2 rounded-2xl border border-border/70 bg-card p-4 text-sm">
                                            <span className="inline-flex items-center gap-2 font-semibold">
                                                <Clock3 className="size-4 text-muted-foreground" />
                                                ساعت ورود
                                                <span className="text-xs font-normal text-muted-foreground">
                                                    (اختیاری)
                                                </span>
                                            </span>
                                            <Input
                                                type="time"
                                                value={arrivalTime}
                                                onChange={(event) =>
                                                    setArrivalTime(
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <label className="grid gap-2 rounded-2xl border border-border/70 bg-card p-4 text-sm">
                                            <span className="inline-flex items-center gap-2 font-semibold">
                                                <Clock3 className="size-4 text-muted-foreground" />
                                                ساعت خروج
                                                <span className="text-xs font-normal text-muted-foreground">
                                                    (اختیاری)
                                                </span>
                                            </span>
                                            <Input
                                                type="time"
                                                value={departureTime}
                                                onChange={(event) =>
                                                    setDepartureTime(
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>

                                    {checkingAvailability && (
                                        <div
                                            role="status"
                                            className="flex items-center gap-3 rounded-2xl border border-primary/20 bg-primary/5 p-4 text-sm text-muted-foreground"
                                        >
                                            <LoaderCircle className="size-5 animate-spin text-primary" />
                                            در حال بررسی ظرفیت و تعرفه‌های معتبر
                                            این بازه…
                                        </div>
                                    )}

                                    {availability &&
                                        availabilityGuestCount ===
                                            guestCount && (
                                            <div className="space-y-3">
                                                <div className="flex flex-wrap items-end justify-between gap-2">
                                                    <div>
                                                        <h2 className="font-bold">
                                                            انتخاب اتاق و تعرفه
                                                        </h2>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {toPersianDigits(
                                                                availability
                                                                    .rooms
                                                                    .length,
                                                            )}{' '}
                                                            اتاق دارای ظرفیت و
                                                            تعرفه معتبر پیدا شد.
                                                        </p>
                                                    </div>
                                                    <span className="text-xs text-muted-foreground">
                                                        {formatPersianDate(
                                                            arrivalDate,
                                                            workspace.timezone,
                                                        )}{' '}
                                                        تا{' '}
                                                        {formatPersianDate(
                                                            departureDate,
                                                            workspace.timezone,
                                                        )}
                                                    </span>
                                                </div>

                                                {bookableRooms.length === 0 ? (
                                                    <div
                                                        role="status"
                                                        className="rounded-2xl border border-dashed border-border bg-card p-6 text-center"
                                                    >
                                                        <BedDouble className="mx-auto size-8 text-muted-foreground" />
                                                        <p className="mt-3 font-semibold">
                                                            در این بازه اتاقی در
                                                            دسترس نیست
                                                        </p>
                                                        <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                                            تاریخ‌ها یا تعداد
                                                            مهمانان را تغییر
                                                            دهید و ظرفیت را
                                                            دوباره بررسی کنید.
                                                        </p>
                                                        <Button
                                                            variant="outline"
                                                            className="mt-4"
                                                            onClick={() =>
                                                                setStep(0)
                                                            }
                                                        >
                                                            تغییر تاریخ‌ها
                                                        </Button>
                                                    </div>
                                                ) : (
                                                    <div className="grid gap-3">
                                                        {bookableRooms.map(
                                                            (room) => {
                                                                const isSelected =
                                                                    selectedRoomId ===
                                                                    String(
                                                                        room.id,
                                                                    );
                                                                return (
                                                                    <article
                                                                        key={
                                                                            room.id
                                                                        }
                                                                        className={
                                                                            'rounded-2xl border bg-card p-4 transition ' +
                                                                            (isSelected
                                                                                ? 'border-primary/50 ring-2 ring-primary/10'
                                                                                : 'border-border/70 hover:border-primary/30')
                                                                        }
                                                                    >
                                                                        <button
                                                                            type="button"
                                                                            aria-pressed={
                                                                                isSelected
                                                                            }
                                                                            onClick={() => {
                                                                                setSelectedRoomId(
                                                                                    String(
                                                                                        room.id,
                                                                                    ),
                                                                                );
                                                                                setSelectedRateId(
                                                                                    room
                                                                                        .rates
                                                                                        .length ===
                                                                                        1
                                                                                        ? String(
                                                                                              room
                                                                                                  .rates[0]
                                                                                                  .id,
                                                                                          )
                                                                                        : '',
                                                                                );
                                                                            }}
                                                                            className="flex w-full items-start justify-between gap-3 text-right"
                                                                        >
                                                                            <span className="flex min-w-0 items-start gap-3">
                                                                                <span
                                                                                    className={
                                                                                        'flex size-11 shrink-0 items-center justify-center rounded-xl ' +
                                                                                        (isSelected
                                                                                            ? 'bg-primary text-primary-foreground'
                                                                                            : 'bg-muted text-muted-foreground')
                                                                                    }
                                                                                >
                                                                                    <BedDouble className="size-5" />
                                                                                </span>
                                                                                <span className="min-w-0">
                                                                                    <span className="block font-bold">
                                                                                        اتاق{' '}
                                                                                        {
                                                                                            room.roomNumber
                                                                                        }
                                                                                    </span>
                                                                                    <span className="mt-1 block text-xs text-muted-foreground">
                                                                                        {
                                                                                            room.roomTypeName
                                                                                        }
                                                                                        {room.floor
                                                                                            ? ' · طبقه ' +
                                                                                              room.floor
                                                                                            : ''}
                                                                                    </span>
                                                                                    <span className="mt-1 block text-xs text-muted-foreground">
                                                                                        ظرفیت{' '}
                                                                                        {toPersianDigits(
                                                                                            room.capacity,
                                                                                        )}{' '}
                                                                                        نفر
                                                                                    </span>
                                                                                </span>
                                                                            </span>
                                                                            <span
                                                                                className={
                                                                                    'mt-1 flex size-6 shrink-0 items-center justify-center rounded-full border ' +
                                                                                    (isSelected
                                                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                                                        : 'border-border')
                                                                                }
                                                                            >
                                                                                {isSelected && (
                                                                                    <Check className="size-3.5" />
                                                                                )}
                                                                            </span>
                                                                        </button>
                                                                        {isSelected && (
                                                                            <div className="mt-4 border-t border-border/70 pt-4">
                                                                                <p className="mb-2 text-xs font-semibold text-muted-foreground">
                                                                                    تعرفه
                                                                                    معتبر
                                                                                    برای
                                                                                    تمام
                                                                                    شب‌های
                                                                                    اقامت
                                                                                </p>
                                                                                {room
                                                                                    .rates
                                                                                    .length ===
                                                                                0 ? (
                                                                                    <p className="text-sm text-muted-foreground">
                                                                                        برای
                                                                                        این
                                                                                        اتاق
                                                                                        تعرفه
                                                                                        معتبری
                                                                                        در
                                                                                        بازه
                                                                                        انتخابی
                                                                                        وجود
                                                                                        ندارد.
                                                                                    </p>
                                                                                ) : (
                                                                                    <div className="grid gap-2 sm:grid-cols-2">
                                                                                        {room.rates.map(
                                                                                            (
                                                                                                rate,
                                                                                            ) => {
                                                                                                const rateSelected =
                                                                                                    selectedRateId ===
                                                                                                    String(
                                                                                                        rate.id,
                                                                                                    );
                                                                                                return (
                                                                                                    <button
                                                                                                        key={
                                                                                                            rate.id
                                                                                                        }
                                                                                                        type="button"
                                                                                                        aria-pressed={
                                                                                                            rateSelected
                                                                                                        }
                                                                                                        onClick={() =>
                                                                                                            setSelectedRateId(
                                                                                                                String(
                                                                                                                    rate.id,
                                                                                                                ),
                                                                                                            )
                                                                                                        }
                                                                                                        className={
                                                                                                            'rounded-xl border p-3 text-right transition ' +
                                                                                                            (rateSelected
                                                                                                                ? 'border-primary bg-primary/5'
                                                                                                                : 'border-border hover:border-primary/30')
                                                                                                        }
                                                                                                    >
                                                                                                        <span className="flex items-center justify-between gap-2">
                                                                                                            <span className="text-sm font-bold">
                                                                                                                {
                                                                                                                    rate.name
                                                                                                                }
                                                                                                            </span>
                                                                                                            {rateSelected && (
                                                                                                                <Check className="size-4 text-primary" />
                                                                                                            )}
                                                                                                        </span>
                                                                                                        <span className="mt-2 block text-sm font-semibold tabular-nums">
                                                                                                            {formatMoney(
                                                                                                                rate.nightlyRate,
                                                                                                                rate.currency,
                                                                                                            )}
                                                                                                        </span>
                                                                                                        <span className="mt-1 block text-[0.68rem] text-muted-foreground">
                                                                                                            هر
                                                                                                            شب
                                                                                                            ·
                                                                                                            حداقل{' '}
                                                                                                            {toPersianDigits(
                                                                                                                rate.minimumNights,
                                                                                                            )}{' '}
                                                                                                            شب
                                                                                                        </span>
                                                                                                    </button>
                                                                                                );
                                                                                            },
                                                                                        )}
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                        )}
                                                                    </article>
                                                                );
                                                            },
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                    {!availability && !checkingAvailability && (
                                        <div className="rounded-2xl border border-dashed border-border bg-card p-5 text-sm leading-7 text-muted-foreground">
                                            پس از انتخاب تعداد مهمان، ظرفیت و
                                            تعرفه‌های معتبر از سرور دریافت
                                            می‌شوند.
                                        </div>
                                    )}
                                </section>
                            )}

                            {step === 2 && (
                                <section className="space-y-4 rounded-[1.6rem] border border-border/70 bg-card p-4 shadow-sm sm:p-6">
                                    <div className="flex items-center gap-3">
                                        <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                            <UserRound className="size-5" />
                                        </span>
                                        <div>
                                            <h2 className="font-bold">
                                                اطلاعات رزروکننده
                                            </h2>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                اطلاعات تماس فرد مسئول این رزرو
                                                را وارد کنید.
                                            </p>
                                        </div>
                                    </div>
                                    <label className="grid gap-2 text-sm font-semibold">
                                        نام و نام خانوادگی
                                        <Input
                                            autoComplete="name"
                                            required
                                            maxLength={180}
                                            value={guestName}
                                            onChange={(event) =>
                                                setGuestName(event.target.value)
                                            }
                                            placeholder="نام کامل رزروکننده"
                                        />
                                    </label>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <label className="grid gap-2 text-sm font-semibold">
                                            شماره تماس{' '}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                (اختیاری)
                                            </span>
                                            <Input
                                                type="tel"
                                                dir="ltr"
                                                autoComplete="tel"
                                                maxLength={40}
                                                value={guestPhone}
                                                onChange={(event) =>
                                                    setGuestPhone(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="09xx xxx xxxx"
                                            />
                                        </label>
                                        <label className="grid gap-2 text-sm font-semibold">
                                            ایمیل{' '}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                (اختیاری)
                                            </span>
                                            <Input
                                                type="email"
                                                dir="ltr"
                                                autoComplete="email"
                                                maxLength={190}
                                                value={guestEmail}
                                                onChange={(event) =>
                                                    setGuestEmail(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="name@example.com"
                                            />
                                        </label>
                                    </div>
                                    <p className="rounded-xl bg-muted/40 px-4 py-3 text-xs leading-6 text-muted-foreground">
                                        اطلاعات تماس فقط برای ثبت همین رزرو ارسال
                                        می‌شوند و در نشانی صفحه یا حافظه محلی
                                        مرورگر ذخیره نخواهند شد.
                                    </p>
                                </section>
                            )}

                            {step === 3 && (
                                <section className="space-y-4">
                                    <div className="rounded-[1.6rem] border border-border/70 bg-card p-4 shadow-sm sm:p-6">
                                        <div className="flex items-center gap-3">
                                            <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                                <ClipboardCheck className="size-5" />
                                            </span>
                                            <div>
                                                <h2 className="font-bold">
                                                    بازبینی اطلاعات رزرو
                                                </h2>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    پیش از ثبت نهایی، تاریخ‌ها و
                                                    مشخصات را بررسی کنید.
                                                </p>
                                            </div>
                                        </div>
                                        <dl className="mt-5 grid gap-3 sm:grid-cols-2">
                                            <div className="rounded-xl bg-muted/35 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    اقامتگاه / شعبه
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {workspace.name} ·{' '}
                                                    {branch.name}
                                                </dd>
                                            </div>
                                            <div className="rounded-xl bg-muted/35 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    اتاق و نوع اتاق
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {selectedRoom
                                                        ? 'اتاق ' +
                                                          selectedRoom.roomNumber +
                                                          ' · ' +
                                                          selectedRoom.roomTypeName
                                                        : '—'}
                                                </dd>
                                            </div>
                                            <div className="rounded-xl bg-muted/35 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    ورود
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {formatPersianDate(
                                                        arrivalDate,
                                                        workspace.timezone,
                                                    )}{' '}
                                                    {arrivalTime
                                                        ? '· ' + arrivalTime
                                                        : ''}
                                                </dd>
                                            </div>
                                            <div className="rounded-xl bg-muted/35 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    خروج
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {formatPersianDate(
                                                        departureDate,
                                                        workspace.timezone,
                                                    )}{' '}
                                                    {departureTime
                                                        ? '· ' + departureTime
                                                        : ''}
                                                </dd>
                                            </div>
                                            <div className="rounded-xl bg-muted/35 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    مدت اقامت
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {toPersianDigits(nights)} شب
                                                </dd>
                                            </div>
                                            <div className="rounded-xl bg-muted/35 p-3">
                                                <dt className="text-xs text-muted-foreground">
                                                    تعداد مهمانان
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {toPersianDigits(
                                                        guestCount,
                                                    )}{' '}
                                                    نفر
                                                </dd>
                                            </div>
                                            <div className="rounded-xl bg-muted/35 p-3 sm:col-span-2">
                                                <dt className="text-xs text-muted-foreground">
                                                    رزروکننده
                                                </dt>
                                                <dd className="mt-1 font-semibold">
                                                    {guestName}
                                                </dd>
                                                <dd
                                                    className="mt-1 text-xs text-muted-foreground"
                                                    dir="ltr"
                                                >
                                                    {[guestPhone, guestEmail]
                                                        .filter(Boolean)
                                                        .join(' · ') ||
                                                        'اطلاعات تماس اختیاری ثبت نشده است'}
                                                </dd>
                                            </div>
                                        </dl>
                                        {selectedRate && estimate && (
                                            <div className="mt-4 rounded-2xl border border-primary/15 bg-primary/5 p-4">
                                                <h3 className="font-bold">
                                                    جزئیات مبلغ اقامت
                                                </h3>
                                                <div className="mt-3 space-y-2 text-sm">
                                                    <div className="flex items-center justify-between gap-3">
                                                        <span className="text-muted-foreground">
                                                            تعرفه هر شب
                                                        </span>
                                                        <strong className="tabular-nums">
                                                            {formatMoney(
                                                                selectedRate.nightlyRate,
                                                                selectedRate.currency,
                                                            )}
                                                        </strong>
                                                    </div>
                                                    <div className="flex items-center justify-between gap-3">
                                                        <span className="text-muted-foreground">
                                                            مبلغ پایه برای{' '}
                                                            {toPersianDigits(
                                                                nights,
                                                            )}{' '}
                                                            شب
                                                        </span>
                                                        <strong className="tabular-nums">
                                                            {formatMoney(
                                                                estimate.subtotal,
                                                                workspace.currency,
                                                            )}
                                                        </strong>
                                                    </div>
                                                    <div className="flex items-center justify-between gap-3">
                                                        <span className="text-muted-foreground">
                                                            مالیات تخمینی
                                                        </span>
                                                        <strong className="tabular-nums">
                                                            {formatMoney(
                                                                estimate.tax,
                                                                workspace.currency,
                                                            )}
                                                        </strong>
                                                    </div>
                                                    <div className="flex items-center justify-between gap-3 border-t border-primary/15 pt-3">
                                                        <span className="font-semibold">
                                                            مبلغ تخمینی کل
                                                        </span>
                                                        <strong className="text-lg font-black text-primary tabular-nums">
                                                            {formatMoney(
                                                                estimate.total,
                                                                workspace.currency,
                                                            )}
                                                        </strong>
                                                    </div>
                                                </div>
                                                <p className="mt-3 text-[0.7rem] leading-6 text-muted-foreground">
                                                    مبلغ نهایی، مالیات و قواعد
                                                    گردکردن ارز هنگام ثبت رزرو
                                                    دوباره در سرور محاسبه و
                                                    اعتبارسنجی می‌شوند.
                                                </p>
                                            </div>
                                        )}
                                    </div>

                                    {props.canSettle && (
                                        <div className="space-y-3 rounded-[1.6rem] border border-border/70 bg-card p-4 sm:p-6">
                                            <div>
                                                <h3 className="font-bold">
                                                    جزئیات مالی (اختیاری)
                                                </h3>
                                                <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                                    مقادیر مالی فقط با دسترسی
                                                    معتبر ثبت می‌شوند؛ مبلغ قطعی
                                                    در سمت سرور محاسبه خواهد شد.
                                                </p>
                                            </div>
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <label className="grid gap-2 text-sm font-semibold">
                                                    مالیات رزرو (%)
                                                    <Input
                                                        type="number"
                                                        min="0"
                                                        max="100"
                                                        step="0.0001"
                                                        value={taxRate}
                                                        onChange={(event) =>
                                                            setTaxRate(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                                <label className="grid gap-2 text-sm font-semibold">
                                                    پیش‌پرداخت (
                                                    {workspace.currency})
                                                    <Input
                                                        type="number"
                                                        min="0"
                                                        step="0.0001"
                                                        value={depositAmount}
                                                        onChange={(event) =>
                                                            setDepositAmount(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </div>
                                            {toScaled(depositAmount || '0') !==
                                                null &&
                                                toScaled(
                                                    depositAmount || '0',
                                                )! > BigInt(0) && (
                                                    <label className="grid gap-2 text-sm font-semibold">
                                                        حساب دریافت پیش‌پرداخت
                                                        <select
                                                            value={
                                                                depositAccountId
                                                            }
                                                            onChange={(event) =>
                                                                setDepositAccountId(
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="h-11 w-full rounded-xl border border-input bg-background px-3 text-sm font-normal"
                                                            required
                                                        >
                                                            <option value="">
                                                                انتخاب حساب مالی
                                                            </option>
                                                            {depositAccounts.map(
                                                                (account) => (
                                                                    <option
                                                                        key={
                                                                            account.id
                                                                        }
                                                                        value={
                                                                            account.id
                                                                        }
                                                                    >
                                                                        {
                                                                            account.name
                                                                        }
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                    </label>
                                                )}
                                            {toScaled(depositAmount || '0') !==
                                                null &&
                                                toScaled(
                                                    depositAmount || '0',
                                                )! > BigInt(0) &&
                                                depositAccounts.length ===
                                                    0 && (
                                                    <p
                                                        role="status"
                                                        className="rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-xs leading-6 text-muted-foreground"
                                                    >
                                                        حساب مالی فعال و سازگار
                                                        با ارز و شعبه برای
                                                        دریافت پیش‌پرداخت در
                                                        دسترس نیست.
                                                    </p>
                                                )}
                                        </div>
                                    )}
                                </section>
                            )}

                            <div className="flex flex-col-reverse justify-between gap-2 border-t border-border/70 pt-4 sm:flex-row">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        step === 0
                                            ? router.visit(
                                                  base + '/reservations',
                                              )
                                            : setStep(step - 1)
                                    }
                                    disabled={
                                        checkingAvailability || submitting
                                    }
                                    className="min-h-11"
                                >
                                    <ArrowRight className="size-4" />
                                    {step === 0 ? 'انصراف' : 'مرحله قبل'}
                                </Button>
                                {step < 3 ? (
                                    <Button
                                        type="button"
                                        onClick={() => void continueStep()}
                                        disabled={
                                            !props.canManage ||
                                            checkingAvailability ||
                                            submitting
                                        }
                                        className="min-h-11"
                                    >
                                        ادامه
                                        <ArrowLeft className="size-4" />
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        onClick={submitReservation}
                                        disabled={
                                            !props.canManage ||
                                            submitting ||
                                            !selectedRate ||
                                            !estimate
                                        }
                                        className="min-h-11"
                                    >
                                        {submitting ? (
                                            <LoaderCircle className="size-4 animate-spin" />
                                        ) : (
                                            <CheckCircle2 className="size-4" />
                                        )}
                                        {submitting
                                            ? 'در حال ثبت رزرو…'
                                            : 'تأیید و ثبت نهایی'}
                                    </Button>
                                )}
                            </div>
                        </main>

                        <aside className="hidden xl:block">
                            <div className="sticky top-6 space-y-3 rounded-[1.6rem] border border-border/70 bg-card p-5 shadow-sm">
                                <h2 className="font-bold">خلاصه اقامت</h2>
                                <div className="space-y-3 text-sm">
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            تاریخ‌ها
                                        </p>
                                        <p className="mt-1 font-semibold">
                                            {arrivalDate
                                                ? formatPersianDate(
                                                      arrivalDate,
                                                      workspace.timezone,
                                                  )
                                                : '—'}
                                            {' تا '}
                                            {departureDate
                                                ? formatPersianDate(
                                                      departureDate,
                                                      workspace.timezone,
                                                  )
                                                : '—'}
                                        </p>
                                    </div>
                                    <div className="flex items-center justify-between border-t border-border/70 pt-3">
                                        <span className="text-muted-foreground">
                                            شب‌ها
                                        </span>
                                        <strong>
                                            {toPersianDigits(nights)}
                                        </strong>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            مهمانان
                                        </span>
                                        <strong>
                                            {toPersianDigits(guestCount)}
                                        </strong>
                                    </div>
                                    {selectedRate && estimate && (
                                        <>
                                            <div className="border-t border-border/70 pt-3">
                                                <p className="text-xs text-muted-foreground">
                                                    تعرفه هر شب
                                                </p>
                                                <p className="mt-1 font-semibold">
                                                    {formatMoney(
                                                        selectedRate.nightlyRate,
                                                        selectedRate.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">
                                                    مبلغ پایه
                                                </span>
                                                <strong>
                                                    {formatMoney(
                                                        estimate.subtotal,
                                                        workspace.currency,
                                                    )}
                                                </strong>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">
                                                    مالیات تخمینی
                                                </span>
                                                <strong>
                                                    {formatMoney(
                                                        estimate.tax,
                                                        workspace.currency,
                                                    )}
                                                </strong>
                                            </div>
                                            <div className="border-t border-border/70 pt-3">
                                                <p className="text-xs text-muted-foreground">
                                                    مبلغ تخمینی
                                                </p>
                                                <p className="mt-1 text-xl font-black text-primary">
                                                    {formatMoney(
                                                        estimate.total,
                                                        workspace.currency,
                                                    )}
                                                </p>
                                            </div>
                                        </>
                                    )}
                                </div>
                                <p className="rounded-xl bg-muted/40 p-3 text-[0.7rem] leading-6 text-muted-foreground">
                                    این مبلغ برآورد رابط کاربری است. اعتبار
                                    تعرفه، مالیات، گردکردن ارز و مبلغ قطعی هنگام
                                    ثبت دوباره در سرور محاسبه می‌شوند.
                                </p>
                            </div>
                        </aside>
                    </div>
                )}
            </div>
        </>
    );
}
