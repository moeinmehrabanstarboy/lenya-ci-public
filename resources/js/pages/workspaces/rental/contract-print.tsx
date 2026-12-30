import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { formatCurrencyAmount } from '@/lib/finance';

type Contract = {
    id: number;
    contractNumber: string;
    assetCode: string | null;
    assetName: string | null;
    customerName: string;
    customerPhone: string | null;
    customerEmail: string | null;
    startDate: string;
    expectedReturnDate: string;
    returnedAt: string | null;
    status: 'active' | 'returned';
    handoverCondition: string | null;
    handoverNotes: string | null;
    returnCondition: string | null;
    returnNotes: string | null;
    rentalDays: number;
    lateDays: number;
    currency: string;
    dailyRate: string | null;
    lateFeePerDay: string | null;
    depositReceived: string | null;
    depositRefundable: string | null;
    depositApplied: string | null;
    rentAmount: string | null;
    lateFeeAmount: string | null;
    damageFeeAmount: string | null;
    totalCharge: string | null;
    receivedAmount: string | null;
    outstandingAmount: string | null;
};

type Props = {
    workspace: { id: number; name: string };
    branch: { id: number; name: string };
    contract: Contract;
    canManage: boolean;
    canViewFinance: boolean;
};

function conditionLabel(value: string | null): string {
    if (value === 'good') return 'سالم';
    if (value === 'fair') return 'کارکرده';
    if (value === 'damaged') return 'آسیب‌دیده';
    if (value === 'maintenance') return 'نیازمند تعمیر';
    return 'ثبت نشده';
}

function Detail({
    label,
    value,
}: {
    label: string;
    value: string | number | null;
}) {
    return (
        <div className="min-w-0 border-b py-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 text-sm font-medium break-words">
                {value ?? '—'}
            </p>
        </div>
    );
}

