import { Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { ArrowRight, Building2, Wallet } from 'lucide-react';

type Props = {
    workspace: {
        id: number;
        name: string;
        type: 'personal' | 'business';
    };
    moduleTitle: string;
    message: string;
    actionUrl: string;
    actionLabel: string;
};

export default function FinancialModuleUnavailablePage({
    workspace,
    moduleTitle,
    message,
    actionUrl,
    actionLabel,
}: Props) {
    const isPersonal = workspace.type === 'personal';

    return (
        <>
            <Head title={moduleTitle + ' ـ ' + workspace.name} />
            <div
                dir="rtl"
                className="financial-command-page mx-auto max-w-3xl space-y-5 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>{moduleTitle}</>}
                                    description={<>نوع فضای کاری و پیش‌نیازهای ماژول مالی</>}
                                    eyebrow={<>{workspace.name}</>}
                                ></PageContextHeader>

                <section className="space-y-4">
                    <div className="flex items-start gap-3">
                        <span className="rounded-2xl border bg-muted/50 p-3">
                            {isPersonal ? (
                                <Wallet className="size-6" aria-hidden="true" />
                            ) : (
                                <Building2
                                    className="size-6"
                                    aria-hidden="true"
                                />
                            )}
                        </span>
                        <div className="min-w-0 space-y-2">
                            <h2 className="text-lg font-bold">
                                {isPersonal
                                    ? 'این قابلیت مخصوص فضای کسب‌وکار است'
                                    : 'اطلاعات سازمان کامل نیست'}
                            </h2>
                            <p className="text-sm leading-7 text-muted-foreground">
                                {message}
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Link
                            href={actionUrl}
                            className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-primary px-4 py-2 text-sm font-bold text-primary-foreground transition hover:opacity-90"
                        >
                            {actionLabel}
                            <ArrowRight className="size-4" aria-hidden="true" />
                        </Link>
                        <Link
                            href="/dashboard"
                            className="inline-flex min-h-11 items-center rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted"
                        >
                            بازگشت به داشبورد
                        </Link>
                    </div>
                </section>
            </div>
        </>
    );
}
