import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import WorkspaceIntegrationCredentialsController from '@/actions/App/Http/Controllers/Workspaces/WorkspaceIntegrationCredentialsController';
import WorkspaceIntegrationHealthController from '@/actions/App/Http/Controllers/Workspaces/WorkspaceIntegrationHealthController';
import type { FormEvent } from 'react';
import {
    ArrowLeft,
    KeyRound,
    LockKeyhole,
    RefreshCw,
    ShieldCheck,
    Trash2,
} from 'lucide-react';

type Credential = {
    id: number;
    provider: string;
    credential_key: string;
    status: 'active' | 'revoked';
    version: number;
    rotated_at: string | null;
    revoked_at: string | null;
    updated_at: string;
};

type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    credentials: Credential[];
};

const inputClass =
    'h-11 w-full rounded-xl border border-input bg-background px-3 text-sm shadow-sm outline-none transition focus-visible:ring-2 focus-visible:ring-ring';

export default function IntegrationCredentials({
    workspace,
    canManage,
    credentials,
}: Props) {
    const form = useForm({ provider: '', credential_key: '', password: '' });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(
            WorkspaceIntegrationCredentialsController.store.url({
                workspace: workspace.id,
            }),
            {
                preserveScroll: true,
                onFinish: () => form.reset('password'),
            },
        );
    };

    const revoke = (credentialId: number) => {
        if (
            !window.confirm(
                'این اعتبارنامه از دسترس Adapterها خارج شود؟ سابقه رمزنگاری‌شده حذف نخواهد شد.',
            )
        ) {
            return;
        }

        router.delete(
            WorkspaceIntegrationCredentialsController.revoke.url({
                workspace: workspace.id,
                credential: credentialId,
            }),
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title={'اعتبارنامه‌های اتصال — ' + workspace.name} />
            <main
                dir="rtl"
                className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 sm:px-6 lg:py-8"
            >
                <PageContextHeader
                                    title={<>اعتبارنامه‌های یکپارچگی</>}
                                    description={<>{workspace.name}</>}
                                    actions={<>
                <div className="flex items-start gap-3">
                                        <div className="rounded-2xl border bg-muted p-3">
                                            <KeyRound className="size-5" />
                                        </div>
                                        
                                    </div>
                                    <Link
                                        href={WorkspaceIntegrationHealthController.index.url({
                                            workspace: workspace.id,
                                        })}
                                        className="inline-flex h-10 items-center gap-2 rounded-xl border px-3 text-sm transition hover:bg-muted"
                                    >
                                        <ArrowLeft className="size-4" />
                                        سلامت اتصال‌ها
                                    </Link>
                </>}
                                ></PageContextHeader>

                <section className="rounded-2xl border bg-card p-5">
                    <div className="flex items-start gap-3">
                        <ShieldCheck className="mt-0.5 size-5 text-muted-foreground" />
                        <div className="space-y-1">
                            <h2 className="font-semibold">
                                ذخیره‌سازی امن و یک‌طرفه
                            </h2>
                            <p className="text-sm leading-6 text-muted-foreground">
                                مقادیر با کلید رمزنگاری برنامه ذخیره می‌شوند.
                                مقدار قبلی هیچ‌وقت در صفحه بازگردانده نمی‌شود؛
                                برای تغییر، نسخه جدید ثبت کنید. لغو اعتبارنامه
                                آن را از دسترس Adapterها خارج می‌کند و سابقه
                                Audit حفظ می‌شود.
                            </p>
                        </div>
                    </div>
                </section>

                {canManage && (
                    <section className="space-y-4 rounded-2xl border bg-card p-5">
                        <div className="flex items-center gap-2">
                            <LockKeyhole className="size-5" />
                            <h2 className="font-semibold">
                                ثبت یا چرخش اعتبارنامه
                            </h2>
                        </div>
                        <form
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-2"
                        >
                            <label className="space-y-2 text-sm">
                                <span className="font-medium">
                                    شناسه Provider
                                </span>
                                <input
                                    value={form.data.provider}
                                    onChange={(event) =>
                                        form.setData(
                                            'provider',
                                            event.target.value,
                                        )
                                    }
                                    className={inputClass}
                                    placeholder="مثلاً hotel_channel"
                                    autoComplete="off"
                                    maxLength={60}
                                    required
                                />
                                {form.errors.provider && (
                                    <span className="text-xs text-destructive">
                                        {form.errors.provider}
                                    </span>
                                )}
                            </label>
                            <label className="space-y-2 text-sm">
                                <span className="font-medium">
                                    نام اعتبارنامه
                                </span>
                                <input
                                    value={form.data.credential_key}
                                    onChange={(event) =>
                                        form.setData(
                                            'credential_key',
                                            event.target.value,
                                        )
                                    }
                                    className={inputClass}
                                    placeholder="مثلاً api_key یا client_secret"
                                    autoComplete="off"
                                    maxLength={80}
                                    required
                                />
                                {form.errors.credential_key && (
                                    <span className="text-xs text-destructive">
                                        {form.errors.credential_key}
                                    </span>
                                )}
                            </label>
                            <label className="space-y-2 text-sm md:col-span-2">
                                <span className="font-medium">
                                    مقدار محرمانه
                                </span>
                                <input
                                    type="password"
                                    value={form.data.password}
                                    onChange={(event) =>
                                        form.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                    className={inputClass}
                                    placeholder="مقدار فقط هنگام ذخیره ارسال می‌شود"
                                    autoComplete="new-password"
                                    maxLength={8192}
                                    required
                                />
                                {form.errors.password && (
                                    <span className="text-xs text-destructive">
                                        {form.errors.password}
                                    </span>
                                )}
                            </label>
                            <div className="flex flex-wrap items-center gap-3 md:col-span-2">
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <RefreshCw className="size-4" />
                                    {form.processing
                                        ? 'در حال ذخیره…'
                                        : 'ذخیره امن / چرخش'}
                                </button>
                                <p className="text-xs text-muted-foreground">
                                    کلیدها و مقدار محرمانه در خروجی صفحه یا
                                    Audit Log قرار نمی‌گیرند.
                                </p>
                            </div>
                        </form>
                    </section>
                )}

                <section className="space-y-3 rounded-2xl border bg-card p-5">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="font-semibold">فهرست اعتبارنامه‌ها</h2>
                        <span className="text-xs text-muted-foreground">
                            {credentials.length} مورد
                        </span>
                    </div>
                    {credentials.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                            هنوز اعتبارنامه‌ای برای این Workspace ثبت نشده است.
                        </p>
                    ) : (
                        <div className="divide-y">
                            {credentials.map((credential) => (
                                <article
                                    key={credential.id}
                                    className="flex flex-wrap items-center justify-between gap-3 py-4"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span
                                                className="font-medium"
                                                dir="ltr"
                                            >
                                                {credential.provider}
                                            </span>
                                            <span className="text-muted-foreground">
                                                /
                                            </span>
                                            <span className="text-sm" dir="ltr">
                                                {credential.credential_key}
                                            </span>
                                            <span
                                                className={
                                                    credential.status ===
                                                    'active'
                                                        ? 'rounded-full bg-emerald-500/10 px-2 py-1 text-xs text-emerald-700 dark:text-emerald-300'
                                                        : 'rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground'
                                                }
                                            >
                                                {credential.status === 'active'
                                                    ? 'فعال'
                                                    : 'لغوشده'}
                                            </span>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            نسخه {credential.version} · آخرین
                                            تغییر:{' '}
                                            {new Date(
                                                credential.updated_at,
                                            ).toLocaleString()}
                                        </p>
                                    </div>
                                    {canManage &&
                                        credential.status === 'active' && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    revoke(credential.id)
                                                }
                                                className="inline-flex h-9 items-center gap-2 rounded-xl border px-3 text-sm text-destructive transition hover:bg-destructive/5"
                                            >
                                                <Trash2 className="size-4" />
                                                لغو دسترسی
                                            </button>
                                        )}
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
