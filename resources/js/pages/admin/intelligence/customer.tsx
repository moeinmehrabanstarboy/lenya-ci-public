import { Head, Link, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    formatLocaleDate,
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
import { type ReactNode } from 'react';
import {
    Activity,
    ArrowRight,
    Building2,
    CalendarDays,
    Clock3,
    Layers3,
    LockKeyhole,
    ShieldCheck,
    Store,
} from 'lucide-react';

import '../../../../css/lenya-intelligence.css';

type Subscription = {
    tenant_id: number;
    tenant_name: string;
    tenant_role: string;
    plan_code: string | null;
    plan_name: string | null;
    status: string | null;
    starts_at: string | null;
    ends_at: string | null;
    cancel_at_period_end: boolean;
};

type Workspace = {
    id: number;
    tenant_name: string;
    name: string;
    type: 'personal' | 'business';
    tenant_role: string;
    workspace_role: string;
    profile_id: string | null;
    profile_name_en: string | null;
    profile_name: string | null;
    profile_family: string | null;
    business_type: string | null;
    industry_type: string | null;
    contracting_type: string | null;
    active_branches: number;
    profile_module_keys: string[];
    licensed_module_keys: string[] | null;
    profile_modules: string[];
    licensed_modules: string[] | null;
};

type ActivityItem = {
    event_name: string;
    module: string | null;
    feature_key: string | null;
    occurred_at: string;
};

type FeatureUsageItem = {
    feature_key: string;
    label: string;
    module: string;
    uses: number;
    first_used_at: string | null;
    last_used_at: string | null;
    status: 'used' | 'not_observed';
};

type UnknownFeatureItem = {
    feature_key: string;
    module: string | null;
    uses: number;
    first_used_at: string;
    last_used_at: string;
};

type Props = {
    data: {
        user: {
            id: number;
            name: string;
            email_hint: string | null;
            created_at: string;
            is_platform_admin: boolean;
        };
        summary: {
            tenants: number;
            workspaces: number;
            active_branches: number;
            tracked_events: number;
            last_active_at: string | null;
        };
        subscriptions: Subscription[];
        workspaces: Workspace[];
        recent_activity: ActivityItem[];
        analytics_tracking_enabled: boolean;
        feature_usage_status: 'partial' | 'consent_required';
        feature_usage_summary: {
            total_recorded_uses: number;
            known_feature_uses: number;
            observed_features: number;
            catalog_features: number;
            unregistered_features: number;
            most_used_feature_key: string | null;
        };
        feature_usage: FeatureUsageItem[];
        unknown_features: UnknownFeatureItem[];
    };
    generatedAt: string;
};

const number = (value: number, locale: string) =>
    new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : locale).format(value);

function localizedValue(locale: string, scope: string, value: string): string {
    const key = 'adminIntelligence.customer.' + scope + '.' + value;
    const translated = translate(locale, key);

    return translated === key ? value : translated;
}

function localizedProfileName(locale: string, workspace: Workspace): string {
    if (!workspace.profile_id) {
        return (
            workspace.profile_name ??
            translate(locale, 'adminIntelligence.customer.notDefined')
        );
    }

    const key = 'adminIntelligence.customer.profile.' + workspace.profile_id;
    const translated = translate(locale, key);

    if (translated !== key) {
        return translated;
    }

    return locale === 'fa'
        ? (workspace.profile_name ??
              translate(locale, 'adminIntelligence.customer.notDefined'))
        : (workspace.profile_name_en ??
              workspace.profile_name ??
              translate(locale, 'adminIntelligence.customer.notDefined'));
}

function Metric({
    title,
    value,
    note,
    icon,
    locale,
}: {
    title: string;
    value: number;
    note: string;
    icon: ReactNode;
    locale: string;
}) {
    return (
        <article className="intelligence-metric">
            <span className="intelligence-metric-icon">{icon}</span>
            <div className="min-w-0">
                <p className="intelligence-muted">{title}</p>
                <p className="intelligence-metric-value">
                    {number(value, locale)}
                </p>
                <p className="intelligence-metric-note">{note}</p>
            </div>
        </article>
    );
}

function ChipList({
    values,
    empty,
}: {
    values: string[] | null;
    empty: string;
}) {
    if (values === null) {
        return <p className="intelligence-inline-note">{empty}</p>;
    }

    if (values.length === 0) {
        return <p className="intelligence-inline-note">{empty}</p>;
    }

    return (
        <div className="intelligence-profile-chips">
            {values.map((value) => (
                <span key={value}>{value}</span>
            ))}
        </div>
    );
}

