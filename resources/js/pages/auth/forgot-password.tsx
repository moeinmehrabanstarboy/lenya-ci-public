// Components
import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="بازیابی رمز عبور" />

            {status && (
                <div
                    role="status"
                    aria-live="polite"
                    className="lenya-auth-status mb-4 text-center text-sm font-medium"
                >
                    {status}
                </div>
            )}

            <div className="space-y-6">
                <Form {...email.form()}>
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">ایمیل</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    dir="ltr"
                                    name="email"
                                    autoComplete="email"
                                    autoFocus
                                    placeholder="name@example.com"
                                />

                                <InputError message={errors.email} />
                            </div>

                            <div className="my-6 flex items-center justify-start">
                                <Button
                                    className="w-full"
                                    disabled={processing}
                                    data-test="email-password-reset-link-button"
                                >
                                    {processing && (
                                        <LoaderCircle className="h-4 w-4 animate-spin" />
                                    )}
                                    ارسال پیوند بازنشانی رمز عبور
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="flex items-center justify-center gap-1 text-center text-sm text-muted-foreground">
                    <span>برای ورود،</span>
                    <TextLink href={login()}>وارد شوید</TextLink>
                </div>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    title: 'بازیابی رمز عبور',
    description:
        'ایمیل حساب خود را وارد کنید تا پیوند بازنشانی برایتان ارسال شود.',
};