export default function RentalContractPrint({
    workspace,
    branch,
    contract,
    canManage,
    canViewFinance,
}: Props) {
    return (
        <>
            <Head title={`قرارداد اجاره ${contract.contractNumber}`} />
            <main
                dir="rtl"
                className="mx-auto max-w-4xl space-y-6 p-5 text-foreground sm:p-8 print:max-w-none print:p-0"
            >
                <header className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Lenya · ${workspace.name} · ${branch.name}
                        </p>
                        <h1 className="mt-1 text-xl font-bold">
                            نسخه قابل چاپ قرارداد اجاره
                        </h1>
                    </div>
                    <Button type="button" onClick={() => window.print()}>
                        <Printer className="ml-2 size-4" />
                        چاپ / ذخیره PDF
                    </Button>
                </header>

                <article className="space-y-6 rounded-2xl border bg-card p-6 shadow-sm print:rounded-none print:border-0 print:p-0 print:shadow-none">
                    <div className="flex flex-wrap items-start justify-between gap-4 border-b pb-5">
                        <div>
                            <p className="text-xs text-muted-foreground">
                                {workspace.name} · {branch.name}
                            </p>
                            <h1 className="mt-2 text-2xl font-bold">
                                قرارداد اجاره کالا
                            </h1>
                            <p className="mt-2 text-sm" dir="ltr">
                                #{contract.contractNumber}
                            </p>
                        </div>
                        <div className="text-left text-sm">
                            <p className="text-muted-foreground">وضعیت</p>
                            <p className="mt-1 font-semibold">
                                {contract.status === 'active'
                                    ? 'فعال'
                                    : 'بازگشت‌شده'}
                            </p>
                        </div>
                    </div>

                    <section>
                        <h2 className="font-semibold">مشخصات مشتری و دارایی</h2>
                        <div className="mt-2 grid gap-x-6 sm:grid-cols-2">
                            <Detail
                                label="نام مشتری"
                                value={contract.customerName}
                            />
                            <Detail
                                label="کد دارایی"
                                value={contract.assetCode}
                            />
                            <Detail
                                label="نام دارایی"
                                value={contract.assetName}
                            />
                            {canManage && (
                                <Detail
                                    label="تلفن مشتری"
                                    value={contract.customerPhone}
                                />
                            )}
                            {canManage && (
                                <Detail
                                    label="ایمیل مشتری"
                                    value={contract.customerEmail}
                                />
                            )}
                        </div>
                    </section>

                    <section>
                        <h2 className="font-semibold">مدت و تحویل</h2>
                        <div className="mt-2 grid gap-x-6 sm:grid-cols-2">
                            <Detail
                                label="تاریخ شروع"
                                value={contract.startDate}
                            />
                            <Detail
                                label="تاریخ بازگشت برنامه‌ریزی‌شده"
                                value={contract.expectedReturnDate}
                            />
                            <Detail
                                label="روزهای اجاره"
                                value={contract.rentalDays}
                            />
                            <Detail
                                label="وضعیت هنگام تحویل"
                                value={conditionLabel(
                                    contract.handoverCondition,
                                )}
                            />
                            {contract.returnedAt && (
                                <Detail
                                    label="تاریخ بازگشت واقعی"
                                    value={contract.returnedAt}
                                />
                            )}
                            {contract.returnCondition && (
                                <Detail
                                    label="وضعیت هنگام بازگشت"
                                    value={conditionLabel(
                                        contract.returnCondition,
                                    )}
                                />
                            )}
                            {contract.lateDays > 0 && (
                                <Detail
                                    label="روزهای تأخیر"
                                    value={contract.lateDays}
                                />
                            )}
                        </div>
                        {canManage &&
                            (contract.handoverNotes ||
                                contract.returnNotes) && (
                                <div className="mt-3 space-y-2 rounded-lg bg-muted/30 p-3 text-sm">
                                    {contract.handoverNotes && (
                                        <p>
                                            <strong>یادداشت تحویل:</strong>{' '}
                                            {contract.handoverNotes}
                                        </p>
                                    )}
                                    {contract.returnNotes && (
                                        <p>
                                            <strong>یادداشت بازگشت:</strong>{' '}
                                            {contract.returnNotes}
                                        </p>
                                    )}
                                </div>
                            )}
                    </section>

                    {canViewFinance && (
                        <section>
                            <h2 className="font-semibold">خلاصه مالی</h2>
                            <div className="mt-2 grid gap-x-6 sm:grid-cols-2">
                                <Detail
                                    label="نرخ روزانه"
                                    value={formatCurrencyAmount(
                                        contract.dailyRate ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="سپرده دریافتی"
                                    value={formatCurrencyAmount(
                                        contract.depositReceived ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="هزینه اجاره"
                                    value={formatCurrencyAmount(
                                        contract.rentAmount ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="هزینه دیرکرد"
                                    value={formatCurrencyAmount(
                                        contract.lateFeeAmount ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="هزینه خسارت"
                                    value={formatCurrencyAmount(
                                        contract.damageFeeAmount ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="جمع هزینه"
                                    value={formatCurrencyAmount(
                                        contract.totalCharge ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="مبلغ دریافت‌شده"
                                    value={formatCurrencyAmount(
                                        contract.receivedAmount ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="مانده"
                                    value={formatCurrencyAmount(
                                        contract.outstandingAmount ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="سپرده قابل استرداد"
                                    value={formatCurrencyAmount(
                                        contract.depositRefundable ?? '0',
                                        contract.currency,
                                    )}
                                />
                                <Detail
                                    label="سپرده اعمال‌شده"
                                    value={formatCurrencyAmount(
                                        contract.depositApplied ?? '0',
                                        contract.currency,
                                    )}
                                />
                            </div>
                        </section>
                    )}

                    <section className="grid gap-8 border-t pt-6 sm:grid-cols-2">
                        <div className="space-y-10">
                            <h2 className="font-semibold">امضای مشتری</h2>
                            <div className="border-b pb-2 text-sm text-muted-foreground">
                                نام و امضا
                            </div>
                        </div>
                        <div className="space-y-10">
                            <h2 className="font-semibold">
                                امضای نماینده مجموعه
                            </h2>
                            <div className="border-b pb-2 text-sm text-muted-foreground">
                                نام و امضا
                            </div>
                        </div>
                    </section>

                    <p className="text-xs leading-6 text-muted-foreground">
                        این برگه از اطلاعات ثبت‌شده قرارداد در Lenya تهیه شده است
                        و به‌تنهایی امضای الکترونیکی یا تأیید حقوقی طرفین محسوب
                        نمی‌شود.
                    </p>
                </article>
            </main>
        </>
    );
}
