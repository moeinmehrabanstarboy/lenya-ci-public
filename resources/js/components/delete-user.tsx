import { Form } from '@inertiajs/react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

type Props = {
    canDeleteAccount: boolean;
};

export default function DeleteUser({ canDeleteAccount }: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);

    return (
        <div dir="rtl" className="space-y-6">
            <Heading
                variant="small"
                title="حذف حساب کاربری"
                description={
                    canDeleteAccount
                        ? 'پس از تأیید رمز عبور، حساب کاربری خود را حذف کنید.'
                        : 'تا زمانی که حساب شما به یک فضای کاری متصل است، حذف آن در دسترس نیست.'
                }
            />

            {canDeleteAccount ? (
                <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                    <div className="relative space-y-0.5 text-red-700 dark:text-red-100">
                        <p className="font-medium">هشدار</p>
                        <p className="text-sm">
                            با احتیاط ادامه دهید؛ این عملیات قابل بازگشت نیست.
                        </p>
                    </div>

                    <Dialog>
                        <DialogTrigger asChild>
                            <Button
                                variant="destructive"
                                data-test="delete-user-button"
                            >
                                حذف حساب کاربری
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>
                                آیا از حذف حساب کاربری خود مطمئن هستید؟
                            </DialogTitle>
                            <DialogDescription className="text-foreground">
                                پس از حذف حساب، اطلاعات و منابع مرتبط با آن برای
                                همیشه حذف می‌شوند. برای تأیید این عملیات، رمز
                                عبور خود را وارد کنید.
                            </DialogDescription>

                            <Form
                                {...ProfileController.destroy.form()}
                                options={{ preserveScroll: true }}
                                onError={() => passwordInput.current?.focus()}
                                resetOnSuccess
                                className="space-y-6"
                            >
                                {({
                                    resetAndClearErrors,
                                    processing,
                                    errors,
                                }) => (
                                    <>
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor="password"
                                                className="sr-only"
                                            >
                                                رمز عبور
                                            </Label>

                                            <PasswordInput
                                                id="password"
                                                name="password"
                                                ref={passwordInput}
                                                placeholder="رمز عبور"
                                                autoComplete="current-password"
                                            />

                                            <InputError
                                                message={errors.password}
                                            />
                                            <InputError
                                                message={errors.account}
                                            />
                                        </div>

                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button
                                                    variant="secondary"
                                                    onClick={() =>
                                                        resetAndClearErrors()
                                                    }
                                                >
                                                    انصراف
                                                </Button>
                                            </DialogClose>

                                            <Button
                                                variant="destructive"
                                                disabled={processing}
                                                asChild
                                            >
                                                <button
                                                    type="submit"
                                                    data-test="confirm-delete-user-button"
                                                >
                                                    حذف حساب کاربری
                                                </button>
                                            </Button>
                                        </DialogFooter>
                                    </>
                                )}
                            </Form>
                        </DialogContent>
                    </Dialog>
                </div>
            ) : (
                <div className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-4">
                    <p className="font-medium">
                        حذف حساب در حال حاضر امکان‌پذیر نیست
                    </p>
                    <p className="mt-1 text-sm leading-6 text-muted-foreground">
                        حساب شما به یک یا چند فضای کاری متصل است. برای محافظت از
                        سوابق آن‌ها، ابتدا مالکیت‌ها را واگذار کنید و عضویت‌های
                        فضای کاری را تعیین تکلیف کنید؛ سپس می‌توانید درخواست حذف
                        حساب را ثبت کنید.
                    </p>
                </div>
            )}
        </div>
    );
}
