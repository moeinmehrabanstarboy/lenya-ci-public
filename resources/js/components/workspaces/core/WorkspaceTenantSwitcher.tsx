import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowLeftRight, ChevronDown } from 'lucide-react';

import type { TenantSummary } from '@/types';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type Props = {
    currentTenant: TenantSummary | null;
    tenants: TenantSummary[];
};

export default function WorkspaceTenantSwitcher({
    currentTenant,
    tenants,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const [switching, setSwitching] = useState(false);
    const currentId = currentTenant ? String(currentTenant.id) : '';

    function switchTenant(nextId: string) {
        if (!nextId || nextId === currentId || switching) return;

        setSwitching(true);
        router.post(
            '/tenant/switch',
            { tenant_id: Number(nextId) },
            {
                preserveScroll: true,
                onFinish: () => setSwitching(false),
            },
        );
    }

    return (
        <div className="dashboard-tenant-switcher space-y-2">
            <label
                htmlFor="active-tenant"
                className="block text-xs text-muted-foreground"
            >
                {translate(locale, 'workspace.switcher.label')}
            </label>
            <div className="relative">
                <select
                    id="active-tenant"
                    value={currentId}
                    disabled={
                        tenants.length === 0 ||
                        (Boolean(currentTenant) && tenants.length < 2) ||
                        switching
                    }
                    onChange={(event) => switchTenant(event.target.value)}
                    aria-describedby="tenant-switch-help"
                    dir={direction}
                    className="dashboard-tenant-select h-11 w-full appearance-none rounded-lg border bg-background px-3 ps-9 text-sm font-semibold transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-70"
                >
                    {currentTenant ? null : (
                        <option value="">
                            {translate(locale, 'workspace.switcher.unselected')}
                        </option>
                    )}
                    {tenants.map((tenant) => (
                        <option key={tenant.id} value={String(tenant.id)}>
                            {tenant.name}
                        </option>
                    ))}
                </select>
                <ChevronDown
                    aria-hidden="true"
                    className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
            </div>
            <p
                id="tenant-switch-help"
                className="flex items-center gap-1 text-xs text-muted-foreground"
                aria-live="polite"
            >
                {switching ? (
                    translate(locale, 'workspace.switcher.switching')
                ) : tenants.length > 1 ? (
                    <>
                        <ArrowLeftRight aria-hidden="true" className="size-3" />{' '}
                        {translate(locale, 'workspace.switcher.secure')}
                    </>
                ) : !currentTenant && tenants.length === 1 ? (
                    translate(locale, 'workspace.switcher.singleUnselected')
                ) : tenants.length === 1 ? (
                    translate(locale, 'workspace.switcher.single')
                ) : (
                    translate(locale, 'workspace.switcher.none')
                )}
            </p>
        </div>
    );
}
