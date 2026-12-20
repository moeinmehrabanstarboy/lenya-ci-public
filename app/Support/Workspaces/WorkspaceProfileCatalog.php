<?php

namespace App\Support\Workspaces;

use Illuminate\Validation\ValidationException;

final class WorkspaceProfileCatalog
{
    private const PROFILES = [
        'commercial.retail' => [
            'id' => 'commercial.retail',
            'family' => 'commercial',
            'name' => 'فروشگاه و خرده‌فروشی',
            'name_en' => 'Retail',
            'icon' => 'store',
            'description' => 'مدیریت فروش، موجودی و عملیات فروشگاه.',
            'primary_module' => 'store',
            'modules' => ['store', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/store',
            'business_type' => 'retail',
        ],
        'commercial.restaurant' => [
            'id' => 'commercial.restaurant',
            'family' => 'commercial',
            'name' => 'رستوران',
            'name_en' => 'Restaurant',
            'icon' => 'utensils',
            'description' => 'مدیریت سفارش‌ها، خدمات، شعب و امور مالی رستوران.',
            'primary_module' => 'restaurant',
            'modules' => ['restaurant', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/restaurant',
            'business_type' => 'restaurant',
        ],
        'commercial.cafe' => [
            'id' => 'commercial.cafe',
            'family' => 'commercial',
            'name' => 'کافه',
            'name_en' => 'Cafe',
            'icon' => 'coffee',
            'description' => 'مدیریت سفارش‌ها، خدمات و عملیات کافه.',
            'primary_module' => 'restaurant',
            'modules' => ['restaurant', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/restaurant',
            'business_type' => 'cafe',
        ],
        'commercial.gaming_center' => [
            'id' => 'commercial.gaming_center',
            'family' => 'commercial',
            'name' => 'گیم‌نت و مرکز بازی',
            'name_en' => 'Gaming Center',
            'icon' => 'gamepad-2',
            'description' => 'مدیریت ایستگاه‌ها، جلسات، خدمات و شعب.',
            'primary_module' => 'gaming',
            'modules' => ['gaming', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/gaming',
            'business_type' => 'gaming_center',
        ],
        'commercial.hotel' => [
            'id' => 'commercial.hotel',
            'family' => 'commercial',
            'name' => 'هتل',
            'name_en' => 'Hotel',
            'icon' => 'hotel',
            'description' => 'مدیریت اقامت، پذیرش، خدمات و شعب هتل.',
            'primary_module' => 'hospitality',
            'modules' => ['hospitality', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/hospitality',
            'business_type' => 'hotel',
        ],
        'commercial.guest_house' => [
            'id' => 'commercial.guest_house',
            'family' => 'commercial',
            'name' => 'اقامتگاه و مهمان‌پذیر',
            'name_en' => 'Guest House',
            'icon' => 'bed-double',
            'description' => 'مدیریت رزرو، اقامت و خدمات مجموعه.',
            'primary_module' => 'hospitality',
            'modules' => ['hospitality', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/hospitality',
            'business_type' => 'guest_house',
        ],
        'commercial.rental_goods' => [
            'id' => 'commercial.rental_goods',
            'family' => 'commercial',
            'name' => 'اجاره کالا',
            'name_en' => 'Rental Goods',
            'icon' => 'package',
            'description' => 'مدیریت دارایی‌های اجاره‌ای، رزرو، قرارداد، تحویل و بازگشت کالا.',
            'primary_module' => 'rental',
            'modules' => ['rental', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/rental',
            'business_type' => 'rental_goods',
        ],
        'commercial.legacy' => [
            'id' => 'commercial.legacy',
            'family' => 'commercial',
            'name' => 'سایر فعالیت‌های تجاری',
            'name_en' => 'Other Commercial',
            'icon' => 'building-2',
            'description' => 'پروفایل سازگار برای سوابق تجاری قدیمی و فعالیت‌های عمومی.',
            'primary_module' => 'operations',
            'modules' => ['operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/operations',
            'business_type' => null,
        ],
        'industrial.factory' => [
            'id' => 'industrial.factory',
            'family' => 'industrial',
            'name' => 'کارخانه',
            'name_en' => 'Factory',
            'icon' => 'factory',
            'description' => 'مدیریت تولید، مواد اولیه، انبار و فرایندهای کارخانه.',
            'primary_module' => 'manufacturing',
            'modules' => ['manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/manufacturing',
            'industry_type' => 'factory',
        ],
        'industrial.workshop' => [
            'id' => 'industrial.workshop',
            'family' => 'industrial',
            'name' => 'کارگاه تولیدی',
            'name_en' => 'Workshop',
            'icon' => 'factory',
            'description' => 'مدیریت سفارش ساخت، منابع و فعالیت کارگاه.',
            'primary_module' => 'manufacturing',
            'modules' => ['manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/manufacturing',
            'industry_type' => 'workshop',
        ],
        'industrial.production_unit' => [
            'id' => 'industrial.production_unit',
            'family' => 'industrial',
            'name' => 'واحد تولید',
            'name_en' => 'Production Unit',
            'icon' => 'factory',
            'description' => 'مدیریت ظرفیت و مراحل تولید.',
            'primary_module' => 'manufacturing',
            'modules' => ['manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/manufacturing',
            'industry_type' => 'production_unit',
        ],
        'industrial.assembly_unit' => [
            'id' => 'industrial.assembly_unit',
            'family' => 'industrial',
            'name' => 'واحد مونتاژ',
            'name_en' => 'Assembly Unit',
            'icon' => 'factory',
            'description' => 'مدیریت فرایند مونتاژ، مواد و خروجی تولید.',
            'primary_module' => 'manufacturing',
            'modules' => ['manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/manufacturing',
            'industry_type' => 'assembly_unit',
        ],
        'contracting.independent' => [
            'id' => 'contracting.independent',
            'family' => 'contracting',
            'name' => 'پیمانکار مستقل',
            'name_en' => 'Independent Contractor',
            'icon' => 'folder-kanban',
            'description' => 'مدیریت پروژه‌ها، قراردادها و هزینه‌های پیمانکار.',
            'primary_module' => 'projects',
            'modules' => ['projects', 'project_accounting', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/projects',
            'contracting_type' => 'independent',
        ],
        'contracting.company' => [
            'id' => 'contracting.company',
            'family' => 'contracting',
            'name' => 'شرکت پیمانکاری',
            'name_en' => 'Contracting Company',
            'icon' => 'folder-kanban',
            'description' => 'مدیریت قراردادها، پروژه‌ها، ارزیابی و صورت‌وضعیت‌ها.',
            'primary_module' => 'projects',
            'modules' => ['projects', 'project_accounting', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/projects',
            'contracting_type' => 'company',
        ],
        'contracting.project_team' => [
            'id' => 'contracting.project_team',
            'family' => 'contracting',
            'name' => 'مجموعه پروژه‌محور',
            'name_en' => 'Project-based Organization',
            'icon' => 'folder-kanban',
            'description' => 'مدیریت تیم‌ها، برنامه‌ها و هزینه‌های پروژه.',
            'primary_module' => 'projects',
            'modules' => ['projects', 'project_accounting', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/projects',
            'contracting_type' => 'project_team',
        ],
    ];

    private const FAMILIES = [
        [
            'id' => 'commercial',
            'name' => 'تجاری',
            'name_en' => 'Commercial',
            'description' => 'فروشگاه، رستوران، کافه، گیم‌نت، هتل، اقامتگاه و اجاره کالا.',
        ],
        [
            'id' => 'industrial',
            'name' => 'صنعتی',
            'name_en' => 'Industrial',
            'description' => 'کارخانه، کارگاه تولیدی، واحد تولید و مونتاژ.',
        ],
        [
            'id' => 'contracting',
            'name' => 'پیمانکاری',
            'name_en' => 'Contracting',
            'description' => 'پیمانکار مستقل، شرکت پیمانکاری و مجموعه پروژه‌محور.',
        ],
    ];

    /** Canonical module allow-list shared by plan seeding and platform administration. */
    private const MODULE_LABELS = [
        'operations' => 'عملیات مشترک',
        'store' => 'فروشگاه',
        'restaurant' => 'رستوران و کافه',
        'gaming' => 'گیم‌نت',
        'hospitality' => 'هتل و اقامتگاه',
        'rental' => 'اجاره کالا',
        'manufacturing' => 'تولید و ساخت',
        'inventory' => 'انبار',
        'projects' => 'مدیریت پروژه',
        'project_accounting' => 'حسابداری پروژه',
        'finance' => 'امور مالی',
        'branches' => 'شعب',
        'members' => 'اعضای تیم',
        'reports' => 'گزارش‌ها',
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::PROFILES;
    }

    /** @return list<array{id: string, name: string, name_en: string, description: string}> */
    public static function families(): array
    {
        return self::FAMILIES;
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::PROFILES);
    }

    /**
     * Profiles available for creating a new business Workspace.
     *
     * Legacy compatibility profiles remain resolvable for existing data but
     * must never be selectable for new Workspace creation.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function selectableProfiles(): array
    {
        return array_diff_key(self::PROFILES, [
            'commercial.legacy' => true,
        ]);
    }

    /** @return list<string> */
    public static function selectableIds(): array
    {
        return array_keys(self::selectableProfiles());
    }

    /** @return array<string, mixed>|null */
    public static function find(string $profileId): ?array
    {
        return self::PROFILES[$profileId] ?? null;
    }

    public static function familyOf(?string $profileId): ?string
    {
        if ($profileId === null) {
            return null;
        }

        return self::PROFILES[$profileId]['family'] ?? null;
    }

    public static function profileForBusinessType(?string $businessType): string
    {
        if ($businessType === null || trim($businessType) === '') {
            return 'commercial.legacy';
        }

        try {
            $canonical = OrganizationBusinessType::normalize($businessType);
        } catch (ValidationException) {
            return 'commercial.legacy';
        }

        $profileId = 'commercial.'.$canonical;

        return isset(self::PROFILES[$profileId]) ? $profileId : 'commercial.legacy';
    }

    /** @return list<string> */
    public static function moduleIds(): array
    {
        return array_keys(self::MODULE_LABELS);
    }

    /** @return list<array{key: string, label: string}> */
    public static function moduleOptions(): array
    {
        $options = [];

        foreach (self::MODULE_LABELS as $key => $label) {
            $options[] = [
                'key' => $key,
                'label' => $label,
            ];
        }

        return $options;
    }

    /** @return list<string> */
    public static function industryTypes(): array
    {
        return ['factory', 'workshop', 'production_unit', 'assembly_unit'];
    }

    /** @return list<string> */
    public static function contractingTypes(): array
    {
        return ['independent', 'company', 'project_team'];
    }
}
