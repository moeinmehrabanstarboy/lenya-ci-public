<?php

namespace App\Support\Workspaces;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspacePermissionCatalog
{
    /**
     * Permissions that may be granted to a custom role.
     * Workspace ownership, member administration and subscription control
     * remain reserved to built-in owner/admin roles.
     *
     * @var array<string, array{label: string, permissions: array<string, string>}>
     */
    private const GROUPS = [
        'workspace' => [
            'label' => 'فضای کاری',
            'permissions' => [
                'workspace.view' => 'مشاهده فضای کاری',
            ],
        ],
        'members' => [
            'label' => 'اعضا',
            'permissions' => [
                'members.view' => 'مشاهده اعضا و دعوت‌ها',
            ],
        ],
        'integrations' => [
            'label' => 'یکپارچگی‌ها',
            'permissions' => [
                'integrations.view' => 'مشاهده اتصال‌ها و وضعیت اعتبارنامه‌ها',
                'integrations.manage' => 'ثبت، چرخش و لغو کلیدهای اتصال سرویس‌ها',
            ],
        ],
        'branches' => [
            'label' => 'شعب',
            'permissions' => [
                'branches.view' => 'مشاهده شعب',
                'branches.manage' => 'مدیریت شعب',
            ],
        ],
        'finance' => [
            'label' => 'مالی',
            'permissions' => [
                'finance.view' => 'مشاهده اطلاعات مالی',
                'finance.manage' => 'ثبت و مدیریت عملیات مالی',
            ],
        ],
        'payroll' => [
            'label' => 'حقوق و دستمزد',
            'permissions' => [
                'payroll.view' => 'مشاهده اطلاعات پایه پرسنل و قراردادها',
                'payroll.compensation.view' => 'مشاهده مبالغ حقوق، کسورات و فیش‌های حقوقی',
                'payroll.manage' => 'مدیریت پرسنل، قراردادها و حقوق',
            ],
        ],
        'tax_invoices' => [
            'label' => 'صورتحساب الکترونیکی',
            'permissions' => [
                'tax_invoices.view' => 'مشاهده صورتحساب‌های مالیاتی',
                'tax_invoices.manage' => 'مدیریت و ارسال صورتحساب‌های مالیاتی',
            ],
        ],
        'cheques' => [
            'label' => 'چک و عملیات بانکی (نیازمند مجوز مالی)',
            'permissions' => [
                'cheques.view' => 'مشاهده چک‌ها و دسته‌چک‌ها',
                'cheques.manage' => 'مدیریت و تغییر وضعیت چک‌ها',
            ],
        ],
        'operations' => [
            'label' => 'عملیات و انبار',
            'permissions' => [
                'operations.view' => 'مشاهده عملیات و موجودی',
                'operations.manage' => 'مدیریت عملیات و موجودی',
            ],
        ],
        'procurement' => [
            'label' => 'تدارکات سازمانی',
            'permissions' => [
                'procurement.view' => 'مشاهده درخواست‌های خرید',
                'procurement.request' => 'ثبت و پیگیری درخواست خرید',
                'procurement.approve' => 'تأیید یا بازگرداندن درخواست خرید',
                'procurement.evaluate' => 'ثبت و ارزیابی پیشنهاد تأمین‌کننده',
                'procurement.manage' => 'مدیریت سیاست و فرایند تدارکات',
            ],
        ],
        'manufacturing' => [
            'label' => 'تولید و کارخانه',
            'permissions' => [
                'manufacturing.view' => 'مشاهده تولید و سفارش‌ها',
                'manufacturing.manage' => 'مدیریت فرمول‌ها و تولید',
            ],
        ],
        'projects' => [
            'label' => 'پروژه و پیمانکاری',
            'permissions' => [
                'projects.view' => 'مشاهده پروژه‌ها و قراردادها',
                'projects.manage' => 'مدیریت پروژه‌ها و قراردادها',
            ],
        ],
        'restaurant' => [
            'label' => 'رستوران',
            'permissions' => [
                'restaurant.view' => 'مشاهده اطلاعات رستوران',
                'restaurant.manage' => 'مدیریت عملیات رستوران',
            ],
        ],
        'gaming' => [
            'label' => 'گیمینگ',
            'permissions' => [
                'gaming.view' => 'مشاهده مرکز بازی',
                'gaming.manage' => 'مدیریت عملیات روزانه گیم‌نت',
                'gaming.configuration.manage' => 'مدیریت تعرفه‌ها، بسته‌ها و تنظیمات گیم‌نت',
                'gaming.payments.receive' => 'دریافت وجه و ثبت پرداخت صورتحساب نشست',
            ],
        ],
        'store' => [
            'label' => 'فروشگاه',
            'permissions' => [
                'store.view' => 'مشاهده عملیات فروشگاه',
                'store.manage' => 'مدیریت عملیات فروشگاه',
            ],
        ],
        'hospitality' => [
            'label' => 'هتل و اقامتگاه',
            'permissions' => [
                'hospitality.view' => 'مشاهده اتاق‌ها و پذیرش',
                'hospitality.manage' => 'مدیریت اتاق‌ها، رزروها و پذیرش',
            ],
        ],
        'industry_workflows' => [
            'label' => 'گردش‌کارهای تخصصی مشاغل',
            'permissions' => [
                'industry_workflows.view' => 'مشاهده گردش‌کارهای تخصصی شغل',
                'industry_workflows.manage' => 'ثبت و مدیریت گردش‌کارهای تخصصی شغل',
            ],
        ],
        'rental' => [
            'label' => 'اجاره کالا',
            'permissions' => [
                'rental.view' => 'مشاهده دارایی‌ها، رزروها و قراردادهای اجاره',
                'rental.manage' => 'مدیریت دارایی‌ها، رزرو، تحویل و بازگشت کالا',
            ],
        ],
        'reports' => [
            'label' => 'گزارش‌ها',
            'permissions' => [
                'reports.view' => 'مشاهده گزارش‌ها',
            ],
        ],
    ];

