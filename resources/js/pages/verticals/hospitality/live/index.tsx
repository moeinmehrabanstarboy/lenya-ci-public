import { Head, Link, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { compareDecimalAmounts } from '@/lib/finance';
import { normalizeLocale, translate } from '@/lib/locale';
import type { FormDataConvertible } from '@inertiajs/core';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';

import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';
import TaskDisclosure from '@/components/workspaces/core/TaskDisclosure';
import {
    BedDouble,
    CalendarDays,
    CheckCircle2,
    ClipboardList,
    CreditCard,
    DoorOpen,
    Plus,
    RefreshCw,
    ShieldCheck,
} from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import WorkspaceBranchSwitcher from '@/components/workspaces/core/WorkspaceBranchSwitcher';
import { VerticalHomeLink } from '@/components/verticals/vertical-home-link';
import { Input } from '@/components/ui/input';
import { MoneyInput } from '@/components/ui/money-input';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    formatPersianDate,
    formatPersianDateTime,
    getTehranTodayGregorianDate,
} from '@/lib/persian-calendar';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type RoomType = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    capacity: number;
    bed_configuration: string | null;
    amenities: string[] | string | null;
    is_active: boolean;
};
type Room = {
    id: number;
    room_type_id: number;
    room_number: string;
    floor: string | null;
    operational_status: string;
    revision: number;
    internal_note: string | null;
    room_type_name: string;
    capacity: number;
};
type AvailabilityRate = {
    id: number;
    name: string;
    nightlyRate: string;
    currency: string;
    minimumNights: number;
    maxOccupancy: number;
};
type AvailabilityRoom = {
    id: number;
    roomTypeId: number;
    roomNumber: string;
    floor: string | null;
    roomTypeName: string;
    capacity: number;
    rates: AvailabilityRate[];
};
type Rate = {
    id: number;
    room_type_id: number;
    name: string;
    nightly_rate: string;
    currency: string;
    valid_from: string;
    valid_until: string | null;
    minimum_nights: number;
    max_occupancy: number;
};
type ReservationEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type ReservationDepositRefund = {
    id: number;
    amount: string;
    currency: string;
    financialAccountId: number;
    financialAccountName: string | null;
    ledgerEntryId: number;
    refundedAt: string;
};
type Reservation = {
    id: number;
    room_id: number;
    room_type_id: number;
    rate_id: number;
    guest_name: string;
    guest_email: string | null;
    guest_phone: string | null;
    guest_count: number;
    arrival_date: string;
    departure_date: string;
    arrival_time: string | null;
    departure_time: string | null;
    status: string;
    revision: number;
    nightly_rate_snapshot: string | null;
    subtotal_amount: string | null;
    tax_rate: string | null;
    tax_amount: string | null;
    total_amount: string | null;
    deposit_amount: string | null;
    penalty_amount: string | null;
    deposit_refundable_amount: string | null;
    currency: string;
    created_at: string;
    room_number: string;
    room_type_name: string;
    events: ReservationEvent[];
    depositRefunds: ReservationDepositRefund[];
};
type FolioItem = {
    id: number;
    kind: string;
    description: string;
    quantity: string;
    unit_amount: string;
    subtotal_amount: string;
    tax_rate: string;
    tax_amount: string;
    total_amount: string;
    currency: string;
};
type FolioPayment = {
    id: number;
    payment_type: string;
    amount: string;
    currency: string;
    ledger_entry_id: number;
    created_at: string;
};
type Stay = {
    id: number;
    reservation_id: number;
    room_id: number;
    guest_name: string;
    status: string;
    revision: number;
    checked_in_at: string;
    checked_out_at: string | null;
    elapsed_seconds: number;
    arrival_date: string;
    departure_date: string;
    arrival_time: string | null;
    departure_time: string | null;
    departure_at: string;
    remaining_seconds: number;
    checked_in_by: number | null;
    checked_out_by: number | null;
    checked_in_by_name: string | null;
    checked_out_by_name: string | null;
    extensions: {
        id: number;
        previousDepartureDate: string;
        previousDepartureTime: string | null;
        newDepartureDate: string;
        newDepartureTime: string | null;
        extensionAmount: string | null;
        currency: string;
        reason: string | null;
        extendedAt: string;
        actorName: string | null;
    }[];
    room_number: string;
    folio_id: number | null;
    folio_status: string | null;
    folio_currency: string | null;
    folio_total: string | null;
    folio_subtotal: string | null;
    folio_tax: string | null;
    folio_paid: string | null;
    folio_deposit_applied: string | null;
    folio_remaining: string | null;
    folio_recognized_at: string | null;
    folio_revision: number | null;
    folioItems: FolioItem[];
    folioPayments: FolioPayment[];
};
type TaskEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type HousekeepingTask = {
    id: number;
    room_id: number;
    task_type: string;
    title: string;
    description: string | null;
    priority: string;
    status: string;
    assignee_user_id: number | null;
    revision: number;
    created_at: string;
    completed_at: string | null;
    elapsed_seconds: number | null;
    room_number: string;
    events: TaskEvent[];
};
type FinancialAccount = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};

type ReservationFormDraft = {
    savedAt: number;
    reservationRoom: string;
    reservationRate: string;
    guestName: string;
    guestEmail: string;
    guestPhone: string;
    taxRate: string;
    depositAmount: string;
    depositAccount: string;
    guestCount: string;
    arrivalDate: string;
    departureDate: string;
    arrivalTime?: string;
    departureTime?: string;
};

type Props = {
    workspace: { id: number; name: string; currency: string; timezone: string };
    branch: { id: number; name: string };
    availableBranches: {
        id: number;
        name: string;
        code: string;
        isMain: boolean;
        isActive: boolean;
    }[];
    canManage: boolean;
    canSettle: boolean;
    canViewFinance: boolean;
    roomTypes: RoomType[];
    rooms: Room[];
    rates: Rate[];
    reservations: Reservation[];
    stays: Stay[];
    tasks: HousekeepingTask[];
    assignees: { id: number; name: string }[];
    financialAccounts: FinancialAccount[];
    errors?: Record<string, string>;
    flash?: { success?: string };
    pageMode?: 'all' | 'reservations' | 'folio' | 'housekeeping';
    locale?: string;
};

function clearReservationDraftQuery(): void {
    const url = new URL(window.location.href);
    url.searchParams.delete('resume_draft');
    url.searchParams.delete('created_account_id');
    window.history.replaceState(
        window.history.state,
        '',
        url.pathname + url.search + url.hash,
    );
}

function isReservationFormDraft(value: unknown): value is ReservationFormDraft {
    if (!value || typeof value !== 'object') {
        return false;
    }

    const draft = value as Record<string, unknown>;
    const stringFields = [
        'reservationRoom',
        'reservationRate',
        'guestName',
        'guestEmail',
        'guestPhone',
        'taxRate',
        'depositAmount',
        'depositAccount',
        'guestCount',
        'arrivalDate',
        'departureDate',
    ];

    return (
        typeof draft.savedAt === 'number' &&
        Number.isFinite(draft.savedAt) &&
        stringFields.every((key) => typeof draft[key] === 'string') &&
        (draft.arrivalTime === undefined ||
            typeof draft.arrivalTime === 'string') &&
        (draft.departureTime === undefined ||
            typeof draft.departureTime === 'string')
    );
}

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'hospitality-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);
const money = (amount: string | null, currency: string | null) =>
    amount === null ? '—' : amount + ' ' + (currency ?? '');

const nightsBetween = (arrival: string, departure: string) => {
    const start = new Date(arrival + 'T00:00:00Z');
    const end = new Date(departure + 'T00:00:00Z');
    return Math.max(
        0,
        Math.round((end.getTime() - start.getTime()) / 86400000),
    );
};

const roomStatus: Record<string, string> = {
    ready: 'آماده',
    occupied: 'اشغال',
    cleaning: 'در حال نظافت',
    inspection: 'منتظر بازرسی',
    out_of_service: 'خارج از سرویس',
};
const reservationStatus: Record<string, string> = {
    confirmed: 'تأییدشده',
    checked_in: 'پذیرش‌شده',
    completed: 'خروج تکمیل‌شده',
    cancelled: 'لغوشده',
    expired: 'منقضی‌شده',
};
const taskStatus: Record<string, string> = {
    pending: 'در انتظار',
    in_progress: 'در حال انجام',
    inspection: 'منتظر بازرسی',
    completed: 'تکمیل‌شده',
};
const taskPriorityLabels: Record<string, string> = {
    low: 'کم',
    normal: 'عادی',
    high: 'زیاد',
    urgent: 'فوری',
};

function StayCountdown({
    initialSeconds,
    running,
}: {
    initialSeconds: number;
    running: boolean;
}) {
    const [remaining, setRemaining] = useState(
        Math.max(0, Math.floor(initialSeconds)),
    );

    useEffect(() => {
        setRemaining(Math.max(0, Math.floor(initialSeconds)));
        if (!running) return;

        const interval = window.setInterval(() => {
            setRemaining((current) => Math.max(0, current - 1));
        }, 1000);

        return () => window.clearInterval(interval);
    }, [initialSeconds, running]);

    const days = Math.floor(remaining / 86400);
    const hours = Math.floor((remaining % 86400) / 3600);
    const minutes = Math.floor((remaining % 3600) / 60);
    const seconds = remaining % 60;
    const clock = [hours, minutes, seconds]
        .map((part) => String(part).padStart(2, '0'))
        .join(':');

    return (
        <span
            role="timer"
            dir="ltr"
            className="font-mono font-semibold tabular-nums"
        >
            {days > 0 ? `${days.toLocaleString('fa-IR')} روز ` : ''}
            {clock}
        </span>
    );
}

