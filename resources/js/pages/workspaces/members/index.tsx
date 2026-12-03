import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Crown, UserPlus, Trash2 } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';

import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
    status: string;
    canReceiveOwnership: boolean;
    canManage: boolean;
    isCurrentUser: boolean;
};

type OwnershipTransfer = {
    id: number;
    recipientName: string | null;
    recipientEmail: string | null;
    expiresAt: string;
};

type Invitation = {
    id: number;
    email: string;
    role: string;
    expiresAt: string;
};

type AuditActivity = {
    id: number;
    title: string;
    details: string | null;
    actorName: string | null;
    occurredAt: string;
};

type Props = {
    workspace: { id: number; name: string };
    memberQuota: { limit: number | null; used: number; remaining: number | null };
    members: Member[];
    invitations: Invitation[];
    ownershipTransfers: OwnershipTransfer[];
    auditEvents: AuditActivity[];
    canGrantAdmin: boolean;
    canTransferOwnership: boolean;
};

type MutationOptions = NonNullable<Parameters<typeof router.patch>[2]>;

export default function WorkspaceMembers({ workspace, memberQuota, members, invitations, ownershipTransfers, auditEvents, canGrantAdmin, canTransferOwnership }: Props) {
    const form = useForm({ email: '', role: 'member' });
    const invitationErrors = form.errors as typeof form.errors & { plan?: string };
    const mutationRef = useRef(false);
    const [pendingMutation, setPendingMutation] = useState<string | null>(null);
    const [feedback, setFeedback] = useState<{ type: 'status' | 'alert'; message: string } | null>(null);
    const [ownershipTarget, setOwnershipTarget] = useState<Member | null>(null);
    const [ownershipPassword, setOwnershipPassword] = useState('');
    const [ownershipPasswordError, setOwnershipPasswordError] = useState<string | null>(null);

    function runMutation(
        key: string,
        successMessage: string,
        errorMessage: string,
        action: (options: MutationOptions) => void,
    ) {
        if (mutationRef.current) return;

        mutationRef.current = true;
        setPendingMutation(key);
        setFeedback({ type: 'status', message: 'در حال ثبت تغییر دسترسی...' });

        action({
            preserveScroll: true,
            onSuccess: () => setFeedback({ type: 'status', message: successMessage }),
            onError: () => setFeedback({ type: 'alert', message: errorMessage }),
            onFinish: () => {
                mutationRef.current = false;
                setPendingMutation(null);
            },
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post('/workspaces/' + workspace.id + '/members', {
            preserveScroll: true,
            onSuccess: () => form.reset('email'),
        });
    }

    function update(member: Member, field: 'role' | 'status', value: string) {
        if (member.role === 'owner' || value === member[field]) return;

        const confirmation = field === 'role'
            ? value === 'admin'
                ? 'نقش «' + member.name + '» به مدیر ارشد ارتقا یابد؟ مدیر ارشد می‌تواند تنظیمات، اعضا و عملیات Workspace را مدیریت کند اما مالکیت و اشتراک در اختیار مالک باقی می‌ماند.'
                : value === 'manager'
                    ? 'نقش «' + member.name + '» به مدیر ارتقا یابد؟ مدیر به عملیات مدیریتی مجاز این فضای کاری دسترسی خواهد داشت.'
                    : 'نقش «' + member.name + '» به عضو تغییر کند؟ دسترسی‌های مدیریتی او حذف می‌شود.'
            : value === 'inactive'
                ? 'عضویت «' + member.name + '» غیرفعال شود؟ دسترسی او به این فضای کاری قطع می‌شود.'
                : 'عضویت «' + member.name + '» دوباره فعال شود؟';

        if (!window.confirm(confirmation)) return;

        runMutation(
            'member:' + member.id,
            'تغییر دسترسی «' + member.name + '» با موفقیت ثبت شد.',
            'تغییر دسترسی ثبت نشد. مجوز و وضعیت فعلی عضو را بررسی کنید.',
            (options) => router.patch(
                '/workspaces/' + workspace.id + '/members/' + member.id,
                {
                    role: field === 'role' ? value : member.role,
                    status: field === 'status' ? value : member.status,
                },
                options,
            ),
        );
    }

    function remove(member: Member) {
        if (!window.confirm('عضویت «' + member.name + '» از این فضای کاری حذف شود؟')) return;

        runMutation(
            'member:' + member.id,
            'عضویت «' + member.name + '» حذف شد.',
            'حذف عضویت انجام نشد. وضعیت و مجوز دسترسی را بررسی کنید.',
            (options) => router.delete('/workspaces/' + workspace.id + '/members/' + member.id, options),
        );
    }

    function resendInvitation(invitation: Invitation) {
        if (pendingMutation !== null) return;

        if (!window.confirm(
            'برای «' + invitation.email + '» دعوت تازه‌ای با یک پیوند جدید ارسال شود؟ پیوند قبلی باطل خواهد شد.',
        )) return;

        runMutation(
            'resend:' + invitation.id,
            'دعوت‌نامه تازه برای ' + invitation.email + ' ایجاد و ارسال شد.',
            'ارسال مجدد دعوت‌نامه انجام نشد. وضعیت دعوت و تنظیمات ایمیل را بررسی کنید.',
            (options) => router.post(
                '/workspaces/' + workspace.id + '/invitations/' + invitation.id + '/resend',
                {},
                options,
            ),
        );
    }

    function leaveWorkspace(member: Member) {
        if (!member.isCurrentUser || member.role === 'owner' || pendingMutation !== null) return;

        if (!window.confirm(
            'از فضای کاری «' + workspace.name + '» خارج شوید؟ دسترسی شما به این فضا قطع می‌شود و عضویت شما در فضای حساب حفظ خواهد شد.',
        )) return;

        runMutation(
            'leave:' + member.id,
            'در حال خروج از فضای کاری...',
            'خروج از فضای کاری انجام نشد. اگر مالک هستید، ابتدا مالکیت را منتقل کنید.',
            (options) => router.post(
                '/workspaces/' + workspace.id + '/leave',
                {},
                options,
            ),
        );
    }

    function transferOwnership(member: Member) {
        if (!member.canReceiveOwnership || pendingMutation !== null) return;

        setOwnershipPassword('');
        setOwnershipPasswordError(null);
        setOwnershipTarget(member);
    }

    function submitOwnershipTransfer(event: FormEvent) {
        event.preventDefault();

        if (!ownershipTarget || !ownershipPassword || mutationRef.current) {
            setOwnershipPasswordError('رمز عبور فعلی را وارد کنید.');
            return;
        }

        mutationRef.current = true;
        setPendingMutation('ownership:' + ownershipTarget.id);
        setOwnershipPasswordError(null);
        setFeedback({ type: 'status', message: 'در حال ثبت درخواست انتقال مالکیت...' });

        router.post(
            '/workspaces/' + workspace.id + '/members/' + ownershipTarget.id + '/transfer-ownership',
            { current_password: ownershipPassword },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setFeedback({
                        type: 'status',
                        message: 'درخواست انتقال مالکیت برای «' + ownershipTarget.name + '» ارسال شد؛ انتقال پس از پذیرش او انجام می‌شود.',
                    });
                    setOwnershipTarget(null);
                    setOwnershipPassword('');
                },
                onError: (errors) => {
                    setOwnershipPasswordError(errors.current_password ?? null);
                    setFeedback({
                        type: 'alert',
                        message: 'درخواست انتقال مالکیت ثبت نشد. اطلاعات عضویت و رمز عبور را بررسی کنید.',
                    });
                },
                onFinish: () => {
                    mutationRef.current = false;
                    setPendingMutation(null);
                },
            },
        );
    }

    function closeOwnershipDialog(open: boolean) {
        if (open || pendingMutation !== null) return;

        setOwnershipTarget(null);
        setOwnershipPassword('');
        setOwnershipPasswordError(null);
    }

    function cancelOwnershipTransfer(transfer: OwnershipTransfer) {
        if (pendingMutation !== null) return;

        if (!window.confirm(
            'درخواست انتقال مالکیت به «' + (transfer.recipientName ?? transfer.recipientEmail ?? 'عضو') + '» لغو شود؟',
        )) return;

        runMutation(
            'ownership-cancel:' + transfer.id,
            'درخواست انتقال مالکیت لغو شد.',
            'لغو درخواست انتقال مالکیت انجام نشد.',
            (options) => router.post(
                '/workspaces/' + workspace.id + '/ownership-transfers/' + transfer.id + '/cancel',
                {},
                options,
            ),
        );
    }

    function revoke(invitation: Invitation) {
        if (!window.confirm('دعوت ' + invitation.email + ' لغو شود؟')) return;

        runMutation(
            'invitation:' + invitation.id,
            'دعوت‌نامه ' + invitation.email + ' لغو شد.',
            'لغو دعوت‌نامه انجام نشد. دوباره وضعیت آن را بررسی کنید.',
            (options) => router.delete(
                '/workspaces/' + workspace.id + '/invitations/' + invitation.id,
                options,
            ),
        );
    }

    return (
        <>
            <Head title={'اعضای ' + workspace.name} />
            <div dir="rtl" className="mx-auto max-w-5xl space-y-6 p-6">
                <div>
                    <Link href="/dashboard" className="mb-3 flex items-center gap-2 text-sm text-muted-foreground">
                        <ArrowRight className="size-4" />
                        بازگشت به داشبورد
                    </Link>
                    <h1 className="text-2xl font-bold">مدیریت اعضا</h1>
                    <p className="text-sm text-muted-foreground">{workspace.name}</p>
                    <p className="mt-2 text-sm text-muted-foreground" aria-live="polite">
                        اعضای فعال: {memberQuota.used.toLocaleString('fa-IR')}
                        {memberQuota.limit === null
                            ? ' · سهمیه در دسترس نیست'
                            : ' از ' + memberQuota.limit.toLocaleString('fa-IR')}
                        {memberQuota.remaining === 0 && ' · ظرفیت تکمیل شده است'}
                    </p>
                </div>
                {feedback && (
                    <p role={feedback.type} aria-live={feedback.type === 'alert' ? 'assertive' : 'polite'} aria-atomic="true" className="rounded-lg border bg-muted/40 px-4 py-3 text-sm">
                        {feedback.message}
                    </p>
                )}

                <section className="space-y-4 rounded-xl border p-5">
                    <h2 className="font-semibold">دعوت عضو جدید</h2>
                    <p className="text-sm text-muted-foreground">
                        با ثبت این فرم، دعوت‌نامه در سامانه ایجاد می‌شود. ارسال و تحویل ایمیل به تنظیمات کانال ایمیل وابسته است؛ تا پیش از تکمیل آن، دریافت ایمیل را قطعی فرض نکنید.
                        دعوت‌نامه تا ۷۲ ساعت برای پذیرش معتبر است و پذیرش فقط با حساب دارای همان ایمیل امکان‌پذیر است.
                        {memberQuota.remaining === 0
                            ? ' ظرفیت اعضای این فضا تکمیل شده است؛ برای دعوت عضو جدید، ابتدا یک عضویت را غیرفعال کنید یا پلن را تغییر دهید.'
                            : memberQuota.remaining !== null
                                ? ' ظرفیت باقی‌مانده: ' + memberQuota.remaining.toLocaleString('fa-IR') + ' عضو.'
                                : ' سهمیه اعضا در حال حاضر قابل نمایش نیست.'}
                    </p>
                    <form onSubmit={submit} className="grid gap-4 md:grid-cols-[1fr_180px_auto] md:items-end">
                        <div className="md:col-span-3"><InputError message={invitationErrors.plan} /></div>
                        <div className="space-y-2">
                            <Label htmlFor="member-email">ایمیل دعوت‌شونده</Label>
                            <Input
                                id="member-email"
                                type="email"
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                                required
                            />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="member-role">نقش</Label>
                            <select
                                id="member-role"
                                className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                value={form.data.role}
                                onChange={(event) => form.setData('role', event.target.value)}
                            >
                                <option value="member">عضو</option>
                                <option value="manager">مدیر</option>
                                {canGrantAdmin && <option value="admin">مدیر ارشد</option>}
                            </select>
                            <InputError message={form.errors.role} />
                        </div>
                        <Button type="submit" disabled={form.processing || memberQuota.remaining === 0 || memberQuota.limit === null}>
                            <UserPlus className="ml-2 size-4" />
                            {form.processing ? 'در حال ارسال...' : 'ارسال دعوت‌نامه'}
                        </Button>
                    </form>
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">دعوت‌های در انتظار ({invitations.length})</h2>
                    {invitations.length === 0 && (
                        <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                            دعوت‌نامه فعالی وجود ندارد.
                        </p>
                    )}
                    {invitations.map((invitation) => (
                        <div key={invitation.id} className="flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p dir="ltr" className="text-left font-medium">{invitation.email}</p>
                                <p className="text-xs text-muted-foreground">
                                    {invitation.role === 'admin' ? 'مدیر ارشد' : invitation.role === 'manager' ? 'مدیر' : 'عضو'} · انقضا: {new Date(invitation.expiresAt).toLocaleString('fa-IR')}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button type="button" size="sm" variant="outline" disabled={pendingMutation !== null} onClick={() => resendInvitation(invitation)}>
                                    {pendingMutation === 'resend:' + invitation.id ? 'در حال ارسال...' : 'ارسال مجدد'}
                                </Button>
                                <Button type="button" size="sm" variant="outline" disabled={pendingMutation !== null} onClick={() => revoke(invitation)}>
                                    {pendingMutation === 'invitation:' + invitation.id ? 'در حال لغو...' : 'لغو دعوت'}
                                </Button>
                            </div>
                        </div>
                    ))}
                </section>

                {canTransferOwnership && ownershipTransfers.length > 0 && (
                    <section className="space-y-3 rounded-xl border p-5">
                        <h2 className="font-semibold">درخواست‌های انتقال مالکیت در انتظار پاسخ</h2>
                        {ownershipTransfers.map((transfer) => (
                            <div key={transfer.id} className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="font-medium">{transfer.recipientName ?? 'عضو فضای کاری'}</p>
                                    <p className="text-sm text-muted-foreground">{transfer.recipientEmail ?? ''}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        مهلت پذیرش: {new Date(transfer.expiresAt).toLocaleString('fa-IR')}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={pendingMutation !== null}
                                    onClick={() => cancelOwnershipTransfer(transfer)}
                                >
                                    {pendingMutation === 'ownership-cancel:' + transfer.id ? 'در حال لغو...' : 'لغو درخواست'}
                                </Button>
                            </div>
                        ))}
                    </section>
                )}

                <section className="space-y-3">
                    <h2 className="font-semibold">اعضای فضای کاری ({members.length})</h2>
                    {members.length === 0 && (
                        <p className="rounded-xl border p-6 text-center text-sm text-muted-foreground">
                            هنوز عضوی ثبت نشده است.
                        </p>
                    )}
                    {members.map((member) => (
                        <div key={member.id} className="flex flex-col gap-4 rounded-xl border p-4 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p className="font-medium">{member.name}</p>
                                <p className="text-sm text-muted-foreground">{member.email}</p>
                                {member.role === 'owner' && (
                                    <>
                                        <span className="mt-1 inline-block text-xs text-primary">مالک فضای کاری</span>
                                        <p className="mt-1 text-xs text-muted-foreground">نقش مالک اصلی قابل تغییر یا حذف نیست؛ برای خروج ابتدا مالکیت را منتقل کنید.</p>
                                    </>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    aria-label={'نقش ' + member.name}
                                    className="h-9 rounded-md border bg-background px-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    value={member.role}
                                    disabled={member.role === 'owner' || !member.canManage || pendingMutation !== null}
                                    onChange={(event) => update(member, 'role', event.target.value)}
                                >
                                    <option value="member">عضو</option>
                                    <option value="manager">مدیر</option>
                                    {(canGrantAdmin || member.role === 'admin') && <option value="admin">مدیر ارشد</option>}
                                    {member.role === 'owner' && <option value="owner">مالک</option>}
                                </select>
                                <select
                                    aria-label={'وضعیت ' + member.name}
                                    className="h-9 rounded-md border bg-background px-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    value={member.status}
                                    disabled={member.role === 'owner' || !member.canManage || pendingMutation !== null}
                                    onChange={(event) => update(member, 'status', event.target.value)}
                                >
                                    <option value="active">فعال</option>
                                    <option value="inactive">غیرفعال</option>
                                </select>
                                {canTransferOwnership && member.canReceiveOwnership && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={pendingMutation !== null}
                                        onClick={() => transferOwnership(member)}
                                    >
                                        <Crown aria-hidden="true" className="ml-1 size-4" />
                                        {pendingMutation === 'ownership:' + member.id ? 'در حال انتقال...' : 'انتقال مالکیت'}
                                    </Button>
                                )}
                                {member.isCurrentUser && member.role !== 'owner' && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={pendingMutation !== null}
                                        onClick={() => leaveWorkspace(member)}
                                    >
                                        {pendingMutation === 'leave:' + member.id ? 'در حال خروج...' : 'خروج از فضا'}
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    disabled={member.role === 'owner' || !member.canManage || pendingMutation !== null}
                                    onClick={() => remove(member)}
                                >
                                    <Trash2 className="ml-1 size-4" />
                                    حذف
                                </Button>
                            </div>
                        </div>
                    ))}
                </section>

                <section className="space-y-3 rounded-xl border p-5">
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h2 className="font-semibold">تاریخچه فعالیت‌ها</h2>
                            <p className="text-sm text-muted-foreground">
                                آخرین تغییرات دسترسی اعضا و دعوت‌نامه‌ها؛ فقط برای مالک فضای کاری
                            </p>
                        </div>
                        <span className="rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground">
                            {auditEvents.length} رویداد
                        </span>
                    </div>

                    {auditEvents.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                            هنوز فعالیتی برای نمایش ثبت نشده است.
                        </p>
                    ) : (
                        <ol className="space-y-4">
                            {auditEvents.map((event) => (
                                <li key={event.id} className="border-r-2 border-muted pr-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="font-medium">{event.title}</p>
                                        <time className="text-xs text-muted-foreground" dateTime={event.occurredAt}>
                                            {new Date(event.occurredAt).toLocaleString('fa-IR')}
                                        </time>
                                    </div>
                                    {event.details && (
                                        <p className="mt-1 text-sm text-muted-foreground">{event.details}</p>
                                    )}
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        ثبت‌کننده: {event.actorName ?? 'کاربر حذف‌شده'}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            </div>

            <Dialog open={ownershipTarget !== null} onOpenChange={closeOwnershipDialog}>
                <DialogContent>
                    <form onSubmit={submitOwnershipTransfer} className="space-y-5">
                        <DialogHeader>
                            <DialogTitle>تأیید هویت برای درخواست انتقال مالکیت</DialogTitle>
                            <DialogDescription>
                                درخواست انتقال مالکیت «{workspace.name}» به «{ownershipTarget?.name ?? ''}» ثبت می‌شود.
                                مالکیت فقط پس از پذیرش مستقل عضو مقصد تغییر می‌کند و نقش شما به مدیر تبدیل خواهد شد.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="ownership-current-password">رمز عبور فعلی شما</Label>
                            <PasswordInput
                                id="ownership-current-password"
                                name="current_password"
                                value={ownershipPassword}
                                onChange={(event) => {
                                    setOwnershipPassword(event.target.value);
                                    setOwnershipPasswordError(null);
                                }}
                                autoComplete="current-password"
                                autoFocus
                                aria-invalid={Boolean(ownershipPasswordError)}
                                disabled={pendingMutation !== null}
                            />
                            <InputError message={ownershipPasswordError ?? undefined} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={pendingMutation !== null}
                                onClick={() => closeOwnershipDialog(false)}
                            >
                                انصراف
                            </Button>
                            <Button
                                type="submit"
                                disabled={pendingMutation !== null || ownershipPassword.length === 0}
                            >
                                {pendingMutation === 'ownership:' + ownershipTarget?.id ? 'در حال ثبت...' : 'تأیید و ارسال درخواست'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}