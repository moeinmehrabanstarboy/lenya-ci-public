import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Landmark, Plus, Search, Wallet, WalletCards } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { FinanceSelect } from '@/components/verticals/personal-finance/finance-select';
import {
    FinanceShell,
    MetricCard,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';

type Account = {
    id: number;
    name: string;
    type: 'cash' | 'bank' | 'wallet' | 'other';
    currency: string;
    institutionName: string | null;
    referenceHint: string | null;
    isActive: boolean;
    hasTransactions: boolean;
    balance: string;
    sharedWorkspaces?: string[];
};

type Props = {
    workspace: { id: number; name: string };
    accounts: Account[];
};

const typeLabels: Record<Account['type'], string> = {
    bank: 'بانکی',
    cash: 'نقدی',
    wallet: 'کیف پول',
    other: 'سایر',
};

export default function PersonalFinanceAccounts({
    accounts,
    workspace,
}: Props) {
    const [query, setQuery] = useState('');
    const [kind, setKind] = useState('همه');
    const [editing, setEditing] = useState<Account | null>(null);
    const [showForm, setShowForm] = useState(false);
    const [updatingAccountId, setUpdatingAccountId] = useState<number | null>(
        null,
    );
    const [statusFeedback, setStatusFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const form = useForm({
        name: '',
        type: 'bank' as Account['type'],
        currency: '',
        institution_name: '',
        reference_hint: '',
    });

    const rows = useMemo(
        () =>
            accounts.filter(
                (account) =>
                    (kind === 'همه' || typeLabels[account.type] === kind) &&
                    (!query.trim() ||
                        [
                            account.name,
                            account.type,
                            account.currency,
                            String(account.id),
                        ]
                            .join(' ')
                            .toLowerCase()
                            .includes(query.trim().toLowerCase())),
            ),
        [accounts, kind, query],
    );

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        setShowForm(true);
    };

    const openEdit = (account: Account) => {
        setEditing(account);
        form.setData({
            name: account.name,
            type: account.type,
            currency: account.currency,
            institution_name: account.institutionName ?? '',
            reference_hint: account.referenceHint ?? '',
        });
        form.clearErrors();
        setShowForm(true);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        const options = {
            onSuccess: () => {
                setShowForm(false);
                setEditing(null);
                form.reset();
            },
        };
        if (editing) {
            form.patch('/personal-finance/accounts/' + editing.id, options);
        } else {
            form.post('/personal-finance/accounts', options);
        }
    };

    const toggleStatus = (account: Account) => {
        if (updatingAccountId !== null) return;

        const message = account.isActive
            ? 'وضعیت حساب «' + account.name + '» غیرفعال شود؟'
            : 'حساب «' + account.name + '» دوباره فعال شود؟';

        if (!window.confirm(message)) return;

        setUpdatingAccountId(account.id);
        setStatusFeedback({
            type: 'status',
            message: 'در حال تغییر وضعیت حساب…',
        });
        router.patch(
            '/personal-finance/accounts/' + account.id + '/status',
            {
                is_active: !account.isActive,
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setStatusFeedback({
                        type: 'status',
                        message: account.isActive
                            ? 'حساب غیرفعال شد.'
                            : 'حساب دوباره فعال شد.',
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message:
                            'تغییر وضعیت حساب انجام نشد. دوباره وضعیت و دسترسی را بررسی کنید.',
                    }),
                onFinish: () => setUpdatingAccountId(null),
            },
        );
    };

    const activeCount = accounts.filter((account) => account.isActive).length;
    const currencies = [
        ...new Set(accounts.map((account) => account.currency)),
    ];

    return (
        <FinanceShell
            title="حساب‌ها و دارایی‌ها"
            subtitle={`حساب‌های اصلی شما در فضای شخصی «${workspace.name}»؛ مانده‌ها با احتساب حساب‌های پیوندی کسب‌وکارهای متعلق به شما محاسبه می‌شوند.`}
            active="/personal-finance/accounts"
            live
            actions={
                <Button onClick={openCreate}>
                    <Plus className="size-4" /> افزودن حساب
                </Button>
            }
        >
            <section className="grid gap-3 sm:grid-cols-3">
                <MetricCard
                    label="کل حساب‌ها"
                    value={String(accounts.length)}
                    hint="حساب‌های ثبت‌شده"
                    icon={<WalletCards className="size-5" />}
                />
                <MetricCard
                    label="حساب‌های فعال"
                    value={String(activeCount)}
                    hint="قابل استفاده برای ثبت تراکنش"
                    icon={<Wallet className="size-5" />}
                />
                <MetricCard
                    label="واحدهای پول"
                    value={String(currencies.length)}
                    hint="مانده‌ها با هم جمع نمی‌شوند"
                    icon={<Landmark className="size-5" />}
                />
            </section>

            {statusFeedback && (
                <p
                    role={statusFeedback.type}
                    aria-live={
                        statusFeedback.type === 'alert' ? 'assertive' : 'polite'
                    }
                    aria-atomic="true"
                    className="rounded-lg border bg-muted/40 px-4 py-3 text-sm"
                >
                    {statusFeedback.message}
                </p>
            )}

            {showForm && (
                <SectionCard
                    title={editing ? 'ویرایش حساب' : 'افزودن حساب'}
                    description="واحد پول باید کد سه‌حرفی ISO 4217 باشد؛ برای نمونه EUR یا USD."
                >
                    <form
                        onSubmit={submit}
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <label className="space-y-1 text-sm">
                            نام حساب
                            <Input
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                maxLength={120}
                                required
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            نوع حساب
                            <FinanceSelect
                                value={form.data.type}
                                onValueChange={(value) =>
                                    form.setData(
                                        'type',
                                        value as Account['type'],
                                    )
                                }
                                ariaLabel="نوع حساب"
                                ariaDescribedBy={
                                    editing?.hasTransactions
                                        ? 'account-locked-fields-help'
                                        : undefined
                                }
                                placeholder="انتخاب نوع حساب"
                                menuLabel="نوع حساب را انتخاب کنید"
                                density="compact"
                                disabled={Boolean(editing?.hasTransactions)}
                                options={[
                                    {
                                        value: 'bank',
                                        label: 'بانکی',
                                        description: 'حساب متصل به بانک',
                                        tone: 'sky',
                                        icon: <Landmark className="size-4" />,
                                    },
                                    {
                                        value: 'cash',
                                        label: 'نقدی',
                                        description: 'وجه نقد در دسترس',
                                        tone: 'emerald',
                                        icon: <Wallet className="size-4" />,
                                    },
                                    {
                                        value: 'wallet',
                                        label: 'کیف پول',
                                        description: 'کیف پول دیجیتال یا داخلی',
                                        tone: 'violet',
                                        icon: (
                                            <WalletCards className="size-4" />
                                        ),
                                    },
                                    {
                                        value: 'other',
                                        label: 'سایر',
                                        description: 'سایر حساب‌های مالی',
                                        tone: 'slate',
                                    },
                                ]}
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            واحد پول
                            <Input
                                disabled={Boolean(editing?.hasTransactions)}
                                aria-describedby={
                                    editing?.hasTransactions
                                        ? 'account-locked-fields-help'
                                        : undefined
                                }
                                value={form.data.currency}
                                onChange={(event) =>
                                    form.setData(
                                        'currency',
                                        event.target.value
                                            .toUpperCase()
                                            .slice(0, 3),
                                    )
                                }
                                placeholder="EUR"
                                maxLength={3}
                                required
                                className="disabled:cursor-not-allowed disabled:opacity-70"
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            نام مؤسسه (اختیاری)
                            <Input
                                value={form.data.institution_name}
                                onChange={(event) =>
                                    form.setData(
                                        'institution_name',
                                        event.target.value,
                                    )
                                }
                                maxLength={120}
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            شناسه نمایشی (اختیاری)
                            <Input
                                value={form.data.reference_hint}
                                onChange={(event) =>
                                    form.setData(
                                        'reference_hint',
                                        event.target.value,
                                    )
                                }
                                maxLength={32}
                            />
                        </label>
                        <div className="flex items-end gap-2">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'در حال ذخیره…'
                                    : 'ذخیره حساب'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowForm(false)}
                            >
                                انصراف
                            </Button>
                        </div>
                        {Object.values(form.errors).length > 0 && (
                            <p
                                role="alert"
                                className="text-sm text-destructive sm:col-span-2 lg:col-span-3"
                            >
                                {Object.values(form.errors).join(' · ')}
                            </p>
                        )}
                        {editing?.hasTransactions && (
                            <p
                                id="account-locked-fields-help"
                                className="text-xs text-muted-foreground sm:col-span-2 lg:col-span-3"
                            >
                                این حساب سابقه دفترکل دارد؛ برای حفظ صحت سوابق،
                                نوع و واحد پول آن قفل شده‌اند. نام و اطلاعات
                                نمایشی همچنان قابل ویرایش هستند.
                            </p>
                        )}
                    </form>
                </SectionCard>
            )}

            <SectionCard
                title="فهرست حساب‌ها"
                description="جست‌وجو و فیلتر حساب‌های متصل به دفترکل"
            >
                <div className="mb-4 flex flex-col gap-3 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="absolute top-3 right-3 size-4 text-muted-foreground" />
                        <Input
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            className="pr-9"
                            placeholder="جست‌وجوی نام، واحد پول یا شناسه..."
                            aria-label="جست‌وجوی حساب"
                        />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {['همه', 'بانکی', 'نقدی', 'کیف پول', 'سایر'].map(
                            (value) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={
                                        kind === value ? 'default' : 'outline'
                                    }
                                    aria-pressed={kind === value}
                                    onClick={() => setKind(value)}
                                >
                                    {value}
                                </Button>
                            ),
                        )}
                    </div>
                </div>
                <div className="grid gap-3 md:grid-cols-2">
                    {rows.map((account) => (
                        <article
                            key={account.id}
                            className="rounded-xl border p-4"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <div className="rounded-xl bg-primary/10 p-3 text-primary">
                                        <Wallet className="size-5" />
                                    </div>
                                    <div>
                                        <h3 className="font-semibold">
                                            {account.name}
                                        </h3>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {typeLabels[account.type]} ·{' '}
                                            {account.currency} · #{account.id}
                                        </p>
                                    </div>
                                </div>
                                <span className="rounded-full bg-muted px-2.5 py-1 text-xs">
                                    {account.isActive ? 'فعال' : 'غیرفعال'}
                                </span>
                            </div>
                            <p
                                className="mt-5 text-2xl font-bold tabular-nums"
                                dir="ltr"
                            >
                                {account.balance}{' '}
                                <span className="text-sm font-medium">
                                    {account.currency}
                                </span>
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {account.institutionName || 'بدون مؤسسه ثبت‌شده'}
                                {account.referenceHint
                                    ? ` · ${account.referenceHint}`
                                    : ''}
                            </p>
                            {account.sharedWorkspaces &&
                                account.sharedWorkspaces.some(
                                    (name) => name !== workspace.name,
                                ) && (
                                    <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                        در کسب‌وکارهای شما:{' '}
                                        {account.sharedWorkspaces
                                            .filter(
                                                (name) =>
                                                    name !== workspace.name,
                                            )
                                            .join('، ')}
                                    </p>
                                )}
                            <div className="mt-4 flex flex-wrap justify-between gap-2 border-t pt-3">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => openEdit(account)}
                                >
                                    ویرایش
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={updatingAccountId !== null}
                                    onClick={() => toggleStatus(account)}
                                >
                                    {updatingAccountId === account.id
                                        ? 'در حال ذخیره…'
                                        : account.isActive
                                          ? 'غیرفعال‌سازی'
                                          : 'فعال‌سازی'}
                                </Button>
                            </div>
                        </article>
                    ))}
                </div>
                {rows.length === 0 && (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        حسابی با این فیلتر پیدا نشد.
                    </p>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
