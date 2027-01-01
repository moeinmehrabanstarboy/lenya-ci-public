import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    ArrowRight,
    ArrowUpLeft,
    ArrowUpRight,
    BarChart3,
    BedDouble,
    Boxes,
    Building2,
    CalendarDays,
    Check,
    Clock3,
    ChevronsUpDown,
    ClipboardList,
    Command,
    CreditCard,
    Database,
    Factory,
    FileText,
    Flame,
    FolderKanban,
    Gamepad2,
    GitBranch,
    KeyRound,
    LayoutDashboard,
    MessageSquare,
    Monitor,
    Package,
    Pin,
    PinOff,
    PieChart,
    Plus,
    Repeat,
    Search,
    Settings,
    ShieldCheck,
    ShoppingBag,
    ShoppingCart,
    Sparkles,
    Store,
    Target,
    Utensils,
    UserRound,
    Users,
    Wallet,
    Zap,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type MouseEvent } from 'react';
import { toast } from 'sonner';

import '../../css/app-navigation.css';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import {
    DEFAULT_NAVIGATION_PREFERENCES,
    recordNavigationShortcutUse,
    setNavigationShortcutPinned,
    type NavigationShortcutPreferences,
} from '@/lib/navigation-preferences';

import AppLogo from '@/components/app-logo';
import { NotificationCenter } from '@/components/notification-center';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { PageContextActionsDropdown } from '@/components/page-context-actions-dropdown';
import { usePageContextHeader } from '@/components/page-context-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import WorkspaceSwitcher from '@/components/workspaces/core/WorkspaceSwitcher';
import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { BreadcrumbItem, Tenancy, User, WorkspaceSummary } from '@/types';

export type ShortcutItem = {
    title: string;
    description: string;
    href: string;
    icon: LucideIcon;
    keywords?: string;
    requiresActiveBranch?: boolean;
    featured?: boolean;
};

export type ShortcutGroup = {
    id: string;
    title: string;
    description: string;
    items: ShortcutItem[];
};

type Props = {
    breadcrumbs?: BreadcrumbItem[];
    commandOpen?: boolean;
    onCommandOpenChange?: (open: boolean) => void;
};

type UnifiedSearchResultType =
    | 'documentation'
    | 'project'
    | 'file'
    | 'person'
    | 'conversation';

type UnifiedSearchResult = {
    type: UnifiedSearchResultType;
    title: string;
    description: string;
    href: string;
};

type GlobalSearchState = 'idle' | 'loading' | 'ready' | 'error';

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isUnifiedSearchResultType(
    value: unknown,
): value is UnifiedSearchResultType {
    return (
        value === 'documentation' ||
        value === 'project' ||
        value === 'file' ||
        value === 'person' ||
        value === 'conversation'
    );
}

function shortcut(
    locale: unknown,
    titleKey: string,
    description: string,
    href: string,
    icon: LucideIcon,
    keywords = '',
    descriptionKey?: string,
    featured = false,
): ShortcutItem {
    return {
        title: translate(locale, titleKey),
        description: descriptionKey
            ? translate(locale, descriptionKey)
            : normalizeLocale(locale) === 'fa'
              ? description
              : '',
        href,
        icon,
        keywords,
        featured: featured || undefined,
    };
}

