import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import type { FormEvent } from 'react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';

type ComponentRow = {
    id: number;
    code: string;
    name: string;
    lineType: 'earning' | 'deduction';
    defaultAmount: string | null;
    isTaxable: boolean;
    isInsurable: boolean;
    branch: string | null;
};

type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    canManageWorkspaceScope: boolean;
    branches: { id: number; name: string }[];
    components: ComponentRow[];
};

export default function PayrollComponentsPage({
    workspace,
    canManage,
    canManageWorkspaceScope,
    branches,
    components,
}: Props) {
    const form = useForm({
        code: '',
        name: '',
        line_type: 'earning',
        default_amount: '',
        is_taxable: false,
        is_insurable: false,
        branch_id: canManageWorkspaceScope ? '' : String(branches[0]?.id ?? ''),
        display_order: '0',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/workspaces/' + workspace.id + '/payroll/components', {
            preserveScroll: true,
            onSuccess: () =>
                form.reset('code', 'name', 'default_amount', 'branch_id'),
        });
    };

    const deactivate = (id: number) => {
        if (
            window.confirm(
                'این مولفه غیرفعال شود؟ سوابق فیش‌های قبلی حفظ خواهند شد.',
            )
        ) {
            router.delete(
                '/workspaces/' + workspace.id + '/payroll/components/' + id,
                {
                    preserveScroll: true,
                },
            );
        }
    };

    return (
        <>
            <Head title={'مولفه‌های حقوق - ' + workspace.name} />
            <div
                className="workspace-command-page workspace-command-page--payroll mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-8"
                dir="rtl"
            >
                <PageContextHeader
                                    title={<>کاتالوگ مولفه‌های حقوق</>}
                                    description={<>{workspace.name} · تعریف یکپارچه مزایا و کسورات</>}
                                    backAction={<>
                <Link
                                            href={'/workspaces/' + workspace.id + '/payroll'}
                                            className="mb-2 inline-flex items-center gap-2 text-sm text-muted-foreground"
                                        >
                                            <ArrowLeft className="size-4" />
                                            بازگشت به حقوق و دستمزد
                                        </Link>
                </>}
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                                        
                                        
                                        
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            در محاسبه حقوق، کد و مبلغ از ورودی گرفته می‌شود؛ شمول
                                            مالیات و بیمه از همین کاتالوگ تعیین می‌شود.
                                        </p>
                                    </div>
                                    </div>
                                </PageContextHeader>

                {canManage && (
                    <BusinessTaskSection
                        className="payroll-component-create-card"
                        title="افزودن مولفه حقوق"
                        description="مزایا یا کسورات را به کاتالوگ مولفه‌های حقوق اضافه کنید."
                    >
                        <form
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-2"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="component-code">کد یکتا</Label>
                                <Input
                                    id="component-code"
                                    value={form.data.code}
                                    onChange={(event) =>
                                        form.setData(
                                            'code',
                                            event.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="MEAL_ALLOWANCE"
                                />
                                <InputError message={form.errors.code} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="component-name">عنوان</Label>
                                <Input
                                    id="component-name"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                />
                                <InputError message={form.errors.name} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="component-type">نوع</Label>
                                <select
                                    id="component-type"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.line_type}
                                    onChange={(event) =>
                                        form.setData(
                                            'line_type',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="earning">مزایا</option>
                                    <option value="deduction">کسورات</option>
                                </select>
                                <InputError message={form.errors.line_type} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="component-branch">
                                    محدوده شعبه
                                </Label>
                                <select
                                    id="component-branch"
                                    className="h-11 w-full rounded-md border bg-background px-3"
                                    value={form.data.branch_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'branch_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {canManageWorkspaceScope && (
                                        <option value="">کل فضای کاری</option>
                                    )}
                                    {branches.map((branch) => (
                                        <option
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.branch_id} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="component-amount">
                                    مبلغ پیش‌فرض اختیاری
                                </Label>
                                <Input
                                    id="component-amount"
                                    inputMode="decimal"
                                    value={form.data.default_amount}
                                    onChange={(event) =>
                                        form.setData(
                                            'default_amount',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.default_amount}
                                />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_taxable}
                                    onChange={(event) =>
                                        form.setData(
                                            'is_taxable',
                                            event.target.checked,
                                        )
                                    }
                                />
                                مشمول مالیات
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_insurable}
                                    onChange={(event) =>
                                        form.setData(
                                            'is_insurable',
                                            event.target.checked,
                                        )
                                    }
                                />
                                مشمول بیمه
                            </label>
                            <div className="md:col-span-2">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    <Plus className="me-2 size-4" />
                                    ثبت مولفه
                                </Button>
                            </div>
                        </form>
                    </BusinessTaskSection>
                )}

                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b px-4 py-3 font-medium">
                        مولفه‌های فعال ({components.length})
                    </div>
                    {components.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            هنوز مولفه‌ای تعریف نشده است.
                        </p>
                    ) : (
                        <div className="divide-y">
                            {components.map((item) => (
                                <article
                                    key={item.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                                >
                                    <div className="min-w-0">
                                        <div className="font-medium">
                                            {item.name}
                                        </div>
                                        <div className="mt-1 text-xs text-muted-foreground">
                                            {item.code} ·{' '}
                                            {item.lineType === 'earning'
                                                ? 'مزایا'
                                                : 'کسورات'}
                                            {item.branch
                                                ? ' · ' + item.branch
                                                : ' · کل فضای کاری'}
                                        </div>
                                        <div className="mt-1 text-xs">
                                            {item.isTaxable
                                                ? 'مشمول مالیات'
                                                : 'غیرمشمول مالیات'}{' '}
                                            ·{' '}
                                            {item.isInsurable
                                                ? 'مشمول بیمه'
                                                : 'غیرمشمول بیمه'}
                                        </div>
                                    </div>
                                    {canManage && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="غیرفعال‌سازی مولفه"
                                            onClick={() => deactivate(item.id)}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    )}
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
