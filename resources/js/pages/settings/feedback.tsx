import { Head, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import { MessageSquareText, Send, ShieldCheck, Star } from 'lucide-react';

import { Button } from '@/components/ui/button';
import Heading from '@/components/heading';

type Option = { value: string; label: string };

const moduleLabels: Record<string, string> = {
    dashboard: 'داشبورد',
    subscriptions: 'اشتراک‌ها',
    growth: 'رشد',
    'personal-finance': 'مالی شخصی',
    workspace: 'فضای کاری',
    projects: 'پروژه‌ها',
    store: 'فروشگاه',
    operations: 'عملیات',
    manufacturing: 'تولید',
    restaurant: 'رستوران',
    hospitality: 'مهمان‌داری',
    gaming: 'گیمینگ',
    payroll: 'حقوق و دستمزد',
    reports: 'گزارش‌ها',
    settings: 'تنظیمات',
    members: 'اعضا',
    integrations: 'یکپارچه‌سازی‌ها',
};

const featureLabels: Record<string, string> = {
    'workspace.personal.provision': 'راه‌اندازی فضای شخصی',
    'workspace.business.create': 'ایجاد فضای کسب‌وکاری',
    'workspace.branch.create': 'ایجاد شعبه',
};
type Props = {
    status: string | null;
    categories: Option[];
    modules: string[];
    featureKeys: string[];
};

export default function ProductFeedback({
    status,
    categories,
    modules,
    featureKeys,
}: Props) {
    const form = useForm({
        rating: 0,
        category: '',
        module: '',
        feature_key: '',
    });

    const successMessage = useMemo(
        () => status === 'feedback-submitted',
        [status],
    );

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post('/settings/feedback', { preserveScroll: true });
    };

    return (
        <>
            <Head title="بازخورد محصول لنیا" />
            <div className="space-y-7" dir="rtl">
                <Heading
                    title="بازخورد محصول"
                    description="نظر خود را با چند انتخاب ساختاریافته به تیم لنیا منتقل کنید."
                />

                {successMessage ? (
                    <div
                        className="flex items-center gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-4 text-sm"
                        role="status"
                    >
                        <ShieldCheck
                            className="size-5 text-emerald-600"
                            aria-hidden="true"
                        />
                        بازخورد شما ثبت شد. از مشارکت شما سپاسگزاریم.
                    </div>
                ) : null}

                <form
                    onSubmit={submit}
                    className="space-y-6 rounded-2xl border bg-card p-5 sm:p-6"
                >
                    <fieldset className="space-y-3">
                        <legend className="text-sm font-bold">
                            رضایت کلی شما از لنیا چقدر است؟
                        </legend>
                        <div
                            className="flex flex-wrap gap-2"
                            role="group"
                            aria-label="امتیاز رضایت از یک تا پنج"
                        >
                            {[1, 2, 3, 4, 5].map((rating) => (
                                <Button
                                    key={rating}
                                    type="button"
                                    variant={
                                        form.data.rating === rating
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={form.data.rating === rating}
                                    onClick={() =>
                                        form.setData('rating', rating)
                                    }
                                >
                                    <Star
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {rating.toLocaleString('fa-IR')}
                                </Button>
                            ))}
                        </div>
                        {form.errors.rating ? (
                            <p className="text-sm text-destructive">
                                {form.errors.rating}
                            </p>
                        ) : null}
                    </fieldset>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <label className="grid gap-2 text-sm font-semibold">
                            موضوع بازخورد
                            <select
                                required
                                className="h-11 rounded-xl border bg-background px-3"
                                value={form.data.category}
                                onChange={(event) =>
                                    form.setData('category', event.target.value)
                                }
                            >
                                <option value="">انتخاب موضوع</option>
                                {categories.map((category) => (
                                    <option
                                        key={category.value}
                                        value={category.value}
                                    >
                                        {category.label}
                                    </option>
                                ))}
                            </select>
                            {form.errors.category ? (
                                <span className="text-destructive">
                                    {form.errors.category}
                                </span>
                            ) : null}
                        </label>

                        <label className="grid gap-2 text-sm font-semibold">
                            ماژول مرتبط (اختیاری)
                            <select
                                className="h-11 rounded-xl border bg-background px-3"
                                value={form.data.module}
                                onChange={(event) =>
                                    form.setData('module', event.target.value)
                                }
                            >
                                <option value="">بدون انتخاب</option>
                                {modules.map((module) => (
                                    <option key={module} value={module}>
                                        {moduleLabels[module] ?? module}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>

                    <label className="grid gap-2 text-sm font-semibold">
                        قابلیت مرتبط (اختیاری)
                        <select
                            className="h-11 rounded-xl border bg-background px-3"
                            value={form.data.feature_key}
                            onChange={(event) =>
                                form.setData('feature_key', event.target.value)
                            }
                        >
                            <option value="">بدون انتخاب</option>
                            {featureKeys.map((feature) => (
                                <option key={feature} value={feature}>
                                    {featureLabels[feature] ?? feature}
                                </option>
                            ))}
                        </select>
                    </label>

                    <div className="flex items-start gap-2 rounded-xl bg-muted/50 p-3 text-xs leading-6 text-muted-foreground">
                        <MessageSquareText
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        این فرم فقط امتیاز و دسته‌بندی ساختاریافته می‌گیرد؛ متن
                        آزاد، شماره تماس و اطلاعات پرداخت دریافت نمی‌شود. ارسال
                        مستقیم بازخورد به رضایت تحلیل رفتاری وابسته نیست.
                    </div>

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={
                                form.processing ||
                                form.data.rating === 0 ||
                                !form.data.category
                            }
                        >
                            <Send className="size-4" aria-hidden="true" />
                            {form.processing ? 'در حال ثبت...' : 'ثبت بازخورد'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
