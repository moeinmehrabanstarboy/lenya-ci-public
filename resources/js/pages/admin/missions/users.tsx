import { Head, Link, router } from '@inertiajs/react';
import { Search, UserRound, Wallet } from 'lucide-react';

import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

type UserRow = {
    id: number;
    name: string;
    email: string;
    earned_points: number | null;
};
type Props = {
    users: {
        data: UserRow[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: { search?: string };
};

export default function MissionsUsers({ users, filters }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'کاربران و امتیازها',
                    href: '/admin/growth/missions/users',
                },
            ]}
        >
            <Head title="کاربران و کیف امتیاز" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header>
                    <p className="text-sm font-semibold text-primary">
                        باشگاه امتیاز لنیا
                    </p>
                    <h1 className="mt-1 text-3xl font-black">
                        کاربران و کیف امتیاز
                    </h1>
                    <p className="mt-2 text-sm text-muted-foreground">
                        جست‌وجوی حساب‌ها و مشاهده جزئیات تراکنش‌ها.
                    </p>
                </header>
                <form
                    className="flex gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const data = new FormData(event.currentTarget);
                        const search = data.get('search');
                        router.get(
                            '/admin/growth/missions/users',
                            {
                                search:
                                    typeof search === 'string' ? search : '',
                            },
                            { preserveState: true },
                        );
                    }}
                >
                    <input
                        name="search"
                        defaultValue={filters.search || ''}
                        placeholder="نام یا ایمیل کاربر"
                        className="h-11 flex-1 rounded-xl border bg-background px-4"
                    />
                    <Button>
                        <Search className="ml-2 size-4" />
                        جست‌وجو
                    </Button>
                </form>
                <Card>
                    <CardContent className="divide-y p-0">
                        {users.data.map((user) => (
                            <Link
                                key={user.id}
                                href={'/admin/growth/missions/users/' + user.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-4 transition-colors hover:bg-muted/50"
                            >
                                <div className="flex items-center gap-3">
                                    <span className="rounded-xl bg-primary/10 p-3 text-primary">
                                        <UserRound className="size-5" />
                                    </span>
                                    <div>
                                        <p className="font-semibold">
                                            {user.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {user.email}
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-2 text-sm">
                                    <Wallet className="size-4 text-muted-foreground" />
                                    {Number(
                                        user.earned_points || 0,
                                    ).toLocaleString('fa-IR')}{' '}
                                    امتیاز کسب‌شده
                                </div>
                            </Link>
                        ))}
                    </CardContent>
                </Card>
                <div className="flex flex-wrap gap-2">
                    {users.links.map((link, index) => (
                        <Button
                            key={index}
                            size="sm"
                            variant={link.active ? 'default' : 'outline'}
                            disabled={!link.url}
                            onClick={() => link.url && router.visit(link.url)}
                        >
                            {link.label
                                .replace('&laquo;', '‹')
                                .replace('&raquo;', '›')}
                        </Button>
                    ))}
                </div>
            </main>
        </AppLayout>
    );
}
