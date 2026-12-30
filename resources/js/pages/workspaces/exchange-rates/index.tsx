import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { ArrowRight, History, Plus } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type RateSource =
    | 'manual'
    | 'central_bank_reference'
    | 'licensed_provider_reference'
    | 'contractual_reference';

type ExchangeRate = {
    id: number;
    baseCurrency: string;
    quoteCurrency: string;
    rate: string;
    effectiveOn: string;
    expiresOn: string | null;
    revision: number;
    source: RateSource;
    sourceReference: string | null;
    recordedAt: string;
    recorderName: string | null;
};

type Props = {
    workspace: { id: number; name: string };
    baseCurrency: string;
    today: string;
    canManage: boolean;
    rates: ExchangeRate[];
};

type RateForm = {
    quote_currency: string;
    rate: string;
    effective_on: string;
    expires_on: string;
    source: RateSource;
    source_reference: string;
};

const sourceLabels: Record<RateSource, string> = {
    manual: 'ثبت دستی',
    central_bank_reference: 'مرجع بانک مرکزی',
    licensed_provider_reference: 'مرجع ارائه‌دهنده مجاز',
    contractual_reference: 'نرخ قراردادی',
};

export default function WorkspaceExchangeRates({
    workspace,
    baseCurrency,
    today,
    canManage,
    rates,
}: Props) {
    const form = useForm<RateForm>({
        quote_currency: '',
        rate: '',
        effective_on: today,
        expires_on: '',
        source: 'manual',
        source_reference: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/workspaces/' + workspace.id + '/exchange-rates', {
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title={'نرخ‌های تبدیل ارز ـ ' + workspace.name} />
            <main dir="rtl" className="mx-auto max-w-6xl space-y-6 p-4 md:p-8">
                <PageContextHeader
                    title={<>سیاست نرخ تبدیل ارز</>}
                    description={
                        <>
                            {workspace.name} · ارز مبنای سازمان: {baseCurrency}
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/financial-analytics'
                                }
                                className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                            >
                                <ArrowRight className="size-4" />
                                بازگشت به تحلیل مالی
                            </Link>
                        </>
                    }
                ></PageContextHeader>

                <section className="rounded-xl border p-4 text-sm leading-7">
                    هر نرخ به این معناست که یک واحد از ارز مقابل، برابر با مقدار
                    ثبت‌شده از ارز مبنای سازمان است. نرخ‌ها بر اساس تاریخ اعتبار
                    انتخاب می‌شوند؛ اصلاح نرخ با ثبت نسخه جدید انجام می‌شود و سابقه
                    قبلی حذف یا بازنویسی نخواهد شد.
                    <p className="mt-2 text-muted-foreground">
                        اتصال زنده به بانک مرکزی یا ارائه‌دهنده نرخ در این صفحه
                        فعال نیست. انتخاب نوع منبع و درج مرجع، فقط اطلاعات
                        اعلام‌شده توسط ثبت‌کننده را مستند می‌کند و به‌معنای تأیید
                        خودکار آن منبع نیست.
                    </p>
                </section>

                {canManage ? (
                    <BusinessTaskSection
                        title="ثبت نرخ جدید"
                        description="ثبت نرخ به دسترسی مدیریت مالی در سطح کل فضای کاری نیاز دارد."
                    >
                        <form
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-2"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="quote_currency">
                                    ارز مقابل
                                </Label>
                                <Input
                                    id="quote_currency"
                                    value={form.data.quote_currency}
                                    onChange={(event) =>
                                        form.setData(
                                            'quote_currency',
                                            event.target.value.toUpperCase(),
                                        )
                                    }
                                    maxLength={3}
                                    placeholder="EUR"
                                    autoComplete="off"
                                />
                                <InputError
                                    message={form.errors.quote_currency}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="rate">
                                    نرخ هر یک واحد ارز مقابل به {baseCurrency}
                                </Label>
                                <Input
                                    id="rate"
                                    value={form.data.rate}
                                    onChange={(event) =>
                                        form.setData('rate', event.target.value)
                                    }
                                    inputMode="decimal"
                                    placeholder="1.0850"
                                    autoComplete="off"
                                />
                                <InputError message={form.errors.rate} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="effective_on">
                                    معتبر از تاریخ
                                </Label>
                                <Input
                                    id="effective_on"
                                    type="date"
                                    value={form.data.effective_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'effective_on',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.effective_on}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="expires_on">
                                    پایان اعتبار (اختیاری)
                                </Label>
                                <Input
                                    id="expires_on"
                                    type="date"
                                    value={form.data.expires_on}
                                    onChange={(event) =>
                                        form.setData(
                                            'expires_on',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.expires_on} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="source">نوع منبع</Label>
                                <select
                                    id="source"
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                    value={form.data.source}
                                    onChange={(event) =>
                                        form.setData(
                                            'source',
                                            event.target.value as RateSource,
                                        )
                                    }
                                >
                                    {Object.entries(sourceLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={form.errors.source} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="source_reference">
                                    شناسه یا مرجع منبع
                                </Label>
                                <Input
                                    id="source_reference"
                                    value={form.data.source_reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'source_reference',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={160}
                                    placeholder="شماره بخشنامه، قرارداد یا مرجع انتشار"
                                />
                                <InputError
                                    message={form.errors.source_reference}
                                />
                            </div>
                            <div className="md:col-span-2">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    <Plus className="ml-2 size-4" />
                                    ثبت نسخه نرخ
                                </Button>
                            </div>
                        </form>
                    </BusinessTaskSection>
                ) : (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        مشاهده نرخ‌ها برای شما فعال است؛ ثبت یا اصلاح نرخ فقط توسط
                        مدیر مجاز فضای کاری انجام می‌شود.
                    </p>
                )}

                <BusinessTaskSection
                    title="تاریخچه نرخ‌ها"
                    description="نسخه‌های ثبت‌شده به ترتیب تاریخ اعتبار نمایش داده می‌شوند."
                >
                    {rates.length === 0 ? (
                        <div className="flex items-center gap-3 rounded-lg border border-dashed p-6 text-sm text-muted-foreground">
                            <History className="size-5" />
                            هنوز نرخی برای این فضای کاری ثبت نشده است.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-sm">
                                <thead>
                                    <tr className="border-b text-right text-muted-foreground">
                                        <th className="p-3">ارز</th>
                                        <th className="p-3">نرخ</th>
                                        <th className="p-3">اعتبار</th>
                                        <th className="p-3">نسخه</th>
                                        <th className="p-3">منبع اعلام‌شده</th>
                                        <th className="p-3">ثبت‌کننده</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rates.map((rate) => (
                                        <tr
                                            key={rate.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3 font-medium">
                                                {rate.quoteCurrency}/
                                                {rate.baseCurrency}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {rate.rate}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {rate.effectiveOn}
                                                {rate.expiresOn
                                                    ? ' تا ' + rate.expiresOn
                                                    : ' به بعد'}
                                            </td>
                                            <td className="p-3">
                                                #{rate.revision}
                                            </td>
                                            <td className="p-3">
                                                {sourceLabels[rate.source]}
                                                {rate.sourceReference
                                                    ? ' · ' +
                                                      rate.sourceReference
                                                    : ''}
                                            </td>
                                            <td className="p-3">
                                                {rate.recorderName ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </BusinessTaskSection>
            </main>
        </>
    );
}
