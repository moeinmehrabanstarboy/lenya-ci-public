import { Head } from '@inertiajs/react';
import { Minus, Plus, ReceiptText, ShoppingCart, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { MetricCard, OperationsShell, SamplePageNote, SummaryPanel, sampleAmount, sampleProducts } from '@/components/workspaces/operations/operations-kit';

type BasketLine = { id: string; name: string; price: number; quantity: number };
type PaymentStage = 'سبد خرید' | 'پیش‌نمایش رسید' | 'مرحله پرداخت نمایشی' | 'پایان نمونه';
type PaymentMethod = 'نقدی نمونه' | 'کارت‌خوان نمایشی' | 'انتقال نمایشی';
type PaymentPart = { id: string; method: PaymentMethod; amount: number };

export default function PosPage() {
    const [query, setQuery] = useState('');
    const [basket, setBasket] = useState<BasketLine[]>([]);
    const [discount, setDiscount] = useState('0');
    const [stage, setStage] = useState<PaymentStage>('سبد خرید');
    const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>('نقدی نمونه');
    const [paymentAmount, setPaymentAmount] = useState('');
    const [paymentParts, setPaymentParts] = useState<PaymentPart[]>([]);
    const [notice, setNotice] = useState('');
    const products = useMemo(() => sampleProducts.filter((item) => item.name.toLocaleLowerCase('fa').includes(query.toLocaleLowerCase('fa')) || item.id.toLocaleLowerCase('fa').includes(query.toLocaleLowerCase('fa'))), [query]);
    const subtotal = basket.reduce((sum, item) => sum + item.price * item.quantity, 0);
    const discountPercent = Math.min(30, Math.max(0, Number(discount) || 0));
    const discountAmount = Math.round(subtotal * discountPercent / 100);
    const total = subtotal - discountAmount;
    const allocated = paymentParts.reduce((sum, part) => sum + part.amount, 0);
    const remaining = total - allocated;
    const paymentBalanced = paymentParts.length > 0 && allocated === total;

    function add(product: (typeof sampleProducts)[number]) {
        setBasket((current) => {
            const existing = current.find((item) => item.id === product.id);
            return existing ? current.map((item) => item.id === product.id ? { ...item, quantity: item.quantity + 1 } : item) : [...current, { id: product.id, name: product.name, price: product.price, quantity: 1 }];
        });
        setPaymentParts([]); setStage('سبد خرید'); setNotice('قلم به سبد نمایشی افزوده شد. تخصیص‌های قبلی پاک شدند تا خلاصه جدید از ابتدا بازبینی شود.');
    }
    function adjust(id: string, amount: number) {
        setBasket((current) => current.map((item) => item.id === id ? { ...item, quantity: item.quantity + amount } : item).filter((item) => item.quantity > 0));
        setPaymentParts([]); setStage('سبد خرید');
    }

    function addPaymentPart() {
        const value = Number(paymentAmount);
        if (!Number.isFinite(value) || value <= 0 || value > remaining) {
            setNotice('مبلغ سهم نمونه باید مثبت و از مانده تخصیص‌نیافته بیشتر نباشد.');
            return;
        }
        setPaymentParts((current) => [...current, { id: 'PP-' + (current.length + 1), method: paymentMethod, amount: value }]);
        setPaymentAmount('');
        setNotice('سهم روش پرداخت فقط به فهرست تخصیص نمایشی افزوده شد؛ هیچ وجهی دریافت نشد.');
    }

    return (
        <>
            <Head title="فروش سریع (نمونه)" />
            <OperationsShell active="pos" title="فروش سریع (POS)" description="جست‌وجوی اقلام، سبد خرید، تخفیف نمونه، جمع نمایشی و پیش‌نمایش رسید؛ پرداخت واقعی انجام نمی‌شود.">
                <div className="grid gap-3 sm:grid-cols-3"><MetricCard title="اقلام در کاتالوگ نمونه" value={sampleProducts.length} hint="کالا و خدمات" icon={<ShoppingCart className="size-5" />} /><MetricCard title="تعداد در سبد" value={basket.reduce((sum, item) => sum + item.quantity, 0)} hint="محاسبه محلی" icon={<ReceiptText className="size-5" />} /><MetricCard title="جمع نمایشی" value={sampleAmount(total)} hint="بدون ارز یا مالیات تعریف‌شده" icon={<ReceiptText className="size-5" />} /></div>
                <section className="grid gap-4 xl:grid-cols-[minmax(0,1.25fr)_minmax(320px,0.75fr)]">
                    <Card>
                        <CardHeader><CardTitle>انتخاب کالا و خدمت</CardTitle><CardDescription>برای افزودن به سبد، قلم را انتخاب کنید.</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            <label className="block space-y-1 text-sm">جست‌وجوی کالا / خدمت<Input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="نام یا شناسه..." /></label>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {products.map((product) => <button key={product.id} type="button" onClick={() => add(product)} className="rounded-xl border p-4 text-right transition-colors hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                    <div className="flex items-start justify-between gap-2"><span className="font-semibold">{product.name}</span><Plus className="size-4 text-primary" /></div><p className="mt-1 text-xs text-muted-foreground">{product.id} · {product.unit}</p><p className="mt-3 text-sm">{sampleAmount(product.price)}</p>
                                </button>)}
                            </div>
                            {!products.length ? <p className="rounded-lg border border-dashed p-5 text-center text-sm text-muted-foreground">قلمی با این جست‌وجو پیدا نشد.</p> : null}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle>سبد خرید</CardTitle><CardDescription>تغییر تعداد و حذف اقلام فقط در حافظه صفحه.</CardDescription></CardHeader>
                        <CardContent className="space-y-4">
                            {basket.length ? <div className="space-y-3">{basket.map((item) => <div key={item.id} className="flex items-center justify-between gap-3 border-b pb-3">
                                <div className="min-w-0"><p className="text-sm font-medium">{item.name}</p><p className="text-xs text-muted-foreground">{sampleAmount(item.price)} × {item.quantity}</p></div>
                                <div className="flex items-center gap-1"><Button size="icon" variant="outline" aria-label="کاهش تعداد" onClick={() => adjust(item.id, -1)}><Minus className="size-3" /></Button><span className="min-w-6 text-center text-sm">{item.quantity}</span><Button size="icon" variant="outline" aria-label="افزایش تعداد" onClick={() => adjust(item.id, 1)}><Plus className="size-3" /></Button><Button size="icon" variant="ghost" aria-label="حذف قلم" onClick={() => { setBasket((current) => current.filter((line) => line.id !== item.id)); setPaymentParts([]); setStage('سبد خرید'); }}><Trash2 className="size-4" /></Button></div>
                            </div>)}</div> : <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">سبد خالی است؛ یک قلم نمونه انتخاب کنید.</p>}
                            <label className="block space-y-1 text-sm">تخفیف نمایشی (درصد)<Input type="number" min="0" max="30" value={discount} onChange={(event) => { setDiscount(event.target.value); setPaymentParts([]); setStage('سبد خرید'); }} /></label>
                            <SummaryPanel title="خلاصه سفارش" rows={[{ label: 'جمع اقلام', value: sampleAmount(subtotal) }, { label: 'تخفیف نمونه', value: sampleAmount(discountAmount) }, { label: 'جمع نهایی', value: sampleAmount(total) }]} />
                            <div className="grid gap-2 sm:grid-cols-2"><Button disabled={!basket.length} onClick={() => setStage('پیش‌نمایش رسید')}>پیش‌نمایش رسید</Button><Button variant="outline" disabled={!basket.length} onClick={() => setStage('مرحله پرداخت نمایشی')}>مرحله پرداخت نمایشی</Button></div>
                            {stage !== 'سبد خرید' ? <div role="status" aria-live="polite" className="space-y-3 rounded-xl border bg-muted/30 p-3">
                                <p className="text-sm font-semibold">{stage}</p>
                                {stage === 'پیش‌نمایش رسید' ? <>
                                    <p className="text-xs text-muted-foreground">این رسید صرفاً پیش‌نمایش است و شماره فاکتور واقعی ندارد.</p>
                                    <Button size="sm" onClick={() => { setPaymentParts([]); setPaymentAmount(String(total)); setStage('مرحله پرداخت نمایشی'); }}>ادامه به روش‌های پرداخت نمونه</Button>
                                </> : null}
                                {stage === 'مرحله پرداخت نمایشی' ? <>
                                    <p className="text-xs leading-5 text-muted-foreground">روش‌ها و سهم‌ها فقط برای نمایش تقسیم پرداخت هستند. هیچ درگاه، کارت‌خوان، بانک یا وجهی فراخوانی نمی‌شود و هیچ پرداخت موفقی ثبت نخواهد شد.</p>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="space-y-1 text-sm">روش پرداخت نمایشی
                                            <select value={paymentMethod} onChange={(event) => setPaymentMethod(event.target.value as PaymentMethod)} className="h-9 w-full rounded-md border bg-background px-3">
                                                <option>نقدی نمونه</option><option>کارت‌خوان نمایشی</option><option>انتقال نمایشی</option>
                                            </select>
                                        </label>
                                        <label className="space-y-1 text-sm">سهم تخصیص نمونه
                                            <Input type="number" min="0" value={paymentAmount} onChange={(event) => setPaymentAmount(event.target.value)} placeholder="مبلغ نمونه..." />
                                        </label>
                                    </div>
                                    <Button size="sm" variant="outline" disabled={!paymentAmount.trim() || remaining <= 0} onClick={addPaymentPart}>افزودن سهم نمایشی</Button>
                                    <div className="space-y-2 rounded-lg border p-3">
                                        <div className="flex justify-between gap-2 text-sm"><span>جمع سفارش نمونه</span><strong>{sampleAmount(total)}</strong></div>
                                        {paymentParts.length ? paymentParts.map((part) => <div key={part.id} className="flex items-center justify-between gap-2 text-sm"><span>{part.method}</span><span className="mr-auto">{sampleAmount(part.amount)}</span><Button size="sm" variant="ghost" onClick={() => setPaymentParts((current) => current.filter((item) => item.id !== part.id))}>حذف سهم</Button></div>) : <p className="text-xs text-muted-foreground">هنوز سهمی برای روش‌های پرداخت نمونه وارد نشده است.</p>}
                                        <div className="flex justify-between gap-2 border-t pt-2 text-sm"><span>تخصیص‌یافته</span><strong>{sampleAmount(allocated)}</strong></div>
                                        <div className="flex justify-between gap-2 text-sm"><span>مانده تخصیص</span><strong>{sampleAmount(remaining)}</strong></div>
                                    </div>
                                    <p className="text-xs text-muted-foreground">{paymentBalanced ? 'تقسیم سهم‌های نمونه با جمع سفارش برابر است؛ این فقط کنترل نمایشی است.' : 'برای پایان سناریو، سهم‌های نمونه باید دقیقاً با جمع سفارش برابر شوند.'}</p>
                                    <Button size="sm" disabled={!paymentBalanced} onClick={() => { setStage('پایان نمونه'); setNotice('تخصیص‌های چندبخشی فقط نمونه بودند؛ هیچ فروش، تراکنش یا پرداختی ثبت نشد.'); }}>پایان سناریوی پرداخت نمونه</Button>
                                </> : null}
                                {stage === 'پایان نمونه' ? <p className="text-xs">{notice}</p> : null}
                            </div> : null}
                        </CardContent>
                    </Card>
                </section>
                <SamplePageNote />
            </OperationsShell>
        </>
    );
}
PosPage.layout = { breadcrumbs: [{ title: 'فروش سریع' }] };