export function buildShortcutGroups(
    workspace: WorkspaceSummary | null,
    canCreateWorkspace: boolean,
    locale: unknown = 'fa',
): ShortcutGroup[] {
    const groups: ShortcutGroup[] = [
        {
            id: 'core',
            title: translate(locale, 'workspace.group.01.title'),
            description: translate(locale, 'workspace.group.01.description'),
            items: [
                shortcut(
                    locale,
                    'workspace.item.001.title',
                    'نمای کلی فضاها، اشتراک و وضعیت حساب',
                    '/dashboard',
                    LayoutDashboard,
                    'خانه نمای اصلی',
                    'workspace.item.001.description',
                ),
                shortcut(
                    locale,
                    'featureDiscovery.navigation.title',
                    '',
                    '/features',
                    Sparkles,
                    '',
                    'featureDiscovery.navigation.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.002.title',
                    'گفت‌وگو، تحلیل و اجرای کارهای هوشمند لنیا',
                    '/ai',
                    Flame,
                    'هوش مصنوعی شعله دستیار',
                    'workspace.item.002.description',
                ),
                ...(canCreateWorkspace
                    ? [
                          shortcut(
                              locale,
                              'workspace.item.003.title',
                              'افزودن یک محیط کاری جدید به حساب',
                              '/workspaces/business',
                              Plus,
                              'سازمان جدید ایجاد',
                              'workspace.item.003.description',
                          ),
                      ]
                    : []),
                shortcut(
                    locale,
                    'workspace.item.004.title',
                    'مشاهده سطح اشتراک و قابلیت‌های فعال',
                    '/plans',
                    CreditCard,
                    'اشتراک تعرفه پرداخت',
                    'workspace.item.004.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.005.title',
                    'مقایسه امکانات، ظرفیت‌ها و قیمت اشتراک‌ها',
                    '/pricing',
                    PieChart,
                    'قیمت تعرفه مقایسه اشتراک',
                    'workspace.item.005.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.006.title',
                    'اطلاعیه‌ها و پیام‌های مهم حساب',
                    '/announcements',
                    FileText,
                    'اعلان خبر پیام',
                    'workspace.item.006.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.007.title',
                    'ماموریت‌های فعال و پیشرفت امتیازها',
                    '/missions',
                    Target,
                    'ماموریت جایزه امتیاز',
                    'workspace.item.007.description',
                ),
            ],
        },
    ];

    groups.push({
        id: 'club',
        title: translate(locale, 'club.navigation.title'),
        description: translate(locale, 'club.navigation.description'),
        items: [
            shortcut(
                locale,
                'club.navigation.title',
                'باشگاه شخصی لنیا برای سطح‌ها، مأموریت‌ها و نشان‌ها',
                '/club',
                Sparkles,
                'باشگاه تجربه امتیاز سطح دستاورد نشان',
                'club.navigation.description',
                true,
            ),
        ],
    });

    groups.push({
        id: 'account',
        title: translate(locale, 'workspace.group.02.title'),
        description: translate(locale, 'workspace.group.02.description'),
        items: [
            shortcut(
                locale,
                'workspace.item.008.title',
                'ویرایش مشخصات و اطلاعات حساب',
                '/settings/profile',
                UserRound,
                '',
                'workspace.item.008.description',
            ),
            shortcut(
                locale,
                'workspace.item.009.title',
                'رمز عبور، نشست‌ها و روش‌های ورود',
                '/settings/security',
                ShieldCheck,
                '',
                'workspace.item.009.description',
            ),
            shortcut(
                locale,
                'workspace.item.010.title',
                'تنظیمات نمایش و پوسته لنیا',
                '/settings/appearance',
                Monitor,
                '',
                'workspace.item.010.description',
            ),
        ],
    });

    if (!workspace || workspace.isArchived) {
        return groups;
    }

    const workspaceBase = '/workspaces/' + workspace.id;
    const branchBase = workspace.defaultBranchId
        ? workspaceBase + '/branches/' + workspace.defaultBranchId
        : null;
    const branchManagementBase = workspace.defaultBranchId
        ? '/branches/' + workspace.defaultBranchId
        : null;

    if (workspace.type === 'personal') {
        if (workspace.canViewFinancialAccounts) {
            groups.push({
                id: 'personal-finance',
                title: translate(locale, 'workspace.group.03.title'),
                description: translate(
                    locale,
                    'workspace.group.03.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.011.title',
                        'نمای اصلی درآمدها، هزینه‌ها و وضعیت مالی',
                        '/personal-finance',
                        Wallet,
                        '',
                        'workspace.item.011.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.012.title',
                        'حساب‌ها و محل نگهداری موجودی',
                        '/personal-finance/accounts',
                        CreditCard,
                        '',
                        'workspace.item.012.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.013.title',
                        'ثبت و مرور درآمدها و هزینه‌ها',
                        '/personal-finance/transactions',
                        Activity,
                        '',
                        'workspace.item.013.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.014.title',
                        'کنترل بودجه‌ها و سقف هزینه‌ها',
                        '/personal-finance/budgets',
                        PieChart,
                        '',
                        'workspace.item.014.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.015.title',
                        'تعریف و پیگیری هدف‌های مالی',
                        '/personal-finance/goals',
                        Target,
                        '',
                        'workspace.item.015.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.016.title',
                        'مدیریت پرداخت‌ها و دریافت‌های تکرارشونده',
                        '/personal-finance/recurring',
                        Repeat,
                        '',
                        'workspace.item.016.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.017.title',
                        'رویدادها و سررسیدهای مالی',
                        '/personal-finance/calendar',
                        CalendarDays,
                        '',
                        'workspace.item.017.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.018.title',
                        'تحلیل و خروجی گزارش‌های مالی',
                        '/personal-finance/reports',
                        BarChart3,
                        '',
                        'workspace.item.018.description',
                    ),
                ],
            });
        }
    } else {
        if (workspace.canReadOperations) {
            groups.push({
                id: 'operations',
                title: translate(locale, 'workspace.group.04.title'),
                description: translate(
                    locale,
                    'workspace.group.04.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.019.title',
                        'نمای زنده فعالیت‌های فضای کاری',
                        workspaceBase + '/operations',
                        Activity,
                        '',
                        'workspace.item.019.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.020.title',
                        'کاتالوگ کالاها، خدمات و واحدها',
                        workspaceBase + '/operations/catalog',
                        Package,
                        '',
                        'workspace.item.020.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.021.title',
                        'موجودی، گردش کالا و انتقال‌ها',
                        workspaceBase + '/operations/inventory',
                        Boxes,
                        '',
                        'workspace.item.021.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.022.title',
                        'سفارش‌های فروش و برگشت از فروش',
                        workspaceBase + '/operations/sales',
                        ShoppingBag,
                        '',
                        'workspace.item.022.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.023.title',
                        'سفارش‌های خرید و دریافت کالا',
                        workspaceBase + '/operations/purchasing',
                        ShoppingCart,
                        '',
                        'workspace.item.023.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.024.title',
                        'صندوق فروش و ثبت سریع سفارش',
                        workspaceBase + '/operations/pos',
                        CreditCard,
                        '',
                        'workspace.item.024.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.025.title',
                        'مشتریان و تأمین‌کنندگان',
                        workspaceBase + '/operations/parties',
                        Users,
                        '',
                        'workspace.item.025.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.026.title',
                        'شیفت‌های صندوق و ثبت دریافت یا پرداخت',
                        workspaceBase + '/operations/cash-register',
                        Wallet,
                        '',
                        'workspace.item.026.description',
                    ),
                ],
            });
        }

        if (workspace.canUseWorkspaceWideOperations) {
            groups.push({
                id: 'integrations',
                title: translate(locale, 'workspace.group.05.title'),
                description: translate(
                    locale,
                    'workspace.group.05.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.027.title',
                        'مدیریت دسترسی برنامه‌ها و اتصال‌های خارجی',
                        workspaceBase + '/api-tokens',
                        KeyRound,
                        'API token کلید اتصال',

                        'workspace.item.027.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.028.title',
                        'مدیریت رویدادها و تحویل‌های خودکار',
                        workspaceBase + '/webhooks',
                        Zap,
                        'Webhook رویداد اتصال خودکار',

                        'workspace.item.028.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.029.title',
                        'ورود و خروج کنترل‌شده اطلاعات فضای کاری',
                        workspaceBase + '/data-exchange',
                        Database,
                        'درون‌ریزی برون‌ریزی فایل اکسل CSV',

                        'workspace.item.029.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.030.title',
                        'مدیریت پیامک‌ها، قالب‌ها و رضایت مخاطبان',
                        workspaceBase + '/sms',
                        MessageSquare,
                        'پیامک ارسال پیام رسانی',

                        'workspace.item.030.description',
                    ),
                ],
            });
        }

        if (workspace.canAccessStore) {
            groups.push({
                id: 'store',
                title: translate(locale, 'workspace.group.06.title'),
                description: translate(
                    locale,
                    'workspace.group.06.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.031.title',
                        'ورود به محیط اصلی فروشگاه',
                        workspaceBase + '/store',
                        Store,

                        '',
                        'workspace.item.031.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.032.title',
                        'کاتالوگ و اطلاعات محصولات',
                        workspaceBase + '/store/products',
                        Package,

                        '',
                        'workspace.item.032.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.033.title',
                        'کنترل موجودی کالاها',
                        workspaceBase + '/store/inventory',
                        Boxes,

                        '',
                        'workspace.item.033.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.034.title',
                        'تأمین و سفارش‌های خرید',
                        workspaceBase + '/store/purchases',
                        ShoppingCart,

                        '',
                        'workspace.item.034.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.035.title',
                        'سفارش‌ها و عملیات فروش',
                        workspaceBase + '/store/sales',
                        ShoppingBag,

                        '',
                        'workspace.item.035.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.036.title',
                        'پیگیری سفارش‌های ثبت‌شده',
                        workspaceBase + '/store/orders',
                        ClipboardList,

                        '',
                        'workspace.item.036.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.037.title',
                        'پرونده و فهرست مشتریان',
                        workspaceBase + '/store/customers',
                        Users,

                        '',
                        'workspace.item.037.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.038.title',
                        'مدیریت فهرست تأمین‌کنندگان',
                        workspaceBase + '/store/suppliers',
                        Building2,

                        '',
                        'workspace.item.038.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.039.title',
                        'تنوع کالا، فهرست قیمت و رزرو موجودی',
                        workspaceBase + '/store-catalog',
                        ClipboardList,

                        '',
                        'workspace.item.039.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.040.title',
                        'ثبت و پیگیری پرداخت سفارش‌های خرید',
                        workspaceBase + '/store/purchase-payments',
                        CreditCard,

                        '',
                        'workspace.item.040.description',
                    ),
                    ...(workspace.canViewReports
                        ? [
                              shortcut(
                                  locale,
                                  'workspace.item.041.title',
                                  'گزارش‌های تحلیلی فروش و موجودی',
                                  workspaceBase + '/store/reports',
                                  BarChart3,

                                  '',
                                  'workspace.item.041.description',
                              ),
                          ]
                        : []),
                ],
            });
        }

        if (workspace.canReadManufacturing) {
            groups.push({
                id: 'manufacturing',
                title: translate(locale, 'workspace.group.07.title'),
                description: translate(
                    locale,
                    'workspace.group.07.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.042.title',
                        'ورود به محیط مدیریت تولید و کارخانه',
                        workspaceBase + '/manufacturing',
                        Factory,

                        '',
                        'workspace.item.042.description',
                    ),
                ],
            });
        }

        if (workspace.canReadProjects) {
            groups.push({
                id: 'projects',
                title: translate(locale, 'workspace.group.08.title'),
                description: translate(
                    locale,
                    'workspace.group.08.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.043.title',
                        'پروژه‌ها و وضعیت اجرایی',
                        workspaceBase + '/projects',
                        FolderKanban,

                        '',
                        'workspace.item.043.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.044.title',
                        'مرور عملکرد و پیشرفت دوره‌ای',
                        workspaceBase + '/projects/reports/period',
                        BarChart3,

                        '',
                        'workspace.item.044.description',
                    ),
                ],
            });
        }

        if (workspace.canViewFinancialAccounts) {
            const financeItems = [
                shortcut(
                    locale,
                    'workspace.item.045.title',
                    'حساب‌ها، صندوق‌ها و موجودی مالی',
                    workspaceBase + '/financial-accounts',
                    Wallet,

                    '',
                    'workspace.item.045.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.046.title',
                    'ثبت و مرور رویدادهای مالی',
                    workspaceBase + '/ledger',
                    FileText,

                    '',
                    'workspace.item.046.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.047.title',
                    'برنامه‌ریزی و کنترل بودجه',
                    workspaceBase + '/budgets',
                    PieChart,

                    '',
                    'workspace.item.047.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.048.title',
                    'ثبت، پیگیری و تسویه چک‌های دریافتی و پرداختی',
                    workspaceBase + '/cheques',
                    CreditCard,

                    '',
                    'workspace.item.048.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.049.title',
                    'نمای سنی و سررسید تعهدات چکی',
                    workspaceBase + '/cheques/aging',
                    CalendarDays,

                    '',
                    'workspace.item.049.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.050.title',
                    'یادآوری سررسیدها و پیگیری تعهدات',
                    workspaceBase + '/cheque-reminders',
                    Activity,

                    '',
                    'workspace.item.050.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.051.title',
                    'مدیریت صورتحساب‌های الکترونیکی',
                    workspaceBase + '/tax-invoices',
                    FileText,

                    '',
                    'workspace.item.051.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.052.title',
                    'مدیریت اطلاعات و ثبت‌های مالیاتی',
                    workspaceBase + '/tax-invoices/registry',
                    Building2,

                    '',
                    'workspace.item.052.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.053.title',
                    'مشاهده حافظه و وضعیت ثبت صورتحساب‌ها',
                    workspaceBase + '/tax-invoices/fiscal-memories',
                    FileText,

                    '',
                    'workspace.item.053.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.054.title',
                    'تعهدات، بدهی‌ها و پرداخت به طرف حساب‌ها',
                    workspaceBase + '/financial-payables',
                    ShoppingCart,

                    '',
                    'workspace.item.054.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.055.title',
                    'مطالبات و دریافت از طرف حساب‌ها',
                    workspaceBase + '/financial-receivables',
                    Wallet,

                    '',
                    'workspace.item.055.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.056.title',
                    'تطبیق تراکنش‌های بانکی با اسناد مالی',
                    workspaceBase + '/bank-reconciliation',
                    GitBranch,

                    '',
                    'workspace.item.056.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.057.title',
                    'مرور مانده حساب‌ها و وضعیت مالی',
                    workspaceBase + '/financial-balances',
                    BarChart3,

                    '',
                    'workspace.item.057.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.058.title',
                    'تحلیل روندها و جریان نقدی',
                    workspaceBase + '/financial-analytics',
                    PieChart,

                    '',
                    'workspace.item.058.description',
                ),
            ];

            if (workspace.canViewReports) {
                financeItems.push(
                    shortcut(
                        locale,
                        'workspace.item.059.title',
                        'گزارش‌های تجمیعی و تحلیلی',
                        workspaceBase + '/financial-reports',
                        BarChart3,

                        '',
                        'workspace.item.059.description',
                    ),
                );
            }

            groups.push({
                id: 'business-finance',
                title: translate(locale, 'workspace.group.09.title'),
                description: translate(
                    locale,
                    'workspace.group.09.description',
                ),
                items: financeItems,
            });
        }

        const businessType = workspace.organization?.business_type;

        if (workspace.canReadLoyalty) {
            groups.push({
                id: 'loyalty',
                title: translate(locale, 'workspace.group.10.title'),
                description: translate(
                    locale,
                    'workspace.group.10.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.060.title',
                        'مدیریت برنامه وفاداری، اعضا، سطوح و کمپین‌ها',
                        workspaceBase + '/loyalty',
                        Users,

                        '',
                        'workspace.item.060.description',
                    ),
                ],
            });
        }

        if (workspace.canReadPayroll) {
            const payrollItems = [
                shortcut(
                    locale,
                    'workspace.item.061.title',
                    'پرسنل، قراردادها و چرخه حقوق',
                    workspaceBase + '/payroll',
                    Wallet,

                    '',
                    'workspace.item.061.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.062.title',
                    'اقلام پایه، مزایا و کسورات حقوق',
                    workspaceBase + '/payroll/components',
                    ClipboardList,

                    '',
                    'workspace.item.062.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.063.title',
                    'ورود و مرور کارکرد و حضور پرسنل',
                    workspaceBase + '/payroll/time-entries',
                    CalendarDays,

                    '',
                    'workspace.item.063.description',
                ),
            ];

            if (workspace.canViewPayrollCompensation) {
                payrollItems.push(
                    shortcut(
                        locale,
                        'workspace.item.064.title',
                        'گزارش محاسبات و مبالغ حقوق',
                        workspaceBase + '/payroll/reports',
                        BarChart3,

                        '',
                        'workspace.item.064.description',
                    ),
                    shortcut(
                        locale,
                        'workspace.item.065.title',
                        'بازبینی اصلاحات و تعدیلات حقوق',
                        workspaceBase + '/payroll/corrections',
                        Activity,

                        '',
                        'workspace.item.065.description',
                    ),
                );
            }

            if (
                workspace.canManagePayroll &&
                workspace.canViewPayrollCompensation
            ) {
                payrollItems.push(
                    shortcut(
                        locale,
                        'workspace.item.066.title',
                        'سوابق و تغییرات قراردادهای پرسنل',
                        workspaceBase + '/payroll/contract-revisions',
                        FileText,

                        '',
                        'workspace.item.066.description',
                    ),
                );
            }

            groups.push({
                id: 'payroll',
                title: translate(locale, 'workspace.group.11.title'),
                description: translate(
                    locale,
                    'workspace.group.11.description',
                ),
                items: payrollItems,
            });
        }

        if (
            workspace.canReadRestaurant &&
            (businessType === 'restaurant' || businessType === 'cafe')
        ) {
            groups.push({
                id: 'restaurant',
                title:
                    businessType === 'cafe'
                        ? translate(locale, 'workspace.group.cafe.title')
                        : translate(locale, 'workspace.group.restaurant.title'),
                description: translate(
                    locale,
                    'workspace.group.restaurant.description',
                ),
                items: [
                    shortcut(
                        locale,
                        businessType === 'cafe'
                            ? translate(locale, 'workspace.group.cafe.title')
                            : translate(
                                  locale,
                                  'workspace.group.restaurant.title',
                              ),
                        'ورود به محیط تخصصی این کسب‌وکار',
                        workspaceBase + '/restaurant',
                        Utensils,
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  locale,
                                  'workspace.item.067.title',
                                  'مدیریت دسته‌ها و آیتم‌های منو',
                                  branchBase + '/restaurant/menu',
                                  ClipboardList,

                                  '',
                                  'workspace.item.067.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.068.title',
                                  'نمای سالن، میزها و وضعیت سرویس',
                                  branchBase + '/restaurant/floor',
                                  Utensils,

                                  '',
                                  'workspace.item.068.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.069.title',
                                  'صورتحساب میزها و تسویه سفارش‌ها',
                                  branchBase + '/restaurant/billing',
                                  CreditCard,

                                  '',
                                  'workspace.item.069.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.070.title',
                                  'سفارش‌های در حال آماده‌سازی',
                                  branchBase + '/restaurant/kitchen/queue',
                                  Activity,

                                  '',
                                  'workspace.item.070.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.071.title',
                                  'پیگیری سفارش‌های ثبت‌شده',
                                  branchBase + '/restaurant/orders',
                                  ShoppingBag,

                                  '',
                                  'workspace.item.071.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.072.title',
                                  'مدیریت رزروها و درخواست‌های مشتریان',
                                  branchBase + '/restaurant/reservations',
                                  CalendarDays,

                                  '',
                                  'workspace.item.072.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.073.title',
                                  'عملکرد فروش و عملیات رستوران',
                                  branchBase + '/restaurant/reports',
                                  BarChart3,

                                  '',
                                  'workspace.item.073.description',
                              ),
                          ]
                        : []),
                ],
            });
        }

        if (workspace.canReadGaming && businessType === 'gaming_center') {
            groups.push({
                id: 'gaming',
                title: translate(locale, 'workspace.group.12.title'),
                description: translate(
                    locale,
                    'workspace.group.gaming.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.074.title',
                        'ورود به محیط تخصصی مدیریت گیم‌سنتر',
                        workspaceBase + '/gaming',
                        Gamepad2,

                        '',
                        'workspace.item.074.description',
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  locale,
                                  'workspace.item.075.title',
                                  'مدیریت نشست‌های فعال و پایان‌یافته',
                                  branchBase + '/gaming/sessions',
                                  Gamepad2,

                                  '',
                                  'workspace.item.075.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.076.title',
                                  'وضعیت و مدیریت ایستگاه‌های بازی',
                                  branchBase + '/gaming/stations',
                                  Boxes,

                                  '',
                                  'workspace.item.076.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.077.title',
                                  'تنظیم تعرفه و بسته‌های زمانی',
                                  branchBase + '/gaming/tariffs',
                                  CreditCard,

                                  '',
                                  'workspace.item.077.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.078.title',
                                  'مدیریت رزرو ایستگاه‌ها',
                                  branchBase + '/gaming/reservations',
                                  CalendarDays,

                                  '',
                                  'workspace.item.078.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.079.title',
                                  'مدیریت مشتریان در صف',
                                  branchBase + '/gaming/waitlist',
                                  Users,

                                  '',
                                  'workspace.item.079.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.080.title',
                                  'تحلیل نشست‌ها و عملکرد ایستگاه‌ها',
                                  branchBase + '/gaming/reports',
                                  BarChart3,

                                  '',
                                  'workspace.item.080.description',
                              ),
                          ]
                        : []),
                ],
            });
        }

        if (
            workspace.canReadHospitality &&
            (businessType === 'hotel' || businessType === 'guest_house')
        ) {
            groups.push({
                id: 'hospitality',
                title: translate(locale, 'workspace.group.13.title'),
                description: translate(
                    locale,
                    'workspace.group.hospitality.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.081.title',
                        'ورود به محیط تخصصی هتل و اقامتگاه',
                        workspaceBase + '/hospitality',
                        BedDouble,

                        '',
                        'workspace.item.081.description',
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  locale,
                                  'workspace.item.082.title',
                                  'بررسی اتاق‌های آزاد و ظرفیت',
                                  branchBase + '/hospitality/availability',
                                  CalendarDays,

                                  '',
                                  'workspace.item.082.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.083.title',
                                  'نمای تقویمی رزرو و ظرفیت',
                                  branchBase +
                                      '/hospitality/availability/calendar',
                                  CalendarDays,

                                  '',
                                  'workspace.item.083.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.084.title',
                                  'مدیریت رزروهای اقامتگاه',
                                  branchBase + '/hospitality/reservations',
                                  ClipboardList,

                                  '',
                                  'workspace.item.084.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.085.title',
                                  'ایجاد رزرو برای مهمان',
                                  branchBase + '/hospitality/reservations/new',
                                  Plus,

                                  '',
                                  'workspace.item.085.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.086.title',
                                  'فهرست و وضعیت اتاق‌ها',
                                  branchBase + '/hospitality/rooms',
                                  BedDouble,

                                  '',
                                  'workspace.item.086.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.087.title',
                                  'مدیریت دسته‌بندی اتاق‌ها',
                                  branchBase + '/hospitality/room-types',
                                  Boxes,

                                  '',
                                  'workspace.item.087.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.088.title',
                                  'مدیریت نرخ‌های اقامت',
                                  branchBase + '/hospitality/rates',
                                  CreditCard,

                                  '',
                                  'workspace.item.088.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.089.title',
                                  'فرایند پذیرش و ورود مهمان',
                                  branchBase + '/hospitality/check-in',
                                  Users,

                                  '',
                                  'workspace.item.089.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.090.title',
                                  'صورتحساب و خدمات مهمان',
                                  branchBase + '/hospitality/folio',
                                  FileText,

                                  '',
                                  'workspace.item.090.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.091.title',
                                  'کارها و وضعیت آماده‌سازی اتاق‌ها',
                                  branchBase + '/hospitality/housekeeping',
                                  ClipboardList,

                                  '',
                                  'workspace.item.091.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.092.title',
                                  'تحلیل رزرو، اشغال و درآمد',
                                  branchBase + '/hospitality/reports',
                                  BarChart3,

                                  '',
                                  'workspace.item.092.description',
                              ),
                          ]
                        : []),
                ],
            });
        }

        if (workspace.canReadRental && businessType === 'rental_goods') {
            groups.push({
                id: 'rental',
                title: 'مدیریت اجاره کالا',
                description: translate(
                    locale,
                    'workspace.group.rental.description',
                ),
                items: [
                    shortcut(
                        locale,
                        'workspace.item.100.title',
                        'مرکز اجاره کالا',
                        workspaceBase + '/rental',
                        Package,

                        '',
                        'workspace.item.100.description',
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  locale,
                                  'workspace.item.101.title',
                                  'دارایی‌های اجاره‌ای',
                                  branchBase + '/rental/assets',
                                  Boxes,

                                  '',
                                  'workspace.item.101.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.102.title',
                                  'رزروها',
                                  branchBase + '/rental/bookings',
                                  CalendarDays,

                                  '',
                                  'workspace.item.102.description',
                              ),
                              shortcut(
                                  locale,
                                  'workspace.item.103.title',
                                  'قراردادها',
                                  branchBase + '/rental/contracts',
                                  ClipboardList,

                                  '',
                                  'workspace.item.103.description',
                              ),
                          ]
                        : []),
                ],
            });
        }

        const administration: ShortcutItem[] = [];

        if (workspace.canViewWorkspaceSettings) {
            administration.push(
                shortcut(
                    locale,
                    'workspace.item.093.title',
                    'مشخصات و پیکربندی محیط کاری',
                    workspaceBase + '/settings',
                    Settings,

                    '',
                    'workspace.item.093.description',
                ),
                shortcut(
                    locale,
                    'workspace.item.094.title',
                    'اطلاعات هویتی و مشخصات کسب‌وکار',
                    workspaceBase + '/organization',
                    Building2,

                    '',
                    'workspace.item.094.description',
                ),
            );
        }

        if (workspace.canViewBranches) {
            administration.push(
                shortcut(
                    locale,
                    'workspace.item.095.title',
                    'شعب، موقعیت‌ها و اطلاعات عملیاتی',
                    workspaceBase + '/branches',
                    GitBranch,

                    '',
                    'workspace.item.095.description',
                ),
            );
        }

        if (workspace.canViewMembers) {
            administration.push(
                shortcut(
                    locale,
                    'workspace.item.096.title',
                    'اعضای فضا، دعوت‌ها و نقش‌ها',
                    workspaceBase + '/members',
                    Users,

                    '',
                    'workspace.item.096.description',
                ),
            );

            if (branchManagementBase) {
                administration.push(
                    shortcut(
                        locale,
                        'workspace.item.097.title',
                        'مدیریت کارمندان و دسترسی همان شعبه',
                        branchManagementBase + '/members',
                        Users,

                        '',
                        'workspace.item.097.description',
                    ),
                );
            }
        }

        if (workspace.canReadOperations && branchManagementBase) {
            administration.push(
                shortcut(
                    locale,
                    'workspace.item.098.title',
                    'مشاهده و پیگیری انتقال کالا میان شعب',
                    branchManagementBase + '/transfers',
                    Boxes,

                    '',
                    'workspace.item.098.description',
                ),
            );
        }

        if (workspace.canViewReports && workspace.canViewBranches) {
            administration.push(
                shortcut(
                    locale,
                    'workspace.item.099.title',
                    'مرور عملکرد و وضعیت شعب',
                    workspaceBase + '/branch-reports',
                    BarChart3,

                    '',
                    'workspace.item.099.description',
                ),
            );
        }

        if (administration.length > 0) {
            groups.push({
                id: 'administration',
                title: translate(locale, 'workspace.group.14.title'),
                description: translate(
                    locale,
                    'workspace.group.14.description',
                ),
                items: administration,
            });
        }
    }

    const branchBoundGroups = new Set([
        'operations',
        'store',
        'restaurant',
        'gaming',
        'hospitality',
    ]);

    return groups
        .filter((group) => group.items.length > 0)
        .map((group) => ({
            ...group,
            items: group.items.map((item) => ({
                ...item,
                requiresActiveBranch: branchBoundGroups.has(group.id),
            })),
        }));
}

