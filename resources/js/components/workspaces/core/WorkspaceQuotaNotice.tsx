import { Link } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Props = {
    planName?: string;
    used: number;
    limit: number | null;
    canCreate: boolean;
    mode: 'none' | 'limited' | 'multi';
};

export default function WorkspaceQuotaNotice({
    planName,
    used,
    limit,
    canCreate,
    mode,
}: Props) {
    const quotaText =
        limit === null
            ? 'سقف عددی مشخصی برای نمایش در اطلاعات پلن ارائه نشده است.'
            : used.toLocaleString('fa-IR') +
              ' از ' +
              limit.toLocaleString('fa-IR') +
              ' فضای کسب‌وکار';

    return (
        <aside
            aria-label="وضعیت سهمیه فضای کسب‌وکار"
            className="lenya-workspace-quota-notice flex flex-col gap-4 rounded-xl border bg-card p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div className="flex items-start gap-3">
                <span className="lenya-workspace-quota-icon mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                    <Info aria-hidden="true" className="size-4" />
                </span>
                <div>
                    <p className="lenya-workspace-quota-title font-semibold">
                        وضعیت ظرفیت فضای کسب‌وکار
                    </p>
                    <p className="mt-1 text-sm leading-7 text-muted-foreground">
                        {planName ? 'پلن ' + planName + ' · ' : ''}
                        {mode === 'none'
                            ? 'ایجاد فضای کسب‌وکار در پلن فعلی فعال نیست.'
                            : quotaText}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {canCreate
                            ? 'امکان ایجاد فضای کسب‌وکار طبق اطلاعات فعلی اشتراک فعال است.'
                            : 'برای بررسی شرایط ایجاد فضای بیشتر، جزئیات پلن‌ها را ببینید.'}
                    </p>
                </div>
            </div>
            {!canCreate && (
                <Button asChild variant="outline" className="shrink-0">
                    <Link href="/plans">
                        مشاهده پلن‌ها
                        <ArrowLeft aria-hidden="true" className="mr-2 size-4" />
                    </Link>
                </Button>
            )}
        </aside>
    );
}
