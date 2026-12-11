import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Member = {
    id: number;
    name: string;
};

type PendingTransfer = {
    id: number;
    fromUserId: number;
    toUserId: number;
    fromName: string;
    toName: string;
    expiresAt: string;
    canAccept: boolean;
    canCancel: boolean;
};

type Props = {
    tenant: { id: number; name: string };
    members: Member[];
    ownerCount: number;
    canRequest: boolean;
    pendingTransfer: PendingTransfer | null;
};

function makeIdempotencyKey(): string {
    return crypto.randomUUID().replaceAll('-', '');
}

function localDateTime(value: string): string {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('fa-IR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

export default function TenantOwnershipSettings(props: Props) {
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');

    const requestForm = useForm({
        target_user_id: '',
        password: '',
        idempotency_key: makeIdempotencyKey(),
    });

    const responseForm = useForm({ password: '' });

    function submitRequest(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setNotice('');
        setError('');

        requestForm.post('/settings/tenant-ownership', {
            preserveScroll: true,
            onSuccess: () => {
                requestForm.reset('password', 'target_user_id');
                requestForm.setData('idempotency_key', makeIdempotencyKey());
                setNotice(
                    'درخواست انتقال ثبت شد؛ مالک جدید باید آن را بپذیرد.',
                );
            },
            onError: () => {
                setError(
                    'ثبت درخواست انجام نشد؛ عضویت و رمز عبور را بررسی کنید.',
                );
            },
        });
    }

    function respond(action: 'accept' | 'decline' | 'cancel') {
        const transfer = props.pendingTransfer;

        if (
            !transfer ||
            responseForm.data.password.length === 0 ||
            responseForm.processing
        ) {
            setError('برای ادامه، رمز عبور فعلی را وارد کنید.');
            return;
        }

        setNotice('');
        setError('');

        responseForm.post(
            '/settings/tenant-ownership/' + transfer.id + '/' + action,
            {
                preserveScroll: true,
                onSuccess: () => {
                    responseForm.reset();
                    setNotice(
                        action === 'accept'
                            ? 'مالکیت Tenant منتقل شد؛ مالکیت Workspaceها تغییری نکرده است.'
                            : action === 'decline'
                              ? 'درخواست انتقال رد شد.'
                              : 'درخواست انتقال لغو شد.',
                    );
                },
                onError: () => {
                    setError(
                        'عملیات انجام نشد؛ وضعیت درخواست و رمز عبور را بررسی کنید.',
                    );
                },
            },
        );
    }

    return (
        <>
            <Head title="انتقال مالکیت حساب" />

            <main dir="rtl" className="mx-auto max-w-4xl space-y-6 p-4 md:p-8">
                <header className="space-y-2">
                    <Link
                        href="/settings/profile"
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به تنظیمات
                    </Link>
                    <h1 className="text-2xl font-bold">انتقال مالکیت Tenant</h1>
                    <p className="text-sm leading-6 text-muted-foreground">
                        حساب «{props.tenant.name}» و عضویت سطح Tenant مدیریت
                        می‌شود. مالکیت و نقش‌های هر Workspace مستقل باقی می‌مانند.
                    </p>
                </header>

                {notice && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border p-3 text-sm"
                    >
                        {notice}
                    </p>
                )}

                {error && (
                    <p
                        role="alert"
                        aria-live="assertive"
                        className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                    >
                        {error}
                    </p>
                )}

                <section
                    className="space-y-3 rounded-xl border p-4"
                    aria-labelledby="tenant-owner-summary"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="tenant-owner-summary" className="font-semibold">
                            وضعیت مالکیت حساب
                        </h2>
                        <span className="rounded-full border px-3 py-1 text-xs">
                            {props.ownerCount === 1
                                ? 'یک مالک ثبت‌شده'
                                : 'نیازمند بررسی مالکیت'}
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        اعضای قابل انتخاب برای انتقال: {props.members.length}
                    </p>
                    {props.ownerCount !== 1 && (
                        <p
                            role="alert"
                            className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                        >
                            انتقال تا زمان اصلاح وضعیت مالکیت غیرفعال است؛ هیچ
                            عضوی به‌صورت خودکار تغییر نمی‌کند.
                        </p>
                    )}
                </section>

                {props.pendingTransfer ? (
                    <section
                        className="space-y-4 rounded-xl border p-4"
                        aria-labelledby="pending-transfer-title"
                    >
                        <div className="space-y-1">
                            <h2
                                id="pending-transfer-title"
                                className="font-semibold"
                            >
                                درخواست انتقال در انتظار پاسخ
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {props.pendingTransfer.fromName}
                                {' ← '}
                                {props.pendingTransfer.toName}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                مهلت پاسخ:{' '}
                                {localDateTime(props.pendingTransfer.expiresAt)}
                            </p>
                        </div>

                        {(props.pendingTransfer.canAccept ||
                            props.pendingTransfer.canCancel) && (
                            <div className="space-y-3 border-t pt-4">
                                <label className="block space-y-1 text-sm">
                                    <span>
                                        برای تأیید عملیات، رمز عبور فعلی را وارد
                                        کنید
                                    </span>
                                    <input
                                        type="password"
                                        autoComplete="current-password"
                                        value={responseForm.data.password}
                                        onChange={(event) =>
                                            responseForm.setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                        className="h-10 w-full rounded-md border bg-background px-3"
                                        required
                                    />
                                </label>

                                <div className="flex flex-wrap gap-2">
                                    {props.pendingTransfer.canAccept && (
                                        <>
                                            <button
                                                type="button"
                                                disabled={
                                                    responseForm.processing
                                                }
                                                onClick={() =>
                                                    respond('accept')
                                                }
                                                className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                            >
                                                پذیرش انتقال مالکیت
                                            </button>
                                            <button
                                                type="button"
                                                disabled={
                                                    responseForm.processing
                                                }
                                                onClick={() =>
                                                    respond('decline')
                                                }
                                                className="rounded-md border px-4 py-2 text-sm disabled:opacity-50"
                                            >
                                                رد درخواست
                                            </button>
                                        </>
                                    )}
                                    {props.pendingTransfer.canCancel && (
                                        <button
                                            type="button"
                                            disabled={responseForm.processing}
                                            onClick={() => respond('cancel')}
                                            className="rounded-md border px-4 py-2 text-sm disabled:opacity-50"
                                        >
                                            لغو درخواست انتقال
                                        </button>
                                    )}
                                </div>
                            </div>
                        )}
                    </section>
                ) : (
                    <section className="space-y-4 rounded-xl border p-4">
                        <div>
                            <h2 className="font-semibold">
                                درخواست انتقال مالکیت
                            </h2>
                            <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                فقط مالک فعلی Tenant می‌تواند درخواست را ثبت کند.
                                مالک جدید باید شخصاً درخواست را بپذیرد و رمز عبور
                                خود را تأیید کند.
                            </p>
                        </div>

                        {props.canRequest ? (
                            <form
                                onSubmit={submitRequest}
                                className="space-y-3"
                            >
                                <label className="block space-y-1 text-sm">
                                    <span>عضو جدیدِ مالک Tenant</span>
                                    <select
                                        required
                                        value={requestForm.data.target_user_id}
                                        onChange={(event) =>
                                            requestForm.setData(
                                                'target_user_id',
                                                event.target.value,
                                            )
                                        }
                                        className="h-10 w-full rounded-md border bg-background px-3"
                                    >
                                        <option value="">انتخاب عضو</option>
                                        {props.members.map((member) => (
                                            <option
                                                key={member.id}
                                                value={member.id}
                                            >
                                                {member.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                <label className="block space-y-1 text-sm">
                                    <span>
                                        رمز عبور مالک فعلی برای تأیید مجدد
                                    </span>
                                    <input
                                        type="password"
                                        autoComplete="current-password"
                                        required
                                        value={requestForm.data.password}
                                        onChange={(event) =>
                                            requestForm.setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                        className="h-10 w-full rounded-md border bg-background px-3"
                                    />
                                </label>

                                <div className="rounded-lg border border-dashed p-3 text-xs leading-5 text-muted-foreground">
                                    درخواست پس از سه روز منقضی می‌شود. تغییر مالک
                                    Tenant باعث انتقال خودکار مالکیت
                                    Workspaceها، تغییر اشتراک یا جابه‌جایی اطلاعات
                                    مالی نمی‌شود.
                                </div>

                                <button
                                    type="submit"
                                    disabled={
                                        requestForm.processing ||
                                        !requestForm.data.target_user_id ||
                                        !requestForm.data.password ||
                                        props.members.length === 0
                                    }
                                    className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                >
                                    {requestForm.processing
                                        ? 'در حال ثبت…'
                                        : 'ثبت درخواست انتقال'}
                                </button>

                                {Object.values(requestForm.errors).map(
                                    (message, index) => (
                                        <p
                                            key={index}
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {message}
                                        </p>
                                    ),
                                )}
                            </form>
                        ) : (
                            <p
                                role="status"
                                className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
                            >
                                این بخش برای مالک فعلی Tenant فعال است. درخواست
                                انتقال دریافتی فقط برای گیرنده آن نمایش داده
                                می‌شود.
                            </p>
                        )}
                    </section>
                )}

                <p className="text-xs leading-5 text-muted-foreground">
                    همه تغییرات مالکیت در گزارش حسابرسی ثبت می‌شوند. انتقال
                    مالکیت Tenant جایگزین انتقال مالکیت Workspace نیست و هیچ
                    داده یا سندی را حذف نمی‌کند.
                </p>
            </main>
        </>
    );
}
