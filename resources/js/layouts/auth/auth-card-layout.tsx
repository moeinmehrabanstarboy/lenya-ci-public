import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { home } from '@/routes';

export default function AuthCardLayout({
    children,
    title,
    description,
}: PropsWithChildren<{
    name?: string;
    title?: string;
    description?: string;
}>) {
    return (
        <div
            dir="rtl"
            className="lenya-auth-shell lenya-auth-card-shell flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10"
        >
            <div className="lenya-auth-frame flex w-full max-w-md flex-col gap-6">
                <Link
                    href={home()}
                    aria-label="بازگشت به صفحه اصلی لنیا"
                    className="lenya-auth-brand self-center font-medium"
                >
                    <div className="lenya-auth-brand-mark">
                        <AppLogoIcon className="size-7 fill-current" />
                    </div>
                </Link>

                <div className="flex flex-col gap-6">
                    <Card
                        aria-labelledby="lenya-card-auth-title"
                        className="lenya-auth-panel"
                    >
                        <CardHeader className="lenya-auth-heading px-8 pt-8 pb-0 text-center">
                            <CardTitle
                                id="lenya-card-auth-title"
                                className="text-xl"
                            >
                                {title}
                            </CardTitle>
                            <CardDescription>{description}</CardDescription>
                        </CardHeader>
                        <CardContent className="px-8 pt-2 pb-8">
                            {children}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    );
}
