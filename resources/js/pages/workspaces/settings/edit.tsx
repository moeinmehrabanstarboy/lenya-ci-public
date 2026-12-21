import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { ArrowRight, Save } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Props = {
    workspace: {
        id: number;
        name: string;
        slug: string;
        type: 'business';
        isArchived: boolean;
    };
    canArchive: boolean;
};

export default function EditWorkspaceSettings({
    workspace,
    canArchive,
}: Props) {
    const [archiving, setArchiving] = useState(false);
    const [archiveDialogOpen, setArchiveDialogOpen] = useState(false);
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const form = useForm({ name: workspace.name });
    const validation = useSmartFormValidation(
        form.data,
        {
            name: {
                label: translate(locale, 'workspace.create.field.name'),
                required: true,
                minLength: 1,
                maxLength: 150,
            },
        },
        locale,
    );

    function archiveWorkspace() {
        if (!canArchive || archiving) return;

        setArchiveDialogOpen(false);
        setArchiving(true);
        router.post(
            '/workspaces/' + workspace.id + '/archive',
            {},
            {
                preserveScroll: true,
                onFinish: () => setArchiving(false),
            },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (form.processing || form.data.name.trim() === workspace.name) {
            return;
        }

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#workspace-settings-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        form.patch('/workspaces/' + workspace.id + '/settings', {
            preserveScroll: true,
            onSuccess: () => validation.clearErrors(),
            onError: () => {
                window.requestAnimationFrame(() => {
                    document
                        .querySelector<HTMLElement>(
                            '#workspace-settings-form [aria-invalid="true"]',
                        )
                        ?.focus();
                });
            },
        });
    }

    return (
        <>
            <Head title={'تنظیمات ' + workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--settings workspace-settings-page mx-auto max-w-3xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="workspace-settings-header space-y-2">
                    <Button variant="ghost" asChild className="-mr-3">
                        <Link href="/dashboard">
                            <ArrowRight
                                aria-hidden="true"
                                className="ml-2 size-4"
                            />
                            بازگشت به داشبورد
                        </Link>
                    </Button>
                    <h1 className="text-2xl font-bold">تنظیمات فضای کاری</h1>
                    <p className="text-sm leading-6 text-muted-foreground">
                        نام فضای کاری را تغییر دهید. تغییر نام، شناسه داخلی و
                        ارتباط آن با سازمان و اطلاعات مالی را تغییر نمی‌دهد.
                    </p>
                </header>

                <BusinessTaskSection
                    className="workspace-settings-form-card"
                    title="تغییر نام فضای کاری"
                    description="نام نمایشی فضای کاری را ویرایش کنید."
                >
                    <form
                        id="workspace-settings-form"
                        noValidate
                        onSubmit={submit}
                        className="workspace-settings-form space-y-5"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="workspace-name">
                                نام فضای کاری
                            </Label>
                            <Input
                                id="workspace-name"
                                value={form.data.name}
                                maxLength={150}
                                required
                                onChange={(event) => {
                                    form.setData('name', event.target.value);
                                    form.clearErrors('name');
                                    validation.clearFieldError('name');
                                }}
                                onBlur={() => validation.validateField('name')}
                                aria-invalid={Boolean(
                                    form.errors.name ?? validation.errors.name,
                                )}
                                aria-describedby={
                                    form.errors.name || validation.errors.name
                                        ? 'workspace-name-error workspace-name-help'
                                        : 'workspace-name-help'
                                }
                            />
                            <p
                                id="workspace-name-help"
                                className="text-xs text-muted-foreground"
                            >
                                آدرس داخلی فضای کاری به‌صورت خودکار و یکتا
                                به‌روزرسانی می‌شود.
                            </p>
                            <InputError
                                id="workspace-name-error"
                                role="alert"
                                message={
                                    form.errors.name ?? validation.errors.name
                                }
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="workspace-slug">شناسه خوانا</Label>
                            <Input
                                id="workspace-slug"
                                value={workspace.slug}
                                readOnly
                                disabled
                            />
                            <p className="text-xs text-muted-foreground">
                                شناسه خوانا توسط سیستم مدیریت می‌شود و قابل تغییر
                                مستقیم نیست.
                            </p>
                        </div>

                        <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" asChild>
                                <Link href="/dashboard">انصراف</Link>
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    form.data.name.trim() === workspace.name
                                }
                            >
                                <Save
                                    aria-hidden="true"
                                    className="ml-2 size-4"
                                />
                                {form.processing
                                    ? 'در حال ذخیره...'
                                    : 'ذخیره تغییرات'}
                            </Button>
                        </div>
                    </form>
                </BusinessTaskSection>

                {canArchive && (
                    <section className="workspace-settings-archive space-y-3 rounded-xl border border-destructive/30 p-5">
                        <div>
                            <h2 className="font-semibold">بایگانی فضای کاری</h2>
                            <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                با بایگانی، ثبت و تغییر اطلاعات در این فضای کاری
                                متوقف می‌شود. اطلاعات مالی، سازمان، شعب و سوابق
                                حفظ می‌شوند و مالک می‌تواند در صورت داشتن سهمیه،
                                فضا را بازیابی کند.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={archiving}
                            onClick={() => setArchiveDialogOpen(true)}
                        >
                            {archiving
                                ? 'در حال بایگانی...'
                                : 'بایگانی فضای کاری'}
                        </Button>
                    </section>
                )}
                <Dialog
                    open={archiveDialogOpen}
                    onOpenChange={setArchiveDialogOpen}
                >
                    <DialogContent dir="rtl" className="sm:max-w-md">
                        <DialogHeader className="text-right">
                            <DialogTitle>بایگانی فضای کاری؟</DialogTitle>
                            <DialogDescription className="leading-7">
                                ثبت و تغییر اطلاعات در «{workspace.name}» متوقف
                                می‌شود؛ اما داده‌های مالی، سازمان، شعب و سوابق حذف
                                نخواهند شد. در صورت داشتن سهمیه، مالک می‌تواند
                                فضا را بازیابی کند.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter className="gap-2 sm:gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={archiving}
                                onClick={() => setArchiveDialogOpen(false)}
                            >
                                انصراف
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={archiving}
                                onClick={archiveWorkspace}
                            >
                                {archiving
                                    ? 'در حال بایگانی...'
                                    : 'تأیید بایگانی'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}
