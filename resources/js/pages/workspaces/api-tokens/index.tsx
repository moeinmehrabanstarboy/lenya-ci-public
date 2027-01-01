import { Head, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';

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
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const form = useForm({
        name: '',
        scopes: ['parties:read'],
        expires_at: '',
    });
    const validation = useSmartFormValidation(
        form.data,
        {
            name: {
                label: translate(locale, 'apiTokens.field.name'),
                required: true,
                maxLength: 100,
            },
            scopes: {
                label: translate(locale, 'apiTokens.field.scopes'),
                required: true,
                minItems: 1,
                maxItems: 20,
            },
            expires_at: {
                label: translate(locale, 'apiTokens.field.expiresAt'),
                type: 'date',
            },
        },
        locale,
    );
    const scopesError =
        form.errors.scopes ??
        Object.entries(form.errors).find(([key]) =>
            key.startsWith('scopes.'),
        )?.[1] ??
        validation.errors.scopes;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canManage || form.processing) return;

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#workspace-api-token-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        form.post('/workspaces/' + workspace.id + '/api-tokens', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('name', 'scopes', 'expires_at');
                validation.clearErrors();
            },
            onError: () => {
                window.requestAnimationFrame(() => {
                    document
                        .querySelector<HTMLElement>(
                            '#workspace-api-token-form [aria-invalid="true"]',
                        )
                        ?.focus();
                });
            },
        });
    }

    return (
        <>
            <Head title="توکن‌های API" />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--api-tokens mx-auto max-w-5xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                    title={<>مدیریت API Token</>}
                    description={
                        <>
                            هر توکن فقط به همین Workspace متصل است و به Scopeهای
                            انتخاب‌شده محدود می‌شود.
                        </>
                    }
                ></PageContextHeader>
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
                        <form
                            id="workspace-api-token-form"
                            noValidate
                            onSubmit={submit}
                            className="mt-4 space-y-4"
                        >
                            <div>
                                <Label htmlFor="token-name">
                                    {translate(locale, 'apiTokens.field.name')}
                                </Label>
                                <Input
                                    id="token-name"
                                    value={form.data.name}
                                    onChange={(event) => {
                                        form.setData(
                                            'name',
                                            event.target.value,
                                        );
                                        form.clearErrors('name');
                                        validation.clearFieldError('name');
                                    }}
                                    onBlur={() =>
                                        validation.validateField('name')
                                    }
                                    required
                                    maxLength={100}
                                    aria-invalid={Boolean(
                                        form.errors.name ??
                                        validation.errors.name,
                                    )}
                                    aria-describedby={
                                        form.errors.name ||
                                        validation.errors.name
                                            ? 'token-name-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="token-name-error"
                                    role="alert"
                                    message={
                                        form.errors.name ??
                                        validation.errors.name
                                    }
                                />
                            </div>
                            <div>
                                <Label htmlFor="token-expiry">
                                    {translate(
                                        locale,
                                        'apiTokens.field.expiresAt',
                                    )}{' '}
                                    (اختیاری)
                                </Label>
                                <Input
                                    id="token-expiry"
                                    type="datetime-local"
                                    value={form.data.expires_at}
                                    onChange={(event) => {
                                        form.setData(
                                            'expires_at',
                                            event.target.value,
                                        );
                                        form.clearErrors('expires_at');
                                        validation.clearFieldError(
                                            'expires_at',
                                        );
                                    }}
                                    onBlur={() =>
                                        validation.validateField('expires_at')
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.expires_at ??
                                        validation.errors.expires_at,
                                    )}
                                    aria-describedby={
                                        form.errors.expires_at ||
                                        validation.errors.expires_at
                                            ? 'token-expiry-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="token-expiry-error"
                                    role="alert"
                                    message={
                                        form.errors.expires_at ??
                                        validation.errors.expires_at
                                    }
                                />
                            </div>
                            <fieldset
                                tabIndex={
                                    validation.errors.scopes ? -1 : undefined
                                }
                                aria-invalid={Boolean(scopesError)}
                                aria-describedby="token-scopes-error"
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <legend className="mb-2 text-sm font-medium">
                                    {translate(
                                        locale,
                                        'apiTokens.field.scopes',
                                    )}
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
                                            onChange={(event) => {
                                                form.setData(
                                                    'scopes',
                                                    event.target.checked
                                                        ? [
                                                              ...form.data
                                                                  .scopes,
                                                              scope,
                                                          ]
                                                        : form.data.scopes.filter(
                                                              (value) =>
                                                                  value !==
                                                                  scope,
                                                          ),
                                                );
                                                form.clearErrors('scopes');
                                                validation.clearFieldError(
                                                    'scopes',
                                                );
                                            }}
                                        />
                                        <span>
                                            {scopeLabels[scope] ?? scope}
                                        </span>
                                    </label>
                                ))}
                            </fieldset>
                            <InputError
                                id="token-scopes-error"
                                role="alert"
                                message={scopesError}
                            />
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
