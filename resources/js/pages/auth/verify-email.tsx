import { Head, useForm } from '@inertiajs/react';
import { MailCheck, RefreshCw } from 'lucide-react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';

type Props = {
    email: string;
    status?: string | null;
};

export default function VerifyEmail({ email, status }: Props) {
    const form = useForm({});
    const logoutForm = useForm({});

    function resend(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/email/verification-notification');
    }

    return (
        <>
            <Head title="تأیید ایمیل" />
            <main dir="rtl" className="mx-auto flex min-h-[70vh] max-w-lg items-center px-4 py-12">
                <section className="w-full space-y-6 rounded-xl border bg-card p-6 text-center shadow-sm">
                    <div className="mx-auto flex size-14 items-center justify-center rounded-full bg-primary/10 text-primary">
                        <MailCheck className="size-7" />
                    </div>

                    <div className="space-y-2">
                        <h1 className="text-2xl font-bold">ایمیلت را تأیید کن</h1>
                        <p className="text-sm leading-7 text-muted-foreground">
                            برای محافظت از حساب و فعال‌شدن دسترسی به فضای کاری،
                            پیوند تأیید را از ایمیل خود باز کن.
                        </p>
                        <p className="font-medium" dir="ltr">{email}</p>
                    </div>

                    {status === 'verification-link-sent' && (
                        <p role="status" className="rounded-lg bg-primary/10 p-3 text-sm text-primary">
                            پیوند تأیید تازه برایت ارسال شد.
                        </p>
                    )}

                    <form onSubmit={resend} className="space-y-3">
                        <Button type="submit" className="w-full" disabled={form.processing}>
                            <RefreshCw className="ml-2 size-4" />
                            ارسال دوباره پیوند تأیید
                        </Button>
                    </form>

                    <Button
                        type="button"
                        variant="ghost"
                        disabled={logoutForm.processing}
                        onClick={() => logoutForm.post('/logout')}
                    >
                        خروج از حساب
                    </Button>
                </section>
            </main>
        </>
    );
}
