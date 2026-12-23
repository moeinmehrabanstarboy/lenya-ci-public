import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ArrowRight, CalendarClock, ClipboardList, AlertCircle, TrendingUp } from 'lucide-react';

type Trend = { date: string; count: number };
type RecordSummary = { key: string; label: string; count: number };
type QuantitySummary = { recordType: string; recordTypeLabel: string; unit: string; totalQuantity: string; records: number };
type DistributionRunSummary = {
    reference: string;
    status: string;
    statusLabel: string;
    routeName: string;
    expectedStopCount: number;
    registeredStopCount: number;
    linkedOrderCount: number;
    unlinkedStopCount: number | null;
    openStopCount: number;
    deliveredStopCount: number;
    partiallyDeliveredStopCount: number;
    returnedStopCount: number;
    stopSetComplete: boolean;
    manifestConfigured: boolean;
    manifestValid: boolean | null;
    manifestOrderCount: number | null;
    manifestComplete: boolean | null;
    missingManifestOrders: number | null;
    snapshotTruncated: boolean;
    updatedAt: string | null;
};
type DistributionFulfilment = {
    canViewStoreOrders: boolean;
    totalRuns: number;
    totalStops: number;
    linkedStopCount: number;
    unlinkedStopCount: number;
    runCounts: Record<string, number>;
    stopCounts: Record<string, number>;
    recentRuns: DistributionRunSummary[];
};

type FoodRetailAnalytics = {
    lotExpiry: {
        totalLots: number;
        expired: number;
        expiresWithin7Days: number;
        expiresWithin8To30Days: number;
        missingExpiry: number;
        qualityHold: number;
        invalidExpiry: number;
    };
    batchTotals: {
        unit: string;
        records: number;
        plannedQuantity: string;
        actualQuantity: string;
        wasteQuantity: string;
    }[];
    invalidBatchCount: number;
};

type RecyclingAnalytics = {
    totalLots: number;
    receivedLots: number;
    weighedLots: number;
    gradedLots: number;
    pricedLots: number;
    settledLots: number;
    rejectedLots: number;
    sourceReferenceMissing: number;
    weighTicketReferenceMissing: number;
    qualityGradeMissing: number;
    settlementEvidenceMissing: number;
    invalidWeightRecords: number;
    weightTotals: {
        materialGroup: string;
        materialGroupLabel: string;
        unit: string;
        records: number;
        totalWeight: string;
    }[];
    qualityGradeCounts: Record<string, number>;
};

type PrintAnalytics = {
    totalJobs: number;
    overdueJobs: number;
    dueWithin7Days: number;
    missingPromisedDate: number;
    invalidPromisedDate: number;
    copiesTotal: number;
    pageImpressionsTotal: number;
    missingPageCount: number;
    invalidNumericCount: number;
    byColorMode: Record<string, {
        jobs: number;
        copies: number;
        pageImpressions: number;
    }>;
};

type CateringAnalytics = {
    totalOrders: number;
    pastIncompleteEvents: number;
    upcoming7Days: number;
    upcoming8To30Days: number;
    missingEventDate: number;
    invalidEventDate: number;
    missingFoodSafetyReference: number;
    guestCountTotal: number;
    invalidGuestCount: number;
};

type BakeryAnalytics = {
    totalBatches: number;
    plannedBatches: number;
    preparingBatches: number;
    producedBatches: number;
    qualityHoldBatches: number;
    releasedBatches: number;
    soldBatches: number;
    cancelledBatches: number;
    missingActualQuantity: number;
    missingQualityCheckReference: number;
    missingBestBefore: number;
    expiredBatches: number;
    expiresWithin7Days: number;
    expiresWithin8To30Days: number;
    invalidBestBeforeDates: number;
    totalsByUnit: {
        unit: string;
        batches: number;
        plannedQuantity: string;
        actualQuantity: string;
        wasteQuantity: string;
    }[];
};
type WoodMdfAnalytics = {
    totalJobs: number;
    draftJobs: number;
    measuredJobs: number;
    plannedJobs: number;
    quotedJobs: number;
    approvedJobs: number;
    inProductionJobs: number;
    assembledJobs: number;
    deliveredJobs: number;
    cancelledJobs: number;
    totalSheets: number;
    missingQuotationReference: number;
    missingCustomerApprovalReference: number;
    missingMaterialIssueReference: number;
    missingQualityCheckReference: number;
    missingDeliveryEvidence: number;
};
type MedicalAnalytics = {
    totalAppointments: number;
    scheduledAppointments: number;
    confirmedAppointments: number;
    checkedInAppointments: number;
    completedAppointments: number;
    noShowAppointments: number;
    cancelledAppointments: number;
    overdueAppointments: number;
    upcoming7Days: number;
    missingConfirmationReference: number;
    missingAttendanceReference: number;
    invalidScheduleDates: number;
};
type BeautyAnalytics = {
    totalAppointments: number;
    scheduledAppointments: number;
    confirmedAppointments: number;
    checkedInAppointments: number;
    inServiceAppointments: number;
    completedAppointments: number;
    cancelledAppointments: number;
    overdueAppointments: number;
    upcoming7Days: number;
    missingConsentReference: number;
    missingCompletionReference: number;
    invalidScheduleDates: number;
    totalPackages: number;
    activePackages: number;
    pausedPackages: number;
    consumedPackages: number;
    expiredPackages: number;
    packagesExpiringWithin30Days: number;
    missingPackageExpiryDate: number;
    invalidPackageExpiryDates: number;
};
type BakeryAnalytics = {
    totalBatches: number;
    plannedBatches: number;
    preparingBatches: number;
    producedBatches: number;
    qualityHoldBatches: number;
    releasedBatches: number;
    soldBatches: number;
    cancelledBatches: number;
    missingActualQuantity: number;
    missingQualityCheckReference: number;
    missingBestBefore: number;
    expiredBatches: number;
    expiresWithin7Days: number;
    expiresWithin8To30Days: number;
    invalidBestBeforeDates: number;
    totalsByUnit: { unit: string; batches: number; plannedQuantity: string; actualQuantity: string; wasteQuantity: string }[];
};
type WoodMdfAnalytics = {
    totalJobs: number;
    draftJobs: number;
    measuredJobs: number;
    plannedJobs: number;
    quotedJobs: number;
    approvedJobs: number;
    inProductionJobs: number;
    assembledJobs: number;
    deliveredJobs: number;
    cancelledJobs: number;
    totalSheets: number;
    missingQuotationReference: number;
    missingCustomerApprovalReference: number;
    missingMaterialIssueReference: number;
    missingQualityCheckReference: number;
    missingDeliveryEvidence: number;
};
type MedicalAnalytics = {
    totalAppointments: number;
    scheduledAppointments: number;
    confirmedAppointments: number;
    checkedInAppointments: number;
    completedAppointments: number;
    noShowAppointments: number;
    cancelledAppointments: number;
    overdueAppointments: number;
    upcoming7Days: number;
    missingConfirmationReference: number;
    missingAttendanceReference: number;
    invalidScheduleDates: number;
};
type BeautyAnalytics = {
    totalAppointments: number;
    scheduledAppointments: number;
    confirmedAppointments: number;
    checkedInAppointments: number;
    inServiceAppointments: number;
    completedAppointments: number;
    cancelledAppointments: number;
    overdueAppointments: number;
    upcoming7Days: number;
    missingConsentReference: number;
    missingCompletionReference: number;
    invalidScheduleDates: number;
    totalPackages: number;
    activePackages: number;
    pausedPackages: number;
    consumedPackages: number;
    expiredPackages: number;
    packagesExpiringWithin30Days: number;
    missingPackageExpiryDate: number;
    invalidPackageExpiryDates: number;
};
type InsuranceAnalytics = {
    totalPolicies: number;
    activePolicies: number;
    renewalDuePolicies: number;
    expiredPolicies: number;
    expiringWithin30Days: number;
    pastExpiryDate: number;
    invalidPolicyDates: number;
    missingPolicyReference: number;
    missingInsurerQuoteReference: number;
    totalClaims: number;
    openClaims: number;
    submittedClaims: number;
    underReviewClaims: number;
    decisionRecordedClaims: number;
    missingDocumentationReference: number;
    missingInsurerCaseReference: number;
    missingInsurerDecisionReference: number;
};
type SportsAnalytics = {
    totalMemberships: number;
    activeMemberships: number;
    suspendedMemberships: number;
    expiredMemberships: number;
    expiringWithin30Days: number;
    missingMemberReference: number;
    totalBookings: number;
    confirmedBookings: number;
    checkedInBookings: number;
    completedBookings: number;
    cancelledBookings: number;
    overdueBookings: number;
    upcoming7Days: number;
    missingAttendanceReference: number;
    totalAttendanceEntries: number;
    presentEntries: number;
    lateEntries: number;
};
type AutoServiceAnalytics = {
    totalOrders: number;
    openOrders: number;
    inService: number;
    qualityCheck: number;
    readyForDelivery: number;
    deliveredOrders: number;
    missingInspectionEvidence: number;
    missingEstimateReference: number;
    missingCustomerApprovalReference: number;
    missingTechnicianReference: number;
    missingQualityCheckReference: number;
    missingDeliveryEvidence: number;
    overduePromisedOrders: number;
    missingPromisedDate: number;
    invalidPromisedDate: number;
};
type AfterSalesAnalytics = {
    totalCases: number;
    openCases: number;
    awaitingParts: number;
    inService: number;
    readyForDelivery: number;
    missingWarrantyReference: number;
    missingPurchaseReference: number;
    replacementCases: number;
    replacementMissingRmaReference: number;
};
type HvacAnalytics = {
    totalOrders: number;
    overdueVisits: number;
    upcoming7Days: number;
    missingScheduledAt: number;
    invalidScheduledAt: number;
    missingWarrantyReference: number;
};
type Item = {
    id: number;
    recordType: string;
    recordTypeLabel: string;
    reference: string;
    title: string;
    status: string;
    statusLabel: string;
    dueOn?: string;
    scheduledAt?: string;
};
type Props = {
    workspace: { id: number; name: string; profileId: string };
    branch: { id: number; name: string };
    definition: { key: string; title: string; workflowTitle: string };
    summary: {
        total: number;
        overdue: number;
        upcomingScheduled: number;
        recordTypes: RecordSummary[];
        statuses: Record<string, Record<string, number>>;
        quantityTotals: QuantitySummary[];
    };
    distributionFulfilment: DistributionFulfilment | null;
    bakeryAnalytics: BakeryAnalytics | null;
    woodMdfAnalytics: WoodMdfAnalytics | null;
    medicalAnalytics: MedicalAnalytics | null;
    beautyAnalytics: BeautyAnalytics | null;
    foodRetailAnalytics: FoodRetailAnalytics | null;
    recyclingAnalytics: RecyclingAnalytics | null;
    printAnalytics: PrintAnalytics | null;
    cateringAnalytics: CateringAnalytics | null;
    hvacAnalytics: HvacAnalytics | null;
    afterSalesAnalytics: AfterSalesAnalytics | null;
    autoServiceAnalytics: AutoServiceAnalytics | null;
    bakeryAnalytics: BakeryAnalytics | null;
    woodMdfAnalytics: WoodMdfAnalytics | null;
    medicalAnalytics: MedicalAnalytics | null;
    beautyAnalytics: BeautyAnalytics | null;
    insuranceAnalytics: InsuranceAnalytics | null;
    sportsAnalytics: SportsAnalytics | null;
    statusLabels: Record<string, string>;
    dailyTrend: Trend[];
    trendMaximum: number;
    overdueItems: Item[];
    upcomingItems: Item[];
};