    /** @return array<string, array{label: string, permissions: array<string, string>}> */
    public function groups(): array
    {
        return self::GROUPS;
    }

    /** @return list<string> */
    public function assignableKeys(): array
    {
        $keys = [];

        foreach (self::GROUPS as $group) {
            array_push($keys, ...array_keys($group['permissions']));
        }

        return $keys;
    }

    /**
     * @param  array<mixed>  $permissions
     * @return list<string>
     */
    public function normalize(array $permissions): array
    {
        $allowed = $this->assignableKeys();
        $normalized = [];

        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! in_array($permission, $allowed, true)) {
                throw ValidationException::withMessages([
                    'permissions' => 'یکی از مجوزهای انتخاب‌شده معتبر یا قابل واگذاری نیست.',
                ]);
            }

            $normalized[] = $permission;
        }

        $normalized = array_values(array_unique($normalized));

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'permissions' => 'برای نقش سفارشی دست‌کم یک مجوز انتخاب کنید.',
            ]);
        }

        foreach ($normalized as $permission) {
            if (str_ends_with($permission, '.manage')) {
                $readPermission = substr($permission, 0, -strlen('.manage')).'.view';

                if (in_array($readPermission, $allowed, true)) {
                    $normalized[] = $readPermission;
                }
            }
        }

        if (in_array('gaming.payments.receive', $normalized, true)
            && ! in_array('gaming.manage', $normalized, true)) {
            throw ValidationException::withMessages([
                'permissions' => 'برای دریافت وجه صورتحساب گیم‌نت، مجوز عملیات روزانه گیم‌نت نیز لازم است.',
            ]);
        }

        if (in_array('gaming.configuration.manage', $normalized, true)
            && ! in_array('gaming.manage', $normalized, true)) {
            throw ValidationException::withMessages([
                'permissions' => 'برای مدیریت پیکربندی گیم‌نت، مجوز عملیات روزانه گیم‌نت نیز لازم است.',
            ]);
        }

        if (in_array('cheques.manage', $normalized, true)
            && ! in_array('finance.manage', $normalized, true)) {
            throw ValidationException::withMessages([
                'permissions' => 'برای مدیریت چک‌ها، مجوز مدیریت عملیات مالی را نیز انتخاب کنید.',
            ]);
        }

        if (in_array('cheques.view', $normalized, true)
            && ! in_array('finance.view', $normalized, true)) {
            throw ValidationException::withMessages([
                'permissions' => 'برای اعطای دسترسی مشاهده چک‌ها، مجوز مشاهده اطلاعات مالی را نیز انتخاب کنید.',
            ]);
        }

        if (in_array('payroll.manage', $normalized, true)) {
            $normalized[] = 'payroll.compensation.view';
        }

        if (in_array('payroll.compensation.view', $normalized, true)) {
            $normalized[] = 'payroll.view';
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @return list<string>
     */
    public function assignableKeysForWorkspace(int $tenantId, int $workspaceId): array
    {
        $customKeys = DB::table('workspace_permission_definitions')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->orderBy('permission_key')
            ->pluck('permission_key')
            ->all();

        return array_values(array_unique(array_merge(
            $this->assignableKeys(),
            array_map('strval', $customKeys),
        )));
    }

    /**
     * @return array<string, array{label: string, permissions: array<string, string>}>
     */
    public function groupsForWorkspace(int $tenantId, int $workspaceId): array
    {
        $groups = self::GROUPS;
        $custom = DB::table('workspace_permission_definitions')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->orderBy('name')
            ->get(['permission_key', 'name']);

        if ($custom->isNotEmpty()) {
            $groups['workspace_custom'] = [
                'label' => 'مجوزهای اختصاصی فضای کاری',
                'permissions' => $custom->mapWithKeys(
                    static fn (object $definition): array => [
                        (string) $definition->permission_key => (string) $definition->name,
                    ],
                )->all(),
            ];
        }

        return $groups;
    }

    /**
     * @param  array<mixed>  $permissions
     * @return list<string>
     */
    public function normalizeForWorkspace(array $permissions, int $tenantId, int $workspaceId): array
    {
        $allowed = $this->assignableKeysForWorkspace($tenantId, $workspaceId);
        $staticAllowed = array_flip($this->assignableKeys());
        $static = [];
        $custom = [];

        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! in_array($permission, $allowed, true)) {
                throw ValidationException::withMessages([
                    'permissions' => 'یکی از مجوزهای انتخاب‌شده در این فضای کاری تعریف نشده یا قابل واگذاری نیست.',
                ]);
            }

            if (isset($staticAllowed[$permission])) {
                $static[] = $permission;
            } else {
                $custom[] = $permission;
            }
        }

        $normalizedStatic = $static === [] ? [] : $this->normalize($static);
        $normalized = array_values(array_unique(array_merge($normalizedStatic, $custom)));

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'permissions' => 'برای نقش سفارشی دست‌کم یک مجوز انتخاب کنید.',
            ]);
        }

        return $normalized;
    }
}
