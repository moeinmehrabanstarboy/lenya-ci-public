import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowUpLeft,
    BarChart3,
    BedDouble,
    Boxes,
    Building2,
    CalendarDays,
    Check,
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
    PieChart,
    Plus,
    Repeat,
    Search,
    Settings,
    ShieldCheck,
    ShoppingBag,
    ShoppingCart,
    Store,
    Target,
    Utensils,
    UserRound,
    Users,
    Wallet,
    Zap,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useMemo, useState, type MouseEvent } from 'react';

import '../../css/app-navigation.css';

import AppLogo from '@/components/app-logo';
import { NotificationCenter } from '@/components/notification-center';
import { Breadcrumbs } from '@/components/breadcrumbs';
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

function shortcut(
    title: string,
    description: string,
    href: string,
    icon: LucideIcon,
    keywords = '',
): ShortcutItem {
    return { title, description, href, icon, keywords };
}

export function buildShortcutGroups(
    workspace: WorkspaceSummary | null,
    canCreateWorkspace: boolean,
): ShortcutGroup[] {
    const groups: ShortcutGroup[] = [
        {
            id: 'core',
            title: 'مرکز مدیریت',
            description: 'دسترسی‌های عمومی حساب و فضای کاری',
            items: [
                shortcut(
                    'داشبورد مرکزی',
                    'نمای کلی فضاها، اشتراک و وضعیت حساب',
                    '/dashboard',
                    LayoutDashboard,
                    'خانه نمای اصلی',
                ),
                shortcut(
                    'دستیار هوشمند',
                    'گفت‌وگو، تحلیل و اجرای کارهای هوشمند لنیا',
                    '/ai',
                    Flame,
                    'هوش مصنوعی شعله دستیار',
                ),
                ...(canCreateWorkspace
                    ? [
                          shortcut(
                              'ساخت فضای کسب‌وکار',
                              'افزودن یک محیط کاری جدید به حساب',
                              '/workspaces/business',
                              Plus,
                              'سازمان جدید ایجاد',
                          ),
                      ]
                    : []),
                shortcut(
                    'پلن‌ها و امکانات',
                    'مشاهده سطح اشتراک و قابلیت‌های فعال',
                    '/plans',
                    CreditCard,
                    'اشتراک تعرفه پرداخت',
                ),
                shortcut(
                    'مقایسه پلن‌ها',
                    'مقایسه امکانات، ظرفیت‌ها و قیمت اشتراک‌ها',
                    '/pricing',
                    PieChart,
                    'قیمت تعرفه مقایسه اشتراک',
                ),
                shortcut(
                    'اعلانات',
                    'اطلاعیه‌ها و پیام‌های مهم حساب',
                    '/announcements',
                    FileText,
                    'اعلان خبر پیام',
                ),
                shortcut(
                    'ماموریت‌ها و پاداش‌ها',
                    'ماموریت‌های فعال و پیشرفت امتیازها',
                    '/missions',
                    Target,
                    'ماموریت جایزه امتیاز',
                ),
            ],
        },
    ];

    groups.push({
        id: 'account',
        title: 'حساب کاربری',
        description: 'مدیریت پروفایل، امنیت و ظاهر برنامه',
        items: [
            shortcut(
                'پروفایل من',
                'ویرایش مشخصات و اطلاعات حساب',
                '/settings/profile',
                UserRound,
            ),
            shortcut(
                'امنیت حساب',
                'رمز عبور، نشست‌ها و روش‌های ورود',
                '/settings/security',
                ShieldCheck,
            ),
            shortcut(
                'ظاهر برنامه',
                'تنظیمات نمایش و پوسته لنیا',
                '/settings/appearance',
                Monitor,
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
                title: 'امور مالی شخصی',
                description: 'مدیریت مالی روزمره، برنامه‌ریزی و گزارش‌ها',
                items: [
                    shortcut(
                        'نمای کلی مالی',
                        'نمای اصلی درآمدها، هزینه‌ها و وضعیت مالی',
                        '/personal-finance',
                        Wallet,
                    ),
                    shortcut(
                        'حساب‌های شخصی',
                        'حساب‌ها و محل نگهداری موجودی',
                        '/personal-finance/accounts',
                        CreditCard,
                    ),
                    shortcut(
                        'تراکنش‌ها',
                        'ثبت و مرور درآمدها و هزینه‌ها',
                        '/personal-finance/transactions',
                        Activity,
                    ),
                    shortcut(
                        'بودجه‌بندی',
                        'کنترل بودجه‌ها و سقف هزینه‌ها',
                        '/personal-finance/budgets',
                        PieChart,
                    ),
                    shortcut(
                        'اهداف پس‌انداز',
                        'تعریف و پیگیری هدف‌های مالی',
                        '/personal-finance/goals',
                        Target,
                    ),
                    shortcut(
                        'تراکنش‌های دوره‌ای',
                        'مدیریت پرداخت‌ها و دریافت‌های تکرارشونده',
                        '/personal-finance/recurring',
                        Repeat,
                    ),
                    shortcut(
                        'تقویم مالی',
                        'رویدادها و سررسیدهای مالی',
                        '/personal-finance/calendar',
                        CalendarDays,
                    ),
                    shortcut(
                        'گزارش‌های شخصی',
                        'تحلیل و خروجی گزارش‌های مالی',
                        '/personal-finance/reports',
                        BarChart3,
                    ),
                ],
            });
        }
    } else {
        if (workspace.canReadOperations) {
            groups.push({
                id: 'operations',
                title: 'عملیات و بازرگانی',
                description: 'گردش‌کارهای فروش، خرید، انبار و صندوق',
                items: [
                    shortcut(
                        'مرکز عملیات',
                        'نمای زنده فعالیت‌های فضای کاری',
                        workspaceBase + '/operations',
                        Activity,
                    ),
                    shortcut(
                        'کالا و خدمات',
                        'کاتالوگ کالاها، خدمات و واحدها',
                        workspaceBase + '/operations/catalog',
                        Package,
                    ),
                    shortcut(
                        'انبار و موجودی',
                        'موجودی، گردش کالا و انتقال‌ها',
                        workspaceBase + '/operations/inventory',
                        Boxes,
                    ),
                    shortcut(
                        'ثبت فروش',
                        'سفارش‌های فروش و برگشت از فروش',
                        workspaceBase + '/operations/sales',
                        ShoppingBag,
                    ),
                    shortcut(
                        'خرید و تأمین',
                        'سفارش‌های خرید و دریافت کالا',
                        workspaceBase + '/operations/purchasing',
                        ShoppingCart,
                    ),
                    shortcut(
                        'فروش سریع',
                        'صندوق فروش و ثبت سریع سفارش',
                        workspaceBase + '/operations/pos',
                        CreditCard,
                    ),
                    shortcut(
                        'طرف حساب‌ها',
                        'مشتریان و تأمین‌کنندگان',
                        workspaceBase + '/operations/parties',
                        Users,
                    ),
                    shortcut(
                        'صندوق و گردش نقدی',
                        'شیفت‌های صندوق و ثبت دریافت یا پرداخت',
                        workspaceBase + '/operations/cash-register',
                        Wallet,
                    ),
                ],
            });
        }

        if (workspace.canUseWorkspaceWideOperations) {
            groups.push({
                id: 'integrations',
                title: 'یکپارچه‌سازی‌ها',
                description: 'تبادل امن داده و ارتباط با مخاطبان',
                items: [
                    shortcut(
                        'توکن‌های API',
                        'مدیریت دسترسی برنامه‌ها و اتصال‌های خارجی',
                        workspaceBase + '/api-tokens',
                        KeyRound,
                        'API token کلید اتصال',
                    ),
                    shortcut(
                        'وب‌هوک‌ها',
                        'مدیریت رویدادها و تحویل‌های خودکار',
                        workspaceBase + '/webhooks',
                        Zap,
                        'Webhook رویداد اتصال خودکار',
                    ),
                    shortcut(
                        'تبادل داده‌ها',
                        'ورود و خروج کنترل‌شده اطلاعات فضای کاری',
                        workspaceBase + '/data-exchange',
                        Database,
                        'درون‌ریزی برون‌ریزی فایل اکسل CSV',
                    ),
                    shortcut(
                        'سامانه پیامک',
                        'مدیریت پیامک‌ها، قالب‌ها و رضایت مخاطبان',
                        workspaceBase + '/sms',
                        MessageSquare,
                        'پیامک ارسال پیام رسانی',
                    ),
                ],
            });
        }

        if (workspace.canAccessStore) {
            groups.push({
                id: 'store',
                title: 'مدیریت فروشگاه',
                description: 'ابزارهای اختصاصی فروش و مدیریت خرده‌فروشی',
                items: [
                    shortcut(
                        'نمای کلی فروشگاه',
                        'ورود به محیط اصلی فروشگاه',
                        workspaceBase + '/store',
                        Store,
                    ),
                    shortcut(
                        'محصولات',
                        'کاتالوگ و اطلاعات محصولات',
                        workspaceBase + '/store/products',
                        Package,
                    ),
                    shortcut(
                        'موجودی فروشگاه',
                        'کنترل موجودی کالاها',
                        workspaceBase + '/store/inventory',
                        Boxes,
                    ),
                    shortcut(
                        'خریدهای فروشگاه',
                        'تأمین و سفارش‌های خرید',
                        workspaceBase + '/store/purchases',
                        ShoppingCart,
                    ),
                    shortcut(
                        'فروش‌های فروشگاه',
                        'سفارش‌ها و عملیات فروش',
                        workspaceBase + '/store/sales',
                        ShoppingBag,
                    ),
                    shortcut(
                        'سفارش‌ها',
                        'پیگیری سفارش‌های ثبت‌شده',
                        workspaceBase + '/store/orders',
                        ClipboardList,
                    ),
                    shortcut(
                        'مشتریان',
                        'پرونده و فهرست مشتریان',
                        workspaceBase + '/store/customers',
                        Users,
                    ),
                    shortcut(
                        'تأمین‌کنندگان',
                        'مدیریت فهرست تأمین‌کنندگان',
                        workspaceBase + '/store/suppliers',
                        Building2,
                    ),
                    shortcut(
                        'کاتالوگ پیشرفته',
                        'تنوع کالا، فهرست قیمت و رزرو موجودی',
                        workspaceBase + '/store-catalog',
                        ClipboardList,
                    ),
                    shortcut(
                        'پرداخت خریدها',
                        'ثبت و پیگیری پرداخت سفارش‌های خرید',
                        workspaceBase + '/store/purchase-payments',
                        CreditCard,
                    ),
                    ...(workspace.canViewReports
                        ? [
                              shortcut(
                                  'گزارش‌های فروشگاه',
                                  'گزارش‌های تحلیلی فروش و موجودی',
                                  workspaceBase + '/store/reports',
                                  BarChart3,
                              ),
                          ]
                        : []),
                ],
            });
        }

        if (workspace.canReadManufacturing) {
            groups.push({
                id: 'manufacturing',
                title: 'تولید و کارخانه',
                description: 'برنامه‌ریزی تولید، سفارش‌ها و بهای تمام‌شده',
                items: [
                    shortcut(
                        'مرکز تولید',
                        'ورود به محیط مدیریت تولید و کارخانه',
                        workspaceBase + '/manufacturing',
                        Factory,
                    ),
                ],
            });
        }

        if (workspace.canReadProjects) {
            groups.push({
                id: 'projects',
                title: 'پروژه و پیمانکاری',
                description: 'مدیریت پروژه‌ها، قراردادها و گزارش دوره‌ای',
                items: [
                    shortcut(
                        'مرکز پروژه‌ها',
                        'پروژه‌ها و وضعیت اجرایی',
                        workspaceBase + '/projects',
                        FolderKanban,
                    ),
                    shortcut(
                        'گزارش دوره‌ای پروژه‌ها',
                        'مرور عملکرد و پیشرفت دوره‌ای',
                        workspaceBase + '/projects/reports/period',
                        BarChart3,
                    ),
                ],
            });
        }

        if (workspace.canViewFinancialAccounts) {
            const financeItems = [
                shortcut(
                    'حساب‌های مالی',
                    'حساب‌ها، صندوق‌ها و موجودی مالی',
                    workspaceBase + '/financial-accounts',
                    Wallet,
                ),
                shortcut(
                    'دفتر کل و گردش‌ها',
                    'ثبت و مرور رویدادهای مالی',
                    workspaceBase + '/ledger',
                    FileText,
                ),
                shortcut(
                    'بودجه‌های سازمانی',
                    'برنامه‌ریزی و کنترل بودجه',
                    workspaceBase + '/budgets',
                    PieChart,
                ),
                shortcut(
                    'مدیریت چک‌ها',
                    'ثبت، پیگیری و تسویه چک‌های دریافتی و پرداختی',
                    workspaceBase + '/cheques',
                    CreditCard,
                ),
                shortcut(
                    'سررسید چک‌ها',
                    'نمای سنی و سررسید تعهدات چکی',
                    workspaceBase + '/cheques/aging',
                    CalendarDays,
                ),
                shortcut(
                    'یادآورهای مالی',
                    'یادآوری سررسیدها و پیگیری تعهدات',
                    workspaceBase + '/cheque-reminders',
                    Activity,
                ),
                shortcut(
                    'صورتحساب‌های مالیاتی',
                    'مدیریت صورتحساب‌های الکترونیکی',
                    workspaceBase + '/tax-invoices',
                    FileText,
                ),
                shortcut(
                    'مؤدیان و پرونده مالیاتی',
                    'مدیریت اطلاعات و ثبت‌های مالیاتی',
                    workspaceBase + '/tax-invoices/registry',
                    Building2,
                ),
                shortcut(
                    'حافظه مالیاتی',
                    'مشاهده حافظه و وضعیت ثبت صورتحساب‌ها',
                    workspaceBase + '/tax-invoices/fiscal-memories',
                    FileText,
                ),
                shortcut(
                    'پرداختنی‌ها',
                    'تعهدات، بدهی‌ها و پرداخت به طرف حساب‌ها',
                    workspaceBase + '/financial-payables',
                    ShoppingCart,
                ),
                shortcut(
                    'دریافتنی‌ها',
                    'مطالبات و دریافت از طرف حساب‌ها',
                    workspaceBase + '/financial-receivables',
                    Wallet,
                ),
                shortcut(
                    'مغایرت‌گیری بانکی',
                    'تطبیق تراکنش‌های بانکی با اسناد مالی',
                    workspaceBase + '/bank-reconciliation',
                    GitBranch,
                ),
                shortcut(
                    'مانده‌های مالی',
                    'مرور مانده حساب‌ها و وضعیت مالی',
                    workspaceBase + '/financial-balances',
                    BarChart3,
                ),
                shortcut(
                    'تحلیل مالی',
                    'تحلیل روندها و جریان نقدی',
                    workspaceBase + '/financial-analytics',
                    PieChart,
                ),
            ];

            if (workspace.canViewReports) {
                financeItems.push(
                    shortcut(
                        'گزارش‌های مالی',
                        'گزارش‌های تجمیعی و تحلیلی',
                        workspaceBase + '/financial-reports',
                        BarChart3,
                    ),
                );
            }

            groups.push({
                id: 'business-finance',
                title: 'مالی و حسابداری',
                description: 'حساب‌ها، دفتر کل، بودجه و گزارش‌های مالی',
                items: financeItems,
            });
        }

        const businessType = workspace.organization?.business_type;

        if (workspace.canReadLoyalty) {
            groups.push({
                id: 'loyalty',
                title: 'باشگاه مشتریان',
                description: 'وفادارسازی مشتریان، امتیازها و پاداش‌ها',
                items: [
                    shortcut(
                        'مرکز باشگاه مشتریان',
                        'مدیریت برنامه وفاداری، اعضا، سطوح و کمپین‌ها',
                        workspaceBase + '/loyalty',
                        Users,
                    ),
                ],
            });
        }

        if (workspace.canReadPayroll) {
            const payrollItems = [
                shortcut(
                    'مرکز حقوق و دستمزد',
                    'پرسنل، قراردادها و چرخه حقوق',
                    workspaceBase + '/payroll',
                    Wallet,
                ),
                shortcut(
                    'اجزای حقوق',
                    'اقلام پایه، مزایا و کسورات حقوق',
                    workspaceBase + '/payroll/components',
                    ClipboardList,
                ),
                shortcut(
                    'کارکرد پرسنل',
                    'ورود و مرور کارکرد و حضور پرسنل',
                    workspaceBase + '/payroll/time-entries',
                    CalendarDays,
                ),
            ];

            if (workspace.canViewPayrollCompensation) {
                payrollItems.push(
                    shortcut(
                        'گزارش حقوق',
                        'گزارش محاسبات و مبالغ حقوق',
                        workspaceBase + '/payroll/reports',
                        BarChart3,
                    ),
                    shortcut(
                        'اصلاحات حقوق',
                        'بازبینی اصلاحات و تعدیلات حقوق',
                        workspaceBase + '/payroll/corrections',
                        Activity,
                    ),
                );
            }

            if (
                workspace.canManagePayroll &&
                workspace.canViewPayrollCompensation
            ) {
                payrollItems.push(
                    shortcut(
                        'بازنگری قراردادها',
                        'سوابق و تغییرات قراردادهای پرسنل',
                        workspaceBase + '/payroll/contract-revisions',
                        FileText,
                    ),
                );
            }

            groups.push({
                id: 'payroll',
                title: 'حقوق و دستمزد',
                description: 'پرونده پرسنل، قرارداد، کارکرد و پرداخت',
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
                    businessType === 'cafe' ? 'مدیریت کافه' : 'مدیریت رستوران',
                description: 'عملیات شعبه، میزها، سفارش و آشپزخانه',
                items: [
                    shortcut(
                        businessType === 'cafe' ? 'مرکز کافه' : 'مرکز رستوران',
                        'ورود به محیط تخصصی این کسب‌وکار',
                        workspaceBase + '/restaurant',
                        Utensils,
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  'منوی غذا و نوشیدنی',
                                  'مدیریت دسته‌ها و آیتم‌های منو',
                                  branchBase + '/restaurant/menu',
                                  ClipboardList,
                              ),
                              shortcut(
                                  'سالن و میزها',
                                  'نمای سالن، میزها و وضعیت سرویس',
                                  branchBase + '/restaurant/floor',
                                  Utensils,
                              ),
                              shortcut(
                                  'صندوق و صورتحساب',
                                  'صورتحساب میزها و تسویه سفارش‌ها',
                                  branchBase + '/restaurant/billing',
                                  CreditCard,
                              ),
                              shortcut(
                                  'صف آشپزخانه',
                                  'سفارش‌های در حال آماده‌سازی',
                                  branchBase + '/restaurant/kitchen/queue',
                                  Activity,
                              ),
                              shortcut(
                                  'سفارش‌های رستوران',
                                  'پیگیری سفارش‌های ثبت‌شده',
                                  branchBase + '/restaurant/orders',
                                  ShoppingBag,
                              ),
                              shortcut(
                                  'رزرو میز',
                                  'مدیریت رزروها و درخواست‌های مشتریان',
                                  branchBase + '/restaurant/reservations',
                                  CalendarDays,
                              ),
                              shortcut(
                                  'گزارش‌های رستوران',
                                  'عملکرد فروش و عملیات رستوران',
                                  branchBase + '/restaurant/reports',
                                  BarChart3,
                              ),
                          ]
                        : []),
                ],
            });
        }

        if (workspace.canReadGaming && businessType === 'gaming_center') {
            groups.push({
                id: 'gaming',
                title: 'مدیریت گیم‌سنتر',
                description: 'ایستگاه‌ها، نشست‌ها، تعرفه و رزرو',
                items: [
                    shortcut(
                        'مرکز گیم‌سنتر',
                        'ورود به محیط تخصصی مدیریت گیم‌سنتر',
                        workspaceBase + '/gaming',
                        Gamepad2,
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  'نشست‌های بازی',
                                  'مدیریت نشست‌های فعال و پایان‌یافته',
                                  branchBase + '/gaming/sessions',
                                  Gamepad2,
                              ),
                              shortcut(
                                  'ایستگاه‌ها',
                                  'وضعیت و مدیریت ایستگاه‌های بازی',
                                  branchBase + '/gaming/stations',
                                  Boxes,
                              ),
                              shortcut(
                                  'تعرفه‌ها',
                                  'تنظیم تعرفه و بسته‌های زمانی',
                                  branchBase + '/gaming/tariffs',
                                  CreditCard,
                              ),
                              shortcut(
                                  'رزروها',
                                  'مدیریت رزرو ایستگاه‌ها',
                                  branchBase + '/gaming/reservations',
                                  CalendarDays,
                              ),
                              shortcut(
                                  'صف انتظار',
                                  'مدیریت مشتریان در صف',
                                  branchBase + '/gaming/waitlist',
                                  Users,
                              ),
                              shortcut(
                                  'گزارش‌های گیم‌سنتر',
                                  'تحلیل نشست‌ها و عملکرد ایستگاه‌ها',
                                  branchBase + '/gaming/reports',
                                  BarChart3,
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
                title: 'مدیریت اقامتگاه',
                description: 'اتاق‌ها، پذیرش، رزرو و خانه‌داری',
                items: [
                    shortcut(
                        'مرکز اقامتگاه',
                        'ورود به محیط تخصصی هتل و اقامتگاه',
                        workspaceBase + '/hospitality',
                        BedDouble,
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  'ظرفیت و دسترس‌پذیری',
                                  'بررسی اتاق‌های آزاد و ظرفیت',
                                  branchBase + '/hospitality/availability',
                                  CalendarDays,
                              ),
                              shortcut(
                                  'تقویم ظرفیت',
                                  'نمای تقویمی رزرو و ظرفیت',
                                  branchBase +
                                      '/hospitality/availability/calendar',
                                  CalendarDays,
                              ),
                              shortcut(
                                  'رزروها',
                                  'مدیریت رزروهای اقامتگاه',
                                  branchBase + '/hospitality/reservations',
                                  ClipboardList,
                              ),
                              shortcut(
                                  'ثبت رزرو جدید',
                                  'ایجاد رزرو برای مهمان',
                                  branchBase + '/hospitality/reservations/new',
                                  Plus,
                              ),
                              shortcut(
                                  'اتاق‌ها',
                                  'فهرست و وضعیت اتاق‌ها',
                                  branchBase + '/hospitality/rooms',
                                  BedDouble,
                              ),
                              shortcut(
                                  'انواع اتاق',
                                  'مدیریت دسته‌بندی اتاق‌ها',
                                  branchBase + '/hospitality/room-types',
                                  Boxes,
                              ),
                              shortcut(
                                  'نرخ‌ها',
                                  'مدیریت نرخ‌های اقامت',
                                  branchBase + '/hospitality/rates',
                                  CreditCard,
                              ),
                              shortcut(
                                  'ورود مهمان',
                                  'فرایند پذیرش و ورود مهمان',
                                  branchBase + '/hospitality/check-in',
                                  Users,
                              ),
                              shortcut(
                                  'صندوق و پرونده مهمان',
                                  'صورتحساب و خدمات مهمان',
                                  branchBase + '/hospitality/folio',
                                  FileText,
                              ),
                              shortcut(
                                  'خانه‌داری',
                                  'کارها و وضعیت آماده‌سازی اتاق‌ها',
                                  branchBase + '/hospitality/housekeeping',
                                  ClipboardList,
                              ),
                              shortcut(
                                  'گزارش‌های اقامتگاه',
                                  'تحلیل رزرو، اشغال و درآمد',
                                  branchBase + '/hospitality/reports',
                                  BarChart3,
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
                description: 'دارایی‌های قابل اجاره، رزرو، قرارداد، تحویل و بازگشت',
                items: [
                    shortcut(
                        'مرکز اجاره کالا',
                        'نمای کلی دارایی‌ها و قراردادهای اجاره',
                        workspaceBase + '/rental',
                        Package,
                    ),
                    ...(branchBase
                        ? [
                              shortcut(
                                  'دارایی‌های اجاره‌ای',
                                  'ثبت و مدیریت کالاهای قابل اجاره',
                                  branchBase + '/rental/assets',
                                  Boxes,
                              ),
                              shortcut(
                                  'رزروها',
                                  'بررسی رزروهای فعال و آینده',
                                  branchBase + '/rental/bookings',
                                  CalendarDays,
                              ),
                              shortcut(
                                  'قراردادها',
                                  'تحویل، بازگشت و وضعیت قراردادها',
                                  branchBase + '/rental/contracts',
                                  ClipboardList,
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
                    'تنظیمات فضای کاری',
                    'مشخصات و پیکربندی محیط کاری',
                    workspaceBase + '/settings',
                    Settings,
                ),
                shortcut(
                    'اطلاعات سازمان',
                    'اطلاعات هویتی و مشخصات کسب‌وکار',
                    workspaceBase + '/organization',
                    Building2,
                ),
            );
        }

        if (workspace.canViewBranches) {
            administration.push(
                shortcut(
                    'مدیریت شعب',
                    'شعب، موقعیت‌ها و اطلاعات عملیاتی',
                    workspaceBase + '/branches',
                    GitBranch,
                ),
            );
        }

        if (workspace.canViewMembers) {
            administration.push(
                shortcut(
                    'اعضا و دسترسی‌ها',
                    'اعضای فضا، دعوت‌ها و نقش‌ها',
                    workspaceBase + '/members',
                    Users,
                ),
            );

            if (branchManagementBase) {
                administration.push(
                    shortcut(
                        'اعضای شعبه',
                        'مدیریت کارمندان و دسترسی همان شعبه',
                        branchManagementBase + '/members',
                        Users,
                    ),
                );
            }
        }

        if (workspace.canReadOperations && branchManagementBase) {
            administration.push(
                shortcut(
                    'انتقال بین شعب',
                    'مشاهده و پیگیری انتقال کالا میان شعب',
                    branchManagementBase + '/transfers',
                    Boxes,
                ),
            );
        }

        if (workspace.canViewReports && workspace.canViewBranches) {
            administration.push(
                shortcut(
                    'گزارش شعب',
                    'مرور عملکرد و وضعیت شعب',
                    workspaceBase + '/branch-reports',
                    BarChart3,
                ),
            );
        }

        if (administration.length > 0) {
            groups.push({
                id: 'administration',
                title: 'مدیریت سازمان',
                description: 'پیکربندی، شعب، اعضا و گزارش‌های سازمانی',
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
    const { tenancy, auth } = usePage<{
        tenancy: Tenancy;
        auth: { user: User | null };
    }>().props;
    const { isCurrentUrl } = useCurrentUrl();
    const [localCommandOpen, setLocalCommandOpen] = useState(false);
    const commandOpen = controlledCommandOpen ?? localCommandOpen;
    const setCommandOpen = onCommandOpenChange ?? setLocalCommandOpen;
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
    const [search, setSearch] = useState('');
    const currentTenant = tenancy.currentTenant;
    const activeWorkspace =
        tenancy.workspaces.find(
            (workspace) => workspace.id === tenancy.currentWorkspaceId,
        ) ?? null;
    const canCreateWorkspace =
        tenancy.subscription?.businessWorkspace.canCreate ?? false;

    const shortcutGroups = useMemo(
        () => buildShortcutGroups(activeWorkspace, canCreateWorkspace),
        [activeWorkspace, canCreateWorkspace],
    );

    const visibleGroups = useMemo(() => {
        const query = search.trim().toLocaleLowerCase('fa-IR');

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
                        .toLocaleLowerCase('fa-IR')
                        .includes(query),
                ),
            }))
            .filter((group) => group.items.length > 0);
    }, [search, shortcutGroups]);

    const shortcutCount = shortcutGroups.reduce(
        (total, group) => total + group.items.length,
        0,
    );

    useEffect(() => {
        const handleShortcut = (event: KeyboardEvent) => {
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLocaleLowerCase() === 'k'
            ) {
                event.preventDefault();
                setCommandOpen(true);
            }
        };

        window.addEventListener('keydown', handleShortcut);
        return () => window.removeEventListener('keydown', handleShortcut);
    }, []);

    function switchTenant(tenantId: number) {
        if (tenantId !== currentTenant?.id) {
            router.post('/tenant/switch', { tenant_id: tenantId });
        }
    }

    function closeCommandCenter() {
        setCommandOpen(false);
        setSearch('');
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
        <header dir="rtl" className="lenya-app-nav sticky top-0 z-40 w-full">
            <a className="lenya-app-skip-link" href="#main-content">
                رفتن به محتوای اصلی
            </a>
            <div className="lenya-app-nav-main mx-auto flex min-h-[4.5rem] w-full max-w-[1680px] items-center gap-3 px-3 sm:px-6 xl:px-8">
                <Link
                    href="/dashboard"
                    prefetch
                    aria-label="رفتن به داشبورد لنیا"
                    className="lenya-app-nav-brand flex shrink-0 items-center gap-2"
                >
                    <AppLogo />
                </Link>

                <div className="mr-auto flex min-w-0 shrink-0 items-center gap-2 sm:gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setCommandOpen(true)}
                        aria-haspopup="dialog"
                        aria-expanded={commandOpen}
                        aria-label="جست‌وجو و باز کردن میانبرهای لنیا"
                        className="lenya-command-trigger hidden h-11 gap-2 rounded-xl px-3 xl:inline-flex"
                    >
                        <Search className="size-4" />
                        <span className="hidden text-sm font-semibold sm:inline">
                            مرکز فرمان
                        </span>
                        <kbd className="lenya-command-kbd hidden md:inline-flex">
                            <Command className="size-3" /> K
                        </kbd>
                    </Button>

                    <NotificationCenter />

                    {currentTenant && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="outline"
                                    aria-label={
                                        'تغییر فضای حساب؛ فضای فعلی ' +
                                        currentTenant.name
                                    }
                                    className="lenya-nav-tenant h-11 max-w-12 gap-2 rounded-xl px-2 sm:max-w-56 sm:px-3"
                                >
                                    <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Building2 className="size-4" />
                                    </span>
                                    <span className="hidden min-w-0 flex-1 truncate text-right text-xs font-semibold sm:block sm:text-sm">
                                        {currentTenant.name}
                                    </span>
                                    <ChevronsUpDown className="hidden size-3.5 shrink-0 text-muted-foreground sm:block" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-64">
                                <DropdownMenuLabel>
                                    انتخاب فضای حساب
                                </DropdownMenuLabel>
                                <DropdownMenuSeparator />
                                {tenancy.tenants.map((tenant) => (
                                    <DropdownMenuItem
                                        key={tenant.id}
                                        onSelect={() => switchTenant(tenant.id)}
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
                                    variant="ghost"
                                    aria-label="منوی حساب کاربری"
                                    className="lenya-nav-user h-11 max-w-11 gap-2 overflow-hidden rounded-xl px-1 sm:max-w-44 sm:px-2"
                                >
                                    <UserInfo user={auth.user} />
                                    <ChevronsUpDown className="hidden size-3.5 text-muted-foreground sm:block" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-60">
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
            </div>

            <div className="lenya-app-nav-context border-t border-border/50">
                <div className="mx-auto flex min-h-12 w-full max-w-[1680px] flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2 sm:px-6 xl:px-8">
                    <div className="min-w-0">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                    <div className="mr-auto flex min-w-0 flex-wrap items-center justify-end gap-3">
                        {activeWorkspace && (
                            <span
                                className="lenya-nav-active-workspace hidden items-center gap-2 lg:inline-flex"
                                title={activeWorkspace.name}
                            >
                                <span className="lenya-nav-live-dot" />
                                <span className="max-w-44 truncate text-xs font-semibold">
                                    {activeWorkspace.name}
                                </span>
                            </span>
                        )}
                        <WorkspaceSwitcher
                            currentWorkspaceId={tenancy.currentWorkspaceId}
                            workspaces={tenancy.workspaces ?? []}
                        />
                    </div>
                </div>
            </div>

            <Sheet
                open={commandOpen}
                onOpenChange={(open) => {
                    setCommandOpen(open);
                    if (!open) setSearch('');
                }}
            >
                <SheetContent
                    side="right"
                    className="lenya-command-sheet gap-0 overflow-y-auto p-0"
                >
                    <SheetHeader className="lenya-command-hero border-b border-white/10 px-6 pt-10 pb-6 text-right sm:px-8">
                        <span className="lenya-command-eyebrow">
                            <Command className="size-3.5" />
                            مرکز فرمان لنیا
                        </span>
                        <SheetTitle className="mt-3 text-right text-2xl font-black tracking-tight text-white sm:text-3xl">
                            همه ابزارها، یک دسترسی
                        </SheetTitle>
                        <SheetDescription className="max-w-xl text-right text-sm leading-7 text-white/70">
                            قابلیت‌های فعال فضای کاری را جست‌وجو کن و مستقیم وارد
                            همان بخش شو. فقط مسیرهای مجاز فضای انتخاب‌شده نمایش
                            داده می‌شوند.
                        </SheetDescription>
                        <div className="mt-4 flex flex-wrap items-center gap-2">
                            <Badge className="border-white/15 bg-white/10 text-white hover:bg-white/10">
                                {shortcutCount.toLocaleString('fa-IR')} میانبر
                                فعال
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
                                placeholder="جست‌وجوی قابلیت، بخش یا عملیات..."
                                aria-label="جست‌وجو در میانبرهای لنیا"
                                className="h-12 border-0 bg-transparent px-1 text-sm shadow-none focus-visible:ring-0"
                            />
                            <kbd className="lenya-command-kbd">ESC</kbd>
                        </div>

                        {visibleGroups.length > 0 ? (
                            <div className="space-y-7">
                                {visibleGroups.map((group) => (
                                    <section
                                        key={group.id}
                                        aria-labelledby={
                                            'lenya-shortcut-group-' + group.id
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
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {group.description}
                                                </p>
                                            </div>
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {group.items.length.toLocaleString(
                                                    'fa-IR',
                                                )}
                                            </span>
                                        </div>

                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {group.items.map((item) => {
                                                const Icon = item.icon;
                                                const active = isCurrentUrl(
                                                    item.href,
                                                );

                                                return (
                                                    <SheetClose
                                                        asChild
                                                        key={item.href}
                                                    >
                                                        <Link
                                                            href={item.href}
                                                            prefetch={
                                                                !item.requiresActiveBranch ||
                                                                (activeWorkspace?.active_branches_count ??
                                                                    0) > 0
                                                            }
                                                            aria-current={
                                                                active
                                                                    ? 'page'
                                                                    : undefined
                                                            }
                                                            onClick={(event) =>
                                                                handleShortcutClick(
                                                                    event,
                                                                    item,
                                                                )
                                                            }
                                                            className={
                                                                'lenya-command-card group flex min-w-0 items-center gap-3 rounded-2xl border p-3.5 text-right ' +
                                                                (active
                                                                    ? 'is-active'
                                                                    : '')
                                                            }
                                                        >
                                                            <span className="lenya-command-icon flex size-11 shrink-0 items-center justify-center rounded-xl">
                                                                <Icon className="size-5" />
                                                            </span>
                                                            <span className="min-w-0 flex-1">
                                                                <span className="block truncate text-sm font-bold">
                                                                    {item.title}
                                                                </span>
                                                                <span className="mt-1 line-clamp-2 block text-xs leading-5 text-muted-foreground">
                                                                    {
                                                                        item.description
                                                                    }
                                                                </span>
                                                            </span>
                                                            <ArrowUpLeft className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:-translate-x-0.5 group-hover:-translate-y-0.5" />
                                                        </Link>
                                                    </SheetClose>
                                                );
                                            })}
                                        </div>
                                    </section>
                                ))}
                            </div>
                        ) : (
                            <div className="lenya-command-empty rounded-2xl border border-dashed px-5 py-12 text-center">
                                <Search className="mx-auto size-8 text-muted-foreground/60" />
                                <p className="mt-3 font-bold">
                                    نتیجه‌ای پیدا نشد
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    عبارت دیگری جست‌وجو کن یا نام بخش موردنظر را
                                    کوتاه‌تر بنویس.
                                </p>
                                <Button
                                    variant="outline"
                                    className="mt-4"
                                    onClick={() => setSearch('')}
                                >
                                    پاک‌کردن جست‌وجو
                                </Button>
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4 text-xs text-muted-foreground">
                            <span>
                                دسترسی‌ها بر اساس فضای کاری فعال تنظیم می‌شوند.
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <Zap className="size-3.5 text-primary" />
                                میانبر صفحه‌کلید: Ctrl / ⌘ + K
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
    );
}
