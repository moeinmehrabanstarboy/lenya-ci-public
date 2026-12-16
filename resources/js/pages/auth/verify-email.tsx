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
            <div className="w-full space-y-6 text-center">
                <div className="mx-auto flex size-14 items-center justify-center rounded-full bg-primary/10 text-primary">
                    <MailCheck aria-hidden="true" className="size-7" />
                </div>

                <div className="space-y-2">
                    <h2 className="text-xl font-bold">
                        آدرس ایمیل خود را تأیید کنید
                    </h2>
                    <p className="text-sm leading-7 text-muted-foreground">
                        برای محافظت از حساب و فعال‌شدن دسترسی به فضای کاری، پیوند
                        تأیید را از ایمیل خود باز کنید.
                    </p>
                    <p className="font-medium" dir="ltr">
                        {email}
                    </p>
                </div>

                {status === 'verification-link-sent' && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg bg-primary/10 p-3 text-sm text-primary"
                    >
                        پیوند تأیید تازه برایتان ارسال شد.
                    </p>
                )}

                <form
                    onSubmit={resend}
                    className="space-y-3"
                    aria-label="ارسال دوباره ایمیل تأیید"
                >
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                    >
                        <RefreshCw aria-hidden="true" className="me-2 size-4" />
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
            </div>
        </>
    );
}

VerifyEmail.layout = {
    title: 'تأیید ایمیل',
    description: 'برای فعال‌کردن دسترسی به حساب، ایمیل خود را تأیید کنید.',
};
