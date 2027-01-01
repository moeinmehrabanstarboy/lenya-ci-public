<?php

namespace App\Services\DataExchange;

use Illuminate\Validation\ValidationException;

final class ImportAdapterRegistry
{
    /**
     * @param  iterable<ImportAdapter>  $adapters
     */
    public function __construct(private readonly iterable $adapters) {}

    public function get(string $key): ImportAdapter
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->key() === $key) {
                return $adapter;
            }
        }

        throw ValidationException::withMessages([
            'resource_key' => 'نوع اطلاعات برای ورود پشتیبانی نمی‌شود.',
        ]);
    }

    /**
     * @return array<string, array{label:string,fields:array<string,string>,required:array<int,string>}>
     */
    public function catalog(): array
    {
        $catalog = [];
        foreach ($this->adapters as $adapter) {
            $catalog[$adapter->key()] = [
                'label' => match ($adapter->key()) {
                    'parties' => 'مشتریان و تأمین‌کنندگان',
                    'financial_categories' => 'دسته‌های مالی درآمد و هزینه',
                    'financial_accounts' => 'حساب‌های مالی',
                    'financial_budgets' => 'بودجه‌های مالی و دوره اعتبار',
                    'financial_exchange_rates' => 'سوابق نرخ ارز و نسخه‌ها',
                    'cost_centers' => 'مراکز هزینه',
                    'fixed_assets' => 'دفتر دارایی‌های ثابت',
                    'financial_balance_items' => 'مانده‌های افتتاحیه دارایی و بدهی',
                    'products' => 'کالاها و خدمات',
                    'loyalty_members' => 'اعضای باشگاه مشتریان',
                    'sales_order_drafts' => 'پیش‌نویس سفارش‌های فروش',
                    'purchase_order_drafts' => 'پیش‌نویس سفارش‌های خرید',
                    'warehouses' => 'انبارها و محدوده شعبه',
                    'price_lists' => 'فهرست قیمت و اقلام آن',
                    default => $adapter->key(),
                },
                'fields' => $adapter->fields(),
                'required' => $adapter->requiredFields(),
            ];
        }

        return $catalog;
    }
}
