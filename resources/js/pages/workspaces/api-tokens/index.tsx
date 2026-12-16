import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Token = {
    id: number;
    name: string;
    prefix: string;
    scopes: string[];
    lastUsedAt: string | null;
    expiresAt: string | null;
    revokedAt: string | null;
    createdAt: string;
};
type Props = {
    workspace: { id: number };
    canManage: boolean;
    tokens: Token[];
    availableScopes: string[];
    createdToken: string | null;
    flash?: { success?: string };
};

const scopeLabels: Record<string, string> = {
    'parties:read': 'مشاهده مشتریان و طرف‌حساب‌ها',
    'parties:write': 'ایجاد مشتری و طرف‌حساب',
    'products:read': 'مشاهده کالاها',
    'products:write': 'ایجاد و ویرایش کالاها',
    'sales:read': 'مشاهده فروش‌ها',
    'loyalty:read': 'مشاهده اعضا و گردش امتیاز باشگاه مشتریان',
    'loyalty:write': 'ثبت عضویت مشتری در باشگاه وفاداری',
    'imports:read': 'مشاهده وضعیت ورود داده',
    'imports:write': 'بارگذاری و اجرای ورود داده',
    'exports:request': 'درخواست ساخت خروجی',
    'exports:read': 'مشاهده و دانلود خروجی',
    'webhooks:manage': 'مدیریت Webhook',
};

export default function ApiTokensIndex({
    workspace,
    canManage,
    tokens,
    availableScopes,
    createdToken,
    flash,
}: Props) {
    const [revealedToken] = useState(createdToken);
    const form = useForm({
        name: '',
        scopes: ['parties:read'],
        expires_at: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/workspaces/' + workspace.id + '/api-tokens', {
            preserveScroll: true,
            onSuccess: () => form.reset('name', 'scopes', 'expires_at'),
        });
    }

    return (
        <>
            <Head title="توکن‌های API" />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--api-tokens mx-auto max-w-5xl space-y-6 p-4 md:p-8"
            >
                <header>
                    <h1 className="text-2xl font-bold">مدیریت API Token</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        هر توکن فقط به همین Workspace متصل است و به Scopeهای
                        انتخاب‌شده محدود می‌شود.
                    </p>
                </header>
                {flash?.success ? (
                    <p
                        role="status"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {flash.success}
                    </p>
                ) : null}
                {revealedToken ? (
                    <section className="space-y-2 rounded-xl border p-4">
                        <h2 className="font-semibold">
                            توکن جدید؛ فقط همین یک‌بار نمایش داده می‌شود
                        </h2>
                        <code
                            dir="ltr"
                            className="block overflow-x-auto rounded bg-muted p-3 text-sm"
                        >
                            {revealedToken}
                        </code>
                        <p className="text-xs text-muted-foreground">
                            این مقدار را در Secret Store نرم‌افزار متصل ذخیره
                            کنید. پس از خروج از این صفحه قابل بازیابی نیست.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                navigator.clipboard.writeText(revealedToken)
                            }
                        >
                            کپی توکن
                        </Button>
                    </section>
                ) : null}
                {canManage ? (
                    <BusinessTaskSection
                        className="api-token-create-card"
                        title="ایجاد توکن"
                        description="توکن دسترسی محدود برای اتصال نرم‌افزار بیرونی ایجاد کنید."
                    >
                        <form onSubmit={submit} className="mt-4 space-y-4">
                            <div>
                                <Label htmlFor="token-name">نام اتصال</Label>
                                <Input
                                    id="token-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                    maxLength={100}
                                />
                                {form.errors.name ? (
                                    <p className="mt-1 text-sm text-destructive">
                                        {form.errors.name}
                                    </p>
                                ) : null}
                            </div>
                            <div>
                                <Label htmlFor="token-expiry">
                                    انقضا (اختیاری)
                                </Label>
                                <Input
                                    id="token-expiry"
                                    type="datetime-local"
                                    value={form.data.expires_at}
                                    onChange={(e) =>
                                        form.setData(
                                            'expires_at',
                                            e.target.value,
                                        )
                                    }
                                />
                                {form.errors.expires_at ? (
                                    <p className="mt-1 text-sm text-destructive">
                                        {form.errors.expires_at}
                                    </p>
                                ) : null}
                            </div>
                            <fieldset className="grid gap-3 sm:grid-cols-2">
                                <legend className="mb-2 text-sm font-medium">
                                    مجوزهای توکن
                                </legend>
                                {availableScopes.map((scope) => (
                                    <label
                                        key={scope}
                                        className="flex items-center gap-2 rounded-lg border p-3 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={form.data.scopes.includes(
                                                scope,
                                            )}
                                            onChange={(e) =>
                                                form.setData(
                                                    'scopes',
                                                    e.target.checked
                                                        ? [
                                                              ...form.data
                                                                  .scopes,
                                                              scope,
                                                          ]
                                                        : form.data.scopes.filter(
                                                              (v) =>
                                                                  v !== scope,
                                                          ),
                                                )
                                            }
                                        />
                                        <span>
                                            {scopeLabels[scope] ?? scope}
                                        </span>
                                    </label>
                                ))}
                            </fieldset>
                            {form.errors.scopes ? (
                                <p className="text-sm text-destructive">
                                    {form.errors.scopes}
                                </p>
                            ) : null}
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    form.data.scopes.length === 0
                                }
                            >
                                ایجاد توکن
                            </Button>
                        </form>
                    </BusinessTaskSection>
                ) : (
                    <p
                        role="status"
                        className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                    >
                        دسترسی شما به این بخش فقط برای مشاهده توکن‌های صادرشده
                        است.
                    </p>
                )}
                <section className="overflow-hidden rounded-xl border">
                    <div className="border-b p-4">
                        <h2 className="font-semibold">توکن‌های صادرشده</h2>
                    </div>
                    <div className="divide-y">
                        {tokens.map((token) => (
                            <article key={token.id} className="space-y-2 p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p className="font-medium">
                                            {token.name}
                                        </p>
                                        <p
                                            dir="ltr"
                                            className="text-xs text-muted-foreground"
                                        >
                                            {token.prefix}••••••
                                        </p>
                                    </div>
                                    <span className="text-xs">
                                        {token.revokedAt
                                            ? 'لغوشده'
                                            : token.expiresAt &&
                                                new Date(token.expiresAt) <=
                                                    new Date()
                                              ? 'منقضی'
                                              : 'فعال'}
                                    </span>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Scopeها: {token.scopes.join('، ')}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    آخرین استفاده:{' '}
                                    {token.lastUsedAt ?? 'هنوز استفاده نشده'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    انقضا:{' '}
                                    {token.expiresAt ?? 'بدون انقضای زمان‌دار'}
                                </p>
                                {canManage && !token.revokedAt ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    'این توکن لغو شود؟ اتصال‌هایی که از آن استفاده می‌کنند دیگر دسترسی نخواهند داشت.',
                                                )
                                            ) {
                                                router.delete(
                                                    '/workspaces/' +
                                                        workspace.id +
                                                        '/api-tokens/' +
                                                        token.id,
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        لغو توکن
                                    </Button>
                                ) : null}
                            </article>
                        ))}
                        {!tokens.length ? (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                هنوز توکنی ساخته نشده است.
                            </p>
                        ) : null}
                    </div>
                </section>
            </div>
        </>
    );
}