export default function IntelligenceCustomerProfile({
    data,
    generatedAt,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const date = (value: string | null) =>
        value
            ? formatLocaleDate(value, locale)
            : translate(locale, 'adminIntelligence.customer.notAvailable');
    const dateTime = (value: string | null) =>
        value
            ? formatLocaleDateTime(value, locale) ||
              translate(locale, 'adminIntelligence.customer.notAvailable')
            : translate(locale, 'adminIntelligence.customer.notAvailable');
    const formattedRecentActivity = data.recent_activity.map((event) => ({
        ...event,
        date: dateTime(event.occurred_at),
    }));

    return (
        <>
            <Head
                title={
                    data.user.name +
                    ' · ' +
                    translate(locale, 'adminIntelligence.customer.pageTitle')
                }
            />
            <main
                className="lenya-intelligence"
                dir={localeDirection(locale)}
                lang={locale}
            >
                <PageContextHeader
                    title={<>{data.user.name}</>}
                    description={
                        <>
                            {translate(
                                locale,
                                'adminIntelligence.customer.description',
                            )}
                        </>
                    }
                >
                    <div className="intelligence-hero">
                        <div className="intelligence-hero-copy">
                            <span className="intelligence-eyebrow">
                                <ShieldCheck aria-hidden="true" />
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.eyebrow',
                                )}
                            </span>

                            <div className="intelligence-hero-meta">
                                <span>
                                    <ShieldCheck aria-hidden="true" />
                                    {data.user.is_platform_admin
                                        ? translate(
                                              locale,
                                              'adminIntelligence.customer.platformAdmin',
                                          )
                                        : translate(
                                              locale,
                                              'adminIntelligence.customer.account',
                                          )}
                                </span>
                                <span>
                                    <CalendarDays aria-hidden="true" />
                                    {translate(
                                        locale,
                                        'adminIntelligence.customer.memberSince',
                                        { date: date(data.user.created_at) },
                                    )}
                                </span>
                                <span>
                                    <Clock3 aria-hidden="true" />
                                    {translate(
                                        locale,
                                        'adminIntelligence.customer.reportDate',
                                        { date: date(generatedAt) },
                                    )}
                                </span>
                            </div>
                            <div className="intelligence-profile-actions">
                                <Link
                                    href="/admin/intelligence/customers"
                                    className="intelligence-profile-back"
                                >
                                    <ArrowRight aria-hidden="true" />
                                    {translate(
                                        locale,
                                        'adminIntelligence.customer.backToCustomers',
                                    )}
                                </Link>
                                <span className="intelligence-profile-email">
                                    {data.user.email_hint ??
                                        translate(
                                            locale,
                                            'adminIntelligence.customer.emailNotSet',
                                        )}
                                </span>
                            </div>
                        </div>
                        <div
                            className="intelligence-hero-art"
                            aria-hidden="true"
                        >
                            <div className="intelligence-orbit intelligence-orbit--one" />
                            <div className="intelligence-orbit intelligence-orbit--two" />
                            <span className="intelligence-orbit-core">
                                <ShieldCheck />
                            </span>
                        </div>
                    </div>
                </PageContextHeader>

                <div className="intelligence-metrics-grid">
                    <Metric
                        title={translate(
                            locale,
                            'adminIntelligence.customer.metric.organizationMembership',
                        )}
                        value={data.summary.tenants}
                        note={translate(
                            locale,
                            'adminIntelligence.customer.metric.organizationMembershipNote',
                        )}
                        icon={<Building2 />}
                        locale={locale}
                    />
                    <Metric
                        title={translate(
                            locale,
                            'adminIntelligence.customer.metric.workspaces',
                        )}
                        value={data.summary.workspaces}
                        note={translate(
                            locale,
                            'adminIntelligence.customer.metric.workspacesNote',
                        )}
                        icon={<Layers3 />}
                        locale={locale}
                    />
                    <Metric
                        title={translate(
                            locale,
                            'adminIntelligence.customer.metric.activeBranches',
                        )}
                        value={data.summary.active_branches}
                        note={translate(
                            locale,
                            'adminIntelligence.customer.metric.activeBranchesNote',
                        )}
                        icon={<Store />}
                        locale={locale}
                    />
                    <Metric
                        title={translate(
                            locale,
                            'adminIntelligence.customer.metric.trackedInteractions',
                        )}
                        value={data.summary.tracked_events}
                        note={translate(
                            locale,
                            'adminIntelligence.customer.metric.trackedInteractionsNote',
                        )}
                        icon={<Activity />}
                        locale={locale}
                    />
                </div>

                <div className="intelligence-panel-grid">
                    <section className="intelligence-panel">
                        <div className="intelligence-panel-heading">
                            <div>
                                <span className="intelligence-kicker">
                                    {translate(
                                        locale,
                                        'adminIntelligence.customer.tenantKicker',
                                    )}
                                </span>
                                <h3>
                                    {translate(
                                        locale,
                                        'adminIntelligence.customer.connectedOrganizations',
                                    )}
                                </h3>
                            </div>
                        </div>
                        {data.subscriptions.length === 0 ? (
                            <div className="intelligence-empty-inline">
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.noActiveOrganization',
                                )}
                            </div>
                        ) : (
                            <div className="intelligence-profile-stack">
                                {data.subscriptions.map((item) => (
                                    <article
                                        className="intelligence-profile-item"
                                        key={item.tenant_id}
                                    >
                                        <div className="intelligence-profile-item-heading">
                                            <div>
                                                <strong>
                                                    {item.tenant_name}
                                                </strong>
                                                <span>
                                                    {translate(
                                                        locale,
                                                        'adminIntelligence.customer.rolePrefix',
                                                    )}{' '}
                                                    {localizedValue(
                                                        locale,
                                                        'role',
                                                        item.tenant_role,
                                                    )}
                                                </span>
                                            </div>
                                            <span className="intelligence-profile-state">
                                                {item.status
                                                    ? localizedValue(
                                                          locale,
                                                          'subscription',
                                                          item.status,
                                                      )
                                                    : translate(
                                                          locale,
                                                          'adminIntelligence.customer.subscriptionNotRecorded',
                                                      )}
                                            </span>
                                        </div>
                                        <div className="intelligence-profile-facts">
                                            <span>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.planPrefix',
                                                )}{' '}
                                                {item.plan_name ??
                                                    translate(
                                                        locale,
                                                        'adminIntelligence.customer.notDefined',
                                                    )}
                                            </span>
                                            <span>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.startsAt',
                                                    {
                                                        date: date(
                                                            item.starts_at,
                                                        ),
                                                    },
                                                )}
                                            </span>
                                            <span>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.endsAt',
                                                    {
                                                        date: date(
                                                            item.ends_at,
                                                        ),
                                                    },
                                                )}
                                            </span>
                                            {item.cancel_at_period_end ? (
                                                <span>
                                                    {translate(
                                                        locale,
                                                        'adminIntelligence.customer.renewalStopped',
                                                    )}
                                                </span>
                                            ) : null}
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="intelligence-panel">
                        <div className="intelligence-panel-heading">
                            <div>
                                <span className="intelligence-kicker">
                                    {translate(
                                        locale,
                                        'adminIntelligence.customer.activityKicker',
                                    )}
                                </span>
                                <h3>
                                    {translate(
                                        locale,
                                        'adminIntelligence.customer.latestActivity',
                                    )}
                                </h3>
                            </div>
                            <span className="intelligence-panel-caption">
                                {data.summary.last_active_at
                                    ? date(data.summary.last_active_at)
                                    : translate(
                                          locale,
                                          'adminIntelligence.customer.noEvents',
                                      )}
                            </span>
                        </div>
                        {formattedRecentActivity.length === 0 ? (
                            <div className="intelligence-empty-inline">
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.noProductEvents',
                                )}
                            </div>
                        ) : (
                            <div className="intelligence-activity-list">
                                {formattedRecentActivity.map((event, index) => (
                                    <div
                                        className="intelligence-activity-row"
                                        key={
                                            event.event_name +
                                            event.occurred_at +
                                            index
                                        }
                                    >
                                        <span className="intelligence-activity-dot" />
                                        <div>
                                            <strong>
                                                {localizedValue(
                                                    locale,
                                                    'event',
                                                    event.event_name,
                                                )}
                                            </strong>
                                            <span>
                                                {event.feature_key ??
                                                    (event.module
                                                        ? localizedValue(
                                                              locale,
                                                              'module',
                                                              event.module,
                                                          )
                                                        : translate(
                                                              locale,
                                                              'adminIntelligence.customer.noModule',
                                                          ))}
                                            </span>
                                        </div>
                                        <time dateTime={event.occurred_at}>
                                            {event.date}
                                        </time>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>

                <section className="intelligence-panel">
                    <div className="intelligence-panel-heading">
                        <div>
                            <span className="intelligence-kicker">
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.featureKicker',
                                )}
                            </span>
                            <h3>
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.featureAdoption',
                                )}
                            </h3>
                        </div>
                        <span className="intelligence-panel-caption">
                            {data.analytics_tracking_enabled
                                ? translate(
                                      locale,
                                      'adminIntelligence.customer.recordedUses',
                                      {
                                          count: number(
                                              data.feature_usage_summary
                                                  .total_recorded_uses,
                                              locale,
                                          ),
                                      },
                                  )
                                : translate(
                                      locale,
                                      'adminIntelligence.customer.analyticsDisabled',
                                  )}
                        </span>
                    </div>

                    {!data.analytics_tracking_enabled ? (
                        <div className="intelligence-empty-inline">
                            {translate(
                                locale,
                                'adminIntelligence.customer.consentRequired',
                            )}
                        </div>
                    ) : (
                        <>
                            <div className="intelligence-feature-summary">
                                <article>
                                    <strong>
                                        {number(
                                            data.feature_usage_summary
                                                .observed_features,
                                            locale,
                                        )}
                                    </strong>
                                    <span>
                                        {translate(
                                            locale,
                                            'adminIntelligence.customer.featuresWithEvents',
                                        )}
                                    </span>
                                </article>
                                <article>
                                    <strong>
                                        {number(
                                            data.feature_usage_summary
                                                .catalog_features,
                                            locale,
                                        )}
                                    </strong>
                                    <span>
                                        {translate(
                                            locale,
                                            'adminIntelligence.customer.trackedFeatures',
                                        )}
                                    </span>
                                </article>
                                <article>
                                    <strong>
                                        {number(
                                            data.feature_usage_summary
                                                .unregistered_features,
                                            locale,
                                        )}
                                    </strong>
                                    <span>
                                        {translate(
                                            locale,
                                            'adminIntelligence.customer.unknownFeatureKeys',
                                        )}
                                    </span>
                                </article>
                            </div>

                            <p className="intelligence-inline-note">
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.partialCoverage',
                                )}
                            </p>

                            <div className="intelligence-table-wrap mt-3">
                                <table className="intelligence-table">
                                    <caption className="sr-only">
                                        {translate(
                                            locale,
                                            'adminIntelligence.customer.tableCaption',
                                        )}
                                    </caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.feature',
                                                )}
                                            </th>
                                            <th scope="col">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.section',
                                                )}
                                            </th>
                                            <th scope="col">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.usageCount',
                                                )}
                                            </th>
                                            <th scope="col">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.firstUse',
                                                )}
                                            </th>
                                            <th scope="col">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.lastUse',
                                                )}
                                            </th>
                                            <th scope="col">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.dataStatus',
                                                )}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.feature_usage.map((feature) => (
                                            <tr key={feature.feature_key}>
                                                <td>
                                                    <strong>
                                                        {localizedValue(
                                                            locale,
                                                            'feature',
                                                            feature.feature_key,
                                                        )}
                                                    </strong>
                                                    <span dir="ltr">
                                                        {feature.feature_key}
                                                    </span>
                                                </td>
                                                <td>
                                                    {localizedValue(
                                                        locale,
                                                        'module',
                                                        feature.module,
                                                    )}
                                                </td>
                                                <td>
                                                    {number(
                                                        feature.uses,
                                                        locale,
                                                    )}
                                                </td>
                                                <td>
                                                    {feature.first_used_at
                                                        ? dateTime(
                                                              feature.first_used_at,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td>
                                                    {feature.last_used_at
                                                        ? dateTime(
                                                              feature.last_used_at,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td>
                                                    <span className="intelligence-profile-state">
                                                        {feature.status ===
                                                        'used'
                                                            ? translate(
                                                                  locale,
                                                                  'adminIntelligence.customer.usageRecorded',
                                                              )
                                                            : translate(
                                                                  locale,
                                                                  'adminIntelligence.customer.noFeatureEvent',
                                                              )}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {data.unknown_features.length > 0 ? (
                                <div className="intelligence-feature-unknown">
                                    <strong>
                                        {translate(
                                            locale,
                                            'adminIntelligence.customer.unregisteredFeatures',
                                        )}
                                    </strong>
                                    <ul>
                                        {data.unknown_features.map(
                                            (feature) => (
                                                <li key={feature.feature_key}>
                                                    <code>
                                                        {feature.feature_key}
                                                    </code>
                                                    <span>
                                                        {translate(
                                                            locale,
                                                            'adminIntelligence.customer.unknownFeatureSummary',
                                                            {
                                                                count: number(
                                                                    feature.uses,
                                                                    locale,
                                                                ),
                                                                first: dateTime(
                                                                    feature.first_used_at,
                                                                ),
                                                                last: dateTime(
                                                                    feature.last_used_at,
                                                                ),
                                                            },
                                                        )}
                                                    </span>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </div>
                            ) : null}
                        </>
                    )}
                </section>

                <section className="intelligence-panel">
                    <div className="intelligence-panel-heading">
                        <div>
                            <span className="intelligence-kicker">
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.workspaceKicker',
                                )}
                            </span>
                            <h3>
                                {translate(
                                    locale,
                                    'adminIntelligence.customer.workspaceProfile',
                                )}
                            </h3>
                        </div>
                        <span className="intelligence-panel-caption">
                            {translate(
                                locale,
                                'adminIntelligence.customer.workspaceCount',
                                {
                                    count: number(
                                        data.workspaces.length,
                                        locale,
                                    ),
                                },
                            )}
                        </span>
                    </div>
                    {data.workspaces.length === 0 ? (
                        <div className="intelligence-empty-inline">
                            {translate(
                                locale,
                                'adminIntelligence.customer.noActiveWorkspaces',
                            )}
                        </div>
                    ) : (
                        <div className="intelligence-profile-workspaces">
                            {data.workspaces.map((workspace) => (
                                <article
                                    className="intelligence-profile-workspace"
                                    key={workspace.id}
                                >
                                    <div className="intelligence-profile-item-heading">
                                        <div>
                                            <strong>{workspace.name}</strong>
                                            <span>
                                                {workspace.tenant_name} ·{' '}
                                                {workspace.type === 'personal'
                                                    ? translate(
                                                          locale,
                                                          'adminIntelligence.customer.personalWorkspace',
                                                      )
                                                    : translate(
                                                          locale,
                                                          'adminIntelligence.customer.businessWorkspace',
                                                      )}
                                            </span>
                                        </div>
                                        <span className="intelligence-profile-state">
                                            {localizedValue(
                                                locale,
                                                'role',
                                                workspace.workspace_role,
                                            )}
                                        </span>
                                    </div>
                                    <div className="intelligence-profile-facts">
                                        <span>
                                            {translate(
                                                locale,
                                                'adminIntelligence.customer.profilePrefix',
                                            )}{' '}
                                            {localizedProfileName(
                                                locale,
                                                workspace,
                                            )}
                                        </span>
                                        <span>
                                            {translate(
                                                locale,
                                                'adminIntelligence.customer.organizationRolePrefix',
                                            )}{' '}
                                            {localizedValue(
                                                locale,
                                                'role',
                                                workspace.tenant_role,
                                            )}
                                        </span>
                                        <span>
                                            {translate(
                                                locale,
                                                'adminIntelligence.customer.activeBranchesPrefix',
                                            )}{' '}
                                            {number(
                                                workspace.active_branches,
                                                locale,
                                            )}
                                        </span>
                                    </div>
                                    <div className="intelligence-profile-module-groups">
                                        <div>
                                            <strong>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.baseProfileModules',
                                                )}
                                            </strong>
                                            <ChipList
                                                values={workspace.profile_module_keys.map(
                                                    (module) =>
                                                        localizedValue(
                                                            locale,
                                                            'module',
                                                            module,
                                                        ),
                                                )}
                                                empty={translate(
                                                    locale,
                                                    'adminIntelligence.customer.noStandardProfile',
                                                )}
                                            />
                                        </div>
                                        <div>
                                            <strong>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.customer.licensedModules',
                                                )}
                                            </strong>
                                            <ChipList
                                                values={
                                                    workspace.licensed_module_keys?.map(
                                                        (module) =>
                                                            localizedValue(
                                                                locale,
                                                                'module',
                                                                module,
                                                            ),
                                                    ) ?? null
                                                }
                                                empty={translate(
                                                    locale,
                                                    'adminIntelligence.customer.licensedModulesMissing',
                                                )}
                                            />
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <p className="intelligence-profile-privacy">
                    <LockKeyhole aria-hidden="true" />
                    {translate(
                        locale,
                        'adminIntelligence.customer.privacyNote',
                    )}
                </p>
            </main>
        </>
    );
}
