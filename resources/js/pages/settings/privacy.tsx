import { Head, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import {
    Activity,
    CheckCircle2,
    Clock3,
    LockKeyhole,
    ShieldCheck,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import Heading from '@/components/heading';

type Props = {
    analyticsEnabled: boolean;
    consentedAt: string | null;
    retentionDays: number;
};

export default function PrivacySettings({
    analyticsEnabled,
    consentedAt,
    retentionDays,
}: Props) {
    const enableForm = useForm({ analytics_consent: true });
    const disableForm = useForm({ analytics_consent: false });

    const consentDate = useMemo(
        () =>
            consentedAt
                ? new Date(consentedAt).toLocaleString('fa-IR', {
                      dateStyle: 'medium',
                      timeStyle: 'short',
                  })
                : null,
        [consentedAt],
    );

    const setConsent = (enabled: boolean) => {
        const form = enabled ? enableForm : disableForm;
        form.patch('/settings/privacy/intelligence-consent', {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="حریم خصوصی و داده‌های استفاده" />
            <div className="space-y-7" dir="rtl">
                <Heading
                    title="حریم خصوصی و داده‌های استفاده"
                    description="انتخاب و مدیریت شفاف ثبت رویدادهای ضروری برای بهبود تجربه محصول"
                />

                <section className="space-y-4 rounded-2xl border bg-card p-5 sm:p-6">
                    <div className="flex items-start gap-3">
                        <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted">
                            <ShieldCheck
                                className="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <div className="min-w-0 flex-1 space-y-1">
                            <h2 className="text-base font-bold">
                                تحلیل استفاده از محصول
                            </h2>
                            <p className="text-sm leading-7 text-muted-foreground">
                                این انتخاب اختیاری است و به‌صورت پیش‌فرض خاموش
                                می‌ماند. رویدادهای ساختاریافته برای شناخت استفاده
                                از ماژول‌ها و قابلیت‌ها ثبت می‌شوند؛ محتوای شخصی
                                شما وارد تحلیل نمی‌شود.
                            </p>
                        </div>
                    </div>

                    <div
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4"
                        aria-live="polite"
                    >
                        <div className="flex items-center gap-2 text-sm font-semibold">
                            {analyticsEnabled ? (
                                <>
                                    <CheckCircle2
                                        className="size-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                    ثبت رویدادهای تحلیلی فعال است
                                </>
                            ) : (
                                <>
                                    <LockKeyhole
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    ثبت رویدادهای تحلیلی خاموش است
                                </>
                            )}
                        </div>

                        {analyticsEnabled ? (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={disableForm.processing}
                                onClick={() => setConsent(false)}
                            >
                                {disableForm.processing
                                    ? 'در حال ذخیره...'
                                    : 'غیرفعال‌سازی و حذف سوابق تحلیلی'}
                            </Button>
                        ) : (
                            <Button
                                type="button"
                                disabled={enableForm.processing}
                                onClick={() => setConsent(true)}
                            >
                                {enableForm.processing
                                    ? 'در حال ذخیره...'
                                    : 'موافقت و فعال‌سازی تحلیل استفاده'}
                            </Button>
                        )}
                    </div>

                    {consentDate ? (
                        <p className="text-xs text-muted-foreground">
                            زمان فعال‌سازی رضایت: {consentDate}
                        </p>
                    ) : null}
                </section>

                <section className="space-y-3 rounded-2xl border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-2">
                        <Activity
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 className="text-sm font-bold">
                            چه اطلاعاتی ثبت می‌شوند؟
                        </h2>
                    </div>
                    <ul className="list-inside list-disc space-y-2 text-sm leading-7 text-muted-foreground">
                        <li>
                            نام رویداد و ماژول یا قابلیت ساختاریافته استفاده‌شده.
                        </li>
                        <li>
                            زمان رویداد و ارتباط آن با حساب، Tenant و فضای کاری
                            فعال.
                        </li>
                        <li>شناسه نشست فقط به‌شکل HMAC؛ نه شناسه خام نشست.</li>
                        <li>
                            نمونه رویدادها: مشاهده ماژول، ایجاد فضای کاری و
                            ایجاد شعبه.
                        </li>
                    </ul>
                    <div className="flex items-center gap-2 border-t pt-3 text-xs text-muted-foreground">
                        <Clock3 className="size-4" aria-hidden="true" />
                        مدت نگهداری رویدادهای تحلیلی:{' '}
                        {retentionDays.toLocaleString('fa-IR')} روز
                    </div>
                </section>

                <section className="space-y-3 rounded-2xl border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-2">
                        <LockKeyhole className="size-4" aria-hidden="true" />
                        <h2 className="text-sm font-bold">
                            چه اطلاعاتی در این تحلیل ذخیره نمی‌شوند؟
                        </h2>
                    </div>
                    <ul className="list-inside list-disc space-y-2 text-sm leading-7 text-muted-foreground">
                        <li>
                            متن مکالمات شعله، پیام‌ها، فایل‌ها و محتوای خصوصی شما.
                        </li>
                        <li>رمز عبور، توکن‌ها، اطلاعات کارت و مبالغ پرداخت.</li>
                        <li>
                            عبارت جست‌وجو، متن آزاد فرم‌ها، نشانی کامل صفحات و IP.
                        </li>
                        <li>
                            محتوای آرگومان‌ها و نتایج خصوصی ابزارهای هوش مصنوعی.
                        </li>
                    </ul>
                </section>

                <p className="text-xs leading-6 text-muted-foreground">
                    با خاموش‌کردن این گزینه، رویدادهای تحلیلی قبلی همین حساب حذف
                    می‌شوند و رویداد جدیدی برای آن ثبت نمی‌شود. اطلاعات عملیاتی
                    فضای کاری، سوابق مالی، اشتراک‌ها و مکالمات شعله جزو این حذف
                    نیستند.
                </p>
            </div>
        </>
    );
}
