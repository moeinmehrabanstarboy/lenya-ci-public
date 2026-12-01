import { Link } from '@inertiajs/react';
import { ArrowLeft, Building2, CircleUserRound, ClipboardList, Settings, ShoppingBag, Store, Wallet } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { WorkspaceSummary } from '@/types';

type Props = { workspace: WorkspaceSummary };

export default function WorkspaceCard({ workspace }: Props) {
    const isPersonal = workspace.type === 'personal';
    const hasManagementLinks = workspace.canViewWorkspaceSettings || workspace.canViewBranches || workspace.canViewMembers;
    const isViewOnly = workspace.isReadOnly || (workspace.canReadOperations && !workspace.canWriteOperations);
    return (
        <Card className="flex h-full flex-col transition-shadow hover:shadow-md">
            <CardHeader>
                <div className="flex items-start justify-between gap-3">
                    <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        {isPersonal ? <CircleUserRound aria-hidden="true" className="size-5" /> : <Store aria-hidden="true" className="size-5" />}
                    </span>
                    <div className="flex flex-wrap justify-end gap-2">
                        <span className="rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground">{isPersonal ? 'شخصی' : 'کسب‌وکار'}</span>
                        {!isPersonal && isViewOnly && (
                            <span className="rounded-full border px-3 py-1 text-xs text-muted-foreground">فقط مشاهده</span>
                        )}
                    </div>
                </div>
                <CardTitle className="mt-3 break-words">{workspace.name}</CardTitle>
                <CardDescription>{isPersonal ? 'فضای مدیریت امور شخصی' : (workspace.organization?.name ?? 'فضای مدیریت کسب‌وکار')}</CardDescription>
            </CardHeader>
            <CardContent className="mt-auto space-y-3">
                {!isPersonal && workspace.isReadOnly && (
                    <p role="note" className="rounded-lg border border-dashed bg-muted/40 px-3 py-2 text-xs leading-5 text-muted-foreground">
                        {workspace.isReadOnly
                            ? 'این فضا به‌دلیل محدودیت اشتراک در حالت فقط مشاهده است. اطلاعات قبلی حفظ شده‌اند و عملیات جدید پس از فعال‌شدن دسترسی نوشتن ممکن می‌شود.'
                            : 'دسترسی شما به این فضا فقط برای مشاهده است. برای ثبت یا تغییر اطلاعات با مالک یا مدیر فضا تماس بگیرید.'}
                    </p>
                )}
                <div className="flex items-center justify-between text-sm text-muted-foreground">
                    <span className="inline-flex items-center gap-2"><Building2 aria-hidden="true" className="size-4" />{isPersonal ? 'فضای شخصی' : 'شعب'}</span>
                    {!isPersonal && <span className="font-medium text-foreground">{workspace.branches_count.toLocaleString('fa-IR')}</span>}
                </div>
                {isPersonal ? (
                    workspace.canViewFinancialAccounts ? (
                        <Button asChild className="w-full">
                            <Link href="/personal-finance">
                                <Wallet aria-hidden="true" className="ml-2 size-4" />
                                ورود به امور مالی شخصی
                                <ArrowLeft aria-hidden="true" className="mr-auto size-4" />
                            </Link>
                        </Button>
                    ) : (
                        <p role="status" className="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground">
                            امور مالی شخصی در پلن فعلی فعال نیست.
                        </p>
                    )
                ) : workspace.canViewFinancialAccounts ? (
                    <Button asChild variant="outline" className="w-full">
                        <Link href={'/workspaces/' + workspace.id + '/financial-accounts'}>
                            <Wallet aria-hidden="true" className="ml-2 size-4" />
                            حساب‌های مالی
                            <ArrowLeft aria-hidden="true" className="mr-auto size-4" />
                        </Link>
                    </Button>
                ) : null}
                {!isPersonal && workspace.canAccessStore && (
                    <Button asChild className="w-full">
                        <Link href={'/workspaces/' + workspace.id + '/store'}>
                            <ShoppingBag aria-hidden="true" className="ml-2 size-4" />ورود به فروشگاه<ArrowLeft aria-hidden="true" className="mr-auto size-4" />
                        </Link>
                    </Button>
                )}
                {!isPersonal && workspace.canReadOperations && (
                    <Button asChild variant="outline" className="w-full">
                        <Link href={'/workspaces/' + workspace.id + '/operations/parties'}>
                            <ClipboardList aria-hidden="true" className="ml-2 size-4" />عملیات مشترک کسب‌وکار<ArrowLeft aria-hidden="true" className="mr-auto size-4" />
                        </Link>
                    </Button>
                )}
                {!isPersonal && workspace.canViewReports && (
                    <Button asChild variant="outline" className="w-full">
                        <Link href={'/workspaces/' + workspace.id + '/financial-reports'}>
                            <ClipboardList aria-hidden="true" className="ml-2 size-4" />گزارش‌های مالی<ArrowLeft aria-hidden="true" className="mr-auto size-4" />
                        </Link>
                    </Button>
                )}
                {!isPersonal && hasManagementLinks && (
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        {workspace.canViewWorkspaceSettings && (
                            <Button asChild variant="outline" className="w-full">
                                <Link href={'/workspaces/' + workspace.id + '/settings'}>
                                    <Settings aria-hidden="true" className="ml-2 size-4" />تنظیمات فضای کاری
                                </Link>
                            </Button>
                        )}
                        {workspace.canViewWorkspaceSettings && (
                            <Button asChild variant="outline" className="w-full">
                                <Link href={'/workspaces/' + workspace.id + '/organization'}>تنظیمات سازمان</Link>
                            </Button>
                        )}
                        {workspace.canViewBranches && (
                            <Button asChild variant="outline" className="w-full">
                                <Link href={'/workspaces/' + workspace.id + '/branches'}>مدیریت شعب</Link>
                            </Button>
                        )}
                        {workspace.canViewMembers && (
                            <Button asChild variant="outline" className="w-full sm:col-span-2">
                                <Link href={'/workspaces/' + workspace.id + '/members'}>مدیریت اعضا</Link>
                            </Button>
                        )}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
