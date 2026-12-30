import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { ArrowRight, MailCheck } from 'lucide-react';

import { Button } from '@/components/ui/button';

type Invitation = {
    workspaceName: string;
    tenantName: string;
    inviterName: string;
    email: string;
    role: 'member' | 'manager' | 'admin';
    expiresAt: string;
};

type Props = {
    token: string;
    invitation: Invitation;
    emailMatches: boolean;
};

export default function ShowWorkspaceInvitation({
    token,
    invitation,
    emailMatches,
}: Props) {
    const form = useForm<{ invitation?: string }>({});

    function accept() {
        form.post(`/invitations/${token}/accept`, {
            preserveScroll: true,
        });
    }

    function decline() {
        if (form.processing) return;
        if (
            !window.confirm(
                'این دعوت‌نامه رد شود؟ پس از رد، پیوند فعلی دیگر قابل استفاده نخواهد بود.',
            )
        )
            return;

        form.post(`/invitations/${token}/decline`, {
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title="دعوت به فضای کاری" />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--invitation mx-auto flex min-h-screen max-w-xl items-center p-4"
            >
                <PageContextHeader
                    title={<>دعوت به فضای کاری لنیا</>}
                    description={
                        <>
                            {invitation.inviterName} شما را به فضای کاری «
                            {invitation.workspaceName}» در فضای حساب «
                            {invitation.tenantName}» دعوت کرده است.
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href="/dashboard"
                                className="flex items-center justify-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                            >
                                <ArrowRight className="size-4" />
                                بازگشت به داشبورد
                            </Link>
                        </>
                    }
                >
                    <section className="w-full space-y-6 rounded-xl border bg-card p-6 shadow-sm">
                        {
                            <>
                                <div className="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <MailCheck className="size-6" />
                                </div>

                                <dl className="space-y-3 rounded-lg bg-muted/40 p-4 text-sm">
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-muted-foreground">
                                            ایمیل دعوت‌شده
                                        </dt>
                                        <dd dir="ltr" className="font-medium">
                                            {invitation.email}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-muted-foreground">
                                            نقش
                                        </dt>
                                        <dd className="font-medium">
                                            {invitation.role === 'admin'
                                                ? 'مدیر ارشد'
                                                : invitation.role === 'manager'
                                                  ? 'مدیر'
                                                  : 'عضو'}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-muted-foreground">
                                            مهلت پذیرش
                                        </dt>
                                        <dd className="font-medium">
                                            {new Date(
                                                invitation.expiresAt,
                                            ).toLocaleString('fa-IR')}
                                        </dd>
                                    </div>
                                </dl>

                                {!emailMatches ? (
                                    <p className="rounded-lg border border-destructive/40 p-4 text-sm leading-6 text-destructive dark:text-destructive-foreground">
                                        این دعوت برای ایمیل دیگری ارسال شده است.
                                        از حسابی وارد شوید که با ایمیل دعوت‌شده
                                        مطابقت دارد.
                                    </p>
                                ) : (
                                    <div className="space-y-2">
                                        <Button
                                            className="w-full"
                                            onClick={accept}
                                            disabled={form.processing}
                                        >
                                            {form.processing
                                                ? 'در حال پردازش...'
                                                : 'پذیرش دعوت و عضویت'}
                                        </Button>
                                        <Button
                                            className="w-full"
                                            variant="outline"
                                            onClick={decline}
                                            disabled={form.processing}
                                        >
                                            رد دعوت
                                        </Button>
                                    </div>
                                )}

                                {form.errors.invitation && (
                                    <p className="text-sm text-destructive dark:text-destructive-foreground">
                                        {form.errors.invitation}
                                    </p>
                                )}
                            </>
                        }
                    </section>
                </PageContextHeader>
            </div>
        </>
    );
}
