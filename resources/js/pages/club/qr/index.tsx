import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, ExternalLink, QrCode, Trash2 } from 'lucide-react';

import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type QrCodeItem = {
    id: number;
    title: string;
    payload: string;
    foregroundColor: string;
    backgroundColor: string;
    imageSize: number;
    createdAt: string | null;
};
type SelectedQr = QrCodeItem & { previewDataUri: string };
type Props = { codes: QrCodeItem[]; selected: SelectedQr | null };
const date = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium' }).format(
              new Date(value),
          )
        : '—';

export default function LenyaClubQr({ codes, selected }: Props) {
    const form = useForm({
        title: '',
        payload: '',
        foreground_color: '#172554',
        background_color: '#FFFFFF',
        image_size: '512',
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.post('/club/qr', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function remove(item: QrCodeItem) {
        if (!window.confirm('کد QR «' + item.title + '» حذف شود؟')) return;
        router.delete('/club/qr/' + item.id, { preserveScroll: true });
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lenya Club', href: '/club' },
                { title: 'سازنده QR', href: '/club/qr' },
            ]}
        >
            <Head title="سازنده QR | Lenya Club" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="space-y-2">
                    <p className="inline-flex items-center gap-2 text-sm font-bold text-primary">
                        <QrCode className="size-4" /> ابزار خلاقانه فضای شخصی
                    </p>
                    <h1 className="text-3xl font-black tracking-tight">
                        سازنده QR
                    </h1>
                    <p className="max-w-3xl text-sm leading-7 text-muted-foreground">
                        برای لینک، اطلاعات تماس یا متن دلخواه QR بساز؛ رنگ‌ها را
                        تنظیم کن و خروجی برداری SVG را با کیفیت بالا دریافت کن.
                    </p>
                </header>

                <section className="grid gap-5 xl:grid-cols-[1.1fr_0.9fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle>ساخت کد جدید</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={submit}
                                className="grid gap-4 sm:grid-cols-2"
                            >
                                <label className="grid gap-1.5 text-sm sm:col-span-2">
                                    نام کد
                                    <input
                                        required
                                        maxLength={120}
                                        value={form.data.title}
                                        onChange={(event) =>
                                            form.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-xl border bg-background px-3"
                                        placeholder="مثلاً QR صفحه معرفی محصول"
                                    />
                                    {form.errors.title && (
                                        <span className="text-xs text-destructive">
                                            {form.errors.title}
                                        </span>
                                    )}
                                </label>
                                <label className="grid gap-1.5 text-sm sm:col-span-2">
                                    لینک یا محتوای متنی
                                    <textarea
                                        required
                                        maxLength={2048}
                                        rows={4}
                                        value={form.data.payload}
                                        onChange={(event) =>
                                            form.setData(
                                                'payload',
                                                event.target.value,
                                            )
                                        }
                                        className="resize-y rounded-xl border bg-background p-3 leading-7"
                                        placeholder="https://example.com/product/..."
                                    />
                                    <span className="text-xs text-muted-foreground">
                                        حداکثر ۲۰۴۸ نویسه؛ پیوندهای اجرایی مانند
                                        javascript و data پذیرفته نمی‌شوند.
                                    </span>
                                    {form.errors.payload && (
                                        <span className="text-xs text-destructive">
                                            {form.errors.payload}
                                        </span>
                                    )}
                                </label>
                                <label className="flex items-center justify-between gap-3 rounded-xl border p-3 text-sm">
                                    <span>
                                        <span className="block font-semibold">
                                            رنگ QR
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            رنگ کد
                                        </span>
                                    </span>
                                    <input
                                        type="color"
                                        value={form.data.foreground_color}
                                        onChange={(event) =>
                                            form.setData(
                                                'foreground_color',
                                                event.target.value,
                                            )
                                        }
                                        className="size-10 cursor-pointer rounded-lg border bg-background p-1"
                                    />
                                </label>
                                <label className="flex items-center justify-between gap-3 rounded-xl border p-3 text-sm">
                                    <span>
                                        <span className="block font-semibold">
                                            پس‌زمینه
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            رنگ صفحه
                                        </span>
                                    </span>
                                    <input
                                        type="color"
                                        value={form.data.background_color}
                                        onChange={(event) =>
                                            form.setData(
                                                'background_color',
                                                event.target.value,
                                            )
                                        }
                                        className="size-10 cursor-pointer rounded-lg border bg-background p-1"
                                    />
                                </label>
                                {form.errors.foreground_color && (
                                    <p className="text-xs text-destructive sm:col-span-2">
                                        {form.errors.foreground_color}
                                    </p>
                                )}
                                <label className="grid gap-1.5 text-sm">
                                    اندازه خروجی
                                    <select
                                        value={form.data.image_size}
                                        onChange={(event) =>
                                            form.setData(
                                                'image_size',
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-xl border bg-background px-3"
                                    >
                                        <option value="256">۲۵۶ پیکسل</option>
                                        <option value="512">۵۱۲ پیکسل</option>
                                        <option value="1024">۱۰۲۴ پیکسل</option>
                                    </select>
                                </label>
                                <div className="flex items-end sm:col-span-2">
                                    <Button
                                        disabled={
                                            form.processing ||
                                            !form.data.title.trim() ||
                                            !form.data.payload.trim()
                                        }
                                        className="w-full sm:w-auto"
                                    >
                                        <QrCode className="ml-2 size-4" /> ساخت
                                        و ذخیره QR
                                    </Button>
                                </div>
                                <p className="text-xs leading-6 text-muted-foreground sm:col-span-2">
                                    برای اسکن مطمئن، سرور کنتراست رنگ‌ها را بررسی
                                    می‌کند. کدها فقط در حساب شخصی خودت ذخیره
                                    می‌شوند.
                                </p>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="overflow-hidden">
                        <CardHeader>
                            <CardTitle>پیش‌نمایش آخرین خروجی</CardTitle>
                        </CardHeader>
                        <CardContent className="flex min-h-72 flex-col items-center justify-center gap-4">
                            {selected ? (
                                <>
                                    <div className="rounded-2xl border bg-white p-3 shadow-sm">
                                        <img
                                            src={selected.previewDataUri}
                                            width={selected.imageSize}
                                            height={selected.imageSize}
                                            alt={'کد QR ' + selected.title}
                                            className="block h-auto max-h-80 w-auto max-w-full"
                                        />
                                    </div>
                                    <div className="w-full text-center">
                                        <p className="font-bold">
                                            {selected.title}
                                        </p>
                                        <p className="mt-1 text-xs break-all text-muted-foreground">
                                            {selected.payload}
                                        </p>
                                        <a
                                            download
                                            href={
                                                '/club/qr/' +
                                                selected.id +
                                                '/download'
                                            }
                                            className="mt-3 inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                                        >
                                            <Download className="size-4" />{' '}
                                            دریافت SVG
                                        </a>
                                    </div>
                                </>
                            ) : (
                                <div className="max-w-xs text-center">
                                    <span className="mx-auto flex size-16 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                                        <QrCode className="size-8" />
                                    </span>
                                    <p className="mt-4 font-bold">
                                        پیش‌نمایش کد QR
                                    </p>
                                    <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                        پس از ذخیره یک کد، تصویر و لینک دانلود
                                        آن اینجا نمایش داده می‌شود.
                                    </p>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </section>

                <Card>
                    <CardHeader>
                        <CardTitle>QRهای ذخیره‌شده</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {codes.length ? (
                            codes.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0">
                                        <p className="font-bold">
                                            {item.title}
                                        </p>
                                        <p className="mt-1 truncate text-xs text-muted-foreground">
                                            {item.payload}
                                        </p>
                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                            {date(item.createdAt)} ·{' '}
                                            {item.imageSize} px
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <Link
                                            href={
                                                '/club/qr?selected=' + item.id
                                            }
                                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold"
                                        >
                                            <ExternalLink className="size-3.5" />{' '}
                                            پیش‌نمایش
                                        </Link>
                                        <a
                                            download
                                            href={
                                                '/club/qr/' +
                                                item.id +
                                                '/download'
                                            }
                                            aria-label={'دریافت ' + item.title}
                                            className="inline-flex size-9 items-center justify-center rounded-lg border"
                                        >
                                            <Download className="size-4" />
                                        </a>
                                        <button
                                            type="button"
                                            onClick={() => remove(item)}
                                            aria-label={'حذف ' + item.title}
                                            className="inline-flex size-9 items-center justify-center rounded-lg border text-destructive"
                                        >
                                            <Trash2 className="size-4" />
                                        </button>
                                    </div>
                                </div>
                            ))
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                هنوز کدی ذخیره نشده است.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </main>
        </AppLayout>
    );
}
