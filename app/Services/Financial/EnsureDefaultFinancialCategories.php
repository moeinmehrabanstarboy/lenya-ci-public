<?php

namespace App\Services\Financial;

use App\Models\FinancialCategory;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

class EnsureDefaultFinancialCategories
{
    private const CATEGORIES = [
        ['expense', 'خانه و مسکن', 'house', '#0F766E', 'expense-home'],
        ['expense', 'خوراک و مواد غذایی', 'utensils', '#D97706', 'expense-food'],
        ['expense', 'حمل‌ونقل', 'car-front', '#2563EB', 'expense-transport'],
        ['expense', 'سلامت و درمان', 'heart-pulse', '#E11D48', 'expense-health'],
        ['expense', 'آموزش', 'graduation-cap', '#7C3AED', 'expense-education'],
        ['expense', 'سرگرمی', 'gamepad-2', '#9333EA', 'expense-fun'],
        ['expense', 'قبوض و خدمات', 'lightbulb', '#CA8A04', 'expense-utilities'],
        ['expense', 'پوشاک', 'shirt', '#DB2777', 'expense-clothing'],
        ['expense', 'حیوانات خانگی', 'paw-print', '#A16207', 'expense-pets'],
        ['expense', 'ارتباطات و اینترنت', 'smartphone', '#0891B2', 'expense-communication'],
        ['expense', 'سفر', 'plane', '#0284C7', 'expense-travel'],
        ['expense', 'بیمه و مالیات', 'receipt', '#64748B', 'expense-insurance-tax'],
        ['expense', 'مراقبت شخصی', 'sparkles', '#C026D3', 'expense-personal-care'],
        ['expense', 'سایر هزینه‌ها', 'shapes', '#64748B', 'expense-other'],
        ['income', 'حقوق و دستمزد', 'briefcase-business', '#059669', 'income-salary'],
        ['income', 'درآمد شغلی و آزاد', 'laptop', '#0D9488', 'income-business'],
        ['income', 'سرمایه‌گذاری', 'chart-no-axes-combined', '#16A34A', 'income-investment'],
        ['income', 'هدایا', 'gift', '#DB2777', 'income-gifts'],
        ['income', 'اجاره دریافتی', 'building-2', '#2563EB', 'income-rent'],
        ['income', 'فروش', 'shopping-bag', '#D97706', 'income-sales'],
        ['income', 'پاداش', 'award', '#7C3AED', 'income-bonus'],
        ['income', 'سایر درآمدها', 'wallet', '#64748B', 'income-other'],
    ];

    public function execute(Workspace $workspace): void
    {
        DB::transaction(function () use ($workspace): void {
            Workspace::query()->where('tenant_id', $workspace->tenant_id)->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();

            foreach (self::CATEGORIES as [$type, $name, $icon, $color, $key]) {
                $existingByName = FinancialCategory::query()
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->where('type', $type)
                    ->where('name', $name)
                    ->first();

                if ($existingByName) {
                    $updates = [
                        'is_system' => true,
                        'template_key' => $key,
                        'is_active' => true,
                    ];

                    if (! $existingByName->icon || $existingByName->icon === 'shapes') {
                        $updates['icon'] = $icon;
                    }

                    if (! $existingByName->color || $existingByName->color === '#64748b') {
                        $updates['color'] = $color;
                    }

                    $existingByName->forceFill($updates)->save();

                    continue;
                }

                FinancialCategory::query()->firstOrCreate(
                    [
                        'tenant_id' => $workspace->tenant_id,
                        'workspace_id' => $workspace->getKey(),
                        'template_key' => $key,
                    ],
                    [
                        'type' => $type,
                        'name' => $name,
                        'icon' => $icon,
                        'color' => $color,
                        'is_active' => true,
                        'is_system' => true,
                    ],
                );
            }
        });
    }
}
