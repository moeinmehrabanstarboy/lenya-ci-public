import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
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
    const [isExpanded, setIsExpanded] = useState(false);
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
    const accessibleLabel = translate(locale, 'workspace.quota.aria');

    return (
        <aside
            aria-label={accessibleLabel}
            dir={direction}
            className="lenya-workspace-quota"
            onMouseEnter={() => setIsExpanded(true)}
            onMouseLeave={() => setIsExpanded(false)}
            onFocusCapture={() => setIsExpanded(true)}
            onBlurCapture={(event) => {
                const nextTarget = event.relatedTarget as Node | null;
                if (!nextTarget || !event.currentTarget.contains(nextTarget)) {
                    setIsExpanded(false);
                }
            }}
        >
            <button
                type="button"
                className="lenya-workspace-quota__trigger"
                aria-label={accessibleLabel}
                aria-expanded={isExpanded}
                aria-controls="workspace-quota-details"
                onClick={() => setIsExpanded(true)}
            >
                <Info aria-hidden="true" className="size-[1.1rem]" />
            </button>
            <div
                id="workspace-quota-details"
                className={[
                    'lenya-workspace-quota__panel',
                    isExpanded ? 'is-open' : '',
                ].join(' ')}
                aria-hidden={!isExpanded}
            >
                <div className="lenya-workspace-quota__content">
                    <p className="lenya-workspace-quota__title">
                        {translate(locale, 'workspace.quota.title')}
                    </p>
                    <p className="lenya-workspace-quota__description">
                        {planName
                            ? translate(locale, 'workspace.quota.planPrefix', {
                                  name: planName,
                              })
                            : ''}
                        {mode === 'none'
                            ? translate(locale, 'workspace.quota.noCapacity')
                            : quotaText}
                    </p>
                    <p className="lenya-workspace-quota__status">
                        {canCreate
                            ? translate(locale, 'workspace.quota.canCreate')
                            : translate(locale, 'workspace.quota.cannotCreate')}
                    </p>
                </div>
                {!canCreate && (
                    <Button asChild variant="outline" className="shrink-0">
                        <Link href="/plans">
                            {translate(locale, 'workspace.quota.viewPlans')}
                            <ArrowLeft aria-hidden="true" className="ms-2 size-4" />
                        </Link>
                    </Button>
                )}
            </div>
        </aside>
    );
}