export default function HospitalityLiveOperations() {
    const props = usePage().props as unknown as Props;
    const locale = normalizeLocale(props.locale);
    const { workspace, branch } = props;

    useEffect(() => {
        const hasOpenReservations = props.reservations.some(
            (reservation) => reservation.status === 'confirmed',
        );
        const hasOpenStays = props.stays.some(
            (stay) => stay.status !== 'completed',
        );

        if (!hasOpenReservations && !hasOpenStays) return;

        const refreshInterval = window.setInterval(() => {
            router.reload({
                only: ['reservations', 'stays'],
            });
        }, 60_000);

        return () => window.clearInterval(refreshInterval);
    }, [props.reservations, props.stays]);

    const pageMode = props.pageMode ?? 'all';
    const pageTitle =
        pageMode === 'reservations'
            ? 'رزروهای اقامتگاه'
            : pageMode === 'folio'
              ? 'صورتحساب و پرونده مهمان'
              : pageMode === 'housekeeping'
                ? 'خانه‌داری اقامتگاه'
                : 'عملیات هتل و اقامتگاه';
    const base =
        '/workspaces/' +
        workspace.id +
        '/branches/' +
        branch.id +
        '/hospitality';
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const [busy, setBusy] = useState(false);
    const [accountGuideOpen, setAccountGuideOpen] = useState(false);
    const restoredReservationDraft = useRef(false);

    const [typeName, setTypeName] = useState('');
    const [typeCapacity, setTypeCapacity] = useState('2');
    const [bedConfiguration, setBedConfiguration] = useState('');
    const [typeDescription, setTypeDescription] = useState('');
    const [typeAmenities, setTypeAmenities] = useState('');

    const [roomTypeId, setRoomTypeId] = useState('');
    const [roomNumber, setRoomNumber] = useState('');
    const [roomFloor, setRoomFloor] = useState('');
    const [roomNote, setRoomNote] = useState('');

    const [rateRoomType, setRateRoomType] = useState('');
    const [rateName, setRateName] = useState('');
    const [nightlyRate, setNightlyRate] = useState('');
    const [rateValidFrom, setRateValidFrom] = useState(
        getTehranTodayGregorianDate(),
    );
    const [rateValidUntil, setRateValidUntil] = useState('');
    const [minimumNights, setMinimumNights] = useState('1');
    const [maxOccupancy, setMaxOccupancy] = useState('2');

    const [reservationRoom, setReservationRoom] = useState('');
    const [reservationRate, setReservationRate] = useState('');
    const [guestName, setGuestName] = useState('');
    const [guestEmail, setGuestEmail] = useState('');
    const [guestPhone, setGuestPhone] = useState('');
    const [reservationTaxRate, setReservationTaxRate] = useState('0');
    const [reservationDepositAmount, setReservationDepositAmount] =
        useState('0');
    const [reservationDepositAccount, setReservationDepositAccount] =
        useState('');
    const [guestCount, setGuestCount] = useState('1');
    const [arrivalDate, setArrivalDate] = useState(
        getTehranTodayGregorianDate(),
    );
    const [departureDate, setDepartureDate] = useState('');
    const [arrivalTime, setArrivalTime] = useState('');
    const [departureTime, setDepartureTime] = useState('');
    const [availabilityRooms, setAvailabilityRooms] = useState<
        AvailabilityRoom[] | null
    >(null);
    const [checkingAvailability, setCheckingAvailability] = useState(false);

    const [dateChanges, setDateChanges] = useState<
        Record<
            number,
            {
                arrival: string;
                departure: string;
                arrivalTime: string;
                departureTime: string;
            }
        >
    >({});
    const [cancelReasons, setCancelReasons] = useState<Record<number, string>>(
        {},
    );
    const [cancelPenalties, setCancelPenalties] = useState<
        Record<number, string>
    >({});
    const [depositRefundAccounts, setDepositRefundAccounts] = useState<
        Record<number, string>
    >({});
    const [folioDescriptions, setFolioDescriptions] = useState<
        Record<number, string>
    >({});
    const [folioTaxRates, setFolioTaxRates] = useState<Record<number, string>>(
        {},
    );
    const [folioQuantities, setFolioQuantities] = useState<
        Record<number, string>
    >({});
    const [folioAmounts, setFolioAmounts] = useState<Record<number, string>>(
        {},
    );
    const [settlementAccounts, setSettlementAccounts] = useState<
        Record<number, string>
    >({});
    const [settlementAmounts, setSettlementAmounts] = useState<
        Record<number, string>
    >({});

    const [taskRoom, setTaskRoom] = useState('');
    const [taskType, setTaskType] = useState('cleaning');
    const [taskTitle, setTaskTitle] = useState('');
    const [taskDescription, setTaskDescription] = useState('');
    const [taskPriority, setTaskPriority] = useState('normal');
    const [taskCreateStep, setTaskCreateStep] = useState<1 | 2>(1);
    const [housekeepingQuery, setHousekeepingQuery] = useState('');
    const [housekeepingStatusFilter, setHousekeepingStatusFilter] = useState(
        pageMode === 'housekeeping' ? 'open' : 'all',
    );
    const [housekeepingTypeFilter, setHousekeepingTypeFilter] = useState('all');
    const [taskReasons, setTaskReasons] = useState<Record<number, string>>({});
    const [taskAssignees, setTaskAssignees] = useState<Record<number, string>>(
        {},
    );
    const [rateSearch, setRateSearch] = useState('');
    const [rateRoomTypeFilter, setRateRoomTypeFilter] = useState('');

    const filteredRates = useMemo(() => {
        const query = rateSearch.trim().toLocaleLowerCase();
        return props.rates.filter((rate) => {
            const roomTypeName =
                props.roomTypes.find((type) => type.id === rate.room_type_id)
                    ?.name ?? '';
            const searchable = [
                rate.name,
                roomTypeName,
                rate.currency,
                rate.valid_from,
                rate.valid_until ?? '',
            ]
                .join(' ')
                .toLocaleLowerCase();
            return (
                (!query || searchable.includes(query)) &&
                (!rateRoomTypeFilter ||
                    String(rate.room_type_id) === rateRoomTypeFilter)
            );
        });
    }, [props.rates, props.roomTypes, rateSearch, rateRoomTypeFilter]);

    useEffect(() => {
        if (props.errors?.room_id || props.errors?.task_type) {
            setTaskCreateStep(1);
        } else if (
            props.errors?.title ||
            props.errors?.description ||
            props.errors?.priority
        ) {
            setTaskCreateStep(2);
        }
    }, [props.errors]);

    const hasHousekeepingValidationErrors = Boolean(
        props.errors?.room_id ||
        props.errors?.task_type ||
        props.errors?.title ||
        props.errors?.description ||
        props.errors?.priority,
    );

    useEffect(() => {
        if (!hasHousekeepingValidationErrors) {
            setTaskCreateStep(1);
        }
        setHousekeepingQuery('');
        setHousekeepingStatusFilter(
            pageMode === 'housekeeping' ? 'open' : 'all',
        );
        setHousekeepingTypeFilter('all');
    }, [pageMode, hasHousekeepingValidationErrors]);

    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const availableRooms = availabilityRooms ?? [];
    const selectedReservationRoom = availableRooms.find(
        (room) => String(room.id) === reservationRoom,
    );
    const applicableRates = selectedReservationRoom?.rates ?? [];
    const selectedRate = applicableRates.find(
        (rate) => String(rate.id) === reservationRate,
    );
    const reservationDepositAccounts = useMemo(
        () =>
            props.financialAccounts.filter(
                (account) =>
                    account.currency === workspace.currency &&
                    (account.branch_id === null ||
                        account.branch_id === branch.id),
            ),
        [props.financialAccounts, workspace.currency, branch.id],
    );
    const depositAmountIsPositive =
        compareDecimalAmounts(reservationDepositAmount || '0', '0') === 1;

    useEffect(() => {
        if (
            reservationDepositAccount &&
            !reservationDepositAccounts.some(
                (account) => String(account.id) === reservationDepositAccount,
            )
        ) {
            setReservationDepositAccount('');
            setNotice(
                'حساب انتخاب‌شده دیگر فعال یا در دسترس این شعبه نیست. حساب معتبر دیگری انتخاب کنید.',
            );
        }
    }, [reservationDepositAccount, reservationDepositAccounts]);

    useEffect(() => {
        if (restoredReservationDraft.current) {
            return;
        }

        const parameters = new URLSearchParams(window.location.search);
        const token = parameters.get('resume_draft');
        if (!token || !/^[A-Za-z0-9._:-]{16,64}$/.test(token)) {
            return;
        }

        const storageKey =
            'lenya:hospitality:reservation-draft:' +
            workspace.id +
            ':' +
            branch.id +
            ':' +
            token;
        let serializedDraft: string | null = null;

        try {
            serializedDraft = window.sessionStorage.getItem(storageKey);
        } catch {
            setNotice(
                'مرورگر اجازه بازیابی اطلاعات موقت رزرو را نداد. لطفاً اطلاعات را دوباره بررسی کنید.',
            );
            return;
        }

        if (!serializedDraft) {
            clearReservationDraftQuery();
            setNotice(
                'پیش‌نویس رزرو در این نشست پیدا نشد؛ برای جلوگیری از ارسال اطلاعات ناقص، فرم را بررسی کنید.',
            );
            return;
        }

        let draft: unknown;
        try {
            draft = JSON.parse(serializedDraft);
        } catch {
            try {
                window.sessionStorage.removeItem(storageKey);
            } catch {
                // Storage may be disabled.
            }
            clearReservationDraftQuery();
            setNotice('پیش‌نویس رزرو قابل خواندن نبود؛ فرم را بررسی کنید.');
            return;
        }

        if (!isReservationFormDraft(draft)) {
            try {
                window.sessionStorage.removeItem(storageKey);
            } catch {
                // Storage may be disabled.
            }
            clearReservationDraftQuery();
            setNotice('ساختار پیش‌نویس رزرو معتبر نیست؛ فرم را بررسی کنید.');
            return;
        }

        if (
            draft.savedAt > Date.now() ||
            Date.now() - draft.savedAt > 30 * 60 * 1000
        ) {
            try {
                window.sessionStorage.removeItem(storageKey);
            } catch {
                // Storage may be disabled.
            }
            clearReservationDraftQuery();
            setNotice(
                'مهلت نگهداری پیش‌نویس رزرو پایان یافته است؛ فرم را بررسی کنید.',
            );
            return;
        }

        restoredReservationDraft.current = true;
        setArrivalDate(draft.arrivalDate);
        setDepartureDate(draft.departureDate);
        setArrivalTime(draft.arrivalTime ?? '');
        setDepartureTime(draft.departureTime ?? '');
        setGuestCount(draft.guestCount);
        setGuestName(draft.guestName);
        setGuestEmail(draft.guestEmail);
        setGuestPhone(draft.guestPhone);
        setReservationTaxRate(draft.taxRate);
        setReservationDepositAmount(draft.depositAmount);
        setReservationRoom(draft.reservationRoom);
        setReservationRate(draft.reservationRate);

        const createdAccountId = parameters.get('created_account_id');
        const createdAccount = reservationDepositAccounts.find(
            (account) =>
                createdAccountId !== null &&
                String(account.id) === createdAccountId,
        );
        const previousAccount = reservationDepositAccounts.find(
            (account) => String(account.id) === draft.depositAccount,
        );
        setReservationDepositAccount(
            createdAccount
                ? String(createdAccount.id)
                : previousAccount
                  ? String(previousAccount.id)
                  : '',
        );

        if (
            draft.arrivalDate &&
            draft.departureDate &&
            draft.departureDate > draft.arrivalDate
        ) {
            setCheckingAvailability(true);
            const availabilityParameters = new URLSearchParams({
                arrival_date: draft.arrivalDate,
                departure_date: draft.departureDate,
                guest_count: draft.guestCount,
            });

            void fetch(
                base + '/availability?' + availabilityParameters.toString(),
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            )
                .then(async (response) => {
                    const payload = (await response.json()) as {
                        rooms?: AvailabilityRoom[];
                        message?: string;
                    };
                    if (!response.ok) {
                        throw new Error(
                            payload.message ?? 'بررسی دوباره ظرفیت انجام نشد.',
                        );
                    }

                    const rooms = payload.rooms ?? [];
                    const restoredRoom = rooms.find(
                        (room) => String(room.id) === draft.reservationRoom,
                    );
                    const restoredRate = restoredRoom?.rates.find(
                        (rate) => String(rate.id) === draft.reservationRate,
                    );

                    setAvailabilityRooms(rooms);
                    setReservationRoom(
                        restoredRoom ? draft.reservationRoom : '',
                    );
                    setReservationRate(
                        restoredRate ? draft.reservationRate : '',
                    );

                    try {
                        window.sessionStorage.removeItem(storageKey);
                    } catch {
                        // The form state has already been restored.
                    }
                    clearReservationDraftQuery();

                    if (createdAccountId && !createdAccount) {
                        setNotice(
                            'اطلاعات رزرو بازیابی شد؛ حساب ایجادشده با ارز یا محدوده این شعبه سازگار نیست و باید حساب دیگری انتخاب کنید.',
                        );
                    } else if (draft.reservationRoom && !restoredRoom) {
                        setNotice(
                            'اطلاعات رزرو بازیابی شد، اما اتاق قبلی دیگر در این بازه در دسترس نیست؛ اتاق و تعرفه را دوباره انتخاب کنید.',
                        );
                    } else {
                        setNotice(
                            createdAccount
                                ? 'اطلاعات رزرو بازیابی شد و حساب تازه‌ساخته‌شده انتخاب شد.'
                                : 'اطلاعات رزرو بازیابی شد؛ ظرفیت و تعرفه‌ها دوباره بررسی شدند.',
                        );
                    }
                })
                .catch((error: unknown) => {
                    setAvailabilityRooms(null);
                    setNotice(
                        error instanceof Error
                            ? error.message
                            : 'بازیابی ظرفیت رزرو انجام نشد؛ اطلاعات فرم حفظ شده‌اند. صفحه را دوباره بارگذاری کنید تا بررسی مجدد انجام شود.',
                    );
                })
                .finally(() => setCheckingAvailability(false));
        } else {
            try {
                window.sessionStorage.removeItem(storageKey);
            } catch {
                // The form state has already been restored.
            }
            clearReservationDraftQuery();
            setNotice(
                'اطلاعات رزرو بازیابی شد؛ تاریخ‌ها را برای بررسی ظرفیت کامل کنید.',
            );
        }
    }, [base, workspace.id, branch.id, reservationDepositAccounts]);

    const counts = useMemo(
        () => ({
            rooms: props.rooms.length,
            ready: props.rooms.filter(
                (room) => room.operational_status === 'ready',
            ).length,
            occupied: props.rooms.filter(
                (room) => room.operational_status === 'occupied',
            ).length,
            cleaning: props.rooms.filter((room) =>
                ['cleaning', 'inspection'].includes(room.operational_status),
            ).length,
            upcoming: props.reservations.filter(
                (reservation) => reservation.status === 'confirmed',
            ).length,
            activeStays: props.stays.filter((stay) =>
                ['active', 'checkout_due', 'awaiting_settlement'].includes(
                    stay.status,
                ),
            ).length,
            openTasks: props.tasks.filter((task) =>
                ['pending', 'in_progress', 'inspection'].includes(task.status),
            ).length,
        }),
        [props.rooms, props.reservations, props.stays, props.tasks],
    );

    const housekeepingCounts = useMemo(
        () => ({
            all: props.tasks.length,
            open: props.tasks.filter((task) =>
                ['pending', 'in_progress'].includes(task.status),
            ).length,
            inspection: props.tasks.filter(
                (task) => task.status === 'inspection',
            ).length,
            completed: props.tasks.filter((task) => task.status === 'completed')
                .length,
        }),
        [props.tasks],
    );

    // The server remains authoritative; this only hides rooms with existing active work.
    const roomsAvailableForHousekeeping = useMemo(
        () =>
            props.rooms.filter(
                (room) =>
                    room.operational_status !== 'occupied' &&
                    !props.tasks.some(
                        (task) =>
                            task.room_id === room.id &&
                            ['pending', 'in_progress', 'inspection'].includes(
                                task.status,
                            ),
                    ),
            ),
        [props.rooms, props.tasks],
    );

    const filteredHousekeepingTasks = useMemo(() => {
        const query = housekeepingQuery.trim().toLocaleLowerCase();
        return props.tasks.filter((task) => {
            const matchesStatus =
                housekeepingStatusFilter === 'all' ||
                (housekeepingStatusFilter === 'open'
                    ? ['pending', 'in_progress'].includes(task.status)
                    : task.status === housekeepingStatusFilter);
            const matchesType =
                housekeepingTypeFilter === 'all' ||
                task.task_type === housekeepingTypeFilter;
            const searchable = [
                task.title,
                task.room_number,
                task.description ?? '',
                task.task_type === 'cleaning' ? 'نظافت' : 'تعمیرات',
            ]
                .join(' ')
                .toLocaleLowerCase();
            return (
                matchesStatus &&
                matchesType &&
                (!query || searchable.includes(query))
            );
        });
    }, [
        props.tasks,
        housekeepingQuery,
        housekeepingStatusFilter,
        housekeepingTypeFilter,
    ]);

    function post(
        path: string,
        data: Record<string, FormDataConvertible>,
        success: string,
        errorOrReset?: string | (() => void),
    ) {
        if (busy) return;
        setBusy(true);
        router.post(base + path, data, {
            preserveScroll: true,
            onSuccess: () => {
                setNotice(success);
                if (typeof errorOrReset === 'function') errorOrReset();
            },
            onError: () =>
                setNotice(
                    typeof errorOrReset === 'string'
                        ? errorOrReset
                        : 'عملیات انجام نشد؛ وضعیت منابع و خطاهای سرور را بررسی کنید.',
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

    function createRoomType(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(
            '/room-types',
            {
                name: typeName,
                capacity: Number(typeCapacity),
                bed_configuration: bedConfiguration,
                description: typeDescription,
                amenities: typeAmenities
                    .split(',')
                    .map((item) => item.trim())
                    .filter(Boolean),
            },
            'نوع اتاق ثبت شد.',
            () => {
                setTypeName('');
                setTypeDescription('');
                setBedConfiguration('');
                setTypeAmenities('');
            },
        );
    }

    function createRoom(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(
            '/rooms',
            {
                room_type_id: Number(roomTypeId),
                room_number: roomNumber,
                floor: roomFloor,
                internal_note: roomNote,
            },
            'اتاق ثبت شد.',
            () => {
                setRoomNumber('');
                setRoomFloor('');
                setRoomNote('');
            },
        );
    }

    function createRate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(
            '/rates',
            {
                room_type_id: Number(rateRoomType),
                name: rateName,
                nightly_rate: nightlyRate,
                valid_from: rateValidFrom,
                valid_until: rateValidUntil || null,
                minimum_nights: Number(minimumNights),
                max_occupancy: Number(maxOccupancy),
            },
            'تعرفه با واحد پول سازمان ثبت شد.',
            () => {
                setRateName('');
                setNightlyRate('');
                setRateValidUntil('');
            },
        );
    }

    async function checkAvailability() {
        if (!arrivalDate || !departureDate || departureDate <= arrivalDate) {
            setNotice('تاریخ خروج باید بعد از تاریخ ورود باشد.');
            return;
        }

        setCheckingAvailability(true);
        setAvailabilityRooms(null);
        setReservationRoom('');
        setReservationRate('');
        try {
            const parameters = new URLSearchParams({
                arrival_date: arrivalDate,
                departure_date: departureDate,
                guest_count: guestCount,
            });
            const response = await fetch(
                base + '/availability?' + parameters.toString(),
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );
            const payload = (await response.json()) as {
                rooms?: AvailabilityRoom[];
                message?: string;
            };
            if (!response.ok) {
                throw new Error(payload.message ?? 'بررسی ظرفیت انجام نشد.');
            }
            setAvailabilityRooms(payload.rooms ?? []);
            setNotice(
                payload.rooms?.length
                    ? 'ظرفیت و تعرفه‌های معتبر برای بازه انتخابی دریافت شد.'
                    : 'در این بازه، اتاق آماده با ظرفیت و تعرفه معتبر پیدا نشد.',
            );
        } catch (error) {
            setAvailabilityRooms(null);
            setNotice(
                error instanceof Error
                    ? error.message
                    : 'ارتباط با سرویس بررسی ظرفیت برقرار نشد.',
            );
        } finally {
            setCheckingAvailability(false);
        }
    }

    function navigateToFinancialAccountCreation() {
        const token = requestKey();
        const draft: ReservationFormDraft = {
            savedAt: Date.now(),
            reservationRoom,
            reservationRate,
            guestName,
            guestEmail,
            guestPhone,
            taxRate: reservationTaxRate,
            depositAmount: reservationDepositAmount,
            depositAccount: reservationDepositAccount,
            guestCount,
            arrivalDate,
            departureDate,
            arrivalTime,
            departureTime,
        };
        const key =
            'lenya:hospitality:reservation-draft:' +
            workspace.id +
            ':' +
            branch.id +
            ':' +
            token;
        try {
            window.sessionStorage.setItem(key, JSON.stringify(draft));
        } catch {
            setNotice(
                'اطلاعات رزرو در مرورگر ذخیره نشد؛ برای جلوگیری از ازدست‌رفتن فرم، دسترسی ذخیره‌سازی موقت را فعال کنید.',
            );
            return;
        }
        const returnUrl =
            base + '/reservations?resume_draft=' + encodeURIComponent(token);
        router.visit(
            '/workspaces/' +
                workspace.id +
                '/financial-accounts?return_to=' +
                encodeURIComponent(returnUrl),
        );
    }

    function createReservation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            availabilityRooms === null ||
            !selectedRate ||
            !selectedReservationRoom
        ) {
            setNotice(
                'ابتدا ظرفیت بازه را بررسی و سپس اتاق و تعرفه معتبر را انتخاب کنید.',
            );
            return;
        }
        const depositComparison = compareDecimalAmounts(
            reservationDepositAmount || '0',
            '0',
        );
        if (depositComparison === null) {
            setNotice('مبلغ پیش‌پرداخت معتبر نیست؛ مبلغ را بررسی کنید.');
            return;
        }
        const hasDeposit = depositComparison > 0;
        if (hasDeposit && !props.canSettle) {
            setNotice(
                'برای ثبت پیش‌پرداخت، مجوز انجام عملیات مالی در این فضای کاری لازم است.',
            );
            return;
        }
        if (
            hasDeposit &&
            (!reservationDepositAccount ||
                !reservationDepositAccounts.some(
                    (account) =>
                        String(account.id) === reservationDepositAccount,
                ))
        ) {
            setNotice(
                reservationDepositAccounts.length === 0
                    ? 'برای دریافت پیش‌پرداخت ابتدا یک حساب مالی فعال و هم‌ارز ایجاد کنید.'
                    : 'برای ثبت پیش‌پرداخت، یک حساب مالی فعال و قابل استفاده در این شعبه انتخاب کنید.',
            );
            if (reservationDepositAccounts.length === 0)
                setAccountGuideOpen(true);
            return;
        }

        post(
            '/reservations',
            {
                room_id: Number(reservationRoom),
                rate_id: Number(reservationRate),
                guest_name: guestName,
                guest_email: guestEmail || null,
                guest_phone: guestPhone || null,
                tax_rate: reservationTaxRate,
                deposit_amount: reservationDepositAmount || '0',
                deposit_financial_account_id: hasDeposit
                    ? Number(reservationDepositAccount)
                    : null,
                guest_count: Number(guestCount),
                arrival_date: arrivalDate,
                departure_date: departureDate,
                arrival_time: arrivalTime || null,
                departure_time: departureTime || null,
                idempotency_key: requestKey(),
            },
            'رزرو پس از کنترل ظرفیت و تعارض زمانی ثبت شد.',
            () => {
                setGuestName('');
                setGuestEmail('');
                setGuestPhone('');
                setReservationTaxRate('0');
                setReservationDepositAmount('0');
                setReservationDepositAccount('');
                setReservationRoom('');
                setReservationRate('');
                setGuestCount('1');
                setArrivalTime('');
                setDepartureTime('');
                setAvailabilityRooms(null);
            },
        );
    }

    function updateDates(reservation: Reservation) {
        const dates = dateChanges[reservation.id] ?? {
            arrival: reservation.arrival_date,
            departure: reservation.departure_date,
            arrivalTime: reservation.arrival_time?.slice(0, 5) ?? '',
            departureTime: reservation.departure_time?.slice(0, 5) ?? '',
        };
        patch(
            '/reservations/' + reservation.id + '/dates',
            {
                expected_revision: reservation.revision,
                arrival_date: dates.arrival,
                departure_date: dates.departure,
                arrival_time: dates.arrivalTime || null,
                departure_time: dates.departureTime || null,
                idempotency_key: requestKey(),
            },
            'بازه رزرو با حفظ Snapshot تعرفه به‌روزرسانی شد.',
            'تغییر تاریخ رد شد؛ احتمال تعارض رزرو، نرخ نامعتبر یا نسخه قدیمی وجود دارد.',
        );
    }

    function cancelReservation(reservation: Reservation) {
        const reason = cancelReasons[reservation.id] ?? '';
        if (!reason.trim()) {
            setNotice('برای لغو رزرو، دلیل را وارد کنید.');
            return;
        }
        if (
            !window.confirm(
                'رزرو «' +
                    reservation.guest_name +
                    '» لغو شود؟ سابقه آن حفظ می‌شود.',
            )
        )
            return;
        post(
            '/reservations/' + reservation.id + '/cancel',
            {
                expected_revision: reservation.revision,
                reason,
                penalty_amount: cancelPenalties[reservation.id] ?? '0',
                idempotency_key: requestKey(),
            },
            'رزرو لغو شد؛ جریمه فقط از پیش‌پرداخت کسر و مانده برای بازپرداخت نمایش داده می‌شود.',
            'لغو رزرو انجام نشد؛ مبلغ جریمه یا وضعیت پیش‌پرداخت را بررسی کنید.',
        );
    }

    function refundReservationDeposit(reservation: Reservation) {
        const accountId = depositRefundAccounts[reservation.id] ?? '';
        const refundableBalance = compareDecimalAmounts(
            reservation.deposit_refundable_amount ?? '0',
            '0',
        );

        if (
            !props.canSettle ||
            !accountId ||
            refundableBalance === null ||
            refundableBalance <= 0 ||
            busy
        ) {
            setNotice(
                'حساب مالی بازپرداخت را انتخاب کنید؛ مبلغ کامل مانده قابل‌استرداد به‌صورت خودکار محاسبه می‌شود.',
            );
            return;
        }

        setBusy(true);
        router.post(
            base + '/reservations/' + reservation.id + '/deposit-refunds',
            {
                financial_account_id: Number(accountId),
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'سند بازپرداخت در دفترکل ثبت شد و مانده قابل‌استرداد به‌روزرسانی شد.',
                    );
                    setDepositRefundAccounts((current) => ({
                        ...current,
                        [reservation.id]: '',
                    }));
                },
                onError: () =>
                    setNotice(
                        'بازپرداخت ثبت نشد؛ مانده، حساب مالی و مجوز را بررسی کنید.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    function checkIn(reservation: Reservation) {
        if (
            !window.confirm(
                'پذیرش مهمان «' +
                    reservation.guest_name +
                    '» در اتاق ' +
                    reservation.room_number +
                    ' ثبت شود؟',
            )
        )
            return;
        post(
            '/reservations/' + reservation.id + '/check-in',
            {
                expected_revision: reservation.revision,
                idempotency_key: requestKey(),
            },
            'پذیرش ثبت شد و پرونده مهمان ایجاد شد.',
        );
    }

    function checkOut(stay: Stay) {
        if (
            !window.confirm(
                'خروج مهمان «' +
                    stay.guest_name +
                    '» ثبت شود؟ اتاق برای نظافت از دسترس رزرو خارج خواهد شد.',
            )
        )
            return;
        post(
            '/stays/' + stay.id + '/check-out',
            {
                expected_revision: stay.revision,
                idempotency_key: requestKey(),
            },
            'خروج ثبت شد؛ وظیفه نظافت ایجاد شد و اتاق هنوز آماده رزرو نیست.',
        );
    }

    function addFolioItem(event: FormEvent<HTMLFormElement>, stay: Stay) {
        event.preventDefault();
        post(
            '/stays/' + stay.id + '/folio-items',
            {
                description: folioDescriptions[stay.id] ?? '',
                quantity: folioQuantities[stay.id] ?? '1',
                unit_amount: folioAmounts[stay.id] ?? '',
                tax_rate: folioTaxRates[stay.id] ?? '0',
                idempotency_key: requestKey(),
            },
            'خدمت به پرونده مهمان افزوده شد.',
            () => {
                setFolioDescriptions((current) => ({
                    ...current,
                    [stay.id]: '',
                }));
                setFolioQuantities((current) => ({
                    ...current,
                    [stay.id]: '1',
                }));
                setFolioAmounts((current) => ({ ...current, [stay.id]: '' }));
                setFolioTaxRates((current) => ({ ...current, [stay.id]: '0' }));
            },
        );
    }

    function settleFolio(stay: Stay) {
        const accountId = settlementAccounts[stay.id] ?? '';
        const amount = settlementAmounts[stay.id] ?? stay.folio_remaining ?? '';
        const amountComparedToZero = compareDecimalAmounts(amount, '0');
        const amountComparedToRemaining = compareDecimalAmounts(
            amount,
            stay.folio_remaining ?? '0',
        );

        if (
            !accountId ||
            amountComparedToZero === null ||
            amountComparedToZero <= 0 ||
            amountComparedToRemaining === null ||
            amountComparedToRemaining > 0
        ) {
            setNotice(
                'حساب دریافت وجه و مبلغ معتبر حداکثر تا مانده پرونده را انتخاب کنید.',
            );
            return;
        }
        post(
            '/folios/' + stay.folio_id + '/settlement',
            {
                financial_account_id: Number(accountId),
                amount,
                idempotency_key: requestKey(),
            },
            'پرداخت در دفترکل ثبت شد و مانده پرونده به‌روزرسانی شد.',
            () => {
                setSettlementAmounts((current) => ({
                    ...current,
                    [stay.id]: '',
                }));
            },
        );
    }

    function createTask(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(
            '/housekeeping/tasks',
            {
                room_id: Number(taskRoom),
                task_type: taskType,
                title: taskTitle,
                description: taskDescription,
                priority: taskPriority,
                idempotency_key: requestKey(),
            },
            'وظیفه خانه‌داری ثبت شد و وضعیت اتاق به‌روزرسانی شد.',
            () => {
                setTaskTitle('');
                setTaskDescription('');
                setTaskRoom('');
                setTaskPriority('normal');
                setTaskCreateStep(1);
            },
        );
    }

    function assignTask(task: HousekeepingTask) {
        const rawAssignee =
            taskAssignees[task.id] ??
            (task.assignee_user_id === null
                ? ''
                : String(task.assignee_user_id));
        const assigneeUserId = rawAssignee === '' ? null : Number(rawAssignee);

        if (
            assigneeUserId !== null &&
            !props.assignees.some((assignee) => assignee.id === assigneeUserId)
        ) {
            setNotice('مسئول انتخاب‌شده عضو فعال همین شعبه نیست.');
            return;
        }
        if (busy) return;

        setBusy(true);
        router.patch(
            base + '/housekeeping/tasks/' + task.id + '/assignee',
            {
                expected_revision: task.revision,
                assignee_user_id: assigneeUserId,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        'مسئول وظیفه به‌روزرسانی شد و رویداد آن در تاریخچه ثبت شد.',
                    ),
                onError: () =>
                    setNotice(
                        'تخصیص انجام نشد؛ عضویت شعبه یا نسخه فعلی وظیفه را بررسی کنید.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    function transitionTask(task: HousekeepingTask, nextStatus: string) {
        const reason = taskReasons[task.id] ?? '';
        if (nextStatus === 'completed' && !reason.trim()) {
            setNotice('نتیجه بازرسی برای تکمیل وظیفه الزامی است.');
            return;
        }
        patch(
            '/housekeeping/tasks/' + task.id + '/status',
            {
                expected_revision: task.revision,
                next_status: nextStatus,
                reason,
                idempotency_key: requestKey(),
            },
            'وضعیت وظیفه ثبت شد.',
            'تغییر وضعیت وظیفه رد شد؛ نسخه فعلی را تازه‌سازی کنید.',
        );
    }

    return (
        <>
            <Head title={pageTitle + ' | ' + workspace.name + ' | لنیا'} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--hospitality mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>{pageTitle}</>}
                                    description={<>{workspace.name} · {branch.name} · ارز{' '}
                                            {workspace.currency} · منطقه زمانی{' '}
                                            {workspace.timezone}</>}
                                    dataTourTarget="hospitality-overview"
                                    actions={<>
                <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            
                                            <Badge variant="outline">متصل به سرور</Badge>
                                        </div>
                                        
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href="/dashboard">خانه Lenya</Link>
                                        </Button>
                                        <VerticalHomeLink
                                            href={base}
                                            label="صفحه اصلی اقامت‌داری"
                                        />
                                        <WorkspaceBranchSwitcher
                                            workspaceId={workspace.id}
                                            currentBranchId={branch.id}
                                            vertical="hospitality"
                                            branches={props.availableBranches}
                                        />
                                        <nav
                                            aria-label="زیرمنوهای اقامتگاه"
                                            data-lenya-tour-target="hospitality-navigation"
                                            className="flex flex-wrap items-center gap-1 rounded-2xl border border-border/70 bg-muted/30 p-1"
                                        >
                                            <Button
                                                size="sm"
                                                type="button"
                                                variant={
                                                    pageMode === 'reservations'
                                                        ? 'default'
                                                        : 'ghost'
                                                }
                                                asChild
                                            >
                                                <Link
                                                    href={base + '/reservations'}
                                                    aria-current={
                                                        pageMode === 'reservations'
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                >
                                                    رزروها
                                                </Link>
                                            </Button>
                                            <Button
                                                size="sm"
                                                type="button"
                                                variant={
                                                    pageMode === 'folio' ? 'default' : 'ghost'
                                                }
                                                asChild
                                            >
                                                <Link
                                                    href={base + '/folio'}
                                                    aria-current={
                                                        pageMode === 'folio'
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                >
                                                    صورتحساب
                                                </Link>
                                            </Button>
                                            <Button
                                                size="sm"
                                                type="button"
                                                variant={
                                                    pageMode === 'housekeeping'
                                                        ? 'default'
                                                        : 'ghost'
                                                }
                                                asChild
                                            >
                                                <Link
                                                    href={base + '/housekeeping'}
                                                    aria-current={
                                                        pageMode === 'housekeeping'
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                >
                                                    خانه‌داری
                                                </Link>
                                            </Button>
                                        </nav>
                                        <Button type="button" variant="outline" asChild>
                                            <Link href={base + '/reports'}>گزارش‌های هتل</Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => router.reload()}
                                        >
                                            <RefreshCw className="size-4" /> تازه‌سازی
                                        </Button>
                                    </div>
                </>}
                                ></PageContextHeader>

                {props.stays.some((stay) =>
                    ['checkout_due', 'awaiting_settlement'].includes(
                        stay.status,
                    ),
                ) && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="space-y-2 rounded-xl border border-amber-500/40 bg-amber-500/5 p-3 text-sm"
                    >
                        <p className="font-semibold">
                            زمان خروج تعدادی از مهمانان فرارسیده است.
                        </p>
                        <ul className="space-y-1">
                            {props.stays
                                .filter((stay) =>
                                    [
                                        'checkout_due',
                                        'awaiting_settlement',
                                    ].includes(stay.status),
                                )
                                .map((stay) => (
                                    <li key={stay.id}>
                                        {stay.guest_name} · اتاق{' '}
                                        {stay.room_number} ·{' '}
                                        {stay.status === 'awaiting_settlement'
                                            ? 'در انتظار تسویه'
                                            : 'آماده ثبت خروج'}
                                    </li>
                                ))}
                        </ul>
                    </div>
                )}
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

                <section
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                    aria-label="خلاصه عملکرد اقامتگاه"
                    data-lenya-tour-target="hospitality-metrics"
                >
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                کل اتاق‌ها
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {counts.rooms.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                آماده رزرو
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {counts.ready.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                اقامت‌های باز
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {counts.activeStays.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                وظایف باز
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {counts.openTasks.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                <div className="rounded-xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                    نرخ و مالیات رزرو Snapshot می‌شوند؛ پیش‌پرداخت به‌عنوان بدهی به
                    مهمان ثبت می‌شود. در خروج، درآمد، مالیات و مانده دریافتنی به
                    دفترکل منتقل می‌شوند؛ دریافت‌های بعدی می‌توانند جزئی باشند.
                    جریمه لغو فقط از پیش‌پرداخت موجود کسر می‌شود و مبلغ
                    قابل‌استرداد بدون بازپرداخت خودکار نمایش داده خواهد شد.
                </div>

                {pageMode === 'all' && (
                    <section className="grid gap-3 xl:grid-cols-2">
                        <TaskDisclosure
                            title="تعریف نوع اتاق"
                            description="نوع اتاق در فضای کاری تعریف و در شعب همان فضا استفاده می‌شود."
                            icon={<BedDouble className="size-5" />}
                            meta={`${props.roomTypes.length.toLocaleString('fa-IR')} نوع ثبت‌شده`}
                            forceOpen={Boolean(
                                props.errors?.name ||
                                props.errors?.capacity ||
                                props.errors?.bed_configuration ||
                                props.errors?.amenities ||
                                props.errors?.description,
                            )}
                        >
                            <form
                                onSubmit={createRoomType}
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <p
                                    id="hospitality-room-type-guidance"
                                    role="note"
                                    className="text-sm leading-6 text-muted-foreground sm:col-span-2"
                                >
                                    {translate(
                                        locale,
                                        'hospitality.roomTypeSetupHint',
                                    )}
                                </p>
                                <label className="grid gap-1 text-sm">
                                    نام نوع اتاق
                                    <input
                                        required
                                        maxLength={120}
                                        value={typeName}
                                        onChange={(event) =>
                                            setTypeName(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-type-guidance"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    ظرفیت نفر
                                    <input
                                        required
                                        type="number"
                                        min={1}
                                        max={300}
                                        value={typeCapacity}
                                        onChange={(event) =>
                                            setTypeCapacity(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-type-guidance"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    چیدمان تخت
                                    <input
                                        maxLength={180}
                                        value={bedConfiguration}
                                        onChange={(event) =>
                                            setBedConfiguration(
                                                event.target.value,
                                            )
                                        }
                                        placeholder="مثلاً یک تخت دونفره"
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-type-guidance"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    امکانات (با ویرگول جدا کنید)
                                    <input
                                        value={typeAmenities}
                                        onChange={(event) =>
                                            setTypeAmenities(event.target.value)
                                        }
                                        placeholder="پارکینگ، صبحانه، اینترنت"
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-type-guidance"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    توضیحات
                                    <textarea
                                        maxLength={1000}
                                        rows={2}
                                        value={typeDescription}
                                        onChange={(event) =>
                                            setTypeDescription(
                                                event.target.value,
                                            )
                                        }
                                        className="rounded-md border bg-background px-3 py-2"
                                        aria-describedby="hospitality-room-type-guidance"
                                    />
                                </label>
                                <Button
                                    type="submit"
                                    disabled={busy || !props.canManage}
                                    className="sm:col-span-2"
                                >
                                    <Plus className="size-4" /> ثبت نوع اتاق
                                </Button>
                            </form>
                            <div className="mt-4 flex flex-wrap gap-2">
                                {props.roomTypes.map((type) => (
                                    <Badge
                                        key={type.id}
                                        variant={
                                            type.is_active
                                                ? 'secondary'
                                                : 'outline'
                                        }
                                    >
                                        {type.name} · ظرفیت {type.capacity}
                                    </Badge>
                                ))}
                            </div>
                        </TaskDisclosure>
                        <TaskDisclosure
                            title="ثبت اتاق فیزیکی"
                            description="شماره اتاق در هر شعبه یکتا است؛ شماره تکراری پذیرفته نمی‌شود."
                            icon={<DoorOpen className="size-5" />}
                            meta={`${props.rooms.length.toLocaleString('fa-IR')} اتاق ثبت‌شده`}
                            forceOpen={Boolean(
                                props.errors?.room_number ||
                                props.errors?.floor ||
                                props.errors?.internal_note ||
                                props.errors?.room_type_id,
                            )}
                        >
                            <form
                                onSubmit={createRoom}
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <p
                                    id="hospitality-room-guidance"
                                    role="note"
                                    className="text-sm leading-6 text-muted-foreground sm:col-span-2"
                                >
                                    {translate(
                                        locale,
                                        'hospitality.roomSetupHint',
                                    )}
                                </p>
                                <label className="grid gap-1 text-sm">
                                    نوع اتاق
                                    <select
                                        required
                                        value={roomTypeId}
                                        onChange={(event) =>
                                            setRoomTypeId(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-guidance"
                                    >
                                        <option value="">انتخاب نوع</option>
                                        {props.roomTypes
                                            .filter((type) => type.is_active)
                                            .map((type) => (
                                                <option
                                                    key={type.id}
                                                    value={type.id}
                                                >
                                                    {type.name} ·{' '}
                                                    {type.capacity} نفر
                                                </option>
                                            ))}
                                    </select>
                                </label>
                                <label className="grid gap-1 text-sm">
                                    شماره اتاق
                                    <input
                                        required
                                        maxLength={40}
                                        value={roomNumber}
                                        onChange={(event) =>
                                            setRoomNumber(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-guidance"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    طبقه / ساختمان
                                    <input
                                        maxLength={60}
                                        value={roomFloor}
                                        onChange={(event) =>
                                            setRoomFloor(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-guidance"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    یادداشت داخلی
                                    <input
                                        maxLength={2000}
                                        value={roomNote}
                                        onChange={(event) =>
                                            setRoomNote(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3"
                                        aria-describedby="hospitality-room-guidance"
                                    />
                                </label>
                                <Button
                                    type="submit"
                                    disabled={
                                        busy ||
                                        !props.canManage ||
                                        props.roomTypes.length === 0
                                    }
                                    className="sm:col-span-2"
                                >
                                    <Plus className="size-4" /> ثبت اتاق
                                </Button>
                            </form>
                        </TaskDisclosure>
                    </section>
                )}

                {pageMode === 'all' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>اتاق‌های شعبه</CardTitle>
                            <CardDescription>
                                وضعیت عملیاتی اتاق از وضعیت رزرو جداست.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {props.rooms.length === 0 ? (
                                <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    برای این شعبه اتاقی ثبت نشده است.
                                </p>
                            ) : (
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    {props.rooms.map((room) => (
                                        <article
                                            key={room.id}
                                            className="rounded-xl border p-4"
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <h3 className="font-semibold">
                                                        اتاق {room.room_number}
                                                    </h3>
                                                    <p className="text-xs text-muted-foreground">
                                                        {room.room_type_name} ·{' '}
                                                        {room.capacity} نفر ·
                                                        طبقه {room.floor ?? '—'}
                                                    </p>
                                                </div>
                                                <Badge variant="outline">
                                                    {roomStatus[
                                                        room.operational_status
                                                    ] ??
                                                        room.operational_status}
                                                </Badge>
                                            </div>
                                            {room.internal_note && (
                                                <p className="mt-2 text-xs text-muted-foreground">
                                                    {room.internal_note}
                                                </p>
                                            )}
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                نسخه وضعیت: {room.revision}
                                            </p>
                                        </article>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                <section className="grid gap-4 xl:grid-cols-2">
                    {pageMode === 'all' && (
                        <Card>
                            <CardHeader>
                                <CardTitle>تعرفه‌های شعبه</CardTitle>
                                <CardDescription>
                                    تعرفه‌های فعال را بررسی کنید یا تعرفه جدید
                                    ثبت کنید.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <TaskDisclosure
                                    title="تعریف تعرفه اتاق"
                                    description="نوع اتاق، مبلغ و بازه اعتبار را وارد کنید تا تعرفه جدید ثبت شود."
                                    icon={<CreditCard className="size-5" />}
                                    meta={`${props.rates.length.toLocaleString('fa-IR')} تعرفه ثبت‌شده`}
                                    forceOpen={Boolean(
                                        props.errors?.room_type_id ||
                                        props.errors?.name ||
                                        props.errors?.nightly_rate ||
                                        props.errors?.valid_from ||
                                        props.errors?.valid_until ||
                                        props.errors?.minimum_nights ||
                                        props.errors?.max_occupancy ||
                                        props.errors?.rate,
                                    )}
                                >
                                    <form
                                        onSubmit={createRate}
                                        className="grid gap-3 sm:grid-cols-2"
                                    >
                                        <p
                                            id="hospitality-rate-guidance"
                                            role="note"
                                            className="text-sm leading-6 text-muted-foreground sm:col-span-2"
                                        >
                                            {translate(
                                                locale,
                                                'hospitality.rateSetupHint',
                                            )}
                                        </p>
                                        <label className="grid gap-1 text-sm">
                                            نوع اتاق
                                            <select
                                                required
                                                value={rateRoomType}
                                                onChange={(event) =>
                                                    setRateRoomType(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                                aria-describedby="hospitality-rate-guidance"
                                            >
                                                <option value="">
                                                    انتخاب نوع
                                                </option>
                                                {props.roomTypes
                                                    .filter(
                                                        (type) =>
                                                            type.is_active,
                                                    )
                                                    .map((type) => (
                                                        <option
                                                            key={type.id}
                                                            value={type.id}
                                                        >
                                                            {type.name}
                                                        </option>
                                                    ))}
                                            </select>
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            نام تعرفه
                                            <input
                                                required
                                                maxLength={120}
                                                value={rateName}
                                                onChange={(event) =>
                                                    setRateName(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                                aria-describedby="hospitality-rate-guidance"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            نرخ هر شب ({workspace.currency})
                                            <MoneyInput
                                                required
                                                value={nightlyRate}
                                                onValueChange={setNightlyRate}
                                                currency={workspace.currency}
                                                min="0.0001"
                                                aria-describedby="hospitality-rate-guidance"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            حداکثر ظرفیت نفر
                                            <input
                                                required
                                                type="number"
                                                min={1}
                                                max={300}
                                                value={maxOccupancy}
                                                onChange={(event) =>
                                                    setMaxOccupancy(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                                aria-describedby="hospitality-rate-guidance"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            شروع اعتبار
                                            <Input
                                                required
                                                type="date"
                                                value={rateValidFrom}
                                                onChange={(event) =>
                                                    setRateValidFrom(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                                aria-describedby="hospitality-rate-guidance"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            پایان اعتبار (اختیاری)
                                            <Input
                                                type="date"
                                                min={rateValidFrom}
                                                value={rateValidUntil}
                                                onChange={(event) =>
                                                    setRateValidUntil(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                                aria-describedby="hospitality-rate-guidance"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            حداقل شب
                                            <input
                                                required
                                                type="number"
                                                min={1}
                                                max={365}
                                                value={minimumNights}
                                                onChange={(event) =>
                                                    setMinimumNights(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                                aria-describedby="hospitality-rate-guidance"
                                            />
                                        </label>
                                        <Button
                                            type="submit"
                                            disabled={
                                                busy ||
                                                !props.canManage ||
                                                props.roomTypes.length === 0
                                            }
                                            className="self-end"
                                        >
                                            <Plus className="size-4" /> ثبت
                                            تعرفه
                                        </Button>
                                    </form>
                                </TaskDisclosure>
                                <div className="mt-4 space-y-3">
                                    <div
                                        role="group"
                                        aria-label="فیلترهای تعرفه اقامتگاه"
                                        className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,0.8fr)_auto]"
                                    >
                                        <label className="grid gap-1 text-xs">
                                            جست‌وجوی تعرفه
                                            <input
                                                type="search"
                                                aria-label="جست‌وجوی نام یا مشخصات تعرفه"
                                                value={rateSearch}
                                                onChange={(event) =>
                                                    setRateSearch(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="نام، نوع اتاق، ارز یا تاریخ..."
                                                className="h-11 min-w-0 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-xs">
                                            نوع اتاق
                                            <select
                                                aria-label="فیلتر نوع اتاق تعرفه"
                                                value={rateRoomTypeFilter}
                                                onChange={(event) =>
                                                    setRateRoomTypeFilter(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            >
                                                <option value="">
                                                    همه انواع اتاق
                                                </option>
                                                {props.roomTypes.map((type) => (
                                                    <option
                                                        key={type.id}
                                                        value={type.id}
                                                    >
                                                        {type.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="self-end"
                                            disabled={
                                                !rateSearch.trim() &&
                                                !rateRoomTypeFilter
                                            }
                                            onClick={() => {
                                                setRateSearch('');
                                                setRateRoomTypeFilter('');
                                            }}
                                        >
                                            پاک‌کردن جست‌وجو و فیلترها
                                        </Button>
                                    </div>
                                    <p
                                        aria-live="polite"
                                        aria-atomic="true"
                                        className="text-xs text-muted-foreground"
                                    >
                                        نمایش {filteredRates.length} از{' '}
                                        {props.rates.length} تعرفه
                                    </p>
                                    {filteredRates.length === 0 ? (
                                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                            تعرفه‌ای با این جست‌وجو و فیلتر پیدا
                                            نشد.
                                        </p>
                                    ) : (
                                        filteredRates.map((rate) => (
                                            <div
                                                key={rate.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                                            >
                                                <div>
                                                    <p className="font-medium">
                                                        {rate.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {props.roomTypes.find(
                                                            (type) =>
                                                                type.id ===
                                                                rate.room_type_id,
                                                        )?.name ??
                                                            'نوع اتاق'}{' '}
                                                        · {rate.valid_from} تا{' '}
                                                        {rate.valid_until ??
                                                            'بدون تاریخ پایان'}
                                                    </p>
                                                </div>
                                                <div className="text-left">
                                                    <p className="font-semibold tabular-nums">
                                                        {rate.nightly_rate}{' '}
                                                        {rate.currency}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        حداقل{' '}
                                                        {rate.minimum_nights} شب
                                                        · ظرفیت{' '}
                                                        {rate.max_occupancy}
                                                    </p>
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {(pageMode === 'all' || pageMode === 'reservations') && (
                        <TaskDisclosure
                            title="ثبت رزرو"
                            description="ابتدا ظرفیت و تعرفه معتبر را بررسی کنید؛ هم‌پوشانی در سرور کنترل می‌شود."
                            icon={<CalendarDays className="size-5" />}
                            meta={
                                availabilityRooms === null
                                    ? 'ابتدا ظرفیت را بررسی کنید'
                                    : `${availableRooms.length.toLocaleString('fa-IR')} اتاق آزاد`
                            }
                            forceOpen={Boolean(
                                props.errors?.arrival_date ||
                                props.errors?.departure_date ||
                                props.errors?.guest_count ||
                                props.errors?.room_id ||
                                props.errors?.rate_id ||
                                props.errors?.guest_name ||
                                props.errors?.guest_email ||
                                props.errors?.guest_phone,
                            )}
                        >
                            <div className="mb-4 flex flex-col gap-3 rounded-2xl border border-primary/20 bg-primary/5 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="space-y-1">
                                    <p className="font-semibold">
                                        تجربه جدید ثبت رزرو
                                    </p>
                                    <p className="text-sm leading-6 text-muted-foreground">
                                        تاریخ‌ها، ظرفیت، اطلاعات رزروکننده و
                                        بازبینی مبلغ را در چند گام ساده تکمیل
                                        کنید.
                                    </p>
                                </div>
                                <Button asChild className="min-h-11 shrink-0">
                                    <Link href={base + '/reservations/new'}>
                                        شروع رزرو مرحله‌ای
                                        <CalendarDays className="size-4" />
                                    </Link>
                                </Button>
                            </div>
                            <details
                                open={
                                    Object.keys(props.errors ?? {}).length > 0
                                }
                                className="rounded-xl border border-border/70 bg-background/50 p-3"
                            >
                                <summary className="min-h-11 cursor-pointer py-2 text-sm font-medium text-muted-foreground select-none">
                                    فرم تک‌صفحه‌ای قدیمی (روش جایگزین)
                                </summary>
                                <div className="pt-3">
                                    <form
                                        onSubmit={createReservation}
                                        className="grid gap-3 sm:grid-cols-2"
                                    >
                                        <label className="grid gap-1 text-sm">
                                            تاریخ ورود
                                            <Input
                                                required
                                                type="date"
                                                min={getTehranTodayGregorianDate()}
                                                value={arrivalDate}
                                                onChange={(event) => {
                                                    setArrivalDate(
                                                        event.target.value,
                                                    );
                                                    setAvailabilityRooms(null);
                                                    setReservationRoom('');
                                                    setReservationRate('');
                                                }}
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            تاریخ خروج
                                            <Input
                                                required
                                                type="date"
                                                min={arrivalDate}
                                                value={departureDate}
                                                onChange={(event) => {
                                                    setDepartureDate(
                                                        event.target.value,
                                                    );
                                                    setAvailabilityRooms(null);
                                                    setReservationRoom('');
                                                    setReservationRate('');
                                                }}
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            ساعت ورود (اختیاری)
                                            <Input
                                                type="time"
                                                value={arrivalTime}
                                                onChange={(event) =>
                                                    setArrivalTime(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            ساعت خروج (اختیاری)
                                            <Input
                                                type="time"
                                                value={departureTime}
                                                onChange={(event) =>
                                                    setDepartureTime(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            تعداد مهمان
                                            <input
                                                required
                                                type="number"
                                                min={1}
                                                max={300}
                                                value={guestCount}
                                                onChange={(event) => {
                                                    setGuestCount(
                                                        event.target.value,
                                                    );
                                                    setAvailabilityRooms(null);
                                                    setReservationRoom('');
                                                    setReservationRate('');
                                                }}
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <div className="flex items-end">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="w-full"
                                                disabled={
                                                    checkingAvailability ||
                                                    !props.canManage ||
                                                    !departureDate ||
                                                    departureDate <= arrivalDate
                                                }
                                                onClick={checkAvailability}
                                            >
                                                <RefreshCw
                                                    className={
                                                        'size-4 ' +
                                                        (checkingAvailability
                                                            ? 'animate-spin'
                                                            : '')
                                                    }
                                                />{' '}
                                                {checkingAvailability
                                                    ? 'در حال بررسی ظرفیت'
                                                    : 'بررسی ظرفیت و تعرفه'}
                                            </Button>
                                        </div>
                                        {availabilityRooms !== null && (
                                            <label className="grid gap-1 text-sm">
                                                اتاق آزاد در این بازه
                                                <select
                                                    required
                                                    value={reservationRoom}
                                                    onChange={(event) => {
                                                        setReservationRoom(
                                                            event.target.value,
                                                        );
                                                        setReservationRate('');
                                                    }}
                                                    className="h-11 rounded-md border bg-background px-3"
                                                >
                                                    <option value="">
                                                        انتخاب اتاق
                                                    </option>
                                                    {availableRooms.map(
                                                        (room) => (
                                                            <option
                                                                key={room.id}
                                                                value={room.id}
                                                            >
                                                                اتاق{' '}
                                                                {
                                                                    room.roomNumber
                                                                }{' '}
                                                                ·{' '}
                                                                {
                                                                    room.roomTypeName
                                                                }{' '}
                                                                · ظرفیت{' '}
                                                                {room.capacity}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                        )}
                                        {availabilityRooms !== null && (
                                            <label className="grid gap-1 text-sm">
                                                تعرفه معتبر برای تمام شب‌ها
                                                <select
                                                    required
                                                    value={reservationRate}
                                                    onChange={(event) =>
                                                        setReservationRate(
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 rounded-md border bg-background px-3"
                                                >
                                                    <option value="">
                                                        انتخاب تعرفه
                                                    </option>
                                                    {applicableRates.map(
                                                        (rate) => (
                                                            <option
                                                                key={rate.id}
                                                                value={rate.id}
                                                            >
                                                                {rate.name} ·{' '}
                                                                {
                                                                    rate.nightlyRate
                                                                }{' '}
                                                                {rate.currency}{' '}
                                                                / شب
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                        )}
                                        <label className="grid gap-1 text-sm">
                                            نام مهمان
                                            <input
                                                required
                                                maxLength={180}
                                                value={guestName}
                                                onChange={(event) =>
                                                    setGuestName(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            ایمیل (اختیاری)
                                            <input
                                                type="email"
                                                maxLength={190}
                                                value={guestEmail}
                                                onChange={(event) =>
                                                    setGuestEmail(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            تلفن (اختیاری)
                                            <input
                                                maxLength={40}
                                                value={guestPhone}
                                                onChange={(event) =>
                                                    setGuestPhone(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        {props.canSettle && (
                                            <label className="grid gap-1 text-sm">
                                                مالیات رزرو (%)
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.0001"
                                                    value={reservationTaxRate}
                                                    onChange={(event) =>
                                                        setReservationTaxRate(
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 rounded-md border bg-background px-3"
                                                />
                                            </label>
                                        )}
                                        <label className="grid gap-1 text-sm">
                                            پیش‌پرداخت ({workspace.currency})
                                            <MoneyInput
                                                value={reservationDepositAmount}
                                                onValueChange={
                                                    setReservationDepositAmount
                                                }
                                                currency={workspace.currency}
                                                min="0"
                                                showTomanEquivalent
                                            />
                                        </label>
                                        {props.canSettle &&
                                            depositAmountIsPositive && (
                                                <div className="grid gap-2 sm:col-span-2">
                                                    {reservationDepositAccounts.length >
                                                    0 ? (
                                                        <label className="grid gap-1 text-sm">
                                                            حساب دریافت
                                                            پیش‌پرداخت
                                                            <select
                                                                required
                                                                value={
                                                                    reservationDepositAccount
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setReservationDepositAccount(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                className="h-11 rounded-md border bg-background px-3"
                                                            >
                                                                <option value="">
                                                                    انتخاب حساب
                                                                    مالی
                                                                </option>
                                                                {reservationDepositAccounts.map(
                                                                    (
                                                                        account,
                                                                    ) => (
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
                                                    ) : (
                                                        <div
                                                            role="status"
                                                            className="flex flex-col gap-3 rounded-2xl border border-dashed border-amber-500/40 bg-amber-500/5 p-4 sm:flex-row sm:items-center sm:justify-between"
                                                        >
                                                            <div className="space-y-1">
                                                                <p className="text-sm font-semibold">
                                                                    هنوز حسابی
                                                                    برای دریافت
                                                                    پیش‌پرداخت در
                                                                    دسترس نیست
                                                                </p>
                                                                <p className="text-xs leading-6 text-muted-foreground">
                                                                    برای ثبت
                                                                    مبلغ
                                                                    پیش‌پرداخت،
                                                                    یک حساب مالی
                                                                    فعال با واحد
                                                                    پول{' '}
                                                                    {
                                                                        workspace.currency
                                                                    }{' '}
                                                                    برای این
                                                                    شعبه یا کل
                                                                    فضای کاری
                                                                    بسازید.
                                                                </p>
                                                            </div>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    setAccountGuideOpen(
                                                                        true,
                                                                    )
                                                                }
                                                                className="shrink-0"
                                                            >
                                                                راهنمای ساخت
                                                                حساب
                                                            </Button>
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        {availabilityRooms !== null &&
                                            availabilityRooms.length === 0 && (
                                                <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground sm:col-span-2">
                                                    اتاقی با ظرفیت و تعرفه معتبر
                                                    در بازه انتخابی در دسترس
                                                    نیست.
                                                </p>
                                            )}
                                        {selectedRate && departureDate && (
                                            <p className="text-sm text-muted-foreground sm:col-span-2">
                                                پیش‌نمایش پایه:{' '}
                                                {selectedRate.nightlyRate} ×{' '}
                                                {nightsBetween(
                                                    arrivalDate,
                                                    departureDate,
                                                )}{' '}
                                                شب · مالیات {reservationTaxRate}
                                                %. محاسبه قطعی و کنترل مبلغ در
                                                سرور انجام می‌شود.
                                            </p>
                                        )}
                                        <Button
                                            type="submit"
                                            disabled={
                                                busy ||
                                                !props.canManage ||
                                                availabilityRooms === null ||
                                                !selectedReservationRoom ||
                                                !selectedRate
                                            }
                                            className="sm:col-span-2"
                                        >
                                            <Plus className="size-4" /> ثبت رزرو
                                        </Button>
                                    </form>
                                </div>
                            </details>
                        </TaskDisclosure>
                    )}
                </section>

                {(pageMode === 'all' || pageMode === 'reservations') && (
                    <Card data-lenya-tour-target="hospitality-reservations-records">
                        <CardHeader>
                            <CardTitle>رزروها و پذیرش</CardTitle>
                            <CardDescription>
                                تغییر تاریخ، لغو و پذیرش با نسخه مورد انتظار و
                                سابقه رخداد انجام می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {props.reservations.length === 0 ? (
                                <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    رزروی برای این شعبه ثبت نشده است.
                                </p>
                            ) : (
                                props.reservations.map((reservation) => {
                                    const draft = dateChanges[
                                        reservation.id
                                    ] ?? {
                                        arrival: reservation.arrival_date,
                                        departure: reservation.departure_date,
                                        arrivalTime:
                                            reservation.arrival_time?.slice(
                                                0,
                                                5,
                                            ) ?? '',
                                        departureTime:
                                            reservation.departure_time?.slice(
                                                0,
                                                5,
                                            ) ?? '',
                                    };
                                    const canEdit =
                                        ['confirmed', 'checked_in'].includes(
                                            reservation.status,
                                        ) &&
                                        (reservation.status !== 'checked_in' ||
                                            props.canSettle);
                                    return (
                                        <article
                                            key={reservation.id}
                                            className="space-y-3 rounded-xl border p-4"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-3">
                                                <div>
                                                    <h3 className="font-semibold">
                                                        رزرو #
                                                        {reservation.id.toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                        ·{' '}
                                                        {reservation.guest_name}
                                                    </h3>
                                                    <p className="mt-1 text-sm text-muted-foreground">
                                                        اتاق{' '}
                                                        {
                                                            reservation.room_number
                                                        }{' '}
                                                        ·{' '}
                                                        {
                                                            reservation.room_type_name
                                                        }{' '}
                                                        ·{' '}
                                                        {
                                                            reservation.guest_count
                                                        }{' '}
                                                        نفر
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {formatPersianDate(
                                                            reservation.arrival_date,
                                                        )}{' '}
                                                        تا{' '}
                                                        {formatPersianDate(
                                                            reservation.departure_date,
                                                        )}{' '}
                                                        ·{' '}
                                                        {nightsBetween(
                                                            reservation.arrival_date,
                                                            reservation.departure_date,
                                                        )}{' '}
                                                        شب
                                                        {(reservation.arrival_time ||
                                                            reservation.departure_time) &&
                                                            ` · ${reservation.arrival_time?.slice(0, 5) ?? '—'} تا ${reservation.departure_time?.slice(0, 5) ?? '—'}`}
                                                    </p>
                                                </div>
                                                <div className="text-left">
                                                    <Badge variant="outline">
                                                        {reservationStatus[
                                                            reservation.status
                                                        ] ?? reservation.status}
                                                    </Badge>
                                                    <p className="mt-2 text-sm font-semibold tabular-nums">
                                                        {money(
                                                            reservation.total_amount,
                                                            reservation.currency,
                                                        )}
                                                    </p>
                                                    {props.canSettle && (
                                                        <p className="text-xs text-muted-foreground">
                                                            پیش‌پرداخت:{' '}
                                                            {money(
                                                                reservation.deposit_amount,
                                                                reservation.currency,
                                                            )}{' '}
                                                            · جریمه:{' '}
                                                            {money(
                                                                reservation.penalty_amount,
                                                                reservation.currency,
                                                            )}{' '}
                                                            · مانده قابل‌استرداد:{' '}
                                                            {money(
                                                                reservation.deposit_refundable_amount,
                                                                reservation.currency,
                                                            )}
                                                        </p>
                                                    )}
                                                    <p className="text-xs text-muted-foreground">
                                                        نسخه{' '}
                                                        {reservation.revision}
                                                    </p>
                                                </div>
                                            </div>
                                            {canEdit && props.canManage && (
                                                <div className="grid gap-2 rounded-lg bg-muted/30 p-3 sm:grid-cols-[1fr_1fr_auto]">
                                                    <label className="grid gap-1 text-xs">
                                                        ورود
                                                        <Input
                                                            type="date"
                                                            value={
                                                                draft.arrival
                                                            }
                                                            onChange={(event) =>
                                                                setDateChanges(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [reservation.id]:
                                                                            {
                                                                                ...draft,
                                                                                arrival:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                    }),
                                                                )
                                                            }
                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                        />
                                                    </label>
                                                    <label className="grid gap-1 text-xs">
                                                        خروج
                                                        <Input
                                                            type="date"
                                                            min={draft.arrival}
                                                            value={
                                                                draft.departure
                                                            }
                                                            onChange={(event) =>
                                                                setDateChanges(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [reservation.id]:
                                                                            {
                                                                                ...draft,
                                                                                departure:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                    }),
                                                                )
                                                            }
                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                        />
                                                    </label>
                                                    <label className="grid gap-1 text-xs">
                                                        ساعت ورود
                                                        <Input
                                                            type="time"
                                                            value={
                                                                draft.arrivalTime
                                                            }
                                                            onChange={(event) =>
                                                                setDateChanges(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [reservation.id]:
                                                                            {
                                                                                ...draft,
                                                                                arrivalTime:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                    }),
                                                                )
                                                            }
                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                        />
                                                    </label>
                                                    <label className="grid gap-1 text-xs">
                                                        ساعت خروج
                                                        <Input
                                                            type="time"
                                                            value={
                                                                draft.departureTime
                                                            }
                                                            onChange={(event) =>
                                                                setDateChanges(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [reservation.id]:
                                                                            {
                                                                                ...draft,
                                                                                departureTime:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                    }),
                                                                )
                                                            }
                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                        />
                                                    </label>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        className="self-end"
                                                        disabled={
                                                            busy ||
                                                            (draft.arrival ===
                                                                reservation.arrival_date &&
                                                                draft.departure ===
                                                                    reservation.departure_date &&
                                                                draft.arrivalTime ===
                                                                    (reservation.arrival_time?.slice(
                                                                        0,
                                                                        5,
                                                                    ) ?? '') &&
                                                                draft.departureTime ===
                                                                    (reservation.departure_time?.slice(
                                                                        0,
                                                                        5,
                                                                    ) ?? ''))
                                                        }
                                                        onClick={() =>
                                                            updateDates(
                                                                reservation,
                                                            )
                                                        }
                                                    >
                                                        ذخیره بازه
                                                    </Button>
                                                </div>
                                            )}
                                            {reservation.status ===
                                                'confirmed' &&
                                                props.canManage && (
                                                    <div className="flex flex-wrap items-end gap-2">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                checkIn(
                                                                    reservation,
                                                                )
                                                            }
                                                        >
                                                            <CheckCircle2 className="size-4" />{' '}
                                                            پذیرش مهمان
                                                        </Button>
                                                        <div className="grid min-w-[14rem] flex-1 gap-2 sm:grid-cols-[minmax(0,1fr)_9rem_auto]">
                                                            <input
                                                                maxLength={500}
                                                                aria-label={
                                                                    'دلیل لغو رزرو ' +
                                                                    reservation.id
                                                                }
                                                                value={
                                                                    cancelReasons[
                                                                        reservation
                                                                            .id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setCancelReasons(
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
                                                                placeholder="دلیل لغو"
                                                            />
                                                            <input
                                                                aria-label={
                                                                    'جریمه لغو رزرو ' +
                                                                    reservation.id
                                                                }
                                                                type="number"
                                                                min="0"
                                                                step="0.0001"
                                                                disabled={
                                                                    !props.canSettle
                                                                }
                                                                value={
                                                                    cancelPenalties[
                                                                        reservation
                                                                            .id
                                                                    ] ?? '0'
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setCancelPenalties(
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
                                                                placeholder="جریمه"
                                                                className="h-9 rounded-md border bg-background px-3 text-xs"
                                                            />
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    busy ||
                                                                    !(
                                                                        cancelReasons[
                                                                            reservation
                                                                                .id
                                                                        ] ?? ''
                                                                    ).trim()
                                                                }
                                                                onClick={() =>
                                                                    cancelReservation(
                                                                        reservation,
                                                                    )
                                                                }
                                                            >
                                                                لغو رزرو
                                                            </Button>
                                                        </div>
                                                    </div>
                                                )}
                                            {props.canSettle &&
                                                [
                                                    'cancelled',
                                                    'expired',
                                                ].includes(
                                                    reservation.status,
                                                ) &&
                                                compareDecimalAmounts(
                                                    reservation.deposit_refundable_amount ??
                                                        '0',
                                                    '0',
                                                ) === 1 && (
                                                    <form
                                                        onSubmit={(event) => {
                                                            event.preventDefault();
                                                            refundReservationDeposit(
                                                                reservation,
                                                            );
                                                        }}
                                                        className="grid gap-2 rounded-lg border border-dashed p-3 sm:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)_auto]"
                                                    >
                                                        <div className="flex min-h-9 items-center justify-between gap-3 rounded-md bg-muted/40 px-3 py-2 text-xs">
                                                            <span className="text-muted-foreground">
                                                                مبلغ کامل
                                                                قابل‌استرداد
                                                            </span>
                                                            <strong className="font-semibold tabular-nums">
                                                                {money(
                                                                    reservation.deposit_refundable_amount ??
                                                                        '0',
                                                                    reservation.currency,
                                                                )}
                                                            </strong>
                                                        </div>
                                                        <label className="grid gap-1 text-xs">
                                                            حساب پرداخت
                                                            <select
                                                                value={
                                                                    depositRefundAccounts[
                                                                        reservation
                                                                            .id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setDepositRefundAccounts(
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
                                                                aria-label={
                                                                    'حساب پرداخت بازپرداخت رزرو ' +
                                                                    reservation.id
                                                                }
                                                                className="h-9 min-w-0 rounded-md border bg-background px-3 text-xs"
                                                            >
                                                                <option value="">
                                                                    انتخاب حساب
                                                                    مالی
                                                                </option>
                                                                {props.financialAccounts.map(
                                                                    (
                                                                        account,
                                                                    ) => (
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
                                                                            }{' '}
                                                                            ·{' '}
                                                                            {
                                                                                account.currency
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </label>
                                                        <div className="flex items-end">
                                                            <Button
                                                                type="submit"
                                                                size="sm"
                                                                disabled={
                                                                    busy ||
                                                                    !props
                                                                        .financialAccounts
                                                                        .length
                                                                }
                                                            >
                                                                ثبت بازپرداخت
                                                            </Button>
                                                        </div>
                                                        <p className="text-xs text-muted-foreground sm:col-span-3">
                                                            مبلغ کامل از مانده
                                                            ثبت‌شده در سرور
                                                            محاسبه می‌شود؛ نیازی
                                                            به ورود مبلغ نیست.
                                                        </p>
                                                    </form>
                                                )}
                                            {reservation.depositRefunds
                                                ?.length > 0 && (
                                                <details className="rounded-lg bg-muted/30 p-3 text-xs">
                                                    <summary className="cursor-pointer font-medium">
                                                        تاریخچه بازپرداخت‌ها (
                                                        {
                                                            reservation
                                                                .depositRefunds
                                                                .length
                                                        }
                                                        )
                                                    </summary>
                                                    <ol className="mt-2 space-y-1 border-r pr-3">
                                                        {reservation.depositRefunds.map(
                                                            (refund) => (
                                                                <li
                                                                    key={
                                                                        refund.id
                                                                    }
                                                                >
                                                                    {money(
                                                                        refund.amount,
                                                                        refund.currency,
                                                                    )}
                                                                    {' · '}
                                                                    {refund.financialAccountName ??
                                                                        'حساب مالی'}
                                                                    {
                                                                        ' · دفترکل #'
                                                                    }
                                                                    {refund.ledgerEntryId.toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                    {' · '}
                                                                    {formatPersianDateTime(
                                                                        refund.refundedAt,
                                                                    )}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ol>
                                                </details>
                                            )}
                                            {reservation.events?.length > 0 && (
                                                <details className="rounded-lg bg-muted/30 p-3 text-xs">
                                                    <summary className="cursor-pointer font-medium">
                                                        تاریخچه رزرو (
                                                        {
                                                            reservation.events
                                                                .length
                                                        }
                                                        )
                                                    </summary>
                                                    <ol className="mt-2 space-y-1 border-r pr-3">
                                                        {reservation.events.map(
                                                            (event) => (
                                                                <li
                                                                    key={
                                                                        event.id
                                                                    }
                                                                >
                                                                    {reservationStatus[
                                                                        event
                                                                            .toStatus
                                                                    ] ??
                                                                        event.toStatus}{' '}
                                                                    ·{' '}
                                                                    {formatPersianDateTime(
                                                                        event.occurredAt,
                                                                    )}{' '}
                                                                    ·{' '}
                                                                    {event.actorName ??
                                                                        'کاربر'}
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
                )}

                {(pageMode === 'all' || pageMode === 'folio') && (
                    <Card data-lenya-tour-target="hospitality-folio-stays">
                        <CardHeader>
                            <CardTitle>اقامت و پرونده مهمان</CardTitle>
                            <CardDescription>
                                صورتحساب در زمان اقامت قابل پرداخت است؛ خروج
                                واقعی پس از تسویه کامل و تأیید مسئول پذیرش ثبت
                                می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {props.stays.length === 0 ? (
                                <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    اقامتی در این شعبه ثبت نشده است.
                                </p>
                            ) : (
                                props.stays.map((stay) => (
                                    <article
                                        key={stay.id}
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <h3 className="font-semibold">
                                                    اقامت #
                                                    {stay.id.toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    · {stay.guest_name}
                                                </h3>
                                                <p className="text-sm text-muted-foreground">
                                                    اتاق {stay.room_number} ·{' '}
                                                    {formatPersianDate(
                                                        stay.arrival_date,
                                                    )}{' '}
                                                    تا{' '}
                                                    {formatPersianDate(
                                                        stay.departure_date,
                                                    )}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    خروج برنامه‌ریزی‌شده:{' '}
                                                    {stay.departure_time?.slice(
                                                        0,
                                                        5,
                                                    ) ?? 'زمان ثبت نشده'}
                                                </p>
                                                {stay.status !==
                                                    'completed' && (
                                                    <p className="mt-1 flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                                                        زمان باقی‌مانده:{' '}
                                                        <StayCountdown
                                                            initialSeconds={
                                                                stay.remaining_seconds
                                                            }
                                                            running={
                                                                stay.status ===
                                                                'active'
                                                            }
                                                        />
                                                    </p>
                                                )}
                                                <p className="text-xs text-muted-foreground">
                                                    پذیرش:{' '}
                                                    {formatPersianDateTime(
                                                        stay.checked_in_at,
                                                    )}
                                                    {stay.checked_in_by_name
                                                        ? ` · ثبت‌کننده: ${stay.checked_in_by_name}`
                                                        : ''}
                                                    {stay.checked_out_at
                                                        ? ` · خروج: ${formatPersianDateTime(stay.checked_out_at)}${stay.checked_out_by_name ? ` · ثبت‌کننده: ${stay.checked_out_by_name}` : ''}`
                                                        : ''}
                                                </p>
                                                <p className="mt-1 flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                                                    مدت اقامت:{' '}
                                                    <LiveElapsedTime
                                                        initialSeconds={
                                                            stay.elapsed_seconds
                                                        }
                                                        running={
                                                            stay.status !==
                                                            'completed'
                                                        }
                                                    />
                                                </p>
                                            </div>
                                            <div className="text-left">
                                                <Badge variant="outline">
                                                    {stay.status === 'active'
                                                        ? 'در حال اقامت'
                                                        : stay.status ===
                                                            'checkout_due'
                                                          ? 'زمان خروج فرا رسیده'
                                                          : stay.status ===
                                                              'awaiting_settlement'
                                                            ? 'در انتظار تسویه'
                                                            : stay.status ===
                                                                'completed'
                                                              ? 'خروج تکمیل‌شده'
                                                              : stay.status}
                                                </Badge>
                                                {stay.folio_id && (
                                                    <p className="mt-2 text-sm font-semibold tabular-nums">
                                                        {money(
                                                            stay.folio_total,
                                                            stay.folio_currency,
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                        {stay.extensions?.length > 0 && (
                                            <details className="rounded-lg border p-3 text-xs">
                                                <summary className="cursor-pointer font-medium">
                                                    سابقه تمدید اقامت (
                                                    {stay.extensions.length.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                                    )
                                                </summary>
                                                <ol className="mt-2 space-y-2 border-r pr-3">
                                                    {stay.extensions.map(
                                                        (extension) => (
                                                            <li
                                                                key={
                                                                    extension.id
                                                                }
                                                                className="space-y-1"
                                                            >
                                                                <p>
                                                                    {formatPersianDate(
                                                                        extension.previousDepartureDate,
                                                                    )}{' '}
                                                                    {extension.previousDepartureTime?.slice(
                                                                        0,
                                                                        5,
                                                                    ) ?? ''}
                                                                    {' ← '}
                                                                    {formatPersianDate(
                                                                        extension.newDepartureDate,
                                                                    )}{' '}
                                                                    {extension.newDepartureTime?.slice(
                                                                        0,
                                                                        5,
                                                                    ) ?? ''}
                                                                </p>
                                                                <p className="text-muted-foreground">
                                                                    {extension.actorName ??
                                                                        'کاربر'}{' '}
                                                                    ·{' '}
                                                                    {formatPersianDateTime(
                                                                        extension.extendedAt,
                                                                    )}
                                                                    {extension.reason
                                                                        ? ` · ${extension.reason}`
                                                                        : ''}
                                                                </p>
                                                                {extension.extensionAmount !==
                                                                    null && (
                                                                    <p className="font-semibold tabular-nums">
                                                                        هزینه
                                                                        تغییر:{' '}
                                                                        {money(
                                                                            extension.extensionAmount,
                                                                            extension.currency,
                                                                        )}
                                                                    </p>
                                                                )}
                                                            </li>
                                                        ),
                                                    )}
                                                </ol>
                                            </details>
                                        )}
                                        {stay.folioItems?.length > 0 && (
                                            <div className="divide-y rounded-lg border">
                                                {stay.folioItems.map((item) => (
                                                    <div
                                                        key={item.id}
                                                        className="flex flex-wrap justify-between gap-2 p-2 text-sm"
                                                    >
                                                        <span>
                                                            {item.description} ·{' '}
                                                            {item.quantity} ×{' '}
                                                            {item.unit_amount}
                                                        </span>
                                                        <span className="font-medium tabular-nums">
                                                            {money(
                                                                item.total_amount,
                                                                item.currency,
                                                            )}
                                                        </span>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                        {[
                                            'active',
                                            'checkout_due',
                                            'awaiting_settlement',
                                        ].includes(stay.status) &&
                                            props.canManage &&
                                            (stay.folio_recognized_at ===
                                                null ||
                                                props.canSettle) && (
                                                <div className="space-y-3">
                                                    <form
                                                        onSubmit={(event) =>
                                                            addFolioItem(
                                                                event,
                                                                stay,
                                                            )
                                                        }
                                                        className="grid gap-2 rounded-lg bg-muted/30 p-3 sm:grid-cols-[2fr_1fr_1fr_8rem_auto]"
                                                    >
                                                        <input
                                                            required
                                                            maxLength={180}
                                                            value={
                                                                folioDescriptions[
                                                                    stay.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setFolioDescriptions(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [stay.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            placeholder="شرح خدمت"
                                                        />
                                                        <input
                                                            required
                                                            type="number"
                                                            min="0.0001"
                                                            step="0.0001"
                                                            value={
                                                                folioQuantities[
                                                                    stay.id
                                                                ] ?? '1'
                                                            }
                                                            onChange={(event) =>
                                                                setFolioQuantities(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [stay.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            aria-label="تعداد خدمت"
                                                            placeholder="تعداد"
                                                            className="h-9 rounded-md border bg-background px-3 text-sm"
                                                        />
                                                        <MoneyInput
                                                            value={
                                                                folioAmounts[
                                                                    stay.id
                                                                ] ?? ''
                                                            }
                                                            onValueChange={(
                                                                value,
                                                            ) =>
                                                                setFolioAmounts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [stay.id]:
                                                                            value,
                                                                    }),
                                                                )
                                                            }
                                                            currency={
                                                                stay.folio_currency ??
                                                                workspace.currency
                                                            }
                                                            min="0.0001"
                                                            required
                                                            density="compact"
                                                            aria-label="قیمت واحد خدمت"
                                                            placeholder={
                                                                'قیمت واحد ' +
                                                                workspace.currency
                                                            }
                                                        />
                                                        <input
                                                            type="number"
                                                            min="0"
                                                            max="100"
                                                            step="0.0001"
                                                            disabled={
                                                                !props.canSettle
                                                            }
                                                            value={
                                                                folioTaxRates[
                                                                    stay.id
                                                                ] ?? '0'
                                                            }
                                                            onChange={(event) =>
                                                                setFolioTaxRates(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [stay.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            aria-label="درصد مالیات خدمت"
                                                            placeholder="مالیات %"
                                                            className="h-9 rounded-md border bg-background px-3 text-sm"
                                                        />
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            disabled={
                                                                busy ||
                                                                !stay.folio_id
                                                            }
                                                        >
                                                            <Plus className="size-4" />{' '}
                                                            افزودن خدمت
                                                        </Button>
                                                    </form>
                                                    {props.canSettle && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                checkOut(stay)
                                                            }
                                                        >
                                                            ثبت خروج نهایی
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                        {stay.folio_id && (
                                            <div className="space-y-2 rounded-lg border p-3">
                                                <div className="flex flex-wrap justify-between gap-2 text-sm">
                                                    <span>
                                                        جمع پایه:{' '}
                                                        {money(
                                                            stay.folio_subtotal,
                                                            stay.folio_currency,
                                                        )}{' '}
                                                        · مالیات:{' '}
                                                        {money(
                                                            stay.folio_tax,
                                                            stay.folio_currency,
                                                        )}
                                                    </span>
                                                    <strong className="tabular-nums">
                                                        کل:{' '}
                                                        {money(
                                                            stay.folio_total,
                                                            stay.folio_currency,
                                                        )}
                                                    </strong>
                                                </div>
                                                <div className="flex flex-wrap justify-between gap-2 text-sm">
                                                    <span>
                                                        پیش‌پرداخت اعمال‌شده:{' '}
                                                        {money(
                                                            stay.folio_deposit_applied,
                                                            stay.folio_currency,
                                                        )}
                                                    </span>
                                                    <span>
                                                        پرداخت‌شده:{' '}
                                                        {money(
                                                            stay.folio_paid,
                                                            stay.folio_currency,
                                                        )}
                                                    </span>
                                                    <strong>
                                                        مانده:{' '}
                                                        {money(
                                                            stay.folio_remaining,
                                                            stay.folio_currency,
                                                        )}
                                                    </strong>
                                                </div>
                                                {stay.folioPayments?.length >
                                                    0 && (
                                                    <div className="space-y-1 border-t pt-2 text-xs text-muted-foreground">
                                                        {stay.folioPayments.map(
                                                            (payment) => (
                                                                <p
                                                                    key={
                                                                        payment.id
                                                                    }
                                                                >
                                                                    {' '}
                                                                    {payment.payment_type ===
                                                                    'deposit_application'
                                                                        ? 'اعمال پیش‌پرداخت'
                                                                        : 'دریافت وجه'}
                                                                    :{' '}
                                                                    {money(
                                                                        payment.amount,
                                                                        payment.currency,
                                                                    )}{' '}
                                                                    · سند دفترکل
                                                                    #
                                                                    {
                                                                        payment.ledger_entry_id
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {formatPersianDateTime(
                                                                        payment.created_at,
                                                                    )}
                                                                </p>
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                                {[
                                                    'active',
                                                    'checkout_due',
                                                    'awaiting_settlement',
                                                    'completed',
                                                ].includes(stay.status) &&
                                                    [
                                                        'open',
                                                        'partial',
                                                    ].includes(
                                                        stay.folio_status ?? '',
                                                    ) &&
                                                    props.canSettle &&
                                                    (compareDecimalAmounts(
                                                        stay.folio_remaining ??
                                                            '0',
                                                        '0',
                                                    ) ?? 0) > 0 && (
                                                        <div className="grid gap-2 sm:grid-cols-[1fr_9rem_auto]">
                                                            <select
                                                                aria-label={
                                                                    'حساب دریافت وجه پرونده ' +
                                                                    stay.folio_id
                                                                }
                                                                value={
                                                                    settlementAccounts[
                                                                        stay.id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setSettlementAccounts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [stay.id]:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                            >
                                                                <option value="">
                                                                    حساب دریافت
                                                                    وجه
                                                                </option>
                                                                {props.financialAccounts
                                                                    .filter(
                                                                        (
                                                                            account,
                                                                        ) =>
                                                                            account.currency ===
                                                                                stay.folio_currency &&
                                                                            (account.branch_id ===
                                                                                null ||
                                                                                account.branch_id ===
                                                                                    branch.id),
                                                                    )
                                                                    .map(
                                                                        (
                                                                            account,
                                                                        ) => (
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
                                                            <MoneyInput
                                                                aria-label={
                                                                    'مبلغ پرداخت پرونده ' +
                                                                    stay.folio_id
                                                                }
                                                                value={
                                                                    settlementAmounts[
                                                                        stay.id
                                                                    ] ??
                                                                    stay.folio_remaining ??
                                                                    ''
                                                                }
                                                                onValueChange={(
                                                                    value,
                                                                ) =>
                                                                    setSettlementAmounts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [stay.id]:
                                                                                value,
                                                                        }),
                                                                    )
                                                                }
                                                                currency={
                                                                    stay.folio_currency ??
                                                                    workspace.currency
                                                                }
                                                                min="0.0001"
                                                                max={
                                                                    stay.folio_remaining ??
                                                                    undefined
                                                                }
                                                                density="compact"
                                                            />
                                                            <Button
                                                                type="button"
                                                                disabled={
                                                                    busy ||
                                                                    !settlementAccounts[
                                                                        stay.id
                                                                    ] ||
                                                                    !(
                                                                        settlementAmounts[
                                                                            stay
                                                                                .id
                                                                        ] ??
                                                                        stay.folio_remaining
                                                                    )
                                                                }
                                                                onClick={() =>
                                                                    settleFolio(
                                                                        stay,
                                                                    )
                                                                }
                                                            >
                                                                <CreditCard className="size-4" />{' '}
                                                                ثبت پرداخت
                                                            </Button>
                                                        </div>
                                                    )}
                                                {stay.status !== 'completed' &&
                                                    stay.folio_id !== null &&
                                                    props.canSettle &&
                                                    (compareDecimalAmounts(
                                                        stay.folio_remaining ??
                                                            '0',
                                                        '0',
                                                    ) ?? 0) <= 0 &&
                                                    stay.folio_status !==
                                                        'settled' && (
                                                        <p className="rounded-lg bg-muted/40 p-2 text-sm">
                                                            پیش‌پرداخت هزینه
                                                            فاکتور را پوشش
                                                            می‌دهد؛ خروج نهایی را
                                                            می‌توان پس از شناسایی
                                                            مالی فاکتور ثبت کرد.
                                                        </p>
                                                    )}
                                                {stay.folio_status ===
                                                    'settled' && (
                                                    <p className="rounded-lg bg-muted/40 p-2 text-sm">
                                                        <Badge>تسویه‌شده</Badge>{' '}
                                                        پرونده مالی مهمان بسته
                                                        شده است.
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </article>
                                ))
                            )}
                        </CardContent>
                    </Card>
                )}

                {pageMode === 'housekeeping' && (
                    <section
                        aria-label="خلاصه وضعیت خانه‌داری"
                        data-lenya-tour-target="hospitality-housekeeping-queue"
                        className="grid grid-cols-2 gap-3 md:grid-cols-4"
                    >
                        {[
                            {
                                label: 'وظایف فعال',
                                value: housekeepingCounts.open,
                                detail: 'در انتظار یا در حال انجام',
                            },
                            {
                                label: 'در انتظار بازرسی',
                                value: housekeepingCounts.inspection,
                                detail: 'نیازمند تأیید سرپرست',
                            },
                            {
                                label: 'تکمیل‌شده',
                                value: housekeepingCounts.completed,
                                detail: 'آماده‌سازی تأییدشده',
                            },
                            {
                                label: 'کل وظایف',
                                value: housekeepingCounts.all,
                                detail: 'ثبت‌شده در این شعبه',
                            },
                        ].map((item) => (
                            <article
                                key={item.label}
                                className="rounded-2xl border border-border/70 bg-card/80 p-4 shadow-sm"
                            >
                                <p className="text-xs text-muted-foreground">
                                    {item.label}
                                </p>
                                <p className="mt-2 text-2xl font-semibold tabular-nums">
                                    {item.value.toLocaleString('fa-IR')}
                                </p>
                                <p className="mt-1 text-[11px] text-muted-foreground">
                                    {item.detail}
                                </p>
                            </article>
                        ))}
                    </section>
                )}

                {(pageMode === 'all' || pageMode === 'housekeeping') && (
                    <section className="grid gap-4 xl:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
                        <TaskDisclosure
                            key={pageMode}
                            title="ایجاد وظیفه خانه‌داری"
                            description="فرم در دو گام کوتاه تکمیل می‌شود؛ وضعیت اتاق پس از ثبت وظیفه به‌روزرسانی خواهد شد."
                            icon={<ClipboardList className="size-5" />}
                            meta={`${counts.openTasks.toLocaleString('fa-IR')} وظیفه باز`}
                            forceOpen={Boolean(
                                props.errors?.room_id ||
                                props.errors?.task_type ||
                                props.errors?.priority ||
                                props.errors?.title ||
                                props.errors?.description,
                            )}
                            defaultOpen={pageMode === 'housekeeping'}
                            className="rounded-2xl"
                            contentClassName="space-y-4"
                        >
                            <form onSubmit={createTask} className="space-y-4">
                                <ol
                                    aria-label="مراحل ثبت وظیفه"
                                    className="grid grid-cols-2 gap-2"
                                >
                                    <li
                                        aria-current={
                                            taskCreateStep === 1
                                                ? 'step'
                                                : undefined
                                        }
                                        className={`rounded-xl border p-3 text-xs transition-colors ${
                                            taskCreateStep === 1
                                                ? 'border-primary/50 bg-primary/5 text-foreground'
                                                : 'border-border/70 bg-muted/20 text-muted-foreground'
                                        }`}
                                    >
                                        <span className="block font-semibold">
                                            گام ۱
                                        </span>
                                        <span className="mt-1 block">
                                            اتاق و نوع کار
                                        </span>
                                    </li>
                                    <li
                                        aria-current={
                                            taskCreateStep === 2
                                                ? 'step'
                                                : undefined
                                        }
                                        className={`rounded-xl border p-3 text-xs transition-colors ${
                                            taskCreateStep === 2
                                                ? 'border-primary/50 bg-primary/5 text-foreground'
                                                : 'border-border/70 bg-muted/20 text-muted-foreground'
                                        }`}
                                    >
                                        <span className="block font-semibold">
                                            گام ۲
                                        </span>
                                        <span className="mt-1 block">
                                            جزئیات و اولویت
                                        </span>
                                    </li>
                                </ol>

                                {taskCreateStep === 1 ? (
                                    <div className="space-y-4">
                                        <label className="grid gap-2 text-sm">
                                            <span className="font-medium">
                                                اتاق موردنظر
                                            </span>
                                            <select
                                                required
                                                value={taskRoom}
                                                onChange={(event) =>
                                                    setTaskRoom(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-xl border border-border/70 bg-background px-3"
                                            >
                                                <option value="">
                                                    انتخاب اتاق
                                                </option>
                                                {roomsAvailableForHousekeeping.map(
                                                    (room) => (
                                                        <option
                                                            key={room.id}
                                                            value={room.id}
                                                        >
                                                            اتاق{' '}
                                                            {room.room_number} ·{' '}
                                                            {roomStatus[
                                                                room
                                                                    .operational_status
                                                            ] ??
                                                                room.operational_status}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            {roomsAvailableForHousekeeping.length ===
                                                0 && (
                                                <span className="text-xs text-muted-foreground">
                                                    در حال حاضر اتاق آزادی برای
                                                    ثبت وظیفه جدید وجود ندارد.
                                                </span>
                                            )}
                                        </label>

                                        <fieldset className="space-y-2">
                                            <legend className="text-sm font-medium">
                                                نوع عملیات
                                            </legend>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                <button
                                                    type="button"
                                                    aria-pressed={
                                                        taskType === 'cleaning'
                                                    }
                                                    onClick={() =>
                                                        setTaskType('cleaning')
                                                    }
                                                    className={`rounded-xl border p-3 text-start transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                                                        taskType === 'cleaning'
                                                            ? 'border-primary/50 bg-primary/5'
                                                            : 'border-border/70 bg-background hover:bg-muted/40'
                                                    }`}
                                                >
                                                    <span className="block text-sm font-semibold">
                                                        نظافت
                                                    </span>
                                                    <span className="mt-1 block text-xs text-muted-foreground">
                                                        آماده‌سازی و مرتب‌سازی
                                                        اتاق
                                                    </span>
                                                </button>
                                                <button
                                                    type="button"
                                                    aria-pressed={
                                                        taskType ===
                                                        'maintenance'
                                                    }
                                                    onClick={() =>
                                                        setTaskType(
                                                            'maintenance',
                                                        )
                                                    }
                                                    className={`rounded-xl border p-3 text-start transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                                                        taskType ===
                                                        'maintenance'
                                                            ? 'border-primary/50 bg-primary/5'
                                                            : 'border-border/70 bg-background hover:bg-muted/40'
                                                    }`}
                                                >
                                                    <span className="block text-sm font-semibold">
                                                        تعمیرات و نگهداری
                                                    </span>
                                                    <span className="mt-1 block text-xs text-muted-foreground">
                                                        رفع ایراد و ثبت درخواست
                                                        فنی
                                                    </span>
                                                </button>
                                            </div>
                                        </fieldset>

                                        <div className="flex justify-end">
                                            <Button
                                                type="button"
                                                disabled={
                                                    !props.canManage ||
                                                    busy ||
                                                    !taskRoom ||
                                                    roomsAvailableForHousekeeping.length ===
                                                        0
                                                }
                                                onClick={() =>
                                                    setTaskCreateStep(2)
                                                }
                                            >
                                                ادامه
                                                <span aria-hidden="true">
                                                    ←
                                                </span>
                                            </Button>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="space-y-4">
                                        <div className="rounded-xl bg-muted/30 p-3 text-sm">
                                            <p className="font-medium">
                                                اتاق{' '}
                                                {roomsAvailableForHousekeeping.find(
                                                    (room) =>
                                                        String(room.id) ===
                                                        taskRoom,
                                                )?.room_number ?? taskRoom}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {taskType === 'cleaning'
                                                    ? 'وظیفه نظافت'
                                                    : 'وظیفه تعمیرات و نگهداری'}
                                            </p>
                                        </div>

                                        <label className="grid gap-2 text-sm">
                                            <span className="font-medium">
                                                عنوان وظیفه
                                            </span>
                                            <input
                                                required
                                                maxLength={160}
                                                autoFocus
                                                value={taskTitle}
                                                onChange={(event) =>
                                                    setTaskTitle(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder={
                                                    taskType === 'cleaning'
                                                        ? 'مثلاً نظافت کامل اتاق'
                                                        : 'مثلاً بررسی سیستم سرمایش'
                                                }
                                                className="h-11 rounded-xl border border-border/70 bg-background px-3"
                                            />
                                        </label>

                                        <label className="grid gap-2 text-sm">
                                            <span className="font-medium">
                                                شرح کار
                                                {taskType === 'maintenance'
                                                    ? ' · الزامی'
                                                    : ' · اختیاری'}
                                            </span>
                                            <textarea
                                                maxLength={2000}
                                                rows={3}
                                                required={
                                                    taskType === 'maintenance'
                                                }
                                                value={taskDescription}
                                                onChange={(event) =>
                                                    setTaskDescription(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="جزئیات موردنیاز برای انجام کار را بنویسید."
                                                className="min-h-24 rounded-xl border border-border/70 bg-background px-3 py-2"
                                            />
                                        </label>

                                        <label className="grid gap-2 text-sm">
                                            <span className="font-medium">
                                                اولویت انجام
                                            </span>
                                            <select
                                                value={taskPriority}
                                                onChange={(event) =>
                                                    setTaskPriority(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-xl border border-border/70 bg-background px-3"
                                            >
                                                <option value="low">کم</option>
                                                <option value="normal">
                                                    عادی
                                                </option>
                                                <option value="high">
                                                    زیاد
                                                </option>
                                                <option value="urgent">
                                                    فوری
                                                </option>
                                            </select>
                                        </label>

                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={busy}
                                                onClick={() =>
                                                    setTaskCreateStep(1)
                                                }
                                            >
                                                بازگشت
                                            </Button>
                                            <Button
                                                type="submit"
                                                disabled={
                                                    busy ||
                                                    !props.canManage ||
                                                    !taskRoom ||
                                                    !taskTitle.trim() ||
                                                    (taskType ===
                                                        'maintenance' &&
                                                        !taskDescription.trim())
                                                }
                                            >
                                                <Plus className="size-4" />
                                                ثبت وظیفه
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </form>
                        </TaskDisclosure>

                        <Card className="min-w-0 overflow-hidden rounded-2xl border-border/70 shadow-sm">
                            <CardHeader>
                                <CardTitle>
                                    <ShieldCheck className="ml-2 inline size-5" />
                                    صف و تاریخچه وظایف
                                </CardTitle>
                                <CardDescription>
                                    وظایف را جست‌وجو کنید، وضعیت آن‌ها را فیلتر
                                    کنید و روند اجرا تا بازرسی را دنبال کنید.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                                    <label className="grid gap-1 text-xs">
                                        <span className="font-medium">
                                            جست‌وجوی وظیفه
                                        </span>
                                        <Input
                                            value={housekeepingQuery}
                                            onChange={(event) =>
                                                setHousekeepingQuery(
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="عنوان، شماره اتاق یا شرح کار"
                                            aria-label="جست‌وجوی وظایف خانه‌داری"
                                            className="h-11 rounded-xl"
                                        />
                                    </label>
                                    <label className="grid gap-1 text-xs">
                                        <span className="font-medium">
                                            نوع کار
                                        </span>
                                        <select
                                            value={housekeepingTypeFilter}
                                            onChange={(event) =>
                                                setHousekeepingTypeFilter(
                                                    event.target.value,
                                                )
                                            }
                                            aria-label="فیلتر نوع وظیفه"
                                            className="h-11 min-w-36 rounded-xl border border-border/70 bg-background px-3 text-sm"
                                        >
                                            <option value="all">
                                                همه انواع
                                            </option>
                                            <option value="cleaning">
                                                نظافت
                                            </option>
                                            <option value="maintenance">
                                                تعمیرات
                                            </option>
                                        </select>
                                    </label>
                                </div>

                                <div
                                    role="group"
                                    aria-label="فیلتر وضعیت وظایف"
                                    className="flex flex-wrap gap-2"
                                >
                                    {[
                                        {
                                            value: 'all',
                                            label: 'همه',
                                            count: housekeepingCounts.all,
                                        },
                                        {
                                            value: 'open',
                                            label: 'فعال',
                                            count: housekeepingCounts.open,
                                        },
                                        {
                                            value: 'inspection',
                                            label: 'بازرسی',
                                            count: housekeepingCounts.inspection,
                                        },
                                        {
                                            value: 'completed',
                                            label: 'تکمیل‌شده',
                                            count: housekeepingCounts.completed,
                                        },
                                    ].map((filter) => (
                                        <Button
                                            key={filter.value}
                                            type="button"
                                            size="sm"
                                            variant={
                                                housekeepingStatusFilter ===
                                                filter.value
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            aria-pressed={
                                                housekeepingStatusFilter ===
                                                filter.value
                                            }
                                            onClick={() =>
                                                setHousekeepingStatusFilter(
                                                    filter.value,
                                                )
                                            }
                                        >
                                            {filter.label}
                                            <span className="mr-1 tabular-nums opacity-75">
                                                {filter.count.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </span>
                                        </Button>
                                    ))}
                                </div>

                                {filteredHousekeepingTasks.length === 0 ? (
                                    <div className="rounded-2xl border border-dashed border-border/80 px-5 py-10 text-center">
                                        <p className="font-medium">
                                            {props.tasks.length === 0
                                                ? 'هنوز وظیفه‌ای ثبت نشده است.'
                                                : 'وظیفه‌ای با این فیلترها پیدا نشد.'}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            عبارت جست‌وجو یا فیلترها را تغییر
                                            دهید.
                                        </p>
                                        {(housekeepingQuery ||
                                            housekeepingStatusFilter !==
                                                (pageMode === 'housekeeping'
                                                    ? 'open'
                                                    : 'all') ||
                                            housekeepingTypeFilter !==
                                                'all') && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                className="mt-3"
                                                onClick={() => {
                                                    setHousekeepingQuery('');
                                                    setHousekeepingStatusFilter(
                                                        pageMode ===
                                                            'housekeeping'
                                                            ? 'open'
                                                            : 'all',
                                                    );
                                                    setHousekeepingTypeFilter(
                                                        'all',
                                                    );
                                                }}
                                            >
                                                پاک‌کردن فیلترها
                                            </Button>
                                        )}
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        {filteredHousekeepingTasks.map(
                                            (task) => {
                                                const next = (
                                                    {
                                                        pending: 'in_progress',
                                                        in_progress:
                                                            'inspection',
                                                        inspection: 'completed',
                                                    } as Record<string, string>
                                                )[task.status];
                                                const priorityLabel =
                                                    taskPriorityLabels[
                                                        task.priority
                                                    ] ?? task.priority;
                                                return (
                                                    <article
                                                        key={task.id}
                                                        className="space-y-3 rounded-2xl border border-border/70 bg-background p-4 shadow-sm"
                                                    >
                                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                                            <div className="min-w-0">
                                                                <h3 className="leading-6 font-semibold">
                                                                    {task.title}
                                                                </h3>
                                                                <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                                    <span className="rounded-full bg-muted px-2.5 py-1">
                                                                        اتاق{' '}
                                                                        {
                                                                            task.room_number
                                                                        }
                                                                    </span>
                                                                    <span>
                                                                        {task.task_type ===
                                                                        'cleaning'
                                                                            ? 'نظافت'
                                                                            : 'تعمیرات و نگهداری'}
                                                                    </span>
                                                                    <span aria-hidden="true">
                                                                        ·
                                                                    </span>
                                                                    <span>
                                                                        اولویت:{' '}
                                                                        {
                                                                            priorityLabel
                                                                        }
                                                                    </span>
                                                                </div>
                                                                {task.description && (
                                                                    <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                                                        {
                                                                            task.description
                                                                        }
                                                                    </p>
                                                                )}
                                                                {task.elapsed_seconds !==
                                                                    null && (
                                                                    <p className="mt-2 flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                                                                        زمان
                                                                        اجرای
                                                                        وظیفه:
                                                                        <LiveElapsedTime
                                                                            initialSeconds={
                                                                                task.elapsed_seconds
                                                                            }
                                                                            running={
                                                                                task.status ===
                                                                                    'in_progress' ||
                                                                                task.status ===
                                                                                    'inspection'
                                                                            }
                                                                        />
                                                                    </p>
                                                                )}
                                                            </div>
                                                            <Badge
                                                                variant={
                                                                    task.status ===
                                                                    'completed'
                                                                        ? 'secondary'
                                                                        : task.status ===
                                                                            'inspection'
                                                                          ? 'default'
                                                                          : 'outline'
                                                                }
                                                            >
                                                                {taskStatus[
                                                                    task.status
                                                                ] ??
                                                                    task.status}
                                                            </Badge>
                                                        </div>
                                                        {props.canManage &&
                                                            [
                                                                'pending',
                                                                'in_progress',
                                                                'inspection',
                                                            ].includes(
                                                                task.status,
                                                            ) && (
                                                                <div className="grid gap-2 rounded-xl bg-muted/30 p-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                                                                    <label className="grid gap-1 text-xs">
                                                                        <span>
                                                                            مسئول
                                                                            وظیفه
                                                                        </span>
                                                                        <select
                                                                            value={
                                                                                taskAssignees[
                                                                                    task
                                                                                        .id
                                                                                ] ??
                                                                                (task.assignee_user_id ===
                                                                                null
                                                                                    ? ''
                                                                                    : String(
                                                                                          task.assignee_user_id,
                                                                                      ))
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setTaskAssignees(
                                                                                    (
                                                                                        current,
                                                                                    ) => ({
                                                                                        ...current,
                                                                                        [task.id]:
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                    }),
                                                                                )
                                                                            }
                                                                            className="h-11 rounded-xl border border-border/70 bg-background px-3 text-sm"
                                                                        >
                                                                            <option value="">
                                                                                بدون
                                                                                مسئول
                                                                            </option>
                                                                            {props.assignees.map(
                                                                                (
                                                                                    assignee,
                                                                                ) => (
                                                                                    <option
                                                                                        key={
                                                                                            assignee.id
                                                                                        }
                                                                                        value={
                                                                                            assignee.id
                                                                                        }
                                                                                    >
                                                                                        {
                                                                                            assignee.name
                                                                                        }
                                                                                    </option>
                                                                                ),
                                                                            )}
                                                                        </select>
                                                                    </label>
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        className="self-end"
                                                                        disabled={
                                                                            busy ||
                                                                            (props
                                                                                .assignees
                                                                                .length ===
                                                                                0 &&
                                                                                !task.assignee_user_id) ||
                                                                            (taskAssignees[
                                                                                task
                                                                                    .id
                                                                            ] ??
                                                                                (task.assignee_user_id ===
                                                                                null
                                                                                    ? ''
                                                                                    : String(
                                                                                          task.assignee_user_id,
                                                                                      ))) ===
                                                                                (task.assignee_user_id ===
                                                                                null
                                                                                    ? ''
                                                                                    : String(
                                                                                          task.assignee_user_id,
                                                                                      ))
                                                                        }
                                                                        onClick={() =>
                                                                            assignTask(
                                                                                task,
                                                                            )
                                                                        }
                                                                    >
                                                                        ثبت
                                                                        مسئول
                                                                    </Button>
                                                                </div>
                                                            )}
                                                        {next &&
                                                            props.canManage && (
                                                                <div className="flex flex-wrap gap-2">
                                                                    {next ===
                                                                        'completed' && (
                                                                        <input
                                                                            maxLength={
                                                                                500
                                                                            }
                                                                            required
                                                                            aria-label={`نتیجه بازرسی وظیفه ${task.title}`}
                                                                            value={
                                                                                taskReasons[
                                                                                    task
                                                                                        .id
                                                                                ] ??
                                                                                ''
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setTaskReasons(
                                                                                    (
                                                                                        current,
                                                                                    ) => ({
                                                                                        ...current,
                                                                                        [task.id]:
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                    }),
                                                                                )
                                                                            }
                                                                            placeholder="نتیجه بازرسی"
                                                                            className="h-11 min-w-[12rem] flex-1 rounded-xl border border-border/70 bg-background px-3 text-xs"
                                                                        />
                                                                    )}
                                                                    <Button
                                                                        size="sm"
                                                                        disabled={
                                                                            busy ||
                                                                            (next ===
                                                                                'completed' &&
                                                                                !(
                                                                                    taskReasons[
                                                                                        task
                                                                                            .id
                                                                                    ] ??
                                                                                    ''
                                                                                ).trim())
                                                                        }
                                                                        onClick={() =>
                                                                            transitionTask(
                                                                                task,
                                                                                next,
                                                                            )
                                                                        }
                                                                    >
                                                                        {next ===
                                                                        'in_progress'
                                                                            ? 'شروع کار'
                                                                            : next ===
                                                                                'inspection'
                                                                              ? 'ارجاع برای بازرسی'
                                                                              : 'تأیید بازرسی و آماده‌سازی'}
                                                                    </Button>
                                                                </div>
                                                            )}
                                                        {task.events?.length >
                                                            0 && (
                                                            <details className="rounded-xl bg-muted/30 p-3 text-xs">
                                                                <summary className="cursor-pointer font-medium">
                                                                    تاریخچه (
                                                                    {task.events.length.toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                    )
                                                                </summary>
                                                                <ol className="mt-2 space-y-2 border-r pr-3">
                                                                    {task.events.map(
                                                                        (
                                                                            event,
                                                                        ) => (
                                                                            <li
                                                                                key={
                                                                                    event.id
                                                                                }
                                                                                className="leading-6"
                                                                            >
                                                                                {taskStatus[
                                                                                    event
                                                                                        .toStatus
                                                                                ] ??
                                                                                    event.toStatus}
                                                                                {
                                                                                    ' · '
                                                                                }
                                                                                {formatPersianDateTime(
                                                                                    event.occurredAt,
                                                                                )}
                                                                                {
                                                                                    ' · '
                                                                                }
                                                                                {event.actorName ??
                                                                                    'کاربر'}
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
                                            },
                                        )}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </section>
                )}

                <p className="text-xs leading-5 text-muted-foreground">
                    اتاق‌ها، رزروها، نشست اقامت و وظایف با Tenant، Workspace و
                    Branch جاری محدود شده‌اند. ساعت ورود و خروج براساس منطقه
                    زمانی سازمان محاسبه می‌شود؛ زمان‌بندی فقط وضعیت را به
                    خروج/تسویه معوق تغییر می‌دهد و خروج واقعی هرگز خودکار ثبت
                    نمی‌شود.
                </p>
            </div>

            <Dialog open={accountGuideOpen} onOpenChange={setAccountGuideOpen}>
                <DialogContent
                    dir="rtl"
                    className="w-[calc(100%-2rem)] max-w-[38rem] rounded-[1.75rem] border-border/70 bg-background/95 p-0 shadow-2xl backdrop-blur-xl"
                >
                    <div className="space-y-5 p-5 sm:p-7">
                        <DialogHeader className="space-y-3 text-right">
                            <div className="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                <CreditCard
                                    className="size-7"
                                    aria-hidden="true"
                                />
                            </div>
                            <DialogTitle className="text-xl leading-8 font-bold">
                                برای دریافت پیش‌پرداخت، یک حساب مالی بسازید
                            </DialogTitle>
                            <DialogDescription className="text-sm leading-7">
                                مبلغ پیش‌پرداخت در واحد اصلی فضای کاری (
                                {workspace.currency}) ثبت می‌شود و معادل تومان
                                فقط برای نمایش است. برای ثبت دریافت، باید یک
                                حساب مالی فعال با همین واحد پول و دسترسی شعبه‌ای
                                مناسب داشته باشید.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-3 rounded-2xl border bg-muted/35 p-4 text-sm leading-6">
                            <p className="font-semibold">مراحل بعدی</p>
                            <ol className="list-inside list-decimal space-y-2 text-muted-foreground">
                                <li>صفحه حساب‌های مالی را باز کنید.</li>
                                <li>
                                    یک صندوق، حساب بانکی یا کیف پول با واحد پول{' '}
                                    {workspace.currency} بسازید.
                                </li>
                                <li>
                                    به همین فرم رزرو برگردید؛ اطلاعات واردشده
                                    بازیابی و ظرفیت دوباره بررسی می‌شود.
                                </li>
                            </ol>
                        </div>
                        <DialogFooter className="flex-col-reverse gap-2 sm:flex-row">
                            <DialogClose asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="w-full sm:w-auto"
                                >
                                    فعلاً بازگشت به رزرو
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                onClick={navigateToFinancialAccountCreation}
                                className="w-full gap-2 sm:w-auto"
                            >
                                <CreditCard
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                رفتن به ساخت حساب مالی
                            </Button>
                        </DialogFooter>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
