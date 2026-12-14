import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ArrowRight, Plus, Search, X, BarChart3 } from 'lucide-react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import BranchCard, {
    type CoreBranch,
} from '@/components/workspaces/core/BranchCard';
import WorkspaceEmptyState from '@/components/workspaces/core/WorkspaceEmptyState';

type Branch = CoreBranch;
type BranchPage = {
    data: Branch[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
type Props = {
    workspace: { id: number; name: string; organization: string };
    branches: BranchPage;
    replacementBranches: Pick<Branch, 'id' | 'name' | 'code'>[];
    branchQuota: {
        limit: number | null;
        used: number;
        remaining: number | null;
    };
    isReadOnly: boolean;
    canManageBranches: boolean;
    filters: {
        search: string;
        status: 'all' | 'active' | 'inactive';
        per_page: number;
    };
};
type BranchForm = {
    name: string;
    phone: string;
    email: string;
    country_code: string;
    province: string;
    city: string;
    address: string;
    postal_code: string;
    is_main: boolean;
    status: string;
};

const defaults: BranchForm = {
    name: '',
    phone: '',
    email: '',
    country_code: '',
    province: '',
    city: '',
    address: '',
    postal_code: '',
    is_main: false,
    status: 'active',
};

const textFields: {
    key: keyof Omit<BranchForm, 'is_main' | 'status'>;
    label: string;
    type?: string;
    required?: boolean;
    maxLength?: number;
}[] = [
    { key: 'name', label: 'نام شعبه', required: true, maxLength: 150 },
    { key: 'phone', label: 'تلفن', maxLength: 30 },
    { key: 'email', label: 'ایمیل', type: 'email', maxLength: 150 },
    { key: 'country_code', label: 'کد کشور (دو حرفی)', maxLength: 2 },
    { key: 'province', label: 'استان / ایالت', maxLength: 100 },
    { key: 'city', label: 'شهر', maxLength: 100 },
    { key: 'postal_code', label: 'کد پستی', maxLength: 20 },
];

export default function WorkspaceBranches({
    workspace,
    branches,
    replacementBranches,
    branchQuota,
    isReadOnly,
    canManageBranches,
    filters,
}: Props) {
    const [editing, setEditing] = useState<Branch | null>(null);
    const [pendingDelete, setPendingDelete] = useState<Branch | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [replacementBranchId, setReplacementBranchId] = useState<number | ''>(
        '',
    );
    const [deleteError, setDeleteError] = useState('');
    const [feedback, setFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const [search, setSearch] = useState(filters.search);
    const [statusFilter, setStatusFilter] = useState<
        'all' | 'active' | 'inactive'
    >(filters.status);
    const form = useForm<BranchForm>(defaults);
    const visibleBranches = branches.data;

    function applyFilters() {
        router.get(
            '/workspaces/' + workspace.id + '/branches',
            {
                search: search.trim(),
                status: statusFilter === 'all' ? '' : statusFilter,
                per_page: filters.per_page,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        const wasEditing = Boolean(editing);
        setFeedback({
            type: 'status',
            message: wasEditing
                ? 'در حال ذخیره تغییرات شعبه…'
                : 'در حال ثبت شعبه…',
        });
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
                form.reset();
                form.clearErrors();
                setFeedback({
                    type: 'status',
                    message: wasEditing
                        ? 'تغییرات شعبه با موفقیت ذخیره شد.'
                        : 'شعبه جدید با موفقیت ثبت شد.',
                });
            },
            onError: () =>
                setFeedback({
                    type: 'alert',
                    message:
                        'ثبت اطلاعات شعبه انجام نشد. خطاهای فرم را بررسی کنید.',
                }),
        };
        if (editing) {
            form.put('/branches/' + editing.id, options);
        } else {
            form.post('/workspaces/' + workspace.id + '/branches', options);
        }
    }

    function edit(branch: Branch) {
        setEditing(branch);
        setPendingDelete(null);
        setReplacementBranchId('');
        setDeleteError('');
        form.setData({
            name: branch.name,
            phone: branch.phone ?? '',
            email: branch.email ?? '',
            country_code: branch.country_code ?? '',
            province: branch.province ?? '',
            city: branch.city ?? '',
            address: branch.address ?? '',
            postal_code: branch.postal_code ?? '',
            is_main: branch.is_main,
            status: branch.status,
        });
        form.clearErrors();
        document
            .getElementById('branch-form')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function cancelEdit() {
        setEditing(null);
        setPendingDelete(null);
        setReplacementBranchId('');
        setDeleteError('');
        form.reset();
        form.clearErrors();
    }

    function requestDelete(branch: Branch) {
        if (deleting) return;
        const replacement = branch.is_main
            ? replacementBranches.find(
                  (candidate) => candidate.id !== branch.id,
              )
            : undefined;
        setReplacementBranchId(replacement?.id ?? '');
        setDeleteError('');
        setPendingDelete(branch);
    }

    function confirmDelete() {
        if (!pendingDelete || deleting) return;
        if (pendingDelete.is_main && replacementBranchId === '') {
            setDeleteError(
                'برای حذف شعبه اصلی، یک شعبه فعال جایگزین انتخاب کنید.',
            );
            return;
        }
        setDeleteError('');
        router.delete('/branches/' + pendingDelete.id, {
            data: pendingDelete.is_main
                ? { replacement_branch_id: replacementBranchId }
                : {},
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onSuccess: () => {
                setPendingDelete(null);
                setReplacementBranchId('');
                setFeedback({
                    type: 'status',
                    message: pendingDelete.is_main
                        ? 'شعبه حذف شد و شعبه جایگزین به‌عنوان شعبه اصلی تعیین شد.'
                        : 'شعبه با موفقیت حذف شد.',
                });
            },
            onError: (errors) =>
                setDeleteError(
                    errors.replacement_branch_id ??
                        'حذف شعبه انجام نشد. دسترسی و وضعیت وابستگی‌های شعبه را بررسی کنید.',
                ),
            onFinish: () => setDeleting(false),
        });
    }

    return (
        <>
            <Head title={'مدیریت شعب ' + workspace.name} />
            <main
                dir="rtl"
                className="workspace-command-page workspace-command-page--branches workspace-branches-page mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="workspace-branches-header flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <Link
                            href="/dashboard"
                            className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowRight aria-hidden="true" className="size-4" />
                            بازگشت به داشبورد
                        </Link>
                        <h1 className="text-2xl font-bold">مدیریت شعب</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {workspace.name} · {workspace.organization}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" asChild>
                            <Link
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/branch-reports'
                                }
                            >
                                <BarChart3
                                    aria-hidden="true"
                                    className="ml-2 size-4"
                                />
                                گزارش و مقایسه شعب
                            </Link>
                        </Button>
                        {canManageBranches && (
                            <Button
                                type="button"
                                disabled={
                                    branchQuota.remaining === 0 || isReadOnly
                                }
                                onClick={() => {
                                    cancelEdit();
                                    document
                                        .getElementById('branch-form')
                                        ?.scrollIntoView({
                                            behavior: 'smooth',
                                        });
                                }}
                            >
                                <Plus
                                    aria-hidden="true"
                                    className="ml-2 size-4"
                                />
                                افزودن شعبه
                            </Button>
                        )}
                    </div>
                </header>

                <p
                    className="workspace-branches-quota rounded-lg border px-4 py-3 text-sm text-muted-foreground"
                    aria-live="polite"
                >
                    {branchQuota.limit === null
                        ? 'سقف تعداد شعب در پلن فعلی تعیین نشده است.'
                        : 'ظرفیت شعب: ' +
                          branchQuota.used.toLocaleString('fa-IR') +
                          ' از ' +
                          branchQuota.limit.toLocaleString('fa-IR') +
                          ' · باقی‌مانده: ' +
                          (branchQuota.remaining ?? 0).toLocaleString('fa-IR')}
                    {branchQuota.remaining === 0
                        ? ' · ظرفیت تکمیل شده است؛ برای ایجاد شعبه جدید ابتدا یک شعبه را حذف کنید یا پلن را ارتقا دهید.'
                        : ''}
                    {isReadOnly
                        ? ' · این فضای کاری به‌دلیل سهمیه پلن در حالت فقط‌خواندنی است.'
                        : ''}
                </p>

                {feedback && (
                    <p
                        role={feedback.type}
                        aria-live={
                            feedback.type === 'alert' ? 'assertive' : 'polite'
                        }
                        aria-atomic="true"
                        className="workspace-branches-feedback rounded-lg border px-4 py-3 text-sm"
                    >
                        {feedback.message}
                    </p>
                )}

                {canManageBranches && (
                    <section
                        id="branch-form"
                        className="workspace-branches-form scroll-mt-6 rounded-xl border bg-card p-4 sm:p-6"
                    >
                        <div className="mb-5">
                            <h2 className="font-semibold">
                                {editing ? 'ویرایش شعبه' : 'افزودن شعبه جدید'}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                فیلدهای این فرم با قرارداد فعلی ثبت و ویرایش شعب
                                هماهنگ هستند.
                            </p>
                        </div>
                        <form onSubmit={submit} className="space-y-5">
                            <div className="grid gap-4 sm:grid-cols-2">
                                {textFields.map(
                                    ({
                                        key,
                                        label,
                                        type,
                                        required,
                                        maxLength,
                                    }) => (
                                        <div key={key} className="space-y-2">
                                            <Label htmlFor={'branch-' + key}>
                                                {label}
                                                {required ? ' *' : ''}
                                            </Label>
                                            <Input
                                                id={'branch-' + key}
                                                type={type ?? 'text'}
                                                required={required}
                                                maxLength={maxLength}
                                                value={form.data[key]}
                                                onChange={(event) =>
                                                    form.setData(
                                                        key,
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    form.errors[key],
                                                )}
                                            />
                                            <InputError
                                                message={form.errors[key]}
                                            />
                                        </div>
                                    ),
                                )}
                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="branch-address">
                                        نشانی
                                    </Label>
                                    <textarea
                                        id="branch-address"
                                        rows={3}
                                        maxLength={1000}
                                        value={form.data.address}
                                        onChange={(event) =>
                                            form.setData(
                                                'address',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.address,
                                        )}
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    />
                                    <InputError message={form.errors.address} />
                                </div>
                            </div>

                            <div className="flex flex-col gap-4 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex flex-wrap items-center gap-5">
                                    <label className="inline-flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4 rounded border-input accent-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            checked={form.data.is_main}
                                            onChange={(event) =>
                                                form.setData(
                                                    'is_main',
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        شعبه اصلی
                                    </label>
                                    <div className="flex items-center gap-2">
                                        <Label htmlFor="branch-status">
                                            وضعیت
                                        </Label>
                                        <select
                                            id="branch-status"
                                            value={form.data.status}
                                            onChange={(event) =>
                                                form.setData(
                                                    'status',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="active">فعال</option>
                                            <option value="inactive">
                                                غیرفعال
                                            </option>
                                        </select>
                                    </div>
                                    <InputError message={form.errors.is_main} />
                                    <InputError message={form.errors.status} />
                                </div>
                                <div className="flex gap-2">
                                    {editing && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={cancelEdit}
                                        >
                                            <X
                                                aria-hidden="true"
                                                className="ml-1 size-4"
                                            />
                                            انصراف
                                        </Button>
                                    )}
                                    <Button
                                        type="submit"
                                        disabled={
                                            form.processing ||
                                            (!editing &&
                                                (branchQuota.remaining === 0 ||
                                                    isReadOnly))
                                        }
                                    >
                                        {form.processing
                                            ? 'در حال ذخیره...'
                                            : editing
                                              ? 'ذخیره تغییرات'
                                              : 'ثبت شعبه'}
                                    </Button>
                                </div>
                            </div>
                            {Object.keys(form.errors).length > 0 && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    ثبت اطلاعات با خطا روبه‌رو شد؛ موارد مشخص‌شده
                                    را اصلاح کنید.
                                </p>
                            )}
                        </form>
                    </section>
                )}

                <section className="workspace-branches-list space-y-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold">
                                فهرست شعب (
                                {branches.total.toLocaleString('fa-IR')})
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                شعبه اصلی در ابتدای فهرست نمایش داده می‌شود.
                            </p>
                            <p
                                className="mt-1 text-xs text-muted-foreground"
                                aria-live="polite"
                                aria-atomic="true"
                            >
                                نمایش {branches.from ?? 0} تا {branches.to ?? 0}{' '}
                                از {branches.total.toLocaleString('fa-IR')} شعبه
                            </p>
                        </div>
                        <div className="workspace-branches-toolbar grid gap-2 sm:grid-cols-[minmax(14rem,1fr)_10rem_auto]">
                            <div className="relative">
                                <Search
                                    aria-hidden="true"
                                    className="absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    aria-label="جست‌وجوی شعب"
                                    placeholder="جست‌وجو بر اساس نام، کد یا شهر"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="pr-9"
                                />
                            </div>
                            <select
                                aria-label="فیلتر وضعیت شعبه"
                                value={statusFilter}
                                onChange={(event) =>
                                    setStatusFilter(
                                        event.target
                                            .value as typeof statusFilter,
                                    )
                                }
                                className="h-10 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="all">همه وضعیت‌ها</option>
                                <option value="active">فعال</option>
                                <option value="inactive">غیرفعال</option>
                            </select>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={applyFilters}
                            >
                                اعمال فیلتر
                            </Button>
                        </div>
                    </div>

                    {branches.total === 0 ? (
                        <WorkspaceEmptyState
                            title="هنوز شعبه‌ای ثبت نشده است"
                            description="برای مدیریت چند موقعیت کاری، اولین شعبه را اضافه کنید. در صورت ایجاد خودکار شعبه اصلی، آن شعبه در فهرست مشخص می‌شود."
                        />
                    ) : visibleBranches.length === 0 ? (
                        <div className="workspace-branches-no-results rounded-xl border border-dashed p-8 text-center">
                            <p className="font-medium">نتیجه‌ای پیدا نشد</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                عبارت جست‌وجو یا فیلتر وضعیت را تغییر دهید.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-4"
                                onClick={() => {
                                    setSearch('');
                                    setStatusFilter('all');
                                }}
                            >
                                پاک‌کردن جست‌وجو و فیلترها
                            </Button>
                        </div>
                    ) : (
                        <div className="grid gap-3">
                            {visibleBranches.map((branch) => (
                                <BranchCard
                                    key={branch.id}
                                    branch={branch}
                                    canManageBranches={canManageBranches}
                                    onEdit={edit}
                                    onDelete={requestDelete}
                                />
                            ))}
                        </div>
                    )}

                    {branches.last_page > 1 && (
                        <div className="workspace-branches-pagination flex flex-col gap-3 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-muted-foreground">
                                صفحه{' '}
                                {branches.current_page.toLocaleString('fa-IR')}{' '}
                                از {branches.last_page.toLocaleString('fa-IR')}
                            </p>
                            <div className="flex gap-2">
                                {branches.prev_page_url && (
                                    <Link
                                        href={branches.prev_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        صفحه قبل
                                    </Link>
                                )}
                                {branches.next_page_url && (
                                    <Link
                                        href={branches.next_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        صفحه بعد
                                    </Link>
                                )}
                            </div>
                        </div>
                    )}
                </section>

                {pendingDelete && (
                    <section
                        role="group"
                        aria-labelledby="delete-branch-title"
                        aria-describedby="delete-branch-description"
                        className="workspace-branches-delete rounded-xl border border-destructive/30 bg-destructive/5 p-4 sm:p-5"
                    >
                        <h2 id="delete-branch-title" className="font-semibold">
                            تأیید حذف شعبه
                        </h2>
                        <p
                            id="delete-branch-description"
                            className="mt-1 text-sm text-muted-foreground"
                        >
                            آیا از حذف «{pendingDelete.name}» مطمئن هستید؟
                            {pendingDelete.is_main
                                ? ' حذف شعبه اصلی فقط با تعیین یک شعبه فعال جایگزین انجام می‌شود.'
                                : ' سوابق وابسته مانع حذف فیزیکی خواهند شد.'}
                        </p>
                        {pendingDelete.is_main && (
                            <div className="mt-4 max-w-md space-y-2">
                                <Label htmlFor="replacement-branch">
                                    شعبه اصلی جایگزین
                                </Label>
                                <select
                                    id="replacement-branch"
                                    value={replacementBranchId}
                                    onChange={(event) =>
                                        setReplacementBranchId(
                                            event.target.value
                                                ? Number(event.target.value)
                                                : '',
                                        )
                                    }
                                    className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">انتخاب شعبه فعال</option>
                                    {replacementBranches
                                        .filter(
                                            (branch) =>
                                                branch.id !== pendingDelete.id,
                                        )
                                        .map((branch) => (
                                            <option
                                                key={branch.id}
                                                value={branch.id}
                                            >
                                                {branch.name} ({branch.code})
                                            </option>
                                        ))}
                                </select>
                                {!replacementBranches.some(
                                    (branch) => branch.id !== pendingDelete.id,
                                ) && (
                                    <p className="text-sm text-destructive">
                                        شعبه فعال دیگری برای جایگزینی وجود
                                        ندارد؛ ابتدا یک شعبه فعال ایجاد کنید.
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={
                                    deleting ||
                                    (pendingDelete.is_main &&
                                        replacementBranchId === '')
                                }
                                onClick={confirmDelete}
                            >
                                {deleting ? 'در حال حذف...' : 'حذف شعبه'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={deleting}
                                onClick={() => {
                                    setPendingDelete(null);
                                    setReplacementBranchId('');
                                    setDeleteError('');
                                }}
                            >
                                انصراف
                            </Button>
                        </div>
                        {(deleting || deleteError) && (
                            <p
                                role={deleteError ? 'alert' : 'status'}
                                aria-live={deleteError ? 'assertive' : 'polite'}
                                aria-atomic="true"
                                className="mt-3 text-sm text-muted-foreground"
                            >
                                {deleting ? 'در حال حذف شعبه...' : deleteError}
                            </p>
                        )}
                    </section>
                )}
            </main>
        </>
    );
}
