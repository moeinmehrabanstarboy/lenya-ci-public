import { useMemo, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Landmark, Plus, Search, Wallet, WalletCards } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDecimalAmountInLocale } from '@/lib/finance';
import { normalizeLocale, translate } from '@/lib/locale';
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

const typeLabelKeys: Record<Account['type'], string> = {
    bank: 'personalFinance.overview.accountType.bank',
    cash: 'personalFinance.overview.accountType.cash',
    wallet: 'personalFinance.overview.accountType.wallet',
    other: 'personalFinance.overview.accountType.other',
};

export default function PersonalFinanceAccounts({
    accounts,
    workspace,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const t = (
        key: string,
        replacements?: Readonly<Record<string, string | number>>,
    ) => translate(locale, key, replacements);
    const [query, setQuery] = useState('');
    const [kind, setKind] = useState('all');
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
                    (kind === 'all' || typeLabelKeys[account.type] === kind) &&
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

        const message = t(
            account.isActive
                ? 'personalFinance.accounts.status.confirmDeactivate'
                : 'personalFinance.accounts.status.confirmActivate',
            { name: account.name },
        );

        if (!window.confirm(message)) return;

        setUpdatingAccountId(account.id);
        setStatusFeedback({
            type: 'status',
            message: t('personalFinance.accounts.status.pending'),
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
                            ? t('personalFinance.accounts.status.deactivated')
                            : t('personalFinance.accounts.status.activated'),
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message: t('personalFinance.accounts.status.error'),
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
            title={t('personalFinance.accounts.title')}
            subtitle={t('personalFinance.accounts.subtitle', {
                workspace: workspace.name,
            })}
            active="/personal-finance/accounts"
            live
            actions={
                <Button
                    onClick={openCreate}
                    data-lenya-tour-target="finance-accounts-create"
                >
                    <Plus className="size-4" />{' '}
                    {t('personalFinance.accounts.action.create')}
                </Button>
            }
        >
            <section
                className="grid gap-3 sm:grid-cols-3"
                data-lenya-tour-target="finance-accounts-overview"
            >
                <MetricCard
                    label={t('personalFinance.accounts.metric.total')}
                    value={String(accounts.length)}
                    hint={t('personalFinance.accounts.metric.totalHint')}
                    icon={<WalletCards className="size-5" />}
                />
                <MetricCard
                    label={t('personalFinance.accounts.metric.active')}
                    value={String(activeCount)}
                    hint={t('personalFinance.accounts.metric.activeHint')}
                    icon={<Wallet className="size-5" />}
                />
                <MetricCard
                    label={t('personalFinance.accounts.metric.currencies')}
                    value={String(currencies.length)}
                    hint={t('personalFinance.accounts.metric.currenciesHint')}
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
                    title={t(
                        editing
                            ? 'personalFinance.accounts.form.editTitle'
                            : 'personalFinance.accounts.form.createTitle',
                    )}
                    description={t('personalFinance.accounts.form.description')}
                >
                    <form
                        onSubmit={submit}
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <label className="space-y-1 text-sm">
                            {t('personalFinance.accounts.field.name')}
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
                            {t('personalFinance.accounts.field.type')}
                            <FinanceSelect
                                value={form.data.type}
                                onValueChange={(value) =>
                                    form.setData(
                                        'type',
                                        value as Account['type'],
                                    )
                                }
                                ariaLabel={t(
                                    'personalFinance.accounts.field.typeAria',
                                )}
                                ariaDescribedBy={
                                    editing?.hasTransactions
                                        ? 'account-locked-fields-help'
                                        : undefined
                                }
                                placeholder={t(
                                    'personalFinance.accounts.field.typePlaceholder',
                                )}
                                menuLabel={t(
                                    'personalFinance.accounts.field.typeMenu',
                                )}
                                density="compact"
                                disabled={Boolean(editing?.hasTransactions)}
                                options={[
                                    {
                                        value: 'bank',
                                        label: t(
                                            'personalFinance.overview.accountType.bank',
                                        ),
                                        description: t(
                                            'personalFinance.accounts.option.bankDescription',
                                        ),
                                        tone: 'sky',
                                        icon: <Landmark className="size-4" />,
                                    },
                                    {
                                        value: 'cash',
                                        label: t(
                                            'personalFinance.overview.accountType.cash',
                                        ),
                                        description: t(
                                            'personalFinance.accounts.option.cashDescription',
                                        ),
                                        tone: 'emerald',
                                        icon: <Wallet className="size-4" />,
                                    },
                                    {
                                        value: 'wallet',
                                        label: t(
                                            'personalFinance.overview.accountType.wallet',
                                        ),
                                        description: t(
                                            'personalFinance.accounts.option.walletDescription',
                                        ),
                                        tone: 'violet',
                                        icon: (
                                            <WalletCards className="size-4" />
                                        ),
                                    },
                                    {
                                        value: 'other',
                                        label: t(
                                            'personalFinance.overview.accountType.other',
                                        ),
                                        description: t(
                                            'personalFinance.accounts.option.otherDescription',
                                        ),
                                        tone: 'slate',
                                    },
                                ]}
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            {t('personalFinance.accounts.field.currency')}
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
                            {t('personalFinance.accounts.field.institution')}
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
                            {t('personalFinance.accounts.field.reference')}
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
                                    ? t('personalFinance.accounts.form.saving')
                                    : t('personalFinance.accounts.form.save')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowForm(false)}
                            >
                                {t('personalFinance.accounts.form.cancel')}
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
                                {t('personalFinance.accounts.form.lockedHelp')}
                            </p>
                        )}
                    </form>
                </SectionCard>
            )}

            <SectionCard
                title={t('personalFinance.accounts.list.title')}
                description={t('personalFinance.accounts.list.description')}
            >
                <div className="mb-4 flex flex-col gap-3 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="absolute top-3 right-3 size-4 text-muted-foreground" />
                        <Input
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            className="pr-9"
                            placeholder={t(
                                'personalFinance.accounts.search.placeholder',
                            )}
                            aria-label={t(
                                'personalFinance.accounts.search.aria',
                            )}
                        />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {[
                            {
                                value: 'all',
                                label: t('personalFinance.accounts.filter.all'),
                            },
                            {
                                value: 'bank',
                                label: t(
                                    'personalFinance.overview.accountType.bank',
                                ),
                            },
                            {
                                value: 'cash',
                                label: t(
                                    'personalFinance.overview.accountType.cash',
                                ),
                            },
                            {
                                value: 'wallet',
                                label: t(
                                    'personalFinance.overview.accountType.wallet',
                                ),
                            },
                            {
                                value: 'other',
                                label: t(
                                    'personalFinance.overview.accountType.other',
                                ),
                            },
                        ].map(({ value, label }) => (
                            <Button
                                key={value}
                                size="sm"
                                variant={kind === value ? 'default' : 'outline'}
                                aria-pressed={kind === value}
                                onClick={() => setKind(value)}

                                className="min-h-11"
                            >
                                {label}
                            </Button>
                        ))}
                    </div>
                </div>
                <div
                    className="grid gap-3 md:grid-cols-2"
                    data-lenya-tour-target="finance-accounts-list"
                >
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
                                            {t(typeLabelKeys[account.type])} ·{' '}
                                            {account.currency} · #{account.id}
                                        </p>
                                    </div>
                                </div>
                                <span className="rounded-full bg-muted px-2.5 py-1 text-xs">
                                    {t(
                                        account.isActive
                                            ? 'personalFinance.accounts.status.active'
                                            : 'personalFinance.accounts.status.inactive',
                                    )}
                                </span>
                            </div>
                            <p
                                className="mt-5 text-2xl font-bold tabular-nums"
                                dir="ltr"
                            >
                                {formatDecimalAmountInLocale(
                                    account.balance,
                                    locale,
                                )}{' '}
                                <span className="text-sm font-medium">
                                    {account.currency}
                                </span>
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {account.institutionName ||
                                    t(
                                        'personalFinance.accounts.institution.unknown',
                                    )}
                                {account.referenceHint
                                    ? ` · ${account.referenceHint}`
                                    : ''}
                            </p>
                            {account.sharedWorkspaces &&
                                account.sharedWorkspaces.some(
                                    (name) => name !== workspace.name,
                                ) && (
                                    <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                        {t(
                                            'personalFinance.accounts.sharedWorkspaces',
                                            {
                                                workspaces: new Intl.ListFormat(
                                                    locale,
                                                ).format(
                                                    account.sharedWorkspaces.filter(
                                                        (name) =>
                                                            name !==
                                                            workspace.name,
                                                    ),
                                                ),
                                            },
                                        )}
                                    </p>
                                )}
                            <div className="mt-4 flex flex-wrap justify-between gap-2 border-t pt-3">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => openEdit(account)}

                                    className="min-h-11"
                                >
                                    {t('personalFinance.accounts.action.edit')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={updatingAccountId !== null}
                                    onClick={() => toggleStatus(account)}

                                    className="min-h-11"
                                >
                                    {updatingAccountId === account.id
                                        ? t(
                                              'personalFinance.accounts.state.saving',
                                          )
                                        : account.isActive
                                          ? t(
                                                'personalFinance.accounts.action.deactivate',
                                            )
                                          : t(
                                                'personalFinance.accounts.action.activate',
                                            )}
                                </Button>
                            </div>
                        </article>
                    ))}
                </div>
                {rows.length === 0 && (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {t('personalFinance.accounts.empty')}
                    </p>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