export function AppTopNavigation({
    breadcrumbs = [],
    commandOpen: controlledCommandOpen,
    onCommandOpenChange,
}: Props) {
    const {
        tenancy,
        auth,
        locale: localePreference,
        uxPreferences,
    } = usePage<{
        tenancy: Tenancy;
        auth: { user: User | null };
        locale?: string;
        uxPreferences?: {
            navigation?: NavigationShortcutPreferences;
        };
    }>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const pageContextHeader = usePageContextHeader();
    const { currentUrl, isCurrentUrl } = useCurrentUrl();
    const [localCommandOpen, setLocalCommandOpen] = useState(false);
    const commandOpen = controlledCommandOpen ?? localCommandOpen;
    const setCommandOpen = onCommandOpenChange ?? setLocalCommandOpen;
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [globalSearchResults, setGlobalSearchResults] = useState<
        UnifiedSearchResult[]
    >([]);
    const [globalSearchStatus, setGlobalSearchStatus] =
        useState<GlobalSearchState>('idle');
    const currentTenant = tenancy.currentTenant;
    const hasWorkspaceSwitcher =
        tenancy.currentWorkspaceId !== null && tenancy.workspaces.length > 0;
    const activeWorkspace =
        tenancy.workspaces.find(
            (workspace) => workspace.id === tenancy.currentWorkspaceId,
        ) ?? null;
    const canCreateWorkspace =
        tenancy.subscription?.businessWorkspace.canCreate ?? false;

    const shortcutGroups = useMemo(
        () => buildShortcutGroups(activeWorkspace, canCreateWorkspace, locale),
        [activeWorkspace, canCreateWorkspace, locale],
    );
    const navigationPreferences =
        uxPreferences?.navigation ?? DEFAULT_NAVIGATION_PREFERENCES;
    const shortcutItems = useMemo(
        () => shortcutGroups.flatMap((group) => group.items),
        [shortcutGroups],
    );
    const shortcutItemsByHref = useMemo(
        () => new Map(shortcutItems.map((item) => [item.href, item] as const)),
        [shortcutItems],
    );
    const pinnedShortcuts = useMemo(
        () =>
            navigationPreferences.pinned
                .map((href) => shortcutItemsByHref.get(href))
                .filter((item): item is ShortcutItem => item !== undefined)
                .sort(
                    (left, right) =>
                        (navigationPreferences.usage[right.href] ?? 0) -
                        (navigationPreferences.usage[left.href] ?? 0),
                ),
        [
            navigationPreferences.pinned,
            navigationPreferences.usage,
            shortcutItemsByHref,
        ],
    );
    const recentShortcuts = useMemo(
        () =>
            navigationPreferences.recent
                .map((href) => shortcutItemsByHref.get(href))
                .filter((item): item is ShortcutItem => item !== undefined),
        [navigationPreferences.recent, shortcutItemsByHref],
    );
    const frequentShortcuts = useMemo(
        () =>
            [...shortcutItems]
                .filter(
                    (item) =>
                        (navigationPreferences.usage[item.href] ?? 0) >= 2,
                )
                .sort(
                    (left, right) =>
                        (navigationPreferences.usage[right.href] ?? 0) -
                        (navigationPreferences.usage[left.href] ?? 0),
                )
                .slice(0, 6),
        [navigationPreferences.usage, shortcutItems],
    );

    const lastObservedNavigationPath = useRef<string | null>(null);
    const lastRecordedNavigationPath = useRef<string | null>(null);
    const navigationHeaderRef = useRef<HTMLElement>(null);
    const navigationSpacerRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const header = navigationHeaderRef.current;
        const spacer = navigationSpacerRef.current;

        if (!header || !spacer) return;

        const syncSpacerHeight = () => {
            spacer.style.height = `${Math.ceil(header.getBoundingClientRect().height)}px`;
        };

        syncSpacerHeight();

        const resizeObserver =
            typeof ResizeObserver === 'undefined'
                ? null
                : new ResizeObserver(syncSpacerHeight);
        resizeObserver?.observe(header);
        window.addEventListener('resize', syncSpacerHeight, { passive: true });

        return () => {
            resizeObserver?.disconnect();
            window.removeEventListener('resize', syncSpacerHeight);
        };
    }, []);

    useEffect(() => {
        const header = navigationHeaderRef.current;

        if (!header) return;

        const motionPreference = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        );
        let previousScrollY = window.scrollY;
        let accumulatedDelta = 0;
        let animationFrame = 0;
        let hidden = false;

        const setNavigationHidden = (nextHidden: boolean) => {
            if (
                nextHidden &&
                (header.contains(document.activeElement) ||
                    header.querySelector('[aria-expanded="true"]'))
            ) {
                return;
            }

            if (hidden === nextHidden) return;

            hidden = nextHidden;

            if (hidden) {
                header.dataset.scrollHidden = 'true';
                header.inert = true;
            } else {
                header.removeAttribute('data-scroll-hidden');
                header.inert = false;
            }
        };

        const updateNavigationVisibility = () => {
            animationFrame = 0;

            const currentScrollY = Math.max(0, window.scrollY);
            const delta = currentScrollY - previousScrollY;
            previousScrollY = currentScrollY;

            if (currentScrollY <= 48) {
                accumulatedDelta = 0;
                setNavigationHidden(false);

                return;
            }

            if (
                header.contains(document.activeElement) ||
                header.querySelector('[aria-expanded="true"]')
            ) {
                accumulatedDelta = 0;
                setNavigationHidden(false);

                return;
            }

            accumulatedDelta += delta;

            if (accumulatedDelta >= 14) {
                setNavigationHidden(true);
                accumulatedDelta = 0;
            } else if (accumulatedDelta <= -10) {
                setNavigationHidden(false);
                accumulatedDelta = 0;
            }
        };

        const handleNavigationScroll = () => {
            if (motionPreference.matches || animationFrame !== 0) return;

            animationFrame = window.requestAnimationFrame(
                updateNavigationVisibility,
            );
        };

        const revealNavigationOnFocus = (event: FocusEvent) => {
            if (event.target instanceof Node && header.contains(event.target)) {
                accumulatedDelta = 0;
                setNavigationHidden(false);
            }
        };

        const handleMotionPreferenceChange = () => {
            accumulatedDelta = 0;
            previousScrollY = window.scrollY;

            if (motionPreference.matches) {
                setNavigationHidden(false);
            }
        };

        header.removeAttribute('data-scroll-hidden');
        header.inert = false;

        window.addEventListener('scroll', handleNavigationScroll, {
            passive: true,
        });
        document.addEventListener('focusin', revealNavigationOnFocus);
        motionPreference.addEventListener(
            'change',
            handleMotionPreferenceChange,
        );

        return () => {
            if (animationFrame !== 0) {
                window.cancelAnimationFrame(animationFrame);
            }

            window.removeEventListener('scroll', handleNavigationScroll);
            document.removeEventListener('focusin', revealNavigationOnFocus);
            motionPreference.removeEventListener(
                'change',
                handleMotionPreferenceChange,
            );

            header.removeAttribute('data-scroll-hidden');
            header.inert = false;
        };
    }, [currentUrl]);

    useEffect(() => {
        if (lastObservedNavigationPath.current !== currentUrl) {
            lastObservedNavigationPath.current = currentUrl;
            lastRecordedNavigationPath.current = null;
        }

        if (lastRecordedNavigationPath.current === currentUrl) {
            return;
        }

        const currentShortcut = shortcutItems.find((item) =>
            isCurrentUrl(item.href),
        );

        if (
            !currentShortcut ||
            (currentShortcut.requiresActiveBranch &&
                (activeWorkspace?.active_branches_count ?? 0) === 0)
        ) {
            return;
        }

        lastRecordedNavigationPath.current = currentUrl;
        recordNavigationShortcutUse(currentShortcut.href);
    }, [
        activeWorkspace?.active_branches_count,
        currentUrl,
        isCurrentUrl,
        shortcutItems,
    ]);

    const visibleGroups = useMemo(() => {
        const query = search.trim().toLocaleLowerCase(locale);

        if (!query) return shortcutGroups;

        return shortcutGroups
            .map((group) => ({
                ...group,
                items: group.items.filter((item) =>
                    [
                        item.title,
                        item.description,
                        item.keywords ?? '',
                        item.href,
                        group.title,
                    ]
                        .join(' ')
                        .toLocaleLowerCase(locale)
                        .includes(query),
                ),
            }))
            .filter((group) => group.items.length > 0);
    }, [search, shortcutGroups]);

    const shortcutCount = shortcutGroups.reduce(
        (total, group) => total + group.items.length,
        0,
    );
    const visibleShortcutCount = visibleGroups.reduce(
        (total, group) => total + group.items.length,
        0,
    );
    const formattedVisibleShortcutCount = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    ).format(visibleShortcutCount);
    const formattedGlobalSearchCount = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    ).format(globalSearchResults.length);

    useEffect(() => {
        const handleShortcut = (event: KeyboardEvent) => {
            const target = event.target;
            const isEditableTarget =
                target instanceof HTMLElement &&
                (target.isContentEditable ||
                    target.closest(
                        'input, textarea, select, [contenteditable="true"], [role="textbox"]',
                    ) !== null);
            const isCommandShortcut =
                (event.ctrlKey || event.metaKey) &&
                !event.altKey &&
                !event.shiftKey &&
                event.key.toLowerCase() === 'k';

            if (
                !isCommandShortcut ||
                event.defaultPrevented ||
                event.repeat ||
                event.isComposing ||
                isEditableTarget
            ) {
                return;
            }

            event.preventDefault();
            setCommandOpen(true);
        };

        window.addEventListener('keydown', handleShortcut);
        return () => window.removeEventListener('keydown', handleShortcut);
    }, [setCommandOpen]);

    useEffect(() => {
        const query = search.trim();

        if (!commandOpen || query.length < 2) {
            setGlobalSearchResults([]);
            setGlobalSearchStatus('idle');

            return;
        }

        const controller = new AbortController();
        setGlobalSearchResults([]);
        setGlobalSearchStatus('loading');

        const timeout = window.setTimeout(async () => {
            try {
                const response = await fetch(
                    `/search?q=${encodeURIComponent(query)}`,
                    {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    },
                );

                if (!response.ok) {
                    throw new Error('Unified search request failed.');
                }

                const payload: unknown = await response.json();
                const rawResults =
                    isRecord(payload) && Array.isArray(payload.results)
                        ? payload.results
                        : [];
                const safeResults = rawResults.flatMap(
                    (item): UnifiedSearchResult[] => {
                        if (
                            !isRecord(item) ||
                            !isUnifiedSearchResultType(item.type) ||
                            typeof item.title !== 'string' ||
                            typeof item.href !== 'string' ||
                            !item.href.startsWith('/') ||
                            item.href.startsWith('//') ||
                            item.href.includes('\\')
                        ) {
                            return [];
                        }

                        return [
                            {
                                type: item.type,
                                title: item.title.slice(0, 180),
                                description:
                                    typeof item.description === 'string'
                                        ? item.description.slice(0, 300)
                                        : '',
                                href: item.href,
                            },
                        ];
                    },
                );

                setGlobalSearchResults(safeResults);
                setGlobalSearchStatus('ready');
            } catch {
                if (controller.signal.aborted) {
                    return;
                }

                setGlobalSearchResults([]);
                setGlobalSearchStatus('error');
            }
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [commandOpen, search]);

    function switchTenant(tenantId: number) {
        if (tenantId !== currentTenant?.id) {
            router.post('/tenant/switch', { tenant_id: tenantId });
        }
    }

    function closeCommandCenter() {
        setCommandOpen(false);
        setSearch('');
    }

    async function toggleShortcutPin(item: ShortcutItem) {
        const pinned = navigationPreferences.pinned.includes(item.href);
        const saved = await setNavigationShortcutPinned(item.href, !pinned);

        if (!saved) {
            toast.error(translate(locale, 'navigation.pinError'));
            return;
        }

        toast.success(
            translate(
                locale,
                pinned
                    ? 'navigation.shortcutUnpinned'
                    : 'navigation.shortcutPinned',
                { title: item.title },
            ),
        );
        router.reload({
            only: ['uxPreferences'],
        });
    }

    function renderShortcutCard(item: ShortcutItem) {
        const Icon = item.icon;
        const active = isCurrentUrl(item.href);
        const pinned = navigationPreferences.pinned.includes(item.href);

        return (
            <div className="lenya-command-card-row" key={item.href}>
                <SheetClose asChild>
                    <Link
                        href={item.href}
                        prefetch={
                            !item.requiresActiveBranch ||
                            (activeWorkspace?.active_branches_count ?? 0) > 0
                        }
                        aria-current={active ? 'page' : undefined}
                        onClick={(event) => handleShortcutClick(event, item)}
                        className={
                            'lenya-command-card group min-w-0 rounded-2xl border p-3.5 text-start ' +
                            (active ? 'is-active' : '')
                        }
                    >
                        <span className="lenya-command-icon flex size-11 shrink-0 items-center justify-center rounded-xl">
                            <Icon className="size-5" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-bold">
                                {item.title}
                            </span>
                            {item.description ? (
                                <span className="mt-1 line-clamp-2 block text-xs leading-5 text-muted-foreground">
                                    {item.description}
                                </span>
                            ) : null}
                        </span>
                        {direction === 'rtl' ? (
                            <ArrowUpLeft className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:-translate-x-0.5 group-hover:-translate-y-0.5" />
                        ) : (
                            <ArrowUpRight className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                        )}
                    </Link>
                </SheetClose>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="lenya-command-pin"
                    aria-label={translate(
                        locale,
                        pinned
                            ? 'navigation.unpinShortcut'
                            : 'navigation.pinShortcut',
                        { title: item.title },
                    )}
                    title={translate(
                        locale,
                        pinned
                            ? 'navigation.unpinShortcut'
                            : 'navigation.pinShortcut',
                        { title: item.title },
                    )}
                    aria-pressed={pinned}
                    onClick={() => void toggleShortcutPin(item)}
                >
                    {pinned ? (
                        <PinOff aria-hidden="true" className="size-4" />
                    ) : (
                        <Pin aria-hidden="true" className="size-4" />
                    )}
                </Button>
            </div>
        );
    }

    function handleShortcutClick(event: MouseEvent, item: ShortcutItem) {
        const needsBranchSetup =
            item.requiresActiveBranch &&
            activeWorkspace?.active_branches_count === 0;

        if (needsBranchSetup) {
            event.preventDefault();
            setBranchGuideOpen(true);
        }

        closeCommandCenter();
    }

    return (
        <>
            <div
                ref={navigationSpacerRef}
                className="lenya-app-nav-spacer"
                aria-hidden="true"
            />
            <header
                ref={navigationHeaderRef}
                dir={direction}
                className="lenya-app-nav z-40 w-full"
            >
                <svg
                    aria-hidden="true"
                    className="lenya-nav-glass-filter-defs"
                    width="0"
                    height="0"
                    focusable="false"
                >
                    <defs>
                        <filter
                            id="lenya-nav-distortion"
                            x="0%"
                            y="0%"
                            width="100%"
                            height="100%"
                        >
                            <feTurbulence
                                type="fractalNoise"
                                baseFrequency="0.008 0.008"
                                numOctaves="2"
                                seed="92"
                                result="navNoise"
                            />
                            <feGaussianBlur
                                in="navNoise"
                                stdDeviation="2"
                                result="navBlurred"
                            />
                            <feDisplacementMap
                                in="SourceGraphic"
                                in2="navBlurred"
                                scale="150"
                                xChannelSelector="R"
                                yChannelSelector="G"
                            />
                        </filter>
                        <filter
                            id="lenya-context-distortion"
                            x="0%"
                            y="0%"
                            width="100%"
                            height="100%"
                        >
                            <feTurbulence
                                type="fractalNoise"
                                baseFrequency="0.015 0.015"
                                numOctaves="2"
                                seed="92"
                                result="contextNoise"
                            />
                            <feGaussianBlur
                                in="contextNoise"
                                stdDeviation="2"
                                result="contextBlurred"
                            />
                            <feDisplacementMap
                                in="SourceGraphic"
                                in2="contextBlurred"
                                scale="95"
                                xChannelSelector="R"
                                yChannelSelector="G"
                            />
                        </filter>
                    </defs>
                </svg>
                <a className="lenya-app-skip-link" href="#main-content">
                    {translate(locale, 'navigation.skipToMain')}
                </a>
                <div className="lenya-app-nav-main mx-auto flex min-h-[4.5rem] w-full max-w-[1680px] items-center gap-3 px-3 sm:px-6 xl:px-8">
                    <Link
                        href="/dashboard"
                        prefetch
                        className="lenya-app-nav-brand flex shrink-0 items-center gap-2"
                    >
                        <AppLogo />
                    </Link>

                    <div className="ms-auto flex min-w-0 shrink-0 items-center gap-2 sm:gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setCommandOpen(true)}
                            aria-haspopup="dialog"
                            aria-expanded={commandOpen}
                            aria-keyshortcuts="Control+K Meta+K"
                            className="lenya-command-trigger hidden h-11 gap-2 rounded-xl px-3 xl:inline-flex"
                        >
                            <Search className="size-4" />
                            <span className="hidden text-sm font-semibold sm:inline">
                                {translate(locale, 'navigation.commandCenter')}
                            </span>
                            <kbd className="lenya-command-kbd hidden md:inline-flex">
                                <Command className="size-3" /> K
                            </kbd>
                        </Button>

                        {hasWorkspaceSwitcher ? (
                            <div className="lenya-app-nav-workspace-switcher min-w-0">
                                <WorkspaceSwitcher
                                    currentWorkspaceId={
                                        tenancy.currentWorkspaceId
                                    }
                                    workspaces={tenancy.workspaces ?? []}
                                />
                            </div>
                        ) : null}

                        {currentTenant && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="outline"
                                        aria-label={translate(
                                            locale,
                                            'navigation.switchTenant',
                                            { tenant: currentTenant.name },
                                        )}
                                        className="lenya-nav-tenant h-11 max-w-12 gap-2 rounded-xl px-2 sm:max-w-56 sm:px-3"
                                    >
                                        <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                            <Building2 className="size-4" />
                                        </span>
                                        <span className="hidden min-w-0 flex-1 truncate text-start text-xs font-semibold sm:block sm:text-sm">
                                            {currentTenant.name}
                                        </span>
                                        <ChevronsUpDown className="hidden size-3.5 shrink-0 text-muted-foreground sm:block" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-64"
                                >
                                    <DropdownMenuLabel>
                                        {translate(
                                            locale,
                                            'navigation.selectTenant',
                                        )}
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    {tenancy.tenants.map((tenant) => (
                                        <DropdownMenuItem
                                            key={tenant.id}
                                            onSelect={() =>
                                                switchTenant(tenant.id)
                                            }
                                            className="gap-2"
                                        >
                                            <Building2 className="size-4 text-muted-foreground" />
                                            <span className="flex-1 truncate">
                                                {tenant.name}
                                            </span>
                                            {tenant.id === currentTenant.id && (
                                                <Check className="size-4" />
                                            )}
                                        </DropdownMenuItem>
                                    ))}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}

                        {auth.user && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        aria-label={translate(
                                            locale,
                                            'navigation.accountMenu',
                                        )}
                                        title={translate(
                                            locale,
                                            'navigation.accountMenu',
                                        )}
                                        className="lenya-nav-user lenya-nav-user--labelled size-11 shrink-0"
                                    >
                                        <UserInfo
                                            user={auth.user}
                                            showName={false}
                                        />
                                        <span className="lenya-nav-user-label">
                                            {translate(
                                                locale,
                                                'navigation.accountMenu',
                                            )}
                                        </span>
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-60"
                                >
                                    <UserMenuContent user={auth.user} />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                        <NotificationCenter />
                    </div>
                </div>

                <div
                    className={
                        'lenya-app-nav-context' +
                        (pageContextHeader
                            ? ' lenya-app-nav-context--has-page-header'
                            : '')
                    }
                >
                    {pageContextHeader ? (
                        <div
                            className="lenya-app-nav-context-inner lenya-app-nav-context-inner--page mx-auto w-full max-w-[1680px] px-3 py-2 sm:px-6 xl:px-8"
                            dir="ltr"
                        >
                            <div
                                className="lenya-nav-page-actions-column min-w-0"
                                dir="ltr"
                            >
                                {pageContextHeader.actions ? (
                                    <div
                                        className="lenya-nav-page-actions min-w-0"
                                        dir={direction}
                                    >
                                        <PageContextActionsDropdown
                                            key={currentUrl}
                                            direction={direction}
                                        >
                                            {pageContextHeader.actions}
                                        </PageContextActionsDropdown>
                                    </div>
                                ) : null}
                                <Breadcrumbs
                                    breadcrumbs={breadcrumbs.slice(
                                        0,
                                        Math.max(0, breadcrumbs.length - 1),
                                    )}
                                />
                            </div>
                            <div
                                className="lenya-nav-page-heading min-w-0"
                                dir={direction}
                            >
                                <div className="lenya-nav-page-heading-copy min-w-0">
                                    {pageContextHeader.eyebrow ? (
                                        <span className="lenya-nav-page-heading-eyebrow">
                                            {pageContextHeader.eyebrow}
                                        </span>
                                    ) : null}
                                    <h1
                                        data-lenya-tour-target={
                                            pageContextHeader.dataTourTarget
                                        }
                                        className="lenya-nav-page-heading-title"
                                    >
                                        {pageContextHeader.title}
                                    </h1>
                                    {pageContextHeader.description ? (
                                        <p className="lenya-nav-page-heading-description">
                                            {pageContextHeader.description}
                                        </p>
                                    ) : null}
                                </div>
                            </div>
                            <div
                                className="lenya-nav-page-back-column min-w-0"
                                dir={direction}
                            >
                                {pageContextHeader.backAction ? (
                                    <div className="lenya-nav-page-back">
                                        {pageContextHeader.backAction}
                                    </div>
                                ) : pageContextHeader.backHref ? (
                                    <Link
                                        href={pageContextHeader.backHref}
                                        prefetch
                                        className="lenya-nav-page-back inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-xl px-2 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:px-3 sm:text-sm"
                                    >
                                        {direction === 'rtl' ? (
                                            <ArrowRight
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <ArrowLeft
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                        )}
                                        <span>
                                            {pageContextHeader.backLabel ??
                                                (direction === 'rtl'
                                                    ? 'بازگشت'
                                                    : 'Back')}
                                        </span>
                                    </Link>
                                ) : null}
                            </div>
                        </div>
                    ) : (
                        <div className="mx-auto flex min-h-12 w-full max-w-[1680px] flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2 sm:px-6 xl:px-8">
                            <div className="min-w-0">
                                <Breadcrumbs breadcrumbs={breadcrumbs} />
                            </div>
                        </div>
                    )}
                </div>

                <Sheet
                    open={commandOpen}
                    onOpenChange={(open) => {
                        setCommandOpen(open);
                        if (!open) setSearch('');
                    }}
                >
                    <SheetContent
                        side={direction === 'rtl' ? 'right' : 'left'}
                        className="lenya-command-sheet gap-0 overflow-y-auto p-0"
                    >
                        <SheetHeader className="lenya-command-hero border-b border-white/10 px-6 pt-10 pb-6 text-start sm:px-8">
                            <span className="lenya-command-eyebrow">
                                <Command className="size-3.5" />
                                {translate(
                                    locale,
                                    'navigation.commandCenterEyebrow',
                                )}
                            </span>
                            <SheetTitle className="mt-3 text-start text-2xl font-black tracking-tight text-white sm:text-3xl">
                                {translate(
                                    locale,
                                    'navigation.commandCenterTitle',
                                )}
                            </SheetTitle>
                            <SheetDescription className="max-w-xl text-start text-sm leading-7 text-white/70">
                                {translate(
                                    locale,
                                    'navigation.commandCenterDescription',
                                )}
                            </SheetDescription>
                            <div className="mt-4 flex flex-wrap items-center gap-2">
                                <Badge className="border-white/15 bg-white/10 text-white hover:bg-white/10">
                                    {translate(
                                        locale,
                                        'navigation.shortcutsActive',
                                        {
                                            count: new Intl.NumberFormat(
                                                locale,
                                            ).format(shortcutCount),
                                        },
                                    )}
                                </Badge>
                                {activeWorkspace && (
                                    <Badge className="border-white/15 bg-white/10 text-white hover:bg-white/10">
                                        {activeWorkspace.name}
                                    </Badge>
                                )}
                            </div>
                        </SheetHeader>

                        <div className="space-y-6 px-4 py-5 sm:px-8 sm:py-7">
                            <div className="lenya-command-search-wrap">
                                <Search className="size-5 shrink-0 text-muted-foreground" />
                                <Input
                                    autoFocus
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder={translate(
                                        locale,
                                        'navigation.searchPlaceholder',
                                    )}
                                    aria-label={translate(
                                        locale,
                                        'navigation.searchShortcuts',
                                    )}
                                    className="h-12 border-0 bg-transparent px-1 text-sm shadow-none focus-visible:ring-0"
                                />
                                <kbd className="lenya-command-kbd">ESC</kbd>
                            </div>

                            {search.trim() ? (
                                <p
                                    className="sr-only"
                                    role="status"
                                    aria-live="polite"
                                    aria-atomic="true"
                                >
                                    {translate(
                                        locale,
                                        'navigation.searchResultCount',
                                        {
                                            count: formattedVisibleShortcutCount,
                                        },
                                    )}
                                </p>
                            ) : null}

                            {search.trim().length >= 2 ? (
                                <section
                                    className="space-y-3"
                                    aria-labelledby="lenya-global-search-results"
                                    aria-busy={globalSearchStatus === 'loading'}
                                >
                                    <h3
                                        id="lenya-global-search-results"
                                        className="text-sm font-extrabold"
                                    >
                                        {translate(
                                            locale,
                                            'navigation.globalSearchResults',
                                        )}
                                    </h3>

                                    {globalSearchStatus === 'loading' ? (
                                        <p
                                            className="text-sm text-muted-foreground"
                                            role="status"
                                        >
                                            {translate(
                                                locale,
                                                'navigation.globalSearchLoading',
                                            )}
                                        </p>
                                    ) : null}

                                    {globalSearchStatus === 'error' ? (
                                        <p
                                            className="text-sm text-destructive"
                                            role="status"
                                        >
                                            {translate(
                                                locale,
                                                'navigation.globalSearchError',
                                            )}
                                        </p>
                                    ) : null}

                                    {globalSearchStatus === 'ready' &&
                                    globalSearchResults.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            {translate(
                                                locale,
                                                'navigation.globalSearchEmpty',
                                            )}
                                        </p>
                                    ) : null}

                                    {globalSearchStatus === 'ready' &&
                                    globalSearchResults.length > 0 ? (
                                        <>
                                            <p
                                                className="sr-only"
                                                role="status"
                                                aria-live="polite"
                                                aria-atomic="true"
                                            >
                                                {translate(
                                                    locale,
                                                    'navigation.globalSearchCount',
                                                    {
                                                        count: formattedGlobalSearchCount,
                                                    },
                                                )}
                                            </p>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {globalSearchResults.map(
                                                    (result) => (
                                                        <Link
                                                            key={
                                                                result.type +
                                                                ':' +
                                                                result.href
                                                            }
                                                            href={result.href}
                                                            onClick={
                                                                closeCommandCenter
                                                            }
                                                            className="group rounded-xl border bg-card px-3 py-3 text-start transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                        >
                                                            <span className="text-[11px] font-semibold text-muted-foreground">
                                                                {translate(
                                                                    locale,
                                                                    'navigation.globalSearchType.' +
                                                                        result.type,
                                                                )}
                                                            </span>
                                                            <span className="mt-1 block truncate text-sm font-bold">
                                                                {result.title}
                                                            </span>
                                                            {result.description ? (
                                                                <span className="mt-1 line-clamp-2 block text-xs text-muted-foreground">
                                                                    {
                                                                        result.description
                                                                    }
                                                                </span>
                                                            ) : null}
                                                        </Link>
                                                    ),
                                                )}
                                            </div>
                                        </>
                                    ) : null}
                                </section>
                            ) : null}

                            {!search.trim() ? (
                                <div className="space-y-5">
                                    {pinnedShortcuts.length > 0 ? (
                                        <section className="lenya-command-quick-section">
                                            <h3>
                                                <Pin aria-hidden="true" />
                                                {translate(
                                                    locale,
                                                    'navigation.pinnedShortcuts',
                                                )}
                                            </h3>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {pinnedShortcuts.map(
                                                    renderShortcutCard,
                                                )}
                                            </div>
                                        </section>
                                    ) : null}
                                    {recentShortcuts.length > 0 ? (
                                        <section className="lenya-command-quick-section">
                                            <h3>
                                                <Clock3 aria-hidden="true" />
                                                {translate(
                                                    locale,
                                                    'navigation.recentShortcuts',
                                                )}
                                            </h3>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {recentShortcuts.map(
                                                    renderShortcutCard,
                                                )}
                                            </div>
                                        </section>
                                    ) : null}
                                    {frequentShortcuts.length > 0 ? (
                                        <section className="lenya-command-quick-section">
                                            <h3>
                                                <Zap aria-hidden="true" />
                                                {translate(
                                                    locale,
                                                    'navigation.frequentShortcuts',
                                                )}
                                            </h3>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {frequentShortcuts.map(
                                                    renderShortcutCard,
                                                )}
                                            </div>
                                        </section>
                                    ) : null}
                                </div>
                            ) : null}

                            {visibleGroups.length > 0 ? (
                                <div className="space-y-7">
                                    {visibleGroups.map((group) => (
                                        <section
                                            key={group.id}
                                            aria-labelledby={
                                                'lenya-shortcut-group-' +
                                                group.id
                                            }
                                            className="space-y-3"
                                        >
                                            <div className="flex items-end justify-between gap-3">
                                                <div>
                                                    <h3
                                                        id={
                                                            'lenya-shortcut-group-' +
                                                            group.id
                                                        }
                                                        className="text-sm font-extrabold"
                                                    >
                                                        {group.title}
                                                    </h3>
                                                    {group.description ? (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {group.description}
                                                        </p>
                                                    ) : null}
                                                </div>
                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                    {new Intl.NumberFormat(
                                                        locale,
                                                    ).format(
                                                        group.items.length,
                                                    )}
                                                </span>
                                            </div>

                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {group.items.map((item) =>
                                                    renderShortcutCard(item),
                                                )}
                                            </div>
                                        </section>
                                    ))}
                                </div>
                            ) : search.trim().length >= 2 &&
                              globalSearchStatus !== 'ready' &&
                              globalSearchStatus !==
                                  'error' ? null : globalSearchResults.length >
                              0 ? null : (
                                <div className="lenya-command-empty rounded-2xl border border-dashed px-5 py-12 text-center">
                                    <Search className="mx-auto size-8 text-muted-foreground/60" />
                                    <p className="mt-3 font-bold">
                                        {translate(
                                            locale,
                                            'navigation.emptySearchTitle',
                                        )}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {translate(
                                            locale,
                                            'navigation.emptySearchDescription',
                                        )}
                                    </p>
                                    <Button
                                        variant="outline"
                                        className="mt-4 min-h-11"
                                        onClick={() => setSearch('')}
                                    >
                                        {translate(
                                            locale,
                                            'navigation.clearSearch',
                                        )}
                                    </Button>
                                </div>
                            )}

                            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4 text-xs text-muted-foreground">
                                <span>
                                    {translate(
                                        locale,
                                        'navigation.permissionScope',
                                    )}
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <Zap className="size-3.5 text-primary" />
                                    {translate(
                                        locale,
                                        'navigation.keyboardShortcut',
                                    )}
                                </span>
                            </div>
                        </div>
                    </SheetContent>
                </Sheet>
                <WorkspaceBranchSetupDialog
                    open={branchGuideOpen}
                    onOpenChange={setBranchGuideOpen}
                    workspace={activeWorkspace}
                />
            </header>
        </>
    );
}