function formatExactQuantity(value: string): string {
    const [rawInteger = '0', rawFraction = ''] = String(value).split('.');
    const negative = rawInteger.startsWith('-');
    const digits = negative ? rawInteger.slice(1) : rawInteger;
    const grouped = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '٬');
    const fraction = rawFraction.replace(/0+$/, '');
    const formatted = (negative ? '−' : '') + grouped + (fraction ? '٫' + fraction : '');

    return formatted.replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);
}

function Metric({ label, value, icon }: { label: string; value: number; icon: ReactNode }) {
    return (
        <div className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                <span>{label}</span>{icon}
            </div>
            <p className="mt-3 text-2xl font-bold tabular-nums">{value.toLocaleString('fa-IR')}</p>
        </div>
    );
}

function ItemList({ title, items, dateKey }: { title: string; items: Item[]; dateKey: 'dueOn' | 'scheduledAt' }) {
    return (
        <section className="rounded-2xl border bg-card p-4 sm:p-5">
            <h2 className="font-semibold">{title}</h2>
            {items.length === 0 ? (
                <p className="mt-3 text-sm text-muted-foreground">موردی برای نمایش وجود ندارد.</p>
            ) : (
                <ol className="mt-3 divide-y">
                    {items.map((item) => (
                        <li key={item.id} className="flex flex-wrap items-start justify-between gap-3 py-3">
                            <div className="min-w-0">
                                <p className="font-medium">{item.title}</p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {item.recordTypeLabel} · {item.reference} · {item.statusLabel}
                                </p>
                            </div>
                            <time className="text-xs text-muted-foreground" dir="ltr">
                                {dateKey === 'dueOn' ? item.dueOn : item.scheduledAt ? new Date(item.scheduledAt).toLocaleString('fa-IR') : '—'}
                            </time>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}

export default function IndustryWorkflowReports({ workspace, branch, definition, summary, distributionFulfilment, bakeryAnalytics, woodMdfAnalytics, medicalAnalytics, beautyAnalytics, foodRetailAnalytics, recyclingAnalytics, printAnalytics, cateringAnalytics, hvacAnalytics, afterSalesAnalytics, autoServiceAnalytics, bakeryAnalytics, woodMdfAnalytics, medicalAnalytics, beautyAnalytics, insuranceAnalytics, sportsAnalytics, statusLabels, dailyTrend, trendMaximum, overdueItems, upcomingItems }: Props) {
    const branchBase = '/workspaces/' + workspace.id + '/branches/' + branch.id + '/industry-workflows';

    return (
        <>
            <Head title={'گزارش عملیاتی · ' + definition.title} />
            <main dir="rtl" className="workspace-command-page mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-5">
                    <div>
                        <p className="text-xs text-muted-foreground">Lenya · {definition.workflowTitle}</p>
                        <h1 className="mt-2 text-2xl font-bold">گزارش عملیاتی {definition.title}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">{workspace.name} · {branch.name}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <a href={branchBase + '/reports.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                            خروجی گزارش (CSV)
                        </a>
                        {bakeryAnalytics && (
                            <a href={branchBase + '/reports/bakery-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی بچ و ضایعات نانوایی (CSV)
                            </a>
                        )}
                        {woodMdfAnalytics && (
                            <a href={branchBase + '/reports/wood-mdf-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی سفارش‌های MDF (CSV)
                            </a>
                        )}
                        {medicalAnalytics && (
                            <a href={branchBase + '/reports/medical-administration.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی نوبت‌های اداری مطب (CSV)
                            </a>
                        )}
                        {beautyAnalytics && (
                            <a href={branchBase + '/reports/beauty-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی رزرو و بسته خدمات (CSV)
                            </a>
                        )}
                        {insuranceAnalytics && (
                            <a href={branchBase + '/reports/insurance-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی شاخص‌های بیمه (CSV)
                            </a>
                        )}
                        {sportsAnalytics && (
                            <a href={branchBase + '/reports/sports-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی شاخص‌های مجموعه ورزشی (CSV)
                            </a>
                        )}
                        {autoServiceAnalytics && (
                            <a href={branchBase + '/reports/auto-service-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی شاخص‌های مرکز خدمات خودرو (CSV)
                            </a>
                        )}
                        {recyclingAnalytics && (
                            <a href={branchBase + '/reports/recycling-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی وزن و مدارک بازیافت (CSV)
                            </a>
                        )}
                        {afterSalesAnalytics && (
                            <a href={branchBase + '/reports/after-sales-evidence.csv'} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                                خروجی شاخص‌های خدمات پس از فروش (CSV)
                            </a>
                        )}
                        <Link href={branchBase} className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted">
                            <ArrowRight className="ml-2 size-4" />بازگشت به گردش‌کار
                        </Link>
                    </div>
                </header>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <Metric label="کل پرونده‌ها" value={summary.total} icon={<ClipboardList className="size-4" />} />
                    <Metric label="سررسیدگذشته و باز" value={summary.overdue} icon={<AlertCircle className="size-4" />} />
                    <Metric label="برنامه‌ریزی‌شده در ۷ روز آینده" value={summary.upcomingScheduled} icon={<CalendarClock className="size-4" />} />
                </section>

                {distributionFulfilment ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">تطبیق سری‌های ارسال و مانیفست سفارش</h2>
                                <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                    آمار فقط از توقف‌های همین شعبه و پیوندهای معتبر به سفارش‌های نهایی‌شده محاسبه می‌شود؛ اطلاعات مشتری، شماره سفارش و مبالغ نمایش داده نمی‌شوند.
                                </p>
                            </div>
                            <a
                                href={branchBase + '/reports/distribution-fulfilment.csv'}
                                className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted"
                            >
                                خروجی تطبیق ارسال (CSV)
                            </a>
                            {distributionFulfilment.canViewStoreOrders && (
                                <a
                                    href={branchBase + '/reports/distribution-delivery-lines.csv'}
                                    className="inline-flex h-9 items-center rounded-md border px-3 text-sm hover:bg-muted"
                                >
                                    خروجی اقلام تحویل (CSV)
                                </a>
                            )}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل سری‌های ارسال" value={distributionFulfilment.totalRuns} icon={<ClipboardList className="size-4" />} />
                            <Metric label="کل توقف‌ها" value={distributionFulfilment.totalStops} icon={<CalendarClock className="size-4" />} />
                            <Metric label="توقف‌های متصل به سفارش معتبر" value={distributionFulfilment.linkedStopCount} icon={<ClipboardList className="size-4" />} />
                            <Metric label="توقف‌های نیازمند تطبیق پیوند" value={distributionFulfilment.unlinkedStopCount} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {distributionFulfilment.recentRuns.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                هنوز سری ارسالی در این شعبه ثبت نشده است.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[58rem] text-sm">
                                    <thead>
                                        <tr className="border-b text-right text-muted-foreground">
                                            <th className="py-2">سری ارسال</th>
                                            <th className="py-2">توقف‌ها</th>
                                            <th className="py-2">سفارش‌های مرتبط</th>
                                            <th className="py-2">وضعیت تحویل</th>
                                            <th className="py-2">تطبیق</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {distributionFulfilment.recentRuns.map((run) => {
                                            const manifestLabel = run.snapshotTruncated
                                                ? 'خلاصه محدود شده'
                                                : !run.manifestConfigured
                                                  ? 'بدون مانیفست'
                                                  : run.manifestValid === false
                                                    ? 'مانیفست نامعتبر'
                                                    : run.manifestComplete === true
                                                      ? 'مانیفست منطبق'
                                                      : run.manifestComplete === false
                                                        ? 'مانیفست ناقص'
                                                        : 'در انتظار تطبیق';
                                            const stopLabel = run.snapshotTruncated
                                                ? 'خلاصه توقف‌ها محدود است'
                                                : run.stopSetComplete
                                                  ? 'تعداد توقف‌ها کامل'
                                                  : 'توقف‌ها در حال تکمیل';

                                            return (
                                                <tr key={run.reference} className="border-b align-top last:border-0">
                                                    <td className="py-3">
                                                        <p className="font-medium">{run.routeName}</p>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {run.reference} · {run.statusLabel}
                                                        </p>
                                                    </td>
                                                    <td className="py-3 tabular-nums">
                                                        {run.registeredStopCount.toLocaleString('fa-IR')} / {run.expectedStopCount.toLocaleString('fa-IR')}
                                                        <p className="mt-1 text-xs text-muted-foreground">{stopLabel}</p>
                                                    </td>
                                                    <td className="py-3 tabular-nums">
                                                        {run.linkedOrderCount.toLocaleString('fa-IR')}
                                                        {run.manifestConfigured && run.manifestOrderCount !== null
                                                            ? ' / ' + run.manifestOrderCount.toLocaleString('fa-IR')
                                                            : ' مرتبط'}
                                                        {run.unlinkedStopCount !== null && run.unlinkedStopCount > 0 ? (
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                {run.unlinkedStopCount.toLocaleString('fa-IR')} توقف بدون پیوند معتبر
                                                            </p>
                                                        ) : null}
                                                        {run.missingManifestOrders !== null && run.missingManifestOrders > 0 ? (
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                {run.missingManifestOrders.toLocaleString('fa-IR')} سفارش در انتظار توقف
                                                            </p>
                                                        ) : null}
                                                    </td>
                                                    <td className="py-3">
                                                        <p>تحویل کامل: {run.deliveredStopCount.toLocaleString('fa-IR')}</p>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            جزئی: {run.partiallyDeliveredStopCount.toLocaleString('fa-IR')} · برگشتی: {run.returnedStopCount.toLocaleString('fa-IR')} · باز: {run.openStopCount.toLocaleString('fa-IR')}
                                                        </p>
                                                    </td>
                                                    <td className="py-3">
                                                        <span className="rounded-lg bg-muted px-2 py-1 text-xs">{manifestLabel}</span>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                                <p className="mt-3 text-xs text-muted-foreground">
                                    حداکثر ۲۰ سری ارسال اخیر در این جدول نمایش داده می‌شود. برای هر سری، آمار بر اساس توقف‌های ثبت‌شده و پیوند معتبر سفارش محاسبه شده است.
                                </p>
                            </div>
                        )}
                    </section>
                ) : null}

                {cateringAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">برنامه رویدادهای پذیرایی و ایمنی غذا</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                فقط آمار تجمیعی شعبه نمایش داده می‌شود؛ تعداد مهمان، برنامه‌ریزی عملیاتی است و اطلاعات محل خدمت یا هویت افراد در گزارش قرار ندارد.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل سفارش‌های پذیرایی" value={cateringAnalytics.totalOrders} icon={<ClipboardList className="size-4" />} />
                            <Metric label="رویداد گذشته و تکمیل‌نشده" value={cateringAnalytics.pastIncompleteEvents} icon={<AlertCircle className="size-4" />} />
                            <Metric label="رویداد تا ۷ روز آینده" value={cateringAnalytics.upcoming7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="رویداد طی ۸ تا ۳۰ روز" value={cateringAnalytics.upcoming8To30Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="مجموع مهمانان برنامه‌ریزی‌شده" value={cateringAnalytics.guestCountTotal} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بدون مرجع ایمنی غذا" value={cateringAnalytics.missingFoodSafetyReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بدون تاریخ رویداد" value={cateringAnalytics.missingEventDate} icon={<CalendarClock className="size-4" />} />
                        </div>
                        {(cateringAnalytics.invalidEventDate > 0 || cateringAnalytics.invalidGuestCount > 0) && (
                            <p className="text-xs text-destructive" role="status">
                                سوابق قدیمی نامعتبر: {cateringAnalytics.invalidEventDate.toLocaleString('fa-IR')} تاریخ رویداد و {cateringAnalytics.invalidGuestCount.toLocaleString('fa-IR')} مقدار تعداد مهمان.
                            </p>
                        )}
                    </section>
                ) : null}

                {hvacAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">برنامه بازدید و خدمات تأسیسات</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش فقط وضعیت زمان‌بندی و کامل‌بودن مرجع ضمانت را از پرونده‌های همین شعبه خلاصه می‌کند؛ محل خدمت، شماره سریال و شرح فنی نمایش داده نمی‌شود.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            <Metric label="کل سفارش‌های خدمات" value={hvacAnalytics.totalOrders} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بازدیدهای عقب‌افتاده" value={hvacAnalytics.overdueVisits} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بازدید تا ۷ روز آینده" value={hvacAnalytics.upcoming7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="مرحله زمان‌بندی بدون تاریخ" value={hvacAnalytics.missingScheduledAt} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بدون مرجع ضمانت" value={hvacAnalytics.missingWarrantyReference} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {hvacAnalytics.invalidScheduledAt > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {hvacAnalytics.invalidScheduledAt.toLocaleString('fa-IR')} تاریخ زمان‌بندی نامعتبر در سوابق قدیمی شناسایی شد.
                            </p>
                        )}
                    </section>
                ) : null}

                {bakeryAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">گزارش تولید نانوایی و غلات</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                فقط شمار بچ‌ها و جمع مقدارهای برنامه، تولید واقعی و ضایعات به تفکیک واحد نمایش داده می‌شود؛ نام محصول، شناسه بچ، فرمول، مواد اولیه، SKU و مرجع کنترل کیفیت در گزارش نیست.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل بچ‌های تولید" value={bakeryAnalytics.totalBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={bakeryAnalytics.plannedBatches} icon={<CalendarClock className="size-4" />} />
                            <Metric label="در حال آماده‌سازی" value={bakeryAnalytics.preparingBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تولیدشده" value={bakeryAnalytics.producedBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="در انتظار کنترل کیفیت" value={bakeryAnalytics.qualityHoldBatches} icon={<AlertCircle className="size-4" />} />
                            <Metric label="آزاد برای فروش" value={bakeryAnalytics.releasedBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="فروخته‌شده" value={bakeryAnalytics.soldBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="فاقد مقدار واقعی" value={bakeryAnalytics.missingActualQuantity} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع کنترل کیفیت" value={bakeryAnalytics.missingQualityCheckReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد تاریخ بهترین زمان مصرف" value={bakeryAnalytics.missingBestBefore} icon={<AlertCircle className="size-4" />} />
                            <Metric label="گذشته از بهترین زمان مصرف" value={bakeryAnalytics.expiredBatches} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بهترین زمان مصرف تا ۷ روز" value={bakeryAnalytics.expiresWithin7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بهترین زمان مصرف از ۸ تا ۳۰ روز" value={bakeryAnalytics.expiresWithin8To30Days} icon={<CalendarClock className="size-4" />} />
                        </div>
                        {bakeryAnalytics.totalsByUnit.length > 0 && (
                            <div className="overflow-x-auto rounded-xl border">
                                <table className="w-full min-w-[560px] text-sm">
                                    <thead className="bg-muted/50 text-right text-xs text-muted-foreground">
                                        <tr>
                                            <th className="p-3 font-medium">واحد</th>
                                            <th className="p-3 font-medium">تعداد بچ</th>
                                            <th className="p-3 font-medium">مقدار برنامه</th>
                                            <th className="p-3 font-medium">تولید واقعی</th>
                                            <th className="p-3 font-medium">ضایعات</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {bakeryAnalytics.totalsByUnit.map((row) => (
                                            <tr key={row.unit}>
                                                <td className="p-3 font-medium">{row.unit}</td>
                                                <td className="p-3 tabular-nums">{row.batches.toLocaleString('fa-IR')}</td>
                                                <td className="p-3 tabular-nums">{formatExactQuantity(row.plannedQuantity)}</td>
                                                <td className="p-3 tabular-nums">{formatExactQuantity(row.actualQuantity)}</td>
                                                <td className="p-3 tabular-nums">{formatExactQuantity(row.wasteQuantity)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {bakeryAnalytics.invalidBestBeforeDates > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {bakeryAnalytics.invalidBestBeforeDates.toLocaleString('fa-IR')} تاریخ بهترین زمان مصرف نامعتبر در سوابق قدیمی شناسایی شد.
                            </p>
                        )}
                    </section>
                ) : null}

                {woodMdfAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وضعیت سفارش‌های ساخت MDF</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش فقط وضعیت سفارش، تعداد ورق و کامل‌بودن مراجع مراحل ساخت را جمع‌بندی می‌کند؛ ابعاد پروژه، نام مشتری، نوع ورق، یادداشت مونتاژ و ارقام مالی نمایش داده نمی‌شوند.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل سفارش‌های ساخت" value={woodMdfAnalytics.totalJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="پیش‌نویس" value={woodMdfAnalytics.draftJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="اندازه‌گیری‌شده" value={woodMdfAnalytics.measuredJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={woodMdfAnalytics.plannedJobs} icon={<CalendarClock className="size-4" />} />
                            <Metric label="پیش‌فاکتور ثبت‌شده" value={woodMdfAnalytics.quotedJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تأییدشده" value={woodMdfAnalytics.approvedJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="در حال ساخت" value={woodMdfAnalytics.inProductionJobs} icon={<CalendarClock className="size-4" />} />
                            <Metric label="مونتاژشده" value={woodMdfAnalytics.assembledJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تحویل‌شده" value={woodMdfAnalytics.deliveredJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="مجموع ورق‌های ثبت‌شده" value={woodMdfAnalytics.totalSheets} icon={<ClipboardList className="size-4" />} />
                            <Metric label="فاقد مرجع پیش‌فاکتور" value={woodMdfAnalytics.missingQuotationReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع تأیید مشتری" value={woodMdfAnalytics.missingCustomerApprovalReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع حواله مواد" value={woodMdfAnalytics.missingMaterialIssueReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع کنترل کیفیت" value={woodMdfAnalytics.missingQualityCheckReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مدرک تحویل" value={woodMdfAnalytics.missingDeliveryEvidence} icon={<AlertCircle className="size-4" />} />
                        </div>
                    </section>
                ) : null}

                {medicalAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">گزارش نوبت‌های اداری مطب</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                این گزارش فقط برنامه‌ریزی و حضور اداری را شمارش می‌کند؛ هیچ شناسه بیمار، نام ارائه‌دهنده، نوع مراجعه یا داده بالینی در آن ذخیره یا نمایش داده نمی‌شود.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل نوبت‌های اداری" value={medicalAnalytics.totalAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={medicalAnalytics.scheduledAppointments} icon={<CalendarClock className="size-4" />} />
                            <Metric label="تأییدشده" value={medicalAnalytics.confirmedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="مراجعه ثبت‌شده" value={medicalAnalytics.checkedInAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="انجام‌شده" value={medicalAnalytics.completedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="عدم حضور" value={medicalAnalytics.noShowAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="لغوشده" value={medicalAnalytics.cancelledAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="موعد گذشته و باز" value={medicalAnalytics.overdueAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="نوبت در ۷ روز آینده" value={medicalAnalytics.upcoming7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="فاقد مرجع تأیید" value={medicalAnalytics.missingConfirmationReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع حضور اداری" value={medicalAnalytics.missingAttendanceReference} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {medicalAnalytics.invalidScheduleDates > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {medicalAnalytics.invalidScheduleDates.toLocaleString('fa-IR')} زمان نوبت نامعتبر در سوابق قدیمی شناسایی شد.
                            </p>
                        )}
                    </section>
                ) : null}

                {beautyAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">گزارش رزرو و بسته خدمات کلینیک</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش فقط وضعیت رزرو و شمار بسته‌ها و اعتبار را نشان می‌دهد؛ نام مراجعه‌کننده، خدمت، متخصص، اتاق، مرجع رضایت و اطلاعات مالی در خروجی نیست.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل رزروهای خدمت" value={beautyAnalytics.totalAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={beautyAnalytics.scheduledAppointments} icon={<CalendarClock className="size-4" />} />
                            <Metric label="تأییدشده" value={beautyAnalytics.confirmedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="مراجعه ثبت‌شده" value={beautyAnalytics.checkedInAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="در حال ارائه خدمت" value={beautyAnalytics.inServiceAppointments} icon={<CalendarClock className="size-4" />} />
                            <Metric label="تکمیل‌شده" value={beautyAnalytics.completedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="لغوشده" value={beautyAnalytics.cancelledAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="موعد گذشته و باز" value={beautyAnalytics.overdueAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="رزرو در ۷ روز آینده" value={beautyAnalytics.upcoming7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="فاقد مرجع رضایت" value={beautyAnalytics.missingConsentReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع تکمیل خدمت" value={beautyAnalytics.missingCompletionReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="کل بسته‌های خدمت" value={beautyAnalytics.totalPackages} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بسته فعال" value={beautyAnalytics.activePackages} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بسته متوقف" value={beautyAnalytics.pausedPackages} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بسته استفاده‌شده" value={beautyAnalytics.consumedPackages} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بسته منقضی" value={beautyAnalytics.expiredPackages} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بسته با اعتبار تا ۳۰ روز" value={beautyAnalytics.packagesExpiringWithin30Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بسته فعال بدون تاریخ اعتبار" value={beautyAnalytics.missingPackageExpiryDate} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {beautyAnalytics.invalidScheduleDates + beautyAnalytics.invalidPackageExpiryDates > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {(beautyAnalytics.invalidScheduleDates + beautyAnalytics.invalidPackageExpiryDates).toLocaleString('fa-IR')} تاریخ نامعتبر در سوابق قدیمی شناسایی شد.
                            </p>
                        )}
                    </section>
                ) : null}

                                {bakeryAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">عملکرد بچ‌های تولید نانوایی</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش فقط وضعیت بچ‌ها و مقدار برنامه‌ریزی‌شده، تولید واقعی و ضایعات همین شعبه را نشان می‌دهد؛ نام کالا، فرمول، تأمین‌کننده و مبلغ افشا نمی‌شود. مقادیر واحدهای متفاوت با هم جمع نمی‌شوند و این گزارش موجودی Store نیست.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل بچ‌ها" value={bakeryAnalytics.totalBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={bakeryAnalytics.plannedBatches} icon={<CalendarClock className="size-4" />} />
                            <Metric label="در حال آماده‌سازی" value={bakeryAnalytics.preparingBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تولیدشده" value={bakeryAnalytics.producedBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="در انتظار کنترل کیفیت" value={bakeryAnalytics.qualityHoldBatches} icon={<AlertCircle className="size-4" />} />
                            <Metric label="آزاد برای فروش" value={bakeryAnalytics.releasedBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="فروخته‌شده" value={bakeryAnalytics.soldBatches} icon={<ClipboardList className="size-4" />} />
                            <Metric label="لغوشده" value={bakeryAnalytics.cancelledBatches} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مقدار تولید واقعی" value={bakeryAnalytics.missingActualQuantity} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع کنترل کیفیت" value={bakeryAnalytics.missingQualityCheckReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد بهترین زمان مصرف" value={bakeryAnalytics.missingBestBefore} icon={<CalendarClock className="size-4" />} />
                            <Metric label="گذشته از بهترین زمان مصرف" value={bakeryAnalytics.expiredBatches} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بهترین زمان مصرف تا ۷ روز" value={bakeryAnalytics.expiresWithin7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بهترین زمان مصرف ۸ تا ۳۰ روز" value={bakeryAnalytics.expiresWithin8To30Days} icon={<CalendarClock className="size-4" />} />
                        </div>
                        {bakeryAnalytics.totalsByUnit.length > 0 ? (
                            <div className="overflow-x-auto rounded-xl border">
                                <table className="w-full min-w-[38rem] text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/40 text-right text-muted-foreground">
                                            <th className="px-3 py-2">واحد</th>
                                            <th className="px-3 py-2">تعداد بچ</th>
                                            <th className="px-3 py-2">مقدار برنامه</th>
                                            <th className="px-3 py-2">تولید واقعی</th>
                                            <th className="px-3 py-2">ضایعات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {bakeryAnalytics.totalsByUnit.map((row) => (
                                            <tr key={row.unit} className="border-b last:border-0">
                                                <td className="px-3 py-2 font-medium">{row.unit}</td>
                                                <td className="px-3 py-2 tabular-nums">{row.batches.toLocaleString('fa-IR')}</td>
                                                <td className="px-3 py-2 tabular-nums">{formatExactQuantity(row.plannedQuantity)}</td>
                                                <td className="px-3 py-2 tabular-nums">{formatExactQuantity(row.actualQuantity)}</td>
                                                <td className="px-3 py-2 tabular-nums">{formatExactQuantity(row.wasteQuantity)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">هنوز مقدار معتبری برای جمع‌بندی بچ‌های تولید ثبت نشده است.</p>
                        )}
                        {bakeryAnalytics.invalidBestBeforeDates > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {bakeryAnalytics.invalidBestBeforeDates.toLocaleString('fa-IR')} تاریخ بهترین زمان مصرف نامعتبر در سوابق قدیمی نادیده گرفته شده است.
                            </p>
                        )}
                    </section>
                ) : null}

                {woodMdfAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وضعیت سفارش‌های ساخت MDF و چوب</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش به‌صورت تجمیعی و فقط برای همین شعبه است؛ نام مشتری، ابعاد فنی قطعه، مرجع خام، مبلغ و اطلاعات دستگاه نمایش داده نمی‌شود. تعداد ورق‌ها از مقدار ثبت‌شده می‌آید و به واحد دیگری تبدیل نمی‌شود.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل سفارش‌های ساخت" value={woodMdfAnalytics.totalJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="پیش‌نویس" value={woodMdfAnalytics.draftJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="اندازه‌گیری‌شده" value={woodMdfAnalytics.measuredJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={woodMdfAnalytics.plannedJobs} icon={<CalendarClock className="size-4" />} />
                            <Metric label="پیش‌فاکتور ثبت‌شده" value={woodMdfAnalytics.quotedJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تأییدشده" value={woodMdfAnalytics.approvedJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="در حال ساخت" value={woodMdfAnalytics.inProductionJobs} icon={<CalendarClock className="size-4" />} />
                            <Metric label="مونتاژشده" value={woodMdfAnalytics.assembledJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تحویل‌شده" value={woodMdfAnalytics.deliveredJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="لغوشده" value={woodMdfAnalytics.cancelledJobs} icon={<AlertCircle className="size-4" />} />
                            <Metric label="مجموع ورق ثبت‌شده" value={woodMdfAnalytics.totalSheets} icon={<ClipboardList className="size-4" />} />
                            <Metric label="فاقد مرجع پیش‌فاکتور" value={woodMdfAnalytics.missingQuotationReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع تأیید مشتری" value={woodMdfAnalytics.missingCustomerApprovalReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع حواله مواد" value={woodMdfAnalytics.missingMaterialIssueReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع کنترل کیفیت" value={woodMdfAnalytics.missingQualityCheckReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مدرک تحویل" value={woodMdfAnalytics.missingDeliveryEvidence} icon={<AlertCircle className="size-4" />} />
                        </div>
                    </section>
                ) : null}

                {medicalAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">گزارش نوبت‌های اداری مطب</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                این بخش فقط وضعیت اداری نوبت‌ها و مراجع تأیید و حضور را در همین شعبه شمارش می‌کند. نام، تماس، تشخیص، شرح بالینی، نسخه یا پرونده پزشکی در این گزارش وجود ندارد و جایگزین سامانه بالینی نیست.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل نوبت‌های اداری" value={medicalAnalytics.totalAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={medicalAnalytics.scheduledAppointments} icon={<CalendarClock className="size-4" />} />
                            <Metric label="تأییدشده" value={medicalAnalytics.confirmedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="مراجعه ثبت‌شده" value={medicalAnalytics.checkedInAppointments} icon={<CalendarClock className="size-4" />} />
                            <Metric label="انجام‌شده" value={medicalAnalytics.completedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="عدم حضور" value={medicalAnalytics.noShowAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="لغوشده" value={medicalAnalytics.cancelledAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="موعد گذشته و باز" value={medicalAnalytics.overdueAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="نوبت در ۷ روز آینده" value={medicalAnalytics.upcoming7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="فاقد مرجع تأیید" value={medicalAnalytics.missingConfirmationReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع حضور اداری" value={medicalAnalytics.missingAttendanceReference} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {medicalAnalytics.invalidScheduleDates > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {medicalAnalytics.invalidScheduleDates.toLocaleString('fa-IR')} زمان نوبت نامعتبر در سوابق قدیمی شناسایی شد.
                            </p>
                        )}
                    </section>
                ) : null}

                {beautyAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وضعیت رزرو خدمات و بسته‌های زیبایی</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش به‌صورت اداری و فقط برای همین شعبه است؛ نام مشتری، نوع مداخله، توضیحات درمانی، متن رضایت، اطلاعات حساس، مبلغ و جزئیات پرونده در آن خوانده یا نمایش داده نمی‌شود. فقط وضعیت رزرو و وجود مرجع‌های لازم شمارش می‌شود.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل رزروهای خدمت" value={beautyAnalytics.totalAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="برنامه‌ریزی‌شده" value={beautyAnalytics.scheduledAppointments} icon={<CalendarClock className="size-4" />} />
                            <Metric label="تأییدشده" value={beautyAnalytics.confirmedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="مراجعه ثبت‌شده" value={beautyAnalytics.checkedInAppointments} icon={<CalendarClock className="size-4" />} />
                            <Metric label="در حال خدمت" value={beautyAnalytics.inServiceAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تکمیل‌شده" value={beautyAnalytics.completedAppointments} icon={<ClipboardList className="size-4" />} />
                            <Metric label="لغوشده" value={beautyAnalytics.cancelledAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="موعد گذشته و باز" value={beautyAnalytics.overdueAppointments} icon={<AlertCircle className="size-4" />} />
                            <Metric label="رزرو در ۷ روز آینده" value={beautyAnalytics.upcoming7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="فاقد مرجع رضایت در مرحله خدمت" value={beautyAnalytics.missingConsentReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع تکمیل خدمت" value={beautyAnalytics.missingCompletionReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="کل بسته‌های خدمت" value={beautyAnalytics.totalPackages} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بسته فعال" value={beautyAnalytics.activePackages} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بسته متوقف" value={beautyAnalytics.pausedPackages} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بسته استفاده‌شده" value={beautyAnalytics.consumedPackages} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بسته منقضی" value={beautyAnalytics.expiredPackages} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بسته با اعتبار تا ۳۰ روز" value={beautyAnalytics.packagesExpiringWithin30Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بسته فعال بدون تاریخ اعتبار" value={beautyAnalytics.missingPackageExpiryDate} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {(beautyAnalytics.invalidScheduleDates > 0 || beautyAnalytics.invalidPackageExpiryDates > 0) && (
                            <p className="text-xs text-destructive" role="status">
                                سوابق زمان‌بندی یا اعتبار نامعتبر: {beautyAnalytics.invalidScheduleDates.toLocaleString('fa-IR')} زمان رزرو و {beautyAnalytics.invalidPackageExpiryDates.toLocaleString('fa-IR')} تاریخ اعتبار بسته.
                            </p>
                        )}
                    </section>
                ) : null}

{insuranceAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وضعیت اداری نمایندگی بیمه</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش به‌صورت تجمیعی و فقط برای همین شعبه است؛ مبلغ حق بیمه و کارمزد، شناسه بیمه‌نامه و خسارت، نام بیمه‌گر و جزئیات پرونده در آن نمایش داده نمی‌شود. این اعداد وضعیت اداری هستند و تصمیم پوشش یا پرداخت خسارت محسوب نمی‌شوند.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل بیمه‌نامه‌ها" value={insuranceAnalytics.totalPolicies} icon={<ClipboardList className="size-4" />} />
                            <Metric label="بیمه‌نامه فعال" value={insuranceAnalytics.activePolicies} icon={<ClipboardList className="size-4" />} />
                            <Metric label="در انتظار تمدید" value={insuranceAnalytics.renewalDuePolicies} icon={<CalendarClock className="size-4" />} />
                            <Metric label="منقضی در وضعیت ثبت‌شده" value={insuranceAnalytics.expiredPolicies} icon={<AlertCircle className="size-4" />} />
                            <Metric label="پایان اعتبار تا ۳۰ روز" value={insuranceAnalytics.expiringWithin30Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="گذشته از تاریخ اعتبار" value={insuranceAnalytics.pastExpiryDate} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بدون مرجع بیمه‌نامه" value={insuranceAnalytics.missingPolicyReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بدون مرجع پیشنهاد بیمه‌گر" value={insuranceAnalytics.missingInsurerQuoteReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="کل پرونده‌های خسارت" value={insuranceAnalytics.totalClaims} icon={<ClipboardList className="size-4" />} />
                            <Metric label="پرونده‌های خسارت باز" value={insuranceAnalytics.openClaims} icon={<AlertCircle className="size-4" />} />
                            <Metric label="ارسال‌شده به بیمه‌گر" value={insuranceAnalytics.submittedClaims} icon={<ClipboardList className="size-4" />} />
                            <Metric label="در حال بررسی بیمه‌گر" value={insuranceAnalytics.underReviewClaims} icon={<CalendarClock className="size-4" />} />
                            <Metric label="نتیجه ثبت‌شده" value={insuranceAnalytics.decisionRecordedClaims} icon={<ClipboardList className="size-4" />} />
                            <Metric label="فاقد مدرک در مرحله ارسال یا بعد" value={insuranceAnalytics.missingDocumentationReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع پرونده بیمه‌گر" value={insuranceAnalytics.missingInsurerCaseReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع تصمیم بیمه‌گر" value={insuranceAnalytics.missingInsurerDecisionReference} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {insuranceAnalytics.invalidPolicyDates > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {insuranceAnalytics.invalidPolicyDates.toLocaleString('fa-IR')} تاریخ اعتبار نامعتبر در سوابق قدیمی شناسایی شد.
                            </p>
                        )}
                    </section>
                ) : null}

                {sportsAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وضعیت عملیاتی مجموعه ورزشی</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش فقط شمار عضویت‌ها، رزروها و حضورهای همین شعبه را نشان می‌دهد؛ شناسه اعضا، نام مربیان و محل رزرو از خروجی تجمیعی حذف شده‌اند. این گزارش ثبت مالی عضویت یا حقوق مربیان انجام نمی‌دهد.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل عضویت‌ها" value={sportsAnalytics.totalMemberships} icon={<ClipboardList className="size-4" />} />
                            <Metric label="عضویت فعال" value={sportsAnalytics.activeMemberships} icon={<ClipboardList className="size-4" />} />
                            <Metric label="عضویت متوقف" value={sportsAnalytics.suspendedMemberships} icon={<AlertCircle className="size-4" />} />
                            <Metric label="عضویت منقضی" value={sportsAnalytics.expiredMemberships} icon={<AlertCircle className="size-4" />} />
                            <Metric label="پایان عضویت تا ۳۰ روز" value={sportsAnalytics.expiringWithin30Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="عضویت فعال بدون شناسه" value={sportsAnalytics.missingMemberReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="کل رزروها" value={sportsAnalytics.totalBookings} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تأییدشده" value={sportsAnalytics.confirmedBookings} icon={<ClipboardList className="size-4" />} />
                            <Metric label="حضور ثبت‌شده در رزرو" value={sportsAnalytics.checkedInBookings} icon={<CalendarClock className="size-4" />} />
                            <Metric label="تکمیل‌شده" value={sportsAnalytics.completedBookings} icon={<ClipboardList className="size-4" />} />
                            <Metric label="لغوشده" value={sportsAnalytics.cancelledBookings} icon={<AlertCircle className="size-4" />} />
                            <Metric label="رزرو عقب‌افتاده" value={sportsAnalytics.overdueBookings} icon={<AlertCircle className="size-4" />} />
                            <Metric label="رزرو تا ۷ روز آینده" value={sportsAnalytics.upcoming7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="رزرو بدون مرجع حضور" value={sportsAnalytics.missingAttendanceReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="کل ثبت‌های حضور" value={sportsAnalytics.totalAttendanceEntries} icon={<ClipboardList className="size-4" />} />
                            <Metric label="حاضر" value={sportsAnalytics.presentEntries} icon={<ClipboardList className="size-4" />} />
                            <Metric label="با تأخیر" value={sportsAnalytics.lateEntries} icon={<CalendarClock className="size-4" />} />
                        </div>
                    </section>
                ) : null}

                {autoServiceAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وضعیت عملیاتی مرکز خدمات خودرو</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش به‌صورت تجمیعی و فقط برای همین شعبه است؛ پلاک، مدل خودرو، شرح درخواست، نام مسئول، مرجع‌های خام و اطلاعات مالی در این خروجی خوانده یا نمایش داده نمی‌شوند.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل سفارش‌های سرویس" value={autoServiceAnalytics.totalOrders} icon={<ClipboardList className="size-4" />} />
                            <Metric label="سفارش‌های باز" value={autoServiceAnalytics.openOrders} icon={<AlertCircle className="size-4" />} />
                            <Metric label="در حال خدمت" value={autoServiceAnalytics.inService} icon={<ClipboardList className="size-4" />} />
                            <Metric label="کنترل کیفیت" value={autoServiceAnalytics.qualityCheck} icon={<CalendarClock className="size-4" />} />
                            <Metric label="آماده تحویل" value={autoServiceAnalytics.readyForDelivery} icon={<CalendarClock className="size-4" />} />
                            <Metric label="تحویل‌شده" value={autoServiceAnalytics.deliveredOrders} icon={<ClipboardList className="size-4" />} />
                            <Metric label="فاقد مدرک بازبینی" value={autoServiceAnalytics.missingInspectionEvidence} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع برآورد" value={autoServiceAnalytics.missingEstimateReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع تأیید مشتری" value={autoServiceAnalytics.missingCustomerApprovalReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مسئول فنی" value={autoServiceAnalytics.missingTechnicianReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مرجع کنترل کیفیت" value={autoServiceAnalytics.missingQualityCheckReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="فاقد مدرک تحویل" value={autoServiceAnalytics.missingDeliveryEvidence} icon={<AlertCircle className="size-4" />} />
                            <Metric label="موعد تحویل گذشته" value={autoServiceAnalytics.overduePromisedOrders} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بدون تاریخ وعده تحویل" value={autoServiceAnalytics.missingPromisedDate} icon={<CalendarClock className="size-4" />} />
                        </div>
                        {autoServiceAnalytics.invalidPromisedDate > 0 && (
                            <p className="text-xs text-destructive" role="status">
                                {autoServiceAnalytics.invalidPromisedDate.toLocaleString('fa-IR')} تاریخ وعده تحویل نامعتبر در سوابق قدیمی شناسایی شد.
                            </p>
                        )}
                    </section>
                ) : null}

                {afterSalesAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وضعیت عملیاتی خدمات پس از فروش</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش فقط شمار پرونده‌ها و کامل‌بودن مراجع را در همین شعبه نشان می‌دهد؛ نام مشتری، شماره تماس، سریال کالا، شناسه تأمین‌کننده و متن درخواست در گزارش تجمیعی خوانده یا نمایش داده نمی‌شود. مرجع RMA به‌تنهایی اثبات‌کننده ضمانت یا پذیرش ارائه‌دهنده نیست.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            <Metric label="کل درخواست‌ها" value={afterSalesAnalytics.totalCases} icon={<ClipboardList className="size-4" />} />
                            <Metric label="پرونده‌های باز" value={afterSalesAnalytics.openCases} icon={<AlertCircle className="size-4" />} />
                            <Metric label="در انتظار قطعه" value={afterSalesAnalytics.awaitingParts} icon={<CalendarClock className="size-4" />} />
                            <Metric label="در حال خدمت" value={afterSalesAnalytics.inService} icon={<ClipboardList className="size-4" />} />
                            <Metric label="آماده تحویل" value={afterSalesAnalytics.readyForDelivery} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بدون مرجع ضمانت در پرونده باز" value={afterSalesAnalytics.missingWarrantyReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="بدون مرجع خرید در پرونده باز" value={afterSalesAnalytics.missingPurchaseReference} icon={<AlertCircle className="size-4" />} />
                            <Metric label="پرونده‌های تعویض باز" value={afterSalesAnalytics.replacementCases} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تعویض بدون مرجع RMA" value={afterSalesAnalytics.replacementMissingRmaReference} icon={<AlertCircle className="size-4" />} />
                        </div>
                    </section>
                ) : null}

                {printAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">عملکرد سفارش‌های چاپ</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                آمار فقط از سفارش‌های همین شعبه محاسبه شده است؛ تعداد صفحات چاپ‌شده از ضرب تعداد صفحه در نسخه به دست می‌آید و داده مالی یا صورتحساب محسوب نمی‌شود.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل سفارش‌ها" value={printAnalytics.totalJobs} icon={<ClipboardList className="size-4" />} />
                            <Metric label="عقب‌افتاده" value={printAnalytics.overdueJobs} icon={<AlertCircle className="size-4" />} />
                            <Metric label="موعد تا ۷ روز آینده" value={printAnalytics.dueWithin7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بدون تاریخ تحویل" value={printAnalytics.missingPromisedDate} icon={<CalendarClock className="size-4" />} />
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="rounded-xl border p-4">
                                <p className="text-sm text-muted-foreground">مجموع نسخه‌ها</p>
                                <p className="mt-2 text-2xl font-semibold tabular-nums">
                                    {printAnalytics.copiesTotal.toLocaleString('fa-IR')}
                                </p>
                            </div>
                            <div className="rounded-xl border p-4">
                                <p className="text-sm text-muted-foreground">برآورد تعداد صفحات چاپی</p>
                                <p className="mt-2 text-2xl font-semibold tabular-nums">
                                    {printAnalytics.pageImpressionsTotal.toLocaleString('fa-IR')}
                                </p>
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <h3 className="mb-2 text-sm font-semibold">تفکیک نوع چاپ</h3>
                            <table className="w-full min-w-[28rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right text-muted-foreground">
                                        <th className="py-2">نوع چاپ</th>
                                        <th className="py-2">سفارش</th>
                                        <th className="py-2">نسخه</th>
                                        <th className="py-2">صفحه چاپی</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {Object.entries(printAnalytics.byColorMode).map(([mode, row]) => (
                                        <tr key={mode} className="border-b last:border-0">
                                            <td className="py-3 font-medium">
                                                {mode === 'mono' ? 'سیاه‌وسفید' : mode === 'color' ? 'رنگی' : 'نامشخص'}
                                            </td>
                                            <td className="py-3 tabular-nums">{row.jobs.toLocaleString('fa-IR')}</td>
                                            <td className="py-3 tabular-nums">{row.copies.toLocaleString('fa-IR')}</td>
                                            <td className="py-3 tabular-nums">{row.pageImpressions.toLocaleString('fa-IR')}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {(printAnalytics.invalidPromisedDate > 0 || printAnalytics.missingPageCount > 0 || printAnalytics.invalidNumericCount > 0) && (
                            <p className="text-xs text-destructive" role="status">
                                سوابق ناقص یا نامعتبر: {printAnalytics.invalidPromisedDate.toLocaleString('fa-IR')} تاریخ موعد نامعتبر، {printAnalytics.missingPageCount.toLocaleString('fa-IR')} تعداد صفحه ثبت‌نشده و {printAnalytics.invalidNumericCount.toLocaleString('fa-IR')} مقدار عددی نامعتبر.
                            </p>
                        )}
                    </section>
                ) : null}

                {foodRetailAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">سلامت محموله‌ها و عملکرد بچ تولید</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                آمار فقط از پرونده‌های همین شعبه محاسبه شده است؛ این اعداد گزارش عملیاتی‌اند و موجودی قابل فروش یا سند مالی ایجاد نمی‌کنند.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل محموله‌ها" value={foodRetailAnalytics.lotExpiry.totalLots} icon={<ClipboardList className="size-4" />} />
                            <Metric label="منقضی‌شده" value={foodRetailAnalytics.lotExpiry.expired} icon={<AlertCircle className="size-4" />} />
                            <Metric label="انقضا تا ۷ روز آینده" value={foodRetailAnalytics.lotExpiry.expiresWithin7Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="انقضا طی ۸ تا ۳۰ روز" value={foodRetailAnalytics.lotExpiry.expiresWithin8To30Days} icon={<CalendarClock className="size-4" />} />
                            <Metric label="بدون تاریخ انقضا" value={foodRetailAnalytics.lotExpiry.missingExpiry} icon={<AlertCircle className="size-4" />} />
                            <Metric label="توقف کنترل کیفیت" value={foodRetailAnalytics.lotExpiry.qualityHold} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تاریخ نامعتبر" value={foodRetailAnalytics.lotExpiry.invalidExpiry} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {foodRetailAnalytics.batchTotals.length > 0 ? (
                            <div className="overflow-x-auto">
                                <h3 className="mb-2 text-sm font-semibold">جمع بچ‌های تولید به تفکیک واحد</h3>
                                <table className="w-full min-w-[36rem] text-sm">
                                    <thead>
                                        <tr className="border-b text-right text-muted-foreground">
                                            <th className="py-2">واحد</th>
                                            <th className="py-2">تعداد بچ</th>
                                            <th className="py-2">برنامه‌ریزی‌شده</th>
                                            <th className="py-2">تولید واقعی</th>
                                            <th className="py-2">پرت ثبت‌شده</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {foodRetailAnalytics.batchTotals.map((row) => (
                                            <tr key={row.unit} className="border-b last:border-0">
                                                <td className="py-3 font-medium">{row.unit}</td>
                                                <td className="py-3 tabular-nums">{row.records.toLocaleString('fa-IR')}</td>
                                                <td className="py-3 tabular-nums">{formatExactQuantity(row.plannedQuantity)}</td>
                                                <td className="py-3 tabular-nums">{formatExactQuantity(row.actualQuantity)}</td>
                                                <td className="py-3 tabular-nums">{formatExactQuantity(row.wasteQuantity)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : null}
                        {foodRetailAnalytics.invalidBatchCount > 0 ? (
                            <p className="text-xs text-destructive" role="status">
                                {foodRetailAnalytics.invalidBatchCount.toLocaleString('fa-IR')} بچ به دلیل داده عددی نامعتبر از جمع مقادیر کنار گذاشته شده است.
                            </p>
                        ) : null}
                    </section>
                ) : null}

                {recyclingAnalytics ? (
                    <section className="space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                        <div>
                            <h2 className="font-semibold">وزن و تکمیل مدارک محموله‌های بازیافت</h2>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                گزارش فقط از پرونده‌های همین شعبه و وزن خالص ثبت‌شده محاسبه می‌شود؛ تن و کیلوگرم جدا می‌مانند و هیچ نرخ، مبلغ، شناسه تأمین‌کننده یا سند مالی نمایش داده نمی‌شود.
                            </p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric label="کل محموله‌ها" value={recyclingAnalytics.totalLots} icon={<ClipboardList className="size-4" />} />
                            <Metric label="وزن‌کشی ثبت‌شده" value={recyclingAnalytics.weighedLots} icon={<ClipboardList className="size-4" />} />
                            <Metric label="درجه‌بندی‌شده" value={recyclingAnalytics.gradedLots} icon={<ClipboardList className="size-4" />} />
                            <Metric label="قیمت توافق‌شده" value={recyclingAnalytics.pricedLots} icon={<ClipboardList className="size-4" />} />
                            <Metric label="تسویه ثبت‌شده" value={recyclingAnalytics.settledLots} icon={<ClipboardList className="size-4" />} />
                            <Metric label="مرجع تأمین ناقص" value={recyclingAnalytics.sourceReferenceMissing} icon={<AlertCircle className="size-4" />} />
                            <Metric label="قبض باسکول ناقص" value={recyclingAnalytics.weighTicketReferenceMissing} icon={<AlertCircle className="size-4" />} />
                            <Metric label="درجه کیفیت ناقص" value={recyclingAnalytics.qualityGradeMissing} icon={<AlertCircle className="size-4" />} />
                            <Metric label="مدرک تسویه ناقص" value={recyclingAnalytics.settlementEvidenceMissing} icon={<AlertCircle className="size-4" />} />
                            <Metric label="وزن نامعتبر" value={recyclingAnalytics.invalidWeightRecords} icon={<AlertCircle className="size-4" />} />
                        </div>
                        {recyclingAnalytics.weightTotals.length > 0 ? (
                            <div className="overflow-x-auto">
                                <h3 className="mb-2 text-sm font-semibold">وزن ثبت‌شده به تفکیک گروه و واحد</h3>
                                <table className="w-full min-w-[34rem] text-sm">
                                    <thead>
                                        <tr className="border-b text-right text-muted-foreground">
                                            <th className="py-2">گروه ماده</th>
                                            <th className="py-2">واحد</th>
                                            <th className="py-2">تعداد محموله</th>
                                            <th className="py-2">وزن خالص ثبت‌شده</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {recyclingAnalytics.weightTotals.map((row) => (
                                            <tr key={row.materialGroup + ':' + row.unit} className="border-b last:border-0">
                                                <td className="py-3 font-medium">{row.materialGroupLabel}</td>
                                                <td className="py-3">{row.unit === 'kg' ? 'کیلوگرم' : 'تن'}</td>
                                                <td className="py-3 tabular-nums">{row.records.toLocaleString('fa-IR')}</td>
                                                <td className="py-3 tabular-nums">{formatExactQuantity(row.totalWeight)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                هنوز وزن معتبر و واحد مشخصی برای جمع‌بندی ثبت نشده است.
                            </p>
                        )}
                        <div className="flex flex-wrap gap-2 text-xs text-muted-foreground">
                            {Object.entries(recyclingAnalytics.qualityGradeCounts).map(([grade, count]) => (
                                <span key={grade} className="rounded-lg bg-muted px-2 py-1">
                                    {grade === 'unspecified' ? 'بدون درجه' : 'درجه ' + grade}: {count.toLocaleString('fa-IR')}
                                </span>
                            ))}
                        </div>
                        {recyclingAnalytics.rejectedLots > 0 ? (
                            <p className="text-xs text-muted-foreground">
                                محموله‌های ردشده: {recyclingAnalytics.rejectedLots.toLocaleString('fa-IR')}
                            </p>
                        ) : null}
                    </section>
                ) : null}

                <section className="grid gap-4 xl:grid-cols-2">
                    <div className="rounded-2xl border bg-card p-4 sm:p-5">
                        <div className="flex items-center gap-2">
                            <TrendingUp className="size-4 text-muted-foreground" />
                            <h2 className="font-semibold">روند ثبت پرونده · ۳۰ روز</h2>
                        </div>
                        <div className="mt-4 flex h-36 items-end gap-1">
                            {dailyTrend.map((point) => (
                                <div key={point.date} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1" title={point.date + ': ' + point.count}>
                                    <div
                                        className="w-full max-w-5 rounded-t bg-primary/70"
                                        style={{ height: Math.max(2, trendMaximum > 0 ? (point.count / trendMaximum) * 100 : 2) + '%' }}
                                    />
                                </div>
                            ))}
                        </div>
                        <div className="mt-2 flex justify-between text-[10px] text-muted-foreground">
                            <span>{dailyTrend[0]?.date ?? '—'}</span>
                            <span>{dailyTrend[dailyTrend.length - 1]?.date ?? '—'}</span>
                        </div>
                    </div>

                    <div className="rounded-2xl border bg-card p-4 sm:p-5">
                        <h2 className="font-semibold">توزیع پرونده‌ها بر اساس نوع</h2>
                        {summary.recordTypes.length === 0 ? (
                            <p className="mt-3 text-sm text-muted-foreground">پرونده‌ای ثبت نشده است.</p>
                        ) : (
                            <div className="mt-3 space-y-3">
                                {summary.recordTypes.map((record) => (
                                    <div key={record.key}>
                                        <div className="mb-1 flex justify-between gap-2 text-sm">
                                            <span>{record.label}</span><strong className="tabular-nums">{record.count.toLocaleString('fa-IR')}</strong>
                                        </div>
                                        <div className="h-2 overflow-hidden rounded-full bg-muted">
                                            <div className="h-full rounded-full bg-primary/70" style={{ width: (summary.total ? record.count / summary.total * 100 : 0) + '%' }} />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-4 sm:p-5">
                    <h2 className="font-semibold">توزیع وضعیت در هر نوع پرونده</h2>
                    {Object.keys(summary.statuses).length === 0 ? (
                        <p className="mt-3 text-sm text-muted-foreground">داده‌ای برای نمایش وجود ندارد.</p>
                    ) : (
                        <div className="mt-3 overflow-x-auto">
                            <table className="w-full min-w-[32rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right text-muted-foreground">
                                        <th className="py-2">نوع پرونده</th>
                                        <th className="py-2">وضعیت‌ها</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {Object.entries(summary.statuses).map(([recordType, counts]) => (
                                        <tr key={recordType} className="border-b last:border-0">
                                            <td className="py-3 font-medium">{summary.recordTypes.find((record) => record.key === recordType)?.label ?? recordType}</td>
                                            <td className="py-3">
                                                <div className="flex flex-wrap gap-2">
                                                    {Object.entries(counts).map(([status, count]) => (
                                                        <span key={status} className="rounded-lg bg-muted px-2 py-1 text-xs">
                                                            {statusLabels[status] ?? status}: {count.toLocaleString('fa-IR')}
                                                        </span>
                                                    ))}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {summary.quantityTotals.length > 0 ? (
                    <section className="rounded-2xl border bg-card p-4 sm:p-5">
                        <h2 className="font-semibold">جمع مقادیر عملیاتی به تفکیک نوع و واحد</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            این جمع فقط از فیلدهای صریح مقدار و واحد محاسبه می‌شود؛ مبالغ مالی و جزئیات آزاد در آن دخالت ندارند.
                        </p>
                        <div className="mt-3 overflow-x-auto">
                            <table className="w-full min-w-[32rem] text-sm">
                                <thead>
                                    <tr className="border-b text-right text-muted-foreground">
                                        <th className="py-2">نوع پرونده</th>
                                        <th className="py-2">مجموع مقدار</th>
                                        <th className="py-2">واحد</th>
                                        <th className="py-2">تعداد پرونده</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {summary.quantityTotals.map((row) => (
                                        <tr key={row.recordType + ':' + row.unit} className="border-b last:border-0">
                                            <td className="py-3 font-medium">{row.recordTypeLabel}</td>
                                            <td className="py-3 tabular-nums">{formatExactQuantity(row.totalQuantity)}</td>
                                            <td className="py-3">{row.unit}</td>
                                            <td className="py-3 tabular-nums">{row.records.toLocaleString('fa-IR')}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ) : null}

                <section className="grid gap-4 xl:grid-cols-2">
                    <ItemList title="سررسیدهای گذشته" items={overdueItems} dateKey="dueOn" />
                    <ItemList title="برنامه هفته آینده" items={upcomingItems} dateKey="scheduledAt" />
                </section>
                <p className="rounded-xl border border-dashed p-3 text-xs leading-6 text-muted-foreground">
                    این گزارش فقط شمارش‌ها و وضعیت‌های عملیاتی همین شعبه را نشان می‌دهد. اطلاعات تماس مشتری، جزئیات آزاد پرونده و مبالغ مالی در این خروجی درج نمی‌شوند.
                </p>
            </main>
        </>
    );
}
