import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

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
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const numberFormat = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const quotaText =
        limit === null
            ? translate(locale, 'workspace.quota.limitUnknown')
            : numberFormat.format(used) +
              ' / ' +
              numberFormat.format(limit) +
              ' ' +
              translate(locale, 'workspace.quota.unit');

    return (
        <aside
            aria-label={translate(locale, 'workspace.quota.aria')}
            dir={direction}
            className="lenya-workspace-quota-notice flex flex-col gap-4 rounded-xl border bg-card p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div className="flex items-start gap-3">
                <span className="lenya-workspace-quota-icon mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                    <Info aria-hidden="true" className="size-4" />
                </span>
                <div>
                    <p className="lenya-workspace-quota-title font-semibold">
                        {translate(locale, 'workspace.quota.title')}
                    </p>
                    <p className="mt-1 text-sm leading-7 text-muted-foreground">
                        {planName
                            ? translate(locale, 'workspace.quota.planPrefix', {
                                  name: planName,
                              })
                            : ''}
                        {mode === 'none'
                            ? translate(locale, 'workspace.quota.noCapacity')
                            : quotaText}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {canCreate
                            ? translate(locale, 'workspace.quota.canCreate')
                            : translate(locale, 'workspace.quota.cannotCreate')}
                    </p>
                </div>
            </div>
            {!canCreate && (
                <Button asChild variant="outline" className="shrink-0">
                    <Link href="/plans">
                        {translate(locale, 'workspace.quota.viewPlans')}
                        <ArrowLeft aria-hidden="true" className="ms-2 size-4" />
                    </Link>
                </Button>
            )}
        </aside>
    );
}
