import { Head, Link, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useState, type FormEvent } from 'react';
import {
    ArrowLeft,
    Clock3,
    Gamepad2,
    Info,
    Monitor,
    Plus,
    RefreshCw,
    Square,
    Wallet,
} from 'lucide-react';

import { compareDecimalAmounts, formatCurrencyAmount } from '@/lib/finance';
import { normalizeLocale, translate } from '@/lib/locale';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';
import { estimateLiveGamingCharge } from '@/lib/gaming-billing-preview';
import LiveElapsedTime from '@/components/workspaces/core/LiveElapsedTime';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import WorkspaceBranchSwitcher from '@/components/workspaces/core/WorkspaceBranchSwitcher';
import { VerticalHomeLink } from '@/components/verticals/vertical-home-link';
import { MoneyInput } from '@/components/ui/money-input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type GamingBillItem = {
    id: number;
    type: string;
    description: string;
    quantity: string;
    unitPrice: string;
    totalAmount: string;
};
type GamingBill = {
    id: number;
    totalAmount: string;
    paidAmount: string;
    remainingAmount: string;
    currency: string;
    status: string;
    items?: GamingBillItem[];
};
type GamingPayment = {
    id: number;
    amount: string;
    currency: string;
    paidAt: string;
    ledgerEntryId: number;
    financialAccountName?: string | null;
    paymentMethod?: string | null;
};
type GamingTimePackage = {
    id: number;
    tariff_id: number;
    code: string;
    name: string;
    device_type: string;
    included_minutes: number;
    package_price: string | null;
    currency: string;
};
type GamingCatalogService = {
    id: number;
    code: string;
    name: string;
    category: string;
    unit_name: string;
    unit_price: string | null;
    currency: string;
};
type GamingMatchResultHistoryEntry = {
    revision: number;
    winnerName: string;
    loserName: string;
    recordedAt: string;
    actorUserId: number;
    reason: string | null;
    previousWinnerName?: string | null;
    previousLoserName?: string | null;
};
type GamingMatchResult = GamingMatchResultHistoryEntry & {
    history: GamingMatchResultHistoryEntry[];
};
type GamingSession = {
    id: number;
    stationId: number;
    status: string;
    revision: number;
    startedAt: string;
    endedAt: string | null;
    elapsedSeconds: number;
    durationSeconds: number | null;
    tariffId: number | null;
    chargeAmount: string | null;
    currency: string | null;
    billing: {
        rateAmount: string | null;
        billingUnitMinutes: number | null;
        minimumUnits: number | null;
        packageMinutes: number | null;
        packagePrice: string | null;
    } | null;
    payment: GamingPayment | null;
    payments?: GamingPayment[];
    bill?: GamingBill | null;
    result?: GamingMatchResult | null;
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
type GamingTariff = {
    id: number;
    code: string;
    name: string;
    device_type: string;
    rate_amount: string | null;
    currency: string;
    billing_unit_minutes: number;
    minimum_units: number;
    branch_id: number | null;
    revision: number;
    is_active: boolean;
};
type FinancialAccount = {
    id: number;
    name: string;
    type: 'cash' | 'bank' | 'wallet' | 'other';
    currency: string;
    branch_id: number | null;
    shared_account_id?: number | null;
    account_scope?: 'workspace' | 'personal';
};

type PaymentConfigurationGuide = {
    title: string;
    description: string;
    accountMissing: boolean;
    requiresSelection: boolean;
};

type PageProps = {
    locale?: string;
    workspace: { id: number; name: string; currency: string };
    branch: { id: number; name: string };
    branches: {
        id: number;
        name: string;
        code: string;
        isMain: boolean;
        isActive: boolean;
    }[];
    stations: GamingStation[];
    sessions: GamingSession[];
    tariffs: GamingTariff[];
    timePackages: GamingTimePackage[];
    catalogServices: GamingCatalogService[];
    canManage: boolean;
    canManageConfiguration?: boolean;
    canViewReports?: boolean;
    canViewFinance?: boolean;
    billingPrecision?: number | null;
    billingRoundingMode?: 'half_up' | 'half_even' | 'down' | 'up' | null;
    canManageFinance?: boolean;
    canReceivePayments?: boolean;
    canSettle: boolean;
    matchResultsEnabled?: boolean;
    canCorrectMatchResults?: boolean;
    financialAccounts: FinancialAccount[];
    errors?: Record<string, string>;
    pageMode?: 'all' | 'sessions' | 'stations' | 'tariffs';
};

const financialAccountTypeLabel: Record<string, string> = {
    cash: 'نقدی',
    bank: 'حساب بانکی',
    wallet: 'کیف پول',
    other: 'سایر',
};

const financialPriceLabel = (amount: string | null, currency: string) =>
    amount === null ? 'نیازمند مجوز مشاهده مالی' : amount + ' ' + currency;

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'gaming-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);
const stationStatus: Record<string, string> = {
    available: 'آماده',
    busy: 'مشغول',
    needs_review: 'نیازمند بررسی',
    out_of_service: 'خارج از سرویس',
};
const billStatusLabel: Record<string, string> = {
    open: 'پرداخت‌نشده',
    partial: 'پرداخت جزئی',
    settled: 'تسویه‌شده',
};
const durationLabel = (seconds: number) => {
    const safe = Math.max(0, seconds);
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const rest = safe % 60;
    return [hours, minutes, rest]
        .map((part) => String(part).padStart(2, '0'))
        .join(':');
};

export default function GamingLiveOperations() {
    const props = usePage().props as unknown as PageProps;
    const locale = normalizeLocale(props.locale);
    const {
        workspace,
        branch,
        stations,
        sessions,
        tariffs,
        timePackages,
        catalogServices,
    } = props;
    const pageMode = props.pageMode ?? 'all';
    const pageTitle =
        pageMode === 'sessions'
            ? 'مدیریت نشست‌های گیم‌نت'
            : pageMode === 'stations'
              ? 'مدیریت ایستگاه‌های گیم‌نت'
              : pageMode === 'tariffs'
                ? 'تعرفه‌ها و بسته‌های زمانی'
                : 'عملیات گیم‌نت';
    const base =
        '/workspaces/' + workspace.id + '/branches/' + branch.id + '/gaming';

    const [name, setName] = useState('');
    const [deviceType, setDeviceType] = useState('pc');
    const [capacity, setCapacity] = useState('1');
    const [selectedStation, setSelectedStation] = useState('');
    const [nextStatus, setNextStatus] = useState('needs_review');
    const [reason, setReason] = useState('');
    const [tariffName, setTariffName] = useState('');
    const [tariffDevice, setTariffDevice] = useState('pc');
    const [tariffRate, setTariffRate] = useState('');
    const [billingUnitMinutes, setBillingUnitMinutes] = useState('60');
    const [stationTariff, setStationTariff] = useState<Record<number, string>>(
        {},
    );
    const [stationPackage, setStationPackage] = useState<
        Record<number, string>
    >({});
    const [packageTariff, setPackageTariff] = useState('');
    const [packageName, setPackageName] = useState('');
    const [packageMinutes, setPackageMinutes] = useState('120');
    const [packagePrice, setPackagePrice] = useState('');
    const [serviceName, setServiceName] = useState('');
    const [serviceCategory, setServiceCategory] = useState('drink');
    const [serviceCatalogSearch, setServiceCatalogSearch] = useState('');
    const [serviceCatalogCategoryFilter, setServiceCatalogCategoryFilter] =
        useState('all');
    const [serviceUnitName, setServiceUnitName] = useState('عدد');
    const [servicePrice, setServicePrice] = useState('');
    const [sessionService, setSessionService] = useState<
        Record<number, string>
    >({});
    const [sessionServiceQuantity, setSessionServiceQuantity] = useState<
        Record<number, string>
    >({});
    const [paymentAccounts, setPaymentAccounts] = useState<
        Record<number, string>
    >({});
    const [paymentAmounts, setPaymentAmounts] = useState<
        Record<number, string>
    >({});
    const [matchResultDrafts, setMatchResultDrafts] = useState<
        Record<number, { winnerName: string; loserName: string }>
    >({});
    const [matchResultCorrections, setMatchResultCorrections] = useState<
        Record<
            number,
            { winnerName: string; loserName: string; reason: string }
        >
    >({});
    const [matchResultCorrectionOpen, setMatchResultCorrectionOpen] = useState<
        Record<number, boolean>
    >({});
    const [notice, setNotice] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [stationSessionDialogId, setStationSessionDialogId] = useState<
        number | null
    >(null);
    const [stationSessionDialogSnapshot, setStationSessionDialogSnapshot] =
        useState<GamingSession | null>(null);
    const [tariffGuideStationId, setTariffGuideStationId] = useState<
        number | null
    >(null);
    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const stationSessionDialog =
        stationSessionDialogId === null
            ? null
            : stationSessionDialogSnapshot?.id === stationSessionDialogId
              ? stationSessionDialogSnapshot
              : (sessions.find(
                    (session) => session.id === stationSessionDialogId,
                ) ?? null);
    const stationSessionDialogStation = stationSessionDialog
        ? stations.find(
              (station) => station.id === stationSessionDialog.stationId,
          )
        : null;
    const tariffGuideStation =
        tariffGuideStationId === null
            ? null
            : (stations.find(
                  (station) => station.id === tariffGuideStationId,
              ) ?? null);
    const stationDialogMatchResult = stationSessionDialog
        ? (matchResultDrafts[stationSessionDialog.id] ?? {
              winnerName: '',
              loserName: '',
          })
        : null;
    const stationDialogRequiresMatchResult = [
        'billiard',
        'playstation',
    ].includes(stationSessionDialogStation?.deviceType ?? '');
    const stationDialogPaymentGuide = stationSessionDialog?.bill
        ? paymentConfigurationNotice(stationSessionDialog)
        : null;
    const matchResultsEnabled = props.matchResultsEnabled === true;
    const canCorrectMatchResults = props.canCorrectMatchResults === true;
    const selectedStationRecord = stations.find(
        (station) => String(station.id) === selectedStation,
    );
    const filteredCatalogServices = catalogServices.filter((service) => {
        const query = serviceCatalogSearch.trim().toLocaleLowerCase();
        const searchable = [
            service.code,
            service.name,
            service.category,
            service.unit_name,
        ];
        return (
            (serviceCatalogCategoryFilter === 'all' ||
                service.category === serviceCatalogCategoryFilter) &&
            (!query ||
                searchable.some((value) =>
                    value.toLocaleLowerCase().includes(query),
                ))
        );
    });

    const allowedTargets = selectedStationRecord
        ? ((
              {
                  available: ['needs_review'],
                  needs_review: ['available', 'out_of_service'],
                  out_of_service: ['available'],
              } as Record<string, string[]>
          )[selectedStationRecord.status] ?? [])
        : [];

    function closeStationSessionDialog() {
        setStationSessionDialogId(null);
        setStationSessionDialogSnapshot(null);
    }

    function rememberSessionFromResponse(
        page: {
            props: Record<string, unknown>;
        },
        sessionId: number,
    ): GamingSession | null {
        const responseProps = page.props as unknown as PageProps;
        const refreshedSession = responseProps.sessions?.find(
            (session) => session.id === sessionId,
        );

        if (refreshedSession) {
            setStationSessionDialogSnapshot(refreshedSession);
        }

        return refreshedSession ?? null;
    }

    function createTariff(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManageConfiguration) return;
        setSubmitting(true);
        router.post(
            base + '/tariffs',
            {
                name: tariffName,
                device_type: tariffDevice,
                rate_amount: tariffRate,
                currency: workspace.currency,
                billing_unit_minutes: Number(billingUnitMinutes),
                minimum_units: 1,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('تعرفه در سرور ثبت شد.');
                    setTariffName('');
                    setTariffRate('');
                },
                onError: () =>
                    setNotice(
                        'ثبت تعرفه انجام نشد؛ نوع دستگاه، نرخ و ارز سازمان را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function createTimePackage(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManageConfiguration || !packageTariff) return;
        setSubmitting(true);
        router.post(
            base + '/time-packages',
            {
                tariff_id: Number(packageTariff),
                name: packageName,
                included_minutes: Number(packageMinutes),
                package_price: packagePrice,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('بسته زمانی برای این شعبه ثبت شد.');
                    setPackageName('');
                    setPackagePrice('');
                },
                onError: () =>
                    setNotice(
                        'ثبت بسته زمانی انجام نشد؛ تعرفه و مبلغ را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function createCatalogService(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManageConfiguration) return;
        setSubmitting(true);
        router.post(
            base + '/services',
            {
                name: serviceName,
                category: serviceCategory,
                unit_name: serviceUnitName,
                unit_price: servicePrice,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'خدمت جانبی ثبت شد و برای نشست‌های بعدی قابل افزودن است.',
                    );
                    setServiceName('');
                    setServicePrice('');
                },
                onError: () =>
                    setNotice(
                        'ثبت خدمت جانبی انجام نشد؛ نام، دسته‌بندی و قیمت را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function addSessionService(session: GamingSession) {
        const serviceId = sessionService[session.id] ?? '';
        const quantity = sessionServiceQuantity[session.id] ?? '1';
        if (!props.canManage || !serviceId || Number(quantity) <= 0) return;
        setSubmitting(true);
        router.post(
            base + '/sessions/' + session.id + '/services',
            {
                service_id: Number(serviceId),
                quantity,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    rememberSessionFromResponse(page, session.id);
                    setNotice(
                        'خدمت جانبی به نشست افزوده شد؛ مبلغ در فاکتور تفصیلی ثبت می‌شود.',
                    );
                    setSessionService((current) => ({
                        ...current,
                        [session.id]: '',
                    }));
                    setSessionServiceQuantity((current) => ({
                        ...current,
                        [session.id]: '1',
                    }));
                },
                onError: () =>
                    setNotice(
                        'افزودن خدمت انجام نشد؛ وضعیت نشست و ارز خدمت را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function createStation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManageConfiguration) return;
        setSubmitting(true);
        router.post(
            base + '/stations',
            {
                name,
                device_type: deviceType,
                capacity: Number(capacity),
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('ایستگاه پس از تأیید سرور ثبت شد.');
                    setName('');
                    setCapacity('1');
                },
                onError: () =>
                    setNotice(
                        'ثبت ایستگاه انجام نشد؛ خطاهای سرور را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function startSession(station: GamingStation, tariffId: number) {
        if (!props.canManage) return;
        setSubmitting(true);
        const packageId = stationPackage[station.id] ?? '';
        router.post(
            base + '/stations/' + station.id + '/sessions',
            {
                tariff_id: tariffId,
                time_package_id: packageId ? Number(packageId) : null,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => setNotice('نشست با زمان مرجع سرور آغاز شد.'),
                onError: () =>
                    setNotice(
                        'شروع نشست رد شد؛ وضعیت ایستگاه را تازه‌سازی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function endSession(
        session: GamingSession,
        matchResult?: { winnerName: string; loserName: string },
    ) {
        if (!props.canManage || submitting) return;

        const station = stations.find((item) => item.id === session.stationId);
        const requiresMatchResult = ['billiard', 'playstation'].includes(
            station?.deviceType ?? '',
        );

        if (requiresMatchResult && !matchResultsEnabled) {
            setNotice(
                'پایان نشست میز بیلیارد یا پلی‌استیشن تا فعال‌شدن قرارداد ثبت نتیجه در Backend غیرفعال است.',
            );
            return;
        }

        if (requiresMatchResult && !matchResult) {
            setNotice('برای پایان این نشست، نام برنده و بازنده را ثبت کنید.');
            return;
        }

        const winnerName = matchResult?.winnerName.trim() ?? '';
        const loserName = matchResult?.loserName.trim() ?? '';
        if (
            matchResult &&
            (!winnerName ||
                !loserName ||
                winnerName.toLocaleLowerCase() ===
                    loserName.toLocaleLowerCase())
        ) {
            setNotice('نام برنده و بازنده باید معتبر و متفاوت باشد.');
            return;
        }

        setSubmitting(true);
        router.patch(
            base + '/sessions/' + session.id + '/end',
            {
                expected_revision: session.revision,
                idempotency_key: requestKey(),
                ...(matchResult
                    ? {
                          winner_name: winnerName,
                          loser_name: loserName,
                      }
                    : {}),
            },
            {
                // The controller performs the only navigation after the
                // transaction commits; avoid a nested Inertia reload here.
                onSuccess: () => {
                    closeStationSessionDialog();
                    setNotice('نشست با موفقیت پایان یافت و فاکتور آن ثبت شد.');

                    window.requestAnimationFrame(() => {
                        document
                            .getElementById('gaming-sessions')
                            ?.scrollIntoView({
                                behavior: 'smooth',
                                block: 'start',
                            });
                    });
                },
                onError: (validationErrors) => {
                    const firstError = Object.values(validationErrors).find(
                        (error) =>
                            typeof error === 'string' &&
                            error.trim().length > 0,
                    );
                    setNotice(
                        firstError ??
                            'پایان نشست انجام نشد؛ اطلاعات واردشده حفظ شده است. خطاها را بررسی کنید و دوباره تلاش کنید.',
                    );
                },
                onHttpException: (response) => {
                    const message =
                        response.status === 419
                            ? 'اعتبار فرم امنیتی منقضی شده است. صفحه را تازه‌سازی کنید و دوباره وارد شوید.'
                            : response.status === 409
                              ? 'وضعیت نشست هم‌زمان تغییر کرده است. اطلاعات را تازه‌سازی و دوباره بررسی کنید.'
                              : 'خطای سرور هنگام پایان نشست (کد ' +
                                response.status +
                                '). پنجره باز می‌ماند و اطلاعات حفظ شده‌اند.';
                    setNotice(message);
                    return false;
                },
                onNetworkError: () => {
                    setNotice(
                        'ارتباط با سرور برقرار نشد. پنجره باز می‌ماند؛ وضعیت نشست را تازه‌سازی کنید و سپس دوباره تلاش کنید.',
                    );
                    return false;
                },
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function correctSessionResult(session: GamingSession) {
        const result = session.result;
        if (
            !result ||
            !matchResultsEnabled ||
            !canCorrectMatchResults ||
            submitting
        ) {
            return;
        }

        const draft = matchResultCorrections[session.id] ?? {
            winnerName: result.winnerName,
            loserName: result.loserName,
            reason: '',
        };
        const winnerName = draft.winnerName.trim();
        const loserName = draft.loserName.trim();
        const correctionReason = draft.reason.trim();

        if (
            !winnerName ||
            !loserName ||
            winnerName.toLocaleLowerCase() === loserName.toLocaleLowerCase() ||
            correctionReason.length < 10
        ) {
            setNotice(
                'برای اصلاح نتیجه، نام‌های متفاوت و دلیل حداقل ۱۰ نویسه‌ای وارد کنید.',
            );
            return;
        }

        if (
            !window.confirm(
                'اصلاح نتیجه نشست #' +
                    session.id.toLocaleString('fa-IR') +
                    ' ثبت شود؟ نتیجه قبلی در تاریخچه غیرقابل‌حذف باقی می‌ماند.',
            )
        ) {
            return;
        }

        setSubmitting(true);
        router.post(
            base + '/sessions/' + session.id + '/result/corrections',
            {
                expected_revision: result.revision,
                winner_name: winnerName,
                loser_name: loserName,
                reason: correctionReason,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'اصلاح نتیجه در Backend ثبت شد و تاریخچه قبلی حفظ شد.',
                    );
                    setMatchResultCorrections((current) => ({
                        ...current,
                        [session.id]: {
                            winnerName,
                            loserName,
                            reason: '',
                        },
                    }));
                    setMatchResultCorrectionOpen((current) => ({
                        ...current,
                        [session.id]: false,
                    }));
                },
                onError: () =>
                    setNotice(
                        'اصلاح نتیجه رد شد؛ احتمالاً نسخه نتیجه تغییر کرده یا مجوز کافی ندارید. تاریخچه را تازه‌سازی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function paymentAccountOptions(session: GamingSession): FinancialAccount[] {
        return props.financialAccounts.filter(
            (account) =>
                account.currency === session.bill?.currency &&
                (account.branch_id === null || account.branch_id === branch.id),
        );
    }

    function selectedPaymentAccountId(session: GamingSession): string {
        const accounts = paymentAccountOptions(session);
        const selected = paymentAccounts[session.id] ?? '';
        if (
            selected &&
            accounts.some((account) => String(account.id) === selected)
        ) {
            return selected;
        }

        return accounts.length === 1 ? String(accounts[0].id) : '';
    }

    function paymentConfigurationNotice(
        session: GamingSession,
    ): PaymentConfigurationGuide | null {
        if (!props.canManageFinance) return null;
        const accountCount = paymentAccountOptions(session).length;
        const accountMissing = accountCount === 0;
        const requiresSelection =
            !accountMissing &&
            accountCount > 1 &&
            !selectedPaymentAccountId(session);
        if (!accountMissing && !requiresSelection) return null;
        if (requiresSelection) {
            return {
                title: 'حساب دریافت وجه را انتخاب کنید',
                description:
                    'چند حساب دریافت وجه فعال در دسترس است. حساب مقصد این پرداخت را از فهرست انتخاب کنید.',
                accountMissing: false,
                requiresSelection: true,
            };
        }
        return {
            title: 'حساب دریافت وجه برای این صورتحساب آماده نیست',
            description:
                'هنوز حسابی با ارز «' +
                (session.bill?.currency ?? 'صورتحساب') +
                '» در دسترس نیست. با ثبت این پرداخت، حساب بانکی اصلی در فضای مالی شخصی ایجاد و به شعبه «' +
                branch.name +
                '» پیوند داده می‌شود؛ درآمد آن نیز در نمای مالی یکپارچه شما ثبت خواهد شد.',
            accountMissing: true,
            requiresSelection: false,
        };
    }

    function payBill(session: GamingSession) {
        const bill = session.bill;
        const accountId = selectedPaymentAccountId(session);
        const amount =
            paymentAmounts[session.id] ?? bill?.remainingAmount ?? '';
        const amountComparedToZero = compareDecimalAmounts(amount, '0');
        const amountComparedToRemaining = bill
            ? compareDecimalAmounts(amount, bill.remainingAmount)
            : null;

        if (
            !bill ||
            (props.canManageFinance &&
                paymentAccountOptions(session).length > 0 &&
                !accountId) ||
            amountComparedToZero === null ||
            amountComparedToZero <= 0 ||
            amountComparedToRemaining === null ||
            amountComparedToRemaining > 0 ||
            submitting
        ) {
            setNotice(
                'حساب دریافت وجه و مبلغ معتبر حداکثر تا مانده فاکتور را انتخاب کنید.',
            );
            return;
        }
        setSubmitting(true);
        router.post(
            base +
                '/sessions/' +
                session.id +
                '/bills/' +
                bill.id +
                '/payments',
            {
                ...(props.canManageFinance && accountId
                    ? {
                          financial_account_id: Number(accountId),
                      }
                    : {}),
                amount,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    recordPlatformFeatureUse(
                        'gaming',
                        'gaming.payment.receive',
                    );
                    const refreshedSession = rememberSessionFromResponse(
                        page,
                        session.id,
                    );
                    const fullySettled = refreshedSession?.bill
                        ? compareDecimalAmounts(
                              refreshedSession.bill.remainingAmount,
                              '0',
                          ) === 0
                        : amountComparedToRemaining === 0;

                    setPaymentAmounts((current) => ({
                        ...current,
                        [session.id]: '',
                    }));

                    if (fullySettled) {
                        setNotice(
                            'پرداخت با موفقیت ثبت شد و صورتحساب به‌طور کامل تسویه شد؛ به فهرست نشست‌ها بازگشتید.',
                        );
                        closeStationSessionDialog();
                    } else {
                        setNotice(
                            'پرداخت در دفترکل ثبت شد و مانده فاکتور به‌روز شد.',
                        );
                    }
                },
                onError: () =>
                    setNotice(
                        'ثبت پرداخت انجام نشد؛ مانده فاکتور و حساب انتخاب‌شده را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function updateStation(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const station = stations.find(
            (item) => String(item.id) === selectedStation,
        );
        if (!station || !reason.trim()) return;
        setSubmitting(true);
        router.patch(
            base + '/stations/' + station.id + '/status',
            {
                expected_revision: station.revision,
                next_status: nextStatus,
                reason,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'وضعیت ایستگاه با ثبت تاریخچه در سرور تغییر کرد.',
                    );
                    setReason('');
                },
                onError: () =>
                    setNotice(
                        'تغییر وضعیت رد شد؛ وضعیت ایستگاه را تازه‌سازی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <>
            <Head title={pageTitle + ' | ' + workspace.name + ' | لنیا'} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--gaming mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>{pageTitle}</>}
                    description={
                        <>
                            {workspace.name} · {branch.name} · ارز{' '}
                            {workspace.currency} · زمان نشست از ساعت سرور
                        </>
                    }
                    dataTourTarget="gaming-overview"
                    actions={
                        <>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="outline">
                                        {props.canManageConfiguration
                                            ? 'متصل به سرور · دسترسی مدیریت'
                                            : props.canManage
                                              ? 'متصل به سرور · دسترسی عملیات'
                                              : 'متصل به سرور · فقط مشاهده'}
                                    </Badge>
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
                                    label="داشبورد گیم‌نت"
                                />
                                <WorkspaceBranchSwitcher
                                    workspaceId={workspace.id}
                                    currentBranchId={branch.id}
                                    vertical="gaming"
                                    branches={props.branches}
                                />
                                <Button
                                    size="sm"
                                    type="button"
                                    variant="outline"
                                    asChild
                                >
                                    <Link href={base + '/sessions'}>
                                        نشست‌ها
                                    </Link>
                                </Button>
                                <Button
                                    size="sm"
                                    type="button"
                                    variant="outline"
                                    asChild
                                >
                                    <Link href={base + '/stations'}>
                                        ایستگاه‌ها
                                    </Link>
                                </Button>
                                <Button
                                    size="sm"
                                    type="button"
                                    variant="outline"
                                    asChild
                                >
                                    <Link href={base + '/tariffs'}>
                                        تعرفه‌ها
                                    </Link>
                                </Button>
                                <Button type="button" variant="outline" asChild>
                                    <Link href={base + '/reservations'}>
                                        رزرو ایستگاه
                                    </Link>
                                </Button>
                                <Button type="button" variant="outline" asChild>
                                    <Link href={base + '/waitlist'}>
                                        صف انتظار
                                    </Link>
                                </Button>
                                {props.canViewReports && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        asChild
                                    >
                                        <Link href={base + '/reports'}>
                                            گزارش‌های گیم‌نت
                                        </Link>
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => router.reload()}
                                >
                                    <RefreshCw className="size-4" /> تازه‌سازی
                                    اطلاعات
                                </Button>
                            </div>
                        </>
                    }
                ></PageContextHeader>

                {notice && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 px-4 py-3 text-sm"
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
                    aria-label="خلاصه عملکرد گیمینگ"
                    data-lenya-tour-target="gaming-metrics"
                >
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                کل ایستگاه‌ها
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {stations.length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                آماده
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {stations
                                    .filter(
                                        (station) =>
                                            station.status === 'available',
                                    )
                                    .length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                نشست‌های جاری
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {sessions
                                    .filter(
                                        (session) =>
                                            session.status === 'active',
                                    )
                                    .length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                نشست‌های پایان‌یافته
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {sessions
                                    .filter(
                                        (session) =>
                                            session.status === 'completed',
                                    )
                                    .length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                {(pageMode === 'all' ||
                    pageMode === 'stations' ||
                    pageMode === 'sessions') && (
                    <section
                        className="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(20rem,0.8fr)]"
                        aria-label="فضای اصلی عملیاتی گیمینگ"
                        data-lenya-tour-target="gaming-primary-workspace"
                    >
                        <Card>
                            <CardHeader>
                                <CardTitle>ایستگاه‌ها</CardTitle>
                                <CardDescription>
                                    فقط ایستگاه‌های همین شعبه؛ وضعیت عملیاتی منبع
                                    حقیقت سرور است.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {stations.length === 0 ? (
                                    <div className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                        <Gamepad2 className="mx-auto mb-2 size-7" />
                                        برای این شعبه ایستگاهی ثبت نشده است.
                                    </div>
                                ) : (
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {stations.map((station) => {
                                            const stationTariffOptions =
                                                tariffs.filter(
                                                    (tariff) =>
                                                        tariff.device_type ===
                                                        station.deviceType,
                                                );
                                            const storedStationTariffId =
                                                stationTariff[station.id] ?? '';
                                            const selectedStationTariffId =
                                                stationTariffOptions.length ===
                                                1
                                                    ? String(
                                                          stationTariffOptions[0]
                                                              .id,
                                                      )
                                                    : stationTariffOptions.some(
                                                            (tariff) =>
                                                                String(
                                                                    tariff.id,
                                                                ) ===
                                                                storedStationTariffId,
                                                        )
                                                      ? storedStationTariffId
                                                      : '';
                                            return (
                                                <article
                                                    key={station.id}
                                                    className="rounded-xl border p-4"
                                                >
                                                    <div className="flex items-start justify-between gap-2">
                                                        <div className="flex items-center gap-2">
                                                            <span className="rounded-lg bg-muted p-2">
                                                                <Monitor className="size-4" />
                                                            </span>
                                                            <div>
                                                                <h3 className="font-semibold">
                                                                    {
                                                                        station.name
                                                                    }
                                                                </h3>
                                                                <p
                                                                    dir="ltr"
                                                                    className="text-xs text-muted-foreground"
                                                                >
                                                                    {
                                                                        station.code
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        station.deviceType
                                                                    }
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <Badge variant="outline">
                                                            {stationStatus[
                                                                station.status
                                                            ] ?? station.status}
                                                        </Badge>
                                                    </div>
                                                    <p className="mt-3 text-xs text-muted-foreground">
                                                        ظرفیت:{' '}
                                                        {station.capacity.toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                        · نسخه:{' '}
                                                        {station.revision}
                                                    </p>
                                                    {station.activeSession ? (
                                                        <p className="mt-2 text-sm">
                                                            نشست جاری #
                                                            {station.activeSession.id.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                            ·{' '}
                                                            <LiveElapsedTime
                                                                initialSeconds={
                                                                    station
                                                                        .activeSession
                                                                        .elapsedSeconds
                                                                }
                                                                running
                                                                render={(
                                                                    elapsedSeconds,
                                                                ) => {
                                                                    const estimate =
                                                                        props.canViewFinance
                                                                            ? estimateLiveGamingCharge(
                                                                                  elapsedSeconds,
                                                                                  station
                                                                                      .activeSession
                                                                                      ?.billing ??
                                                                                      null,
                                                                                  props.billingPrecision ??
                                                                                      2,
                                                                                  props.billingRoundingMode ??
                                                                                      'half_up',
                                                                              )
                                                                            : null;

                                                                    return (
                                                                        <>
                                                                            {durationLabel(
                                                                                elapsedSeconds,
                                                                            )}
                                                                            {estimate !==
                                                                                null && (
                                                                                <span className="ms-2 text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                                                                                    ·
                                                                                    برآورد:{' '}
                                                                                    {formatCurrencyAmount(
                                                                                        estimate,
                                                                                        station
                                                                                            .activeSession
                                                                                            ?.currency ??
                                                                                            '',
                                                                                    )}
                                                                                </span>
                                                                            )}
                                                                        </>
                                                                    );
                                                                }}
                                                            />
                                                        </p>
                                                    ) : (
                                                        <p className="mt-2 text-sm text-muted-foreground">
                                                            نشست فعالی ندارد.
                                                        </p>
                                                    )}
                                                    {station.activeSession && (
                                                        <Button
                                                            type="button"
                                                            className="mt-3 w-full"
                                                            variant="destructive"
                                                            disabled={
                                                                submitting ||
                                                                !props.canManage
                                                            }
                                                            onClick={() => {
                                                                const activeSession =
                                                                    station.activeSession;
                                                                if (
                                                                    !activeSession
                                                                )
                                                                    return;
                                                                setStationSessionDialogSnapshot(
                                                                    activeSession,
                                                                );
                                                                setStationSessionDialogId(
                                                                    activeSession.id,
                                                                );
                                                            }}
                                                        >
                                                            <Square className="size-4" />
                                                            توقف و پایان نشست
                                                        </Button>
                                                    )}
                                                    {!station.activeSession && (
                                                        <div className="mt-3 space-y-2">
                                                            {stationTariffOptions.length >
                                                            1 ? (
                                                                <select
                                                                    aria-label={
                                                                        'تعرفه ایستگاه ' +
                                                                        station.name
                                                                    }
                                                                    value={
                                                                        selectedStationTariffId
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) => {
                                                                        setStationTariff(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [station.id]:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            }),
                                                                        );
                                                                        setStationPackage(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [station.id]:
                                                                                    '',
                                                                            }),
                                                                        );
                                                                    }}
                                                                    className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                                >
                                                                    <option value="">
                                                                        انتخاب
                                                                        تعرفه
                                                                    </option>
                                                                    {stationTariffOptions.map(
                                                                        (
                                                                            tariff,
                                                                        ) => (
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
                                                                                {financialPriceLabel(
                                                                                    tariff.rate_amount,
                                                                                    tariff.currency,
                                                                                )}{' '}
                                                                                /{' '}
                                                                                {
                                                                                    tariff.billing_unit_minutes
                                                                                }{' '}
                                                                                دقیقه
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                            ) : stationTariffOptions.length ===
                                                              0 ? (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    className="w-full justify-between"
                                                                    onClick={() =>
                                                                        setTariffGuideStationId(
                                                                            station.id,
                                                                        )
                                                                    }
                                                                >
                                                                    <span>
                                                                        تعرفه‌ای
                                                                        برای این
                                                                        ایستگاه
                                                                        تعریف
                                                                        نشده است
                                                                    </span>
                                                                    <Info className="size-4" />
                                                                </Button>
                                                            ) : null}
                                                            <select
                                                                aria-label={
                                                                    'بسته زمانی ایستگاه ' +
                                                                    station.name
                                                                }
                                                                value={
                                                                    stationPackage[
                                                                        station
                                                                            .id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setStationPackage(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [station.id]:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                                            >
                                                                <option value="">
                                                                    بدون بسته
                                                                    ثابت
                                                                </option>
                                                                {timePackages
                                                                    .filter(
                                                                        (
                                                                            item,
                                                                        ) =>
                                                                            item.tariff_id ===
                                                                                Number(
                                                                                    selectedStationTariffId,
                                                                                ) &&
                                                                            item.device_type ===
                                                                                station.deviceType,
                                                                    )
                                                                    .map(
                                                                        (
                                                                            item,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    item.id
                                                                                }
                                                                                value={
                                                                                    item.id
                                                                                }
                                                                            >
                                                                                {
                                                                                    item.name
                                                                                }{' '}
                                                                                ·{' '}
                                                                                {
                                                                                    item.included_minutes
                                                                                }{' '}
                                                                                دقیقه
                                                                                ·{' '}
                                                                                {financialPriceLabel(
                                                                                    item.package_price,
                                                                                    item.currency,
                                                                                )}
                                                                            </option>
                                                                        ),
                                                                    )}
                                                            </select>
                                                            <Button
                                                                className="w-full"
                                                                size="sm"
                                                                disabled={
                                                                    submitting ||
                                                                    !props.canManage ||
                                                                    station.status !==
                                                                        'available' ||
                                                                    !selectedStationTariffId
                                                                }
                                                                onClick={() =>
                                                                    startSession(
                                                                        station,
                                                                        Number(
                                                                            selectedStationTariffId,
                                                                        ),
                                                                    )
                                                                }
                                                            >
                                                                شروع نشست
                                                            </Button>
                                                        </div>
                                                    )}
                                                </article>
                                            );
                                        })}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>ثبت ایستگاه جدید</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {props.canManageConfiguration && (
                                    <form
                                        onSubmit={createStation}
                                        className="space-y-3"
                                    >
                                        <p
                                            id="gaming-station-create-guidance"
                                            role="note"
                                            className="text-sm leading-6 text-muted-foreground"
                                        >
                                            {translate(
                                                locale,
                                                'gaming.stationCreateHint',
                                            )}
                                        </p>
                                        <label className="grid gap-1 text-sm">
                                            نام ایستگاه
                                            <input
                                                required
                                                maxLength={120}
                                                aria-describedby="gaming-station-create-guidance"
                                                value={name}
                                                onChange={(event) =>
                                                    setName(event.target.value)
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            نوع دستگاه
                                            <select
                                                aria-describedby="gaming-station-create-guidance"
                                                value={deviceType}
                                                onChange={(event) =>
                                                    setDeviceType(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            >
                                                <option value="pc">
                                                    کامپیوتر
                                                </option>
                                                <option value="console">
                                                    کنسول
                                                </option>
                                                <option value="playstation">
                                                    پلی‌استیشن
                                                </option>
                                                <option value="billiard">
                                                    میز بیلیارد
                                                </option>
                                                <option value="simulator">
                                                    شبیه‌ساز
                                                </option>
                                            </select>
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            ظرفیت
                                            <input
                                                required
                                                type="number"
                                                min={1}
                                                max={50}
                                                aria-describedby="gaming-station-create-guidance"
                                                value={capacity}
                                                onChange={(event) =>
                                                    setCapacity(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <Button
                                            type="submit"
                                            className="min-h-11 w-full"
                                            disabled={
                                                submitting ||
                                                !props.canManageConfiguration
                                            }
                                        >
                                            <Plus className="size-4" /> ثبت
                                            ایستگاه
                                        </Button>
                                    </form>
                                )}
                            </CardContent>
                        </Card>
                    </section>
                )}

                {(pageMode === 'all' || pageMode === 'tariffs') && (
                    <Card data-lenya-tour-target="gaming-tariffs-configuration">
                        <CardHeader>
                            <CardTitle>تعریف تعرفه زمانی</CardTitle>
                            <CardDescription
                                id="gaming-tariff-billing-guidance"
                                role="note"
                            >
                                {translate(locale, 'gaming.tariffBillingHint')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3 md:grid-cols-2">
                            {props.canManageConfiguration && (
                                <form
                                    onSubmit={createTariff}
                                    className="space-y-3"
                                >
                                    <label className="grid gap-1 text-sm">
                                        نام تعرفه
                                        <input
                                            required
                                            maxLength={120}
                                            aria-describedby="gaming-tariff-billing-guidance"
                                            value={tariffName}
                                            onChange={(event) =>
                                                setTariffName(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-md border bg-background px-3"
                                        />
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        نوع دستگاه
                                        <select
                                            aria-describedby="gaming-tariff-billing-guidance"
                                            value={tariffDevice}
                                            onChange={(event) =>
                                                setTariffDevice(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-md border bg-background px-3"
                                        >
                                            <option value="pc">کامپیوتر</option>
                                            <option value="console">
                                                کنسول
                                            </option>
                                            <option value="playstation">
                                                پلی‌استیشن
                                            </option>
                                            <option value="billiard">
                                                میز بیلیارد
                                            </option>
                                            <option value="simulator">
                                                شبیه‌ساز
                                            </option>
                                        </select>
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        نرخ هر واحد ({workspace.currency})
                                        <MoneyInput
                                            aria-describedby="gaming-tariff-billing-guidance"
                                            value={tariffRate}
                                            onValueChange={setTariffRate}
                                            currency={workspace.currency}
                                            min="0.0001"
                                            required
                                        />
                                    </label>
                                    <div className="grid gap-2">
                                        <label className="grid gap-1 text-sm">
                                            مدت هر واحد تعرفه (دقیقه)
                                            <input
                                                required
                                                type="number"
                                                min={1}
                                                max={1440}
                                                aria-describedby="gaming-tariff-billing-guidance"
                                                value={billingUnitMinutes}
                                                onChange={(event) =>
                                                    setBillingUnitMinutes(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                    </div>
                                    <Button
                                        type="submit"
                                        className="w-full"
                                        disabled={
                                            submitting ||
                                            !props.canManageConfiguration
                                        }
                                    >
                                        <Plus className="size-4" /> ثبت تعرفه
                                    </Button>
                                </form>
                            )}
                            <div className="space-y-2">
                                {tariffs.length === 0 ? (
                                    <p className="rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                                        برای این شعبه تعرفه‌ای ثبت نشده است.
                                    </p>
                                ) : (
                                    tariffs.map((tariff) => (
                                        <div
                                            key={tariff.id}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {tariff.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {tariff.code} ·{' '}
                                                    {tariff.device_type}
                                                </p>
                                            </div>
                                            <div className="text-left">
                                                <p className="font-medium tabular-nums">
                                                    {financialPriceLabel(
                                                        tariff.rate_amount,
                                                        tariff.currency,
                                                    )}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    هر{' '}
                                                    {
                                                        tariff.billing_unit_minutes
                                                    }{' '}
                                                    دقیقه · محاسبه بر اساس زمان
                                                    واقعی
                                                </p>
                                            </div>
                                        </div>
                                    ))
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {(pageMode === 'all' || pageMode === 'tariffs') && (
                    <section className="grid gap-4 xl:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>بسته‌های زمانی</CardTitle>
                                <CardDescription>
                                    بسته به یک تعرفه متصل است؛ اضافه‌مصرف پس از
                                    پایان زمان بسته با همان تعرفه محاسبه و
                                    جداگانه درج می‌شود.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3 md:grid-cols-2">
                                {props.canManageConfiguration && (
                                    <form
                                        onSubmit={createTimePackage}
                                        className="space-y-3"
                                    >
                                        <label className="grid gap-1 text-sm">
                                            تعرفه پایه
                                            <select
                                                required
                                                value={packageTariff}
                                                onChange={(event) =>
                                                    setPackageTariff(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            >
                                                <option value="">
                                                    انتخاب تعرفه
                                                </option>
                                                {tariffs.map((item) => (
                                                    <option
                                                        key={item.id}
                                                        value={item.id}
                                                    >
                                                        {item.name} ·{' '}
                                                        {item.device_type}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>

                                        <label className="grid gap-1 text-sm">
                                            نام بسته
                                            <input
                                                required
                                                maxLength={120}
                                                value={packageName}
                                                onChange={(event) =>
                                                    setPackageName(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <div className="grid grid-cols-2 gap-2">
                                            <label className="grid gap-1 text-sm">
                                                دقیقه
                                                <input
                                                    required
                                                    type="number"
                                                    min={1}
                                                    max={1440}
                                                    value={packageMinutes}
                                                    onChange={(event) =>
                                                        setPackageMinutes(
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 rounded-md border bg-background px-3"
                                                />
                                            </label>
                                            <label className="grid gap-1 text-sm">
                                                قیمت بسته
                                                <MoneyInput
                                                    value={packagePrice}
                                                    onValueChange={
                                                        setPackagePrice
                                                    }
                                                    currency={
                                                        workspace.currency
                                                    }
                                                    min="0.0001"
                                                    required
                                                />
                                            </label>
                                        </div>
                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={
                                                submitting ||
                                                !props.canManageConfiguration ||
                                                !packageTariff
                                            }
                                        >
                                            ثبت بسته
                                        </Button>
                                    </form>
                                )}
                                <div className="space-y-2">
                                    {timePackages.length === 0 ? (
                                        <p className="rounded-lg border border-dashed p-5 text-sm text-muted-foreground">
                                            بسته زمانی ثبت نشده است.
                                        </p>
                                    ) : (
                                        timePackages.map((item) => (
                                            <div
                                                key={item.id}
                                                className="rounded-lg border p-3 text-sm"
                                            >
                                                <p className="font-medium">
                                                    {item.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {item.code} ·{' '}
                                                    {item.device_type}
                                                </p>
                                                <p className="mt-1 tabular-nums">
                                                    {item.included_minutes.toLocaleString(
                                                        'fa-IR',
                                                    )}{' '}
                                                    دقیقه ·{' '}
                                                    {financialPriceLabel(
                                                        item.package_price,
                                                        item.currency,
                                                    )}
                                                </p>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle>خدمات جانبی</CardTitle>
                                <CardDescription>
                                    کاتالوگ خدمات این شعبه برای افزودن به نشست
                                    فعال
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3 md:grid-cols-2">
                                {props.canManageConfiguration && (
                                    <form
                                        onSubmit={createCatalogService}
                                        className="space-y-3"
                                    >
                                        <label className="grid gap-1 text-sm">
                                            نام خدمت
                                            <input
                                                required
                                                maxLength={120}
                                                value={serviceName}
                                                onChange={(event) =>
                                                    setServiceName(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <div className="grid grid-cols-2 gap-2">
                                            <label className="grid gap-1 text-sm">
                                                گروه
                                                <select
                                                    value={serviceCategory}
                                                    onChange={(event) =>
                                                        setServiceCategory(
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 rounded-md border bg-background px-3"
                                                >
                                                    <option value="drink">
                                                        نوشیدنی
                                                    </option>
                                                    <option value="food">
                                                        خوراکی
                                                    </option>
                                                    <option value="accessory">
                                                        لوازم جانبی
                                                    </option>
                                                    <option value="rental">
                                                        اجاره
                                                    </option>
                                                    <option value="other">
                                                        سایر
                                                    </option>
                                                </select>
                                            </label>
                                            <label className="grid gap-1 text-sm">
                                                واحد
                                                <input
                                                    required
                                                    maxLength={24}
                                                    value={serviceUnitName}
                                                    onChange={(event) =>
                                                        setServiceUnitName(
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 rounded-md border bg-background px-3"
                                                />
                                            </label>
                                        </div>
                                        <label className="grid gap-1 text-sm">
                                            قیمت واحد
                                            <MoneyInput
                                                value={servicePrice}
                                                onValueChange={setServicePrice}
                                                currency={workspace.currency}
                                                min="0.0001"
                                                required
                                            />
                                        </label>
                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={
                                                submitting ||
                                                !props.canManageConfiguration
                                            }
                                        >
                                            ثبت خدمت
                                        </Button>
                                    </form>
                                )}
                                <div className="space-y-3">
                                    <div
                                        role="group"
                                        aria-label="فیلترهای کاتالوگ خدمات جانبی"
                                        className="grid gap-2 sm:grid-cols-2"
                                    >
                                        <label className="grid gap-1 text-sm">
                                            جست‌وجوی خدمات
                                            <input
                                                type="search"
                                                aria-label="جست‌وجوی خدمات جانبی"
                                                value={serviceCatalogSearch}
                                                onChange={(event) =>
                                                    setServiceCatalogSearch(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            دسته‌بندی خدمت
                                            <select
                                                aria-label="فیلتر دسته‌بندی خدمات"
                                                value={
                                                    serviceCatalogCategoryFilter
                                                }
                                                onChange={(event) =>
                                                    setServiceCatalogCategoryFilter(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            >
                                                <option value="all">
                                                    همه دسته‌ها
                                                </option>
                                                <option value="drink">
                                                    نوشیدنی
                                                </option>
                                                <option value="food">
                                                    خوراکی
                                                </option>
                                                <option value="accessory">
                                                    لوازم جانبی
                                                </option>
                                                <option value="rental">
                                                    اجاره
                                                </option>
                                                <option value="other">
                                                    سایر
                                                </option>
                                            </select>
                                        </label>
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p
                                            role="status"
                                            aria-live="polite"
                                            aria-atomic="true"
                                            className="text-xs text-muted-foreground"
                                        >
                                            {filteredCatalogServices.length.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            از{' '}
                                            {catalogServices.length.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            خدمت
                                        </p>
                                        {(serviceCatalogSearch ||
                                            serviceCatalogCategoryFilter !==
                                                'all') && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    setServiceCatalogSearch('');
                                                    setServiceCatalogCategoryFilter(
                                                        'all',
                                                    );
                                                }}
                                            >
                                                پاک‌کردن جست‌وجو و فیلترها
                                            </Button>
                                        )}
                                    </div>
                                    {filteredCatalogServices.length === 0 ? (
                                        <div className="rounded-lg border border-dashed p-5 text-sm text-muted-foreground">
                                            <p>
                                                {catalogServices.length === 0
                                                    ? 'خدمت جانبی ثبت نشده است.'
                                                    : 'خدمتی با این جست‌وجو یا دسته‌بندی پیدا نشد.'}
                                            </p>
                                            {(serviceCatalogSearch ||
                                                serviceCatalogCategoryFilter !==
                                                    'all') && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="mt-3"
                                                    onClick={() => {
                                                        setServiceCatalogSearch(
                                                            '',
                                                        );
                                                        setServiceCatalogCategoryFilter(
                                                            'all',
                                                        );
                                                    }}
                                                >
                                                    پاک‌کردن جست‌وجو و فیلترها
                                                </Button>
                                            )}
                                        </div>
                                    ) : (
                                        filteredCatalogServices.map((item) => (
                                            <div
                                                key={item.id}
                                                className="rounded-lg border p-3 text-sm"
                                            >
                                                <p className="font-medium">
                                                    {item.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {item.code} ·{' '}
                                                    {item.category}
                                                </p>
                                                <p className="mt-1 tabular-nums">
                                                    {financialPriceLabel(
                                                        item.unit_price,
                                                        item.currency,
                                                    )}{' '}
                                                    / {item.unit_name}
                                                </p>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </section>
                )}

                {(pageMode === 'all' || pageMode === 'stations') && (
                    <Card data-lenya-tour-target="gaming-stations-control">
                        <CardHeader>
                            <CardTitle>تغییر وضعیت ایستگاه</CardTitle>
                            <CardDescription>
                                دلیل، نسخه مورد انتظار و کلید یکتا به سرور ارسال
                                می‌شوند.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <p
                                id="gaming-station-status-guidance"
                                role="note"
                                className="text-sm leading-6 text-muted-foreground"
                            >
                                {translate(locale, 'gaming.stationStatusHint')}
                            </p>
                            <form
                                onSubmit={updateStation}
                                className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                            >
                                <select
                                    required
                                    aria-label="ایستگاه"
                                    aria-describedby="gaming-station-status-guidance"
                                    value={selectedStation}
                                    onChange={(event) => {
                                        const id = event.target.value;
                                        const station = stations.find(
                                            (item) => String(item.id) === id,
                                        );
                                        const targets = station
                                            ? ((
                                                  {
                                                      available: [
                                                          'needs_review',
                                                      ],
                                                      needs_review: [
                                                          'available',
                                                          'out_of_service',
                                                      ],
                                                      out_of_service: [
                                                          'available',
                                                      ],
                                                  } as Record<string, string[]>
                                              )[station.status] ?? [])
                                            : [];
                                        setSelectedStation(id);
                                        setNextStatus(targets[0] ?? '');
                                    }}
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">انتخاب ایستگاه</option>
                                    {stations
                                        .filter(
                                            (station) =>
                                                station.status !== 'busy',
                                        )
                                        .map((station) => (
                                            <option
                                                key={station.id}
                                                value={station.id}
                                            >
                                                {station.name} ·{' '}
                                                {stationStatus[station.status]}
                                            </option>
                                        ))}
                                </select>
                                <select
                                    aria-label="وضعیت مقصد"
                                    aria-describedby="gaming-station-status-guidance"
                                    required
                                    value={nextStatus}
                                    onChange={(event) =>
                                        setNextStatus(event.target.value)
                                    }
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                >
                                    {allowedTargets.map((status) => (
                                        <option key={status} value={status}>
                                            {stationStatus[status]}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    required
                                    minLength={2}
                                    maxLength={500}
                                    aria-describedby="gaming-station-status-guidance"
                                    value={reason}
                                    onChange={(event) =>
                                        setReason(event.target.value)
                                    }
                                    placeholder="دلیل تغییر وضعیت"
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                />
                                <Button
                                    type="submit"
                                    className="min-h-11"
                                    disabled={
                                        submitting ||
                                        !props.canManage ||
                                        !selectedStation ||
                                        !reason.trim()
                                    }
                                >
                                    ثبت تغییر وضعیت
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {(pageMode === 'all' || pageMode === 'sessions') && (
                    <Card
                        id="gaming-sessions"
                        data-lenya-tour-target="gaming-sessions-list"
                    >
                        <CardHeader>
                            <CardTitle>نشست‌ها</CardTitle>
                            <CardDescription>
                                زمان و مدت از Backend دریافت شده است و با
                                بارگذاری مجدد به‌روز می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {sessions.length === 0 ? (
                                <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    نشستی برای این شعبه ثبت نشده است.
                                </p>
                            ) : (
                                sessions.map((session) => {
                                    const paymentGuide =
                                        paymentConfigurationNotice(session);
                                    const station = stations.find(
                                        (item) => item.id === session.stationId,
                                    );
                                    const requiresMatchResult = [
                                        'billiard',
                                        'playstation',
                                    ].includes(station?.deviceType ?? '');
                                    const matchResultDraft = matchResultDrafts[
                                        session.id
                                    ] ?? {
                                        winnerName: '',
                                        loserName: '',
                                    };
                                    const correctionDraft =
                                        matchResultCorrections[session.id] ?? {
                                            winnerName:
                                                session.result?.winnerName ??
                                                '',
                                            loserName:
                                                session.result?.loserName ?? '',
                                            reason: '',
                                        };
                                    return (
                                        <div
                                            key={session.id}
                                            className="space-y-2 rounded-lg border p-3"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                <div>
                                                    <p className="font-medium">
                                                        نشست #
                                                        {session.id.toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                        ·{' '}
                                                        {station?.name ??
                                                            'ایستگاه'}
                                                    </p>
                                                    <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                        <span>
                                                            <Clock3 className="inline size-3.5" />{' '}
                                                            <LiveElapsedTime
                                                                initialSeconds={
                                                                    session.elapsedSeconds
                                                                }
                                                                running={
                                                                    session.status ===
                                                                    'active'
                                                                }
                                                                render={(
                                                                    elapsedSeconds,
                                                                ) => {
                                                                    const estimate =
                                                                        props.canViewFinance &&
                                                                        session.status ===
                                                                            'active'
                                                                            ? estimateLiveGamingCharge(
                                                                                  elapsedSeconds,
                                                                                  session.billing,
                                                                                  props.billingPrecision ??
                                                                                      2,
                                                                                  props.billingRoundingMode ??
                                                                                      'half_up',
                                                                              )
                                                                            : null;

                                                                    return (
                                                                        <>
                                                                            {durationLabel(
                                                                                elapsedSeconds,
                                                                            )}
                                                                            {estimate !==
                                                                                null && (
                                                                                <span className="ms-2 font-sans text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                                                                                    ·
                                                                                    برآورد
                                                                                    لحظه‌ای:{' '}
                                                                                    {formatCurrencyAmount(
                                                                                        estimate,
                                                                                        session.currency ??
                                                                                            '',
                                                                                    )}
                                                                                </span>
                                                                            )}
                                                                        </>
                                                                    );
                                                                }}
                                                            />
                                                        </span>
                                                        <span>
                                                            {new Date(
                                                                session.startedAt,
                                                            ).toLocaleString(
                                                                'fa-IR',
                                                            )}
                                                        </span>
                                                        <Badge variant="outline">
                                                            {session.status ===
                                                            'active'
                                                                ? 'در حال اجرا'
                                                                : 'پایان‌یافته'}
                                                        </Badge>
                                                    </p>
                                                </div>
                                                {session.chargeAmount !==
                                                    null && (
                                                    <span className="text-sm font-semibold tabular-nums">
                                                        مبلغ:{' '}
                                                        {session.chargeAmount}{' '}
                                                        {session.currency}
                                                    </span>
                                                )}
                                                {session.status === 'active' ? (
                                                    requiresMatchResult ? (
                                                        matchResultsEnabled ? (
                                                            <form
                                                                onSubmit={(
                                                                    event,
                                                                ) => {
                                                                    event.preventDefault();
                                                                    endSession(
                                                                        session,
                                                                        matchResultDraft,
                                                                    );
                                                                }}
                                                                className="grid w-full gap-2 sm:grid-cols-2"
                                                            >
                                                                <label className="grid gap-1 text-xs">
                                                                    نام برنده
                                                                    <input
                                                                        required
                                                                        maxLength={
                                                                            120
                                                                        }
                                                                        value={
                                                                            matchResultDraft.winnerName
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setMatchResultDrafts(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [session.id]:
                                                                                        {
                                                                                            ...matchResultDraft,
                                                                                            winnerName:
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                }),
                                                                            )
                                                                        }
                                                                        disabled={
                                                                            submitting ||
                                                                            !props.canManage
                                                                        }
                                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                        aria-label={
                                                                            'نام برنده نشست ' +
                                                                            session.id
                                                                        }
                                                                    />
                                                                </label>
                                                                <label className="grid gap-1 text-xs">
                                                                    نام بازنده
                                                                    <input
                                                                        required
                                                                        maxLength={
                                                                            120
                                                                        }
                                                                        value={
                                                                            matchResultDraft.loserName
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setMatchResultDrafts(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [session.id]:
                                                                                        {
                                                                                            ...matchResultDraft,
                                                                                            loserName:
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                }),
                                                                            )
                                                                        }
                                                                        disabled={
                                                                            submitting ||
                                                                            !props.canManage
                                                                        }
                                                                        className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                        aria-label={
                                                                            'نام بازنده نشست ' +
                                                                            session.id
                                                                        }
                                                                    />
                                                                </label>
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    className="sm:col-span-2"
                                                                    disabled={
                                                                        submitting ||
                                                                        !props.canManage ||
                                                                        !matchResultDraft.winnerName.trim() ||
                                                                        !matchResultDraft.loserName.trim() ||
                                                                        matchResultDraft.winnerName
                                                                            .trim()
                                                                            .toLocaleLowerCase() ===
                                                                            matchResultDraft.loserName
                                                                                .trim()
                                                                                .toLocaleLowerCase()
                                                                    }
                                                                >
                                                                    <Square className="size-4" />{' '}
                                                                    ثبت نتیجه و
                                                                    پایان نشست
                                                                </Button>
                                                            </form>
                                                        ) : (
                                                            <div className="w-full space-y-2">
                                                                <p
                                                                    id={
                                                                        'gaming-match-result-required-' +
                                                                        session.id
                                                                    }
                                                                    role="status"
                                                                    className="text-xs text-muted-foreground"
                                                                >
                                                                    این نشست به
                                                                    نتیجه
                                                                    برنده/بازنده
                                                                    نیاز دارد؛
                                                                    عملیات تا
                                                                    اعلام
                                                                    پشتیبانی
                                                                    Backend
                                                                    غیرفعال است.
                                                                </p>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled
                                                                    aria-describedby={
                                                                        'gaming-match-result-required-' +
                                                                        session.id
                                                                    }
                                                                >
                                                                    پایان نشست
                                                                    همراه نتیجه
                                                                </Button>
                                                            </div>
                                                        )
                                                    ) : (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                submitting ||
                                                                !props.canManage
                                                            }
                                                            onClick={() =>
                                                                endSession(
                                                                    session,
                                                                )
                                                            }
                                                        >
                                                            <Square className="size-4" />{' '}
                                                            پایان نشست
                                                        </Button>
                                                    )
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        مدت ثبت‌شده:{' '}
                                                        {durationLabel(
                                                            session.durationSeconds ??
                                                                0,
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                            {session.result && (
                                                <div className="space-y-3 rounded-lg border p-3">
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div>
                                                            <p className="font-medium">
                                                                نتیجه ثبت‌شده از
                                                                سرور
                                                            </p>
                                                            <p className="mt-1 text-sm">
                                                                برنده:{' '}
                                                                {
                                                                    session
                                                                        .result
                                                                        .winnerName
                                                                }
                                                                {' · '}
                                                                بازنده:{' '}
                                                                {
                                                                    session
                                                                        .result
                                                                        .loserName
                                                                }
                                                            </p>
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                ثبت در نسخه{' '}
                                                                {session.result.revision.toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                                {' · '}
                                                                {new Date(
                                                                    session
                                                                        .result
                                                                        .recordedAt,
                                                                ).toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                            </p>
                                                        </div>
                                                        <Badge variant="outline">
                                                            نتیجه معتبر سرور
                                                        </Badge>
                                                    </div>
                                                    {session.result.history
                                                        .length > 1 && (
                                                        <details className="rounded-md border p-3">
                                                            <summary className="cursor-pointer text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                                                                تاریخچه اصلاحات
                                                                نتیجه
                                                            </summary>
                                                            <ol className="mt-3 space-y-2 text-xs text-muted-foreground">
                                                                {session.result.history.map(
                                                                    (entry) => (
                                                                        <li
                                                                            key={
                                                                                entry.revision
                                                                            }
                                                                            className="rounded-md bg-muted/40 p-2"
                                                                        >
                                                                            <p>
                                                                                نسخه{' '}
                                                                                {entry.revision.toLocaleString(
                                                                                    'fa-IR',
                                                                                )}
                                                                                {
                                                                                    ' · '
                                                                                }
                                                                                {
                                                                                    entry.winnerName
                                                                                }{' '}
                                                                                برنده،{' '}
                                                                                {
                                                                                    entry.loserName
                                                                                }{' '}
                                                                                بازنده
                                                                            </p>
                                                                            <p className="mt-1">
                                                                                {new Date(
                                                                                    entry.recordedAt,
                                                                                ).toLocaleString(
                                                                                    'fa-IR',
                                                                                )}
                                                                                {entry.reason
                                                                                    ? ' · دلیل: ' +
                                                                                      entry.reason
                                                                                    : ''}
                                                                            </p>
                                                                        </li>
                                                                    ),
                                                                )}
                                                            </ol>
                                                        </details>
                                                    )}
                                                    {canCorrectMatchResults &&
                                                        matchResultsEnabled && (
                                                            <div className="space-y-2 border-t pt-3">
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled={
                                                                        submitting
                                                                    }
                                                                    aria-expanded={
                                                                        matchResultCorrectionOpen[
                                                                            session
                                                                                .id
                                                                        ] ===
                                                                        true
                                                                    }
                                                                    aria-controls={
                                                                        'gaming-result-correction-' +
                                                                        session.id
                                                                    }
                                                                    onClick={() =>
                                                                        setMatchResultCorrectionOpen(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [session.id]:
                                                                                    current[
                                                                                        session
                                                                                            .id
                                                                                    ] !==
                                                                                    true,
                                                                            }),
                                                                        )
                                                                    }
                                                                >
                                                                    {matchResultCorrectionOpen[
                                                                        session
                                                                            .id
                                                                    ]
                                                                        ? 'بستن فرم اصلاح'
                                                                        : 'اصلاح نتیجه'}
                                                                </Button>
                                                                <form
                                                                    onSubmit={(
                                                                        event,
                                                                    ) => {
                                                                        event.preventDefault();
                                                                        correctSessionResult(
                                                                            session,
                                                                        );
                                                                    }}
                                                                    id={
                                                                        'gaming-result-correction-' +
                                                                        session.id
                                                                    }
                                                                    className="grid gap-2 sm:grid-cols-2"
                                                                    hidden={
                                                                        matchResultCorrectionOpen[
                                                                            session
                                                                                .id
                                                                        ] !==
                                                                        true
                                                                    }
                                                                >
                                                                    <label className="grid gap-1 text-xs">
                                                                        برنده
                                                                        اصلاح‌شده
                                                                        <input
                                                                            required
                                                                            maxLength={
                                                                                120
                                                                            }
                                                                            value={
                                                                                correctionDraft.winnerName
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setMatchResultCorrections(
                                                                                    (
                                                                                        current,
                                                                                    ) => ({
                                                                                        ...current,
                                                                                        [session.id]:
                                                                                            {
                                                                                                ...correctionDraft,
                                                                                                winnerName:
                                                                                                    event
                                                                                                        .target
                                                                                                        .value,
                                                                                            },
                                                                                    }),
                                                                                )
                                                                            }
                                                                            disabled={
                                                                                submitting
                                                                            }
                                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                        />
                                                                    </label>
                                                                    <label className="grid gap-1 text-xs">
                                                                        بازنده
                                                                        اصلاح‌شده
                                                                        <input
                                                                            required
                                                                            maxLength={
                                                                                120
                                                                            }
                                                                            value={
                                                                                correctionDraft.loserName
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setMatchResultCorrections(
                                                                                    (
                                                                                        current,
                                                                                    ) => ({
                                                                                        ...current,
                                                                                        [session.id]:
                                                                                            {
                                                                                                ...correctionDraft,
                                                                                                loserName:
                                                                                                    event
                                                                                                        .target
                                                                                                        .value,
                                                                                            },
                                                                                    }),
                                                                                )
                                                                            }
                                                                            disabled={
                                                                                submitting
                                                                            }
                                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                        />
                                                                    </label>
                                                                    <label className="grid gap-1 text-xs sm:col-span-2">
                                                                        دلیل
                                                                        اصلاح
                                                                        (حداقل
                                                                        ۱۰
                                                                        نویسه)
                                                                        <textarea
                                                                            required
                                                                            minLength={
                                                                                10
                                                                            }
                                                                            maxLength={
                                                                                500
                                                                            }
                                                                            rows={
                                                                                2
                                                                            }
                                                                            value={
                                                                                correctionDraft.reason
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setMatchResultCorrections(
                                                                                    (
                                                                                        current,
                                                                                    ) => ({
                                                                                        ...current,
                                                                                        [session.id]:
                                                                                            {
                                                                                                ...correctionDraft,
                                                                                                reason: event
                                                                                                    .target
                                                                                                    .value,
                                                                                            },
                                                                                    }),
                                                                                )
                                                                            }
                                                                            disabled={
                                                                                submitting
                                                                            }
                                                                            className="rounded-md border bg-background px-3 py-2 text-sm"
                                                                        />
                                                                    </label>

                                                                    <Button
                                                                        type="submit"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        className="sm:col-span-1"
                                                                        disabled={
                                                                            submitting ||
                                                                            !correctionDraft.winnerName.trim() ||
                                                                            !correctionDraft.loserName.trim() ||
                                                                            !correctionDraft.reason.trim() ||
                                                                            correctionDraft.winnerName
                                                                                .trim()
                                                                                .toLocaleLowerCase() ===
                                                                                correctionDraft.loserName
                                                                                    .trim()
                                                                                    .toLocaleLowerCase() ||
                                                                            correctionDraft.reason.trim()
                                                                                .length <
                                                                                10
                                                                        }
                                                                    >
                                                                        ثبت اصلاح
                                                                        و افزودن
                                                                        به
                                                                        تاریخچه
                                                                    </Button>
                                                                </form>
                                                            </div>
                                                        )}
                                                </div>
                                            )}
                                            {session.status === 'completed' &&
                                                requiresMatchResult &&
                                                matchResultsEnabled &&
                                                !session.result && (
                                                    <p
                                                        role="status"
                                                        className="rounded-md border border-dashed p-3 text-xs text-muted-foreground"
                                                    >
                                                        نتیجه این نشست در داده
                                                        سرور موجود نیست؛ آن را
                                                        ثبت‌شده فرض نکنید.
                                                    </p>
                                                )}
                                            {session.status === 'active' &&
                                                props.canManage &&
                                                catalogServices.length > 0 && (
                                                    <div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_8rem_auto]">
                                                        <select
                                                            aria-label={
                                                                'خدمت جانبی نشست ' +
                                                                session.id
                                                            }
                                                            value={
                                                                sessionService[
                                                                    session.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setSessionService(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [session.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                        >
                                                            <option value="">
                                                                افزودن خدمت
                                                                جانبی
                                                            </option>
                                                            {catalogServices
                                                                .filter(
                                                                    (service) =>
                                                                        service.currency ===
                                                                        workspace.currency,
                                                                )
                                                                .map(
                                                                    (
                                                                        service,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                service.id
                                                                            }
                                                                            value={
                                                                                service.id
                                                                            }
                                                                        >
                                                                            {
                                                                                service.name
                                                                            }{' '}
                                                                            ·{' '}
                                                                            {financialPriceLabel(
                                                                                service.unit_price,
                                                                                service.currency,
                                                                            )}
                                                                        </option>
                                                                    ),
                                                                )}
                                                        </select>
                                                        <input
                                                            aria-label={
                                                                'تعداد خدمت نشست ' +
                                                                session.id
                                                            }
                                                            type="number"
                                                            min="0.0001"
                                                            step="0.0001"
                                                            value={
                                                                sessionServiceQuantity[
                                                                    session.id
                                                                ] ?? '1'
                                                            }
                                                            onChange={(event) =>
                                                                setSessionServiceQuantity(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [session.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            className="h-9 rounded-md border bg-background px-2 text-sm"
                                                        />
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                submitting ||
                                                                !sessionService[
                                                                    session.id
                                                                ]
                                                            }
                                                            onClick={() =>
                                                                addSessionService(
                                                                    session,
                                                                )
                                                            }
                                                        >
                                                            افزودن خدمت
                                                        </Button>
                                                    </div>
                                                )}
                                            {session.bill && (
                                                <div className="rounded-lg border p-3">
                                                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                                        <p className="font-medium">
                                                            {props.canViewFinance
                                                                ? 'فاکتور تفصیلی #'
                                                                : 'صورتحساب نشست #'}
                                                            {session.bill.id.toLocaleString(
                                                                'fa-IR',
                                                            )}
                                                        </p>
                                                        <Badge variant="outline">
                                                            {billStatusLabel[
                                                                session.bill
                                                                    .status
                                                            ] ??
                                                                session.bill
                                                                    .status}
                                                        </Badge>
                                                    </div>
                                                    {props.canViewFinance && (
                                                        <div className="space-y-1 text-sm">
                                                            {(
                                                                session.bill
                                                                    .items ?? []
                                                            ).map((item) => (
                                                                <div
                                                                    key={
                                                                        item.id
                                                                    }
                                                                    className="flex items-start justify-between gap-3"
                                                                >
                                                                    <span>
                                                                        {
                                                                            item.description
                                                                        }{' '}
                                                                        <span className="text-xs text-muted-foreground">
                                                                            ×{' '}
                                                                            {
                                                                                item.quantity
                                                                            }
                                                                        </span>
                                                                    </span>
                                                                    <span className="shrink-0 tabular-nums">
                                                                        {
                                                                            item.totalAmount
                                                                        }{' '}
                                                                        {
                                                                            session
                                                                                .bill
                                                                                ?.currency
                                                                        }
                                                                    </span>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}
                                                    <div className="mt-3 flex flex-wrap justify-between gap-2 border-t pt-2 text-sm">
                                                        <span>
                                                            مجموع:{' '}
                                                            {
                                                                session.bill
                                                                    .totalAmount
                                                            }{' '}
                                                            {
                                                                session.bill
                                                                    .currency
                                                            }
                                                        </span>
                                                        <span>
                                                            پرداخت‌شده:{' '}
                                                            {
                                                                session.bill
                                                                    .paidAmount
                                                            }
                                                        </span>
                                                        <span>
                                                            مانده:{' '}
                                                            {
                                                                session.bill
                                                                    .remainingAmount
                                                            }
                                                        </span>
                                                    </div>
                                                </div>
                                            )}
                                            {(session.payments ?? []).length >
                                                0 && (
                                                <div className="space-y-1 text-xs text-muted-foreground">
                                                    {(
                                                        session.payments ?? []
                                                    ).map((payment) => (
                                                        <p key={payment.id}>
                                                            پرداخت{' '}
                                                            {payment.amount}{' '}
                                                            {payment.currency}
                                                            {payment.paymentMethod && (
                                                                <>
                                                                    {' · روش: '}
                                                                    {financialAccountTypeLabel[
                                                                        payment
                                                                            .paymentMethod
                                                                    ] ?? 'سایر'}
                                                                </>
                                                            )}
                                                            {payment.financialAccountName && (
                                                                <>
                                                                    {' · '}
                                                                    {
                                                                        payment.financialAccountName
                                                                    }
                                                                </>
                                                            )}
                                                            {' · سند دفترکل #'}
                                                            {
                                                                payment.ledgerEntryId
                                                            }
                                                            {' · '}
                                                            {new Date(
                                                                payment.paidAt,
                                                            ).toLocaleString(
                                                                'fa-IR',
                                                            )}
                                                        </p>
                                                    ))}
                                                </div>
                                            )}
                                            {session.status === 'completed' &&
                                                session.bill &&
                                                Number(
                                                    session.bill
                                                        .remainingAmount,
                                                ) > 0 &&
                                                props.canSettle && (
                                                    <div
                                                        className={
                                                            props.canManageFinance
                                                                ? 'grid gap-2 sm:grid-cols-2 xl:grid-cols-4'
                                                                : 'grid gap-2 sm:grid-cols-2'
                                                        }
                                                    >
                                                        {paymentGuide && (
                                                            <aside
                                                                aria-labelledby={
                                                                    'gaming-payment-guide-' +
                                                                    session.id
                                                                }
                                                                aria-live="polite"
                                                                role="status"
                                                                className="col-span-full overflow-hidden rounded-2xl border border-primary/25 bg-gradient-to-l from-primary/10 via-card to-card p-4 shadow-sm sm:p-5"
                                                            >
                                                                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                                                    <div className="flex min-w-0 items-start gap-3">
                                                                        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary ring-1 ring-primary/15">
                                                                            {paymentGuide.requiresSelection ? (
                                                                                <Info
                                                                                    aria-hidden="true"
                                                                                    className="size-5"
                                                                                />
                                                                            ) : (
                                                                                <Wallet
                                                                                    aria-hidden="true"
                                                                                    className="size-5"
                                                                                />
                                                                            )}
                                                                        </span>
                                                                        <div className="min-w-0 space-y-1">
                                                                            <p
                                                                                id={
                                                                                    'gaming-payment-guide-' +
                                                                                    session.id
                                                                                }
                                                                                className="text-sm font-semibold text-foreground sm:text-base"
                                                                            >
                                                                                {
                                                                                    paymentGuide.title
                                                                                }
                                                                            </p>
                                                                            <p className="text-sm leading-6 text-muted-foreground">
                                                                                {
                                                                                    paymentGuide.description
                                                                                }
                                                                            </p>
                                                                            {paymentGuide.accountMissing && (
                                                                                <p className="pt-1 text-xs font-medium text-foreground/80">
                                                                                    {paymentGuide.accountMissing &&
                                                                                        'حساب فعال با ارز صورتحساب'}
                                                                                </p>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                    {paymentGuide.accountMissing && (
                                                                        <div className="flex shrink-0 flex-col gap-2 sm:flex-row">
                                                                            {paymentGuide.accountMissing && (
                                                                                <Button
                                                                                    asChild
                                                                                    size="sm"
                                                                                    variant="outline"
                                                                                    className="w-full sm:w-auto"
                                                                                >
                                                                                    <Link
                                                                                        href={
                                                                                            '/personal-finance/accounts'
                                                                                        }
                                                                                    >
                                                                                        مدیریت
                                                                                        حساب‌های
                                                                                        مالی
                                                                                        <ArrowLeft className="mr-2 size-4" />
                                                                                    </Link>
                                                                                </Button>
                                                                            )}
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            </aside>
                                                        )}
                                                        {props.canManageFinance && (
                                                            <>
                                                                <select
                                                                    aria-label={
                                                                        'حساب دریافت وجه نشست ' +
                                                                        session.id
                                                                    }
                                                                    value={selectedPaymentAccountId(
                                                                        session,
                                                                    )}
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setPaymentAccounts(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [session.id]:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            }),
                                                                        )
                                                                    }
                                                                    className="h-9 rounded-md border bg-background px-2 text-sm"
                                                                >
                                                                    <option value="">
                                                                        حساب
                                                                        دریافت
                                                                        وجه
                                                                    </option>
                                                                    {props.financialAccounts
                                                                        .filter(
                                                                            (
                                                                                account,
                                                                            ) =>
                                                                                account.currency ===
                                                                                    session
                                                                                        .bill
                                                                                        ?.currency &&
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
                                                            </>
                                                        )}
                                                        <MoneyInput
                                                            aria-label={
                                                                'مبلغ پرداخت نشست ' +
                                                                session.id
                                                            }
                                                            value={
                                                                paymentAmounts[
                                                                    session.id
                                                                ] ??
                                                                session.bill
                                                                    .remainingAmount
                                                            }
                                                            onValueChange={(
                                                                value,
                                                            ) =>
                                                                setPaymentAmounts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [session.id]:
                                                                            value,
                                                                    }),
                                                                )
                                                            }
                                                            currency={
                                                                session.bill
                                                                    .currency
                                                            }
                                                            min="0.0001"
                                                            max={
                                                                session.bill
                                                                    .remainingAmount
                                                            }
                                                            density="compact"
                                                        />
                                                        <Button
                                                            size="sm"
                                                            disabled={
                                                                submitting ||
                                                                (props.canManageFinance &&
                                                                    !selectedPaymentAccountId(
                                                                        session,
                                                                    ))
                                                            }
                                                            onClick={() =>
                                                                payBill(session)
                                                            }
                                                        >
                                                            ثبت پرداخت
                                                        </Button>
                                                    </div>
                                                )}
                                        </div>
                                    );
                                })
                            )}
                        </CardContent>
                    </Card>
                )}

                {(pageMode === 'all' || pageMode === 'sessions') && (
                    <Card className="border-dashed">
                        <CardHeader>
                            <CardTitle>نتایج مسابقات</CardTitle>
                            <CardDescription>
                                {matchResultsEnabled
                                    ? 'نتایج و تاریخچه اصلاحات از Backend و در محدوده همین شعبه نمایش داده می‌شوند.'
                                    : 'ثبت و مشاهده نتیجه تا اعلام پشتیبانی و مجوزهای مربوط از سوی Backend غیرفعال است.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <p
                                id="gaming-match-results-dependency"
                                role="status"
                                className="text-sm leading-6 text-muted-foreground"
                            >
                                {matchResultsEnabled
                                    ? 'برای میز بیلیارد و پلی‌استیشن، نام برنده و بازنده هنگام پایان نشست در سرور ذخیره می‌شود. اصلاحات فقط با مجوز و دلیل ثبت و به تاریخچه افزوده می‌شوند.'
                                    : 'هیچ برنده یا بازنده‌ای از وضعیت ایستگاه، نشست یا دستگاه استنتاج نمی‌شود. پس از فعال‌شدن قرارداد نتیجه و مجوز لازم، ثبت و نمایش این قابلیت در دسترس قرار می‌گیرد.'}
                            </p>
                            {!matchResultsEnabled && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled
                                    aria-describedby="gaming-match-results-dependency"
                                    title="پس از فعال‌شدن قرارداد نتیجه و مجوز Backend فعال می‌شود."
                                >
                                    ثبت نتیجه مسابقه
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="rounded-xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                    رزرو و صف انتظار به گردش‌کار واقعی متصل‌اند. بسته زمانی در
                    شروع نشست ثبت می‌شود، اضافه‌مصرف با همان تعرفه محاسبه می‌گردد،
                    خدمات جانبی با قیمت Snapshot به فاکتور تفصیلی افزوده می‌شوند
                    و پرداخت‌های جزئی در دفترکل مشترک ثبت می‌گردند. اطلاعات این
                    صفحه از Workspace و شعبه فعال محدودسازی شده است.
                </div>

                <Dialog
                    open={stationSessionDialogId !== null}
                    onOpenChange={(open) => {
                        if (!open) closeStationSessionDialog();
                    }}
                >
                    <DialogContent
                        dir="rtl"
                        className="max-h-[90vh] overflow-y-auto rounded-3xl border-border/70 p-5 shadow-2xl sm:max-w-xl sm:p-6"
                    >
                        {stationSessionDialog ? (
                            <>
                                <DialogHeader className="text-right">
                                    <div className="flex items-start gap-3">
                                        <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                            <Square className="size-5" />
                                        </span>
                                        <div className="min-w-0 space-y-1">
                                            <DialogTitle className="text-right text-lg">
                                                {stationSessionDialog.status ===
                                                'active'
                                                    ? 'توقف و پایان نشست'
                                                    : 'تسویه نشست'}
                                            </DialogTitle>
                                            <DialogDescription className="text-right leading-6">
                                                نشست #
                                                {stationSessionDialog.id.toLocaleString(
                                                    'fa-IR',
                                                )}
                                                {' · '}
                                                {stationSessionDialogStation?.name ??
                                                    'ایستگاه'}
                                                {' · '}
                                                {stationSessionDialog.status ===
                                                'active'
                                                    ? 'در حال اجرا'
                                                    : 'پایان‌یافته'}
                                            </DialogDescription>
                                        </div>
                                    </div>
                                </DialogHeader>

                                <div className="grid gap-3 rounded-2xl border bg-muted/35 p-4 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <p className="text-xs text-muted-foreground">
                                            مدت نشست
                                        </p>
                                        <p
                                            className="text-lg font-semibold tabular-nums"
                                            dir="ltr"
                                        >
                                            <LiveElapsedTime
                                                initialSeconds={
                                                    stationSessionDialog.elapsedSeconds
                                                }
                                                running={
                                                    stationSessionDialog.status ===
                                                    'active'
                                                }
                                                render={(elapsedSeconds) =>
                                                    durationLabel(
                                                        elapsedSeconds,
                                                    )
                                                }
                                            />
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            شروع:{' '}
                                            {new Date(
                                                stationSessionDialog.startedAt,
                                            ).toLocaleString('fa-IR')}
                                        </p>
                                    </div>
                                    <div className="space-y-1">
                                        <p className="text-xs text-muted-foreground">
                                            {stationSessionDialog.status ===
                                            'active'
                                                ? 'برآورد لحظه‌ای هزینه'
                                                : 'هزینه ثبت‌شده'}
                                        </p>
                                        <p className="text-lg font-semibold tabular-nums">
                                            {stationSessionDialog.status ===
                                            'active' ? (
                                                <LiveElapsedTime
                                                    initialSeconds={
                                                        stationSessionDialog.elapsedSeconds
                                                    }
                                                    running
                                                    render={(
                                                        elapsedSeconds,
                                                    ) => {
                                                        const estimate =
                                                            props.canViewFinance
                                                                ? estimateLiveGamingCharge(
                                                                      elapsedSeconds,
                                                                      stationSessionDialog.billing,
                                                                      props.billingPrecision ??
                                                                          2,
                                                                      props.billingRoundingMode ??
                                                                          'half_up',
                                                                  )
                                                                : null;
                                                        return estimate === null
                                                            ? '—'
                                                            : formatCurrencyAmount(
                                                                  estimate,
                                                                  stationSessionDialog.currency ??
                                                                      workspace.currency,
                                                              );
                                                    }}
                                                />
                                            ) : stationSessionDialog.chargeAmount !==
                                                  null &&
                                              props.canViewFinance ? (
                                                formatCurrencyAmount(
                                                    stationSessionDialog.chargeAmount,
                                                    stationSessionDialog.currency ??
                                                        workspace.currency,
                                                )
                                            ) : (
                                                'ثبت‌شده در سرور'
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            زمان و مبلغ نهایی در سرور محاسبه
                                            می‌شوند.
                                        </p>
                                    </div>
                                </div>

                                {stationSessionDialog.status === 'active' ? (
                                    <div className="space-y-4">
                                        {catalogServices.some(
                                            (service) =>
                                                stationSessionDialog.currency ===
                                                    null ||
                                                service.currency ===
                                                    stationSessionDialog.currency,
                                        ) && (
                                            <section className="space-y-2 rounded-2xl border p-4">
                                                <div>
                                                    <h3 className="text-sm font-semibold">
                                                        خدمات جانبی
                                                    </h3>
                                                    <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                                        پیش از پایان نشست، خدمات
                                                        مصرف‌شده را به فاکتور
                                                        اضافه کنید.
                                                    </p>
                                                </div>
                                                <div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_6rem_auto]">
                                                    <select
                                                        aria-label="خدمت جانبی نشست"
                                                        value={
                                                            sessionService[
                                                                stationSessionDialog
                                                                    .id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setSessionService(
                                                                (current) => ({
                                                                    ...current,
                                                                    [stationSessionDialog.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className="h-11 min-w-0 rounded-xl border bg-background px-3 text-sm"
                                                        disabled={
                                                            submitting ||
                                                            !props.canManage
                                                        }
                                                    >
                                                        <option value="">
                                                            انتخاب خدمت
                                                        </option>
                                                        {catalogServices
                                                            .filter(
                                                                (service) =>
                                                                    stationSessionDialog.currency ===
                                                                        null ||
                                                                    service.currency ===
                                                                        stationSessionDialog.currency,
                                                            )
                                                            .map((service) => (
                                                                <option
                                                                    key={
                                                                        service.id
                                                                    }
                                                                    value={
                                                                        service.id
                                                                    }
                                                                >
                                                                    {
                                                                        service.name
                                                                    }
                                                                    {' · '}
                                                                    {service.unit_price ??
                                                                        '—'}{' '}
                                                                    {
                                                                        service.currency
                                                                    }
                                                                    {' / '}
                                                                    {
                                                                        service.unit_name
                                                                    }
                                                                </option>
                                                            ))}
                                                    </select>
                                                    <input
                                                        type="number"
                                                        min="0.0001"
                                                        step="0.0001"
                                                        inputMode="decimal"
                                                        aria-label="تعداد خدمت"
                                                        value={
                                                            sessionServiceQuantity[
                                                                stationSessionDialog
                                                                    .id
                                                            ] ?? '1'
                                                        }
                                                        onChange={(event) =>
                                                            setSessionServiceQuantity(
                                                                (current) => ({
                                                                    ...current,
                                                                    [stationSessionDialog.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                        disabled={
                                                            submitting ||
                                                            !props.canManage
                                                        }
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            submitting ||
                                                            !props.canManage ||
                                                            !sessionService[
                                                                stationSessionDialog
                                                                    .id
                                                            ] ||
                                                            Number(
                                                                sessionServiceQuantity[
                                                                    stationSessionDialog
                                                                        .id
                                                                ] ?? '1',
                                                            ) <= 0
                                                        }
                                                        onClick={() =>
                                                            addSessionService(
                                                                stationSessionDialog,
                                                            )
                                                        }
                                                    >
                                                        <Plus className="size-4" />
                                                        افزودن خدمت
                                                    </Button>
                                                </div>
                                            </section>
                                        )}

                                        {stationDialogRequiresMatchResult && (
                                            <section className="space-y-3 rounded-2xl border p-4">
                                                <div>
                                                    <h3 className="text-sm font-semibold">
                                                        نتیجه مسابقه
                                                    </h3>
                                                    <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                                        برای پایان نشست این نوع
                                                        دستگاه، ثبت نام برنده و
                                                        بازنده الزامی است.
                                                    </p>
                                                </div>
                                                {matchResultsEnabled &&
                                                stationDialogMatchResult ? (
                                                    <div className="grid gap-3 sm:grid-cols-2">
                                                        <label className="grid gap-1 text-xs">
                                                            نام برنده
                                                            <input
                                                                required
                                                                maxLength={120}
                                                                value={
                                                                    stationDialogMatchResult.winnerName
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setMatchResultDrafts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [stationSessionDialog.id]:
                                                                                {
                                                                                    ...stationDialogMatchResult,
                                                                                    winnerName:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                                disabled={
                                                                    submitting ||
                                                                    !props.canManage
                                                                }
                                                            />
                                                        </label>
                                                        <label className="grid gap-1 text-xs">
                                                            نام بازنده
                                                            <input
                                                                required
                                                                maxLength={120}
                                                                value={
                                                                    stationDialogMatchResult.loserName
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setMatchResultDrafts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [stationSessionDialog.id]:
                                                                                {
                                                                                    ...stationDialogMatchResult,
                                                                                    loserName:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                                disabled={
                                                                    submitting ||
                                                                    !props.canManage
                                                                }
                                                            />
                                                        </label>
                                                    </div>
                                                ) : (
                                                    <p
                                                        role="status"
                                                        className="text-sm text-destructive"
                                                    >
                                                        ثبت نتیجه در Backend
                                                        هنوز برای این نشست فعال
                                                        نیست؛ پایان نشست در
                                                        دسترس نیست.
                                                    </p>
                                                )}
                                            </section>
                                        )}

                                        <DialogFooter className="gap-2 sm:justify-between">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={submitting}
                                                onClick={() =>
                                                    closeStationSessionDialog()
                                                }
                                            >
                                                انصراف
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                disabled={
                                                    submitting ||
                                                    !props.canManage ||
                                                    (stationDialogRequiresMatchResult &&
                                                        (!matchResultsEnabled ||
                                                            !stationDialogMatchResult?.winnerName.trim() ||
                                                            !stationDialogMatchResult?.loserName.trim() ||
                                                            stationDialogMatchResult.winnerName
                                                                .trim()
                                                                .toLocaleLowerCase() ===
                                                                stationDialogMatchResult.loserName
                                                                    .trim()
                                                                    .toLocaleLowerCase()))
                                                }
                                                onClick={() =>
                                                    endSession(
                                                        stationSessionDialog,
                                                        stationDialogRequiresMatchResult &&
                                                            stationDialogMatchResult
                                                            ? stationDialogMatchResult
                                                            : undefined,
                                                    )
                                                }
                                            >
                                                {submitting ? (
                                                    <>
                                                        <RefreshCw className="size-4 animate-spin" />
                                                        در حال پایان نشست…
                                                    </>
                                                ) : (
                                                    <>
                                                        <Square className="size-4" />
                                                        توقف و پایان نشست
                                                    </>
                                                )}
                                            </Button>
                                        </DialogFooter>
                                    </div>
                                ) : (
                                    <div className="space-y-4">
                                        {stationSessionDialog.bill ? (
                                            <section className="space-y-3 rounded-2xl border p-4">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <h3 className="font-semibold">
                                                        صورتحساب نهایی
                                                    </h3>
                                                    <Badge
                                                        variant={
                                                            stationSessionDialog
                                                                .bill.status ===
                                                            'settled'
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {billStatusLabel[
                                                            stationSessionDialog
                                                                .bill.status
                                                        ] ??
                                                            stationSessionDialog
                                                                .bill.status}
                                                    </Badge>
                                                </div>
                                                {props.canViewFinance && (
                                                    <div className="space-y-2 text-sm">
                                                        {(
                                                            stationSessionDialog
                                                                .bill.items ??
                                                            []
                                                        ).map((item) => (
                                                            <div
                                                                key={item.id}
                                                                className="flex items-start justify-between gap-3"
                                                            >
                                                                <span>
                                                                    {
                                                                        item.description
                                                                    }
                                                                    <span className="text-xs text-muted-foreground">
                                                                        {' '}
                                                                        ×{' '}
                                                                        {
                                                                            item.quantity
                                                                        }
                                                                    </span>
                                                                </span>
                                                                <span className="shrink-0 tabular-nums">
                                                                    {
                                                                        item.totalAmount
                                                                    }{' '}
                                                                    {
                                                                        stationSessionDialog
                                                                            .bill
                                                                            ?.currency
                                                                    }
                                                                </span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                )}
                                                <div className="grid grid-cols-3 gap-2 border-t pt-3 text-sm">
                                                    <div>
                                                        <p className="text-xs text-muted-foreground">
                                                            مجموع
                                                        </p>
                                                        <p className="mt-1 font-semibold tabular-nums">
                                                            {
                                                                stationSessionDialog
                                                                    .bill
                                                                    .totalAmount
                                                            }
                                                        </p>
                                                    </div>
                                                    <div>
                                                        <p className="text-xs text-muted-foreground">
                                                            پرداخت‌شده
                                                        </p>
                                                        <p className="mt-1 font-semibold tabular-nums">
                                                            {
                                                                stationSessionDialog
                                                                    .bill
                                                                    .paidAmount
                                                            }
                                                        </p>
                                                    </div>
                                                    <div>
                                                        <p className="text-xs text-muted-foreground">
                                                            مانده
                                                        </p>
                                                        <p className="mt-1 font-semibold tabular-nums">
                                                            {
                                                                stationSessionDialog
                                                                    .bill
                                                                    .remainingAmount
                                                            }
                                                        </p>
                                                    </div>
                                                </div>
                                                {Number(
                                                    stationSessionDialog.bill
                                                        .remainingAmount,
                                                ) <= 0 ? (
                                                    <p
                                                        role="status"
                                                        className="flex items-center gap-2 text-sm font-medium text-emerald-600 dark:text-emerald-400"
                                                    >
                                                        صورتحساب این نشست به‌طور
                                                        کامل تسویه شده است.
                                                    </p>
                                                ) : props.canSettle ? (
                                                    <div className="space-y-3 border-t pt-3">
                                                        {stationDialogPaymentGuide && (
                                                            <p
                                                                role="status"
                                                                className="text-xs leading-5 text-muted-foreground"
                                                            >
                                                                {
                                                                    stationDialogPaymentGuide.title
                                                                }
                                                                {' — '}
                                                                {
                                                                    stationDialogPaymentGuide.description
                                                                }
                                                            </p>
                                                        )}
                                                        {props.canManageFinance && (
                                                            <div className="space-y-2">
                                                                <p className="text-xs font-medium text-muted-foreground">
                                                                    روش دریافت
                                                                    وجه و حساب
                                                                    مقصد
                                                                </p>
                                                                <div className="grid gap-2 sm:grid-cols-2">
                                                                    <select
                                                                        aria-label="روش دریافت وجه و حساب مقصد"
                                                                        value={selectedPaymentAccountId(
                                                                            stationSessionDialog,
                                                                        )}
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setPaymentAccounts(
                                                                                (
                                                                                    current,
                                                                                ) => ({
                                                                                    ...current,
                                                                                    [stationSessionDialog.id]:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                }),
                                                                            )
                                                                        }
                                                                        className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                                    >
                                                                        <option value="">
                                                                            انتخاب
                                                                            روش
                                                                            دریافت
                                                                        </option>
                                                                        {paymentAccountOptions(
                                                                            stationSessionDialog,
                                                                        ).map(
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
                                                                                    {financialAccountTypeLabel[
                                                                                        account
                                                                                            .type
                                                                                    ] ??
                                                                                        'سایر'}
                                                                                    {
                                                                                        ' · '
                                                                                    }
                                                                                    {
                                                                                        account.name
                                                                                    }
                                                                                    {
                                                                                        ' · '
                                                                                    }
                                                                                    {
                                                                                        account.currency
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        )}
                                                        <div className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                                                            <MoneyInput
                                                                aria-label="مبلغ پرداخت نشست"
                                                                value={
                                                                    paymentAmounts[
                                                                        stationSessionDialog
                                                                            .id
                                                                    ] ??
                                                                    stationSessionDialog
                                                                        .bill
                                                                        .remainingAmount
                                                                }
                                                                onValueChange={(
                                                                    value,
                                                                ) =>
                                                                    setPaymentAmounts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [stationSessionDialog.id]:
                                                                                value,
                                                                        }),
                                                                    )
                                                                }
                                                                currency={
                                                                    stationSessionDialog
                                                                        .bill
                                                                        .currency
                                                                }
                                                                min="0.0001"
                                                                max={
                                                                    stationSessionDialog
                                                                        .bill
                                                                        .remainingAmount
                                                                }
                                                                density="compact"
                                                            />
                                                            <Button
                                                                type="button"
                                                                disabled={
                                                                    submitting ||
                                                                    (props.canManageFinance &&
                                                                        !selectedPaymentAccountId(
                                                                            stationSessionDialog,
                                                                        ))
                                                                }
                                                                onClick={() =>
                                                                    payBill(
                                                                        stationSessionDialog,
                                                                    )
                                                                }
                                                            >
                                                                <Wallet className="size-4" />
                                                                {compareDecimalAmounts(
                                                                    paymentAmounts[
                                                                        stationSessionDialog
                                                                            .id
                                                                    ] ??
                                                                        stationSessionDialog
                                                                            .bill
                                                                            .remainingAmount,
                                                                    stationSessionDialog
                                                                        .bill
                                                                        .remainingAmount,
                                                                ) === 0
                                                                    ? 'تسویه کامل'
                                                                    : 'ثبت پرداخت'}
                                                            </Button>
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <p className="text-sm text-muted-foreground">
                                                        برای ثبت پرداخت این
                                                        صورتحساب، مجوز دریافت
                                                        وجه لازم است.
                                                    </p>
                                                )}
                                            </section>
                                        ) : (
                                            <p className="rounded-2xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                                                نشست پایان یافته است. صورتحساب
                                                هنوز در پاسخ سرور در دسترس نیست؛
                                                اطلاعات را تازه‌سازی کنید.
                                            </p>
                                        )}

                                        <DialogFooter>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    closeStationSessionDialog()
                                                }
                                            >
                                                بستن
                                            </Button>
                                        </DialogFooter>
                                    </div>
                                )}
                            </>
                        ) : (
                            <div className="space-y-3">
                                <DialogHeader className="text-right">
                                    <DialogTitle>
                                        نشست در دسترس نیست
                                    </DialogTitle>
                                    <DialogDescription className="text-right">
                                        اطلاعات نشست تغییر کرده است. صفحه را
                                        تازه‌سازی کنید.
                                    </DialogDescription>
                                </DialogHeader>
                                <DialogFooter>
                                    <Button
                                        type="button"
                                        onClick={() =>
                                            closeStationSessionDialog()
                                        }
                                    >
                                        بستن
                                    </Button>
                                </DialogFooter>
                            </div>
                        )}
                    </DialogContent>
                </Dialog>
                <Dialog
                    open={tariffGuideStationId !== null}
                    onOpenChange={(open) => {
                        if (!open) setTariffGuideStationId(null);
                    }}
                >
                    <DialogContent className="sm:max-w-md" dir="rtl">
                        <div className="space-y-5">
                            <DialogHeader className="text-right">
                                <div className="mb-1 flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                    <Info className="size-6" />
                                </div>
                                <DialogTitle className="text-right text-lg">
                                    برای شروع نشست، ابتدا تعرفه ایجاد کنید
                                </DialogTitle>
                                <DialogDescription className="text-right leading-6">
                                    {tariffGuideStation
                                        ? 'برای ایستگاه «' +
                                          tariffGuideStation.name +
                                          '» در شعبه «' +
                                          branch.name +
                                          '» هنوز تعرفه فعال و سازگار تعریف نشده است. ابتدا تعرفه این نوع ایستگاه را ایجاد کنید؛ سپس به همین بخش برگردید و نشست را آغاز کنید.'
                                        : 'برای شروع نشست، ابتدا یک تعرفه فعال و سازگار در شعبه جاری ایجاد کنید.'}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter className="gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setTariffGuideStationId(null)
                                    }
                                >
                                    بعداً
                                </Button>
                                <Button
                                    type="button"
                                    onClick={() => {
                                        setTariffGuideStationId(null);
                                        router.visit(base + '/tariffs');
                                    }}
                                >
                                    <Plus className="size-4" />
                                    ایجاد تعرفه
                                </Button>
                            </DialogFooter>
                        </div>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}
