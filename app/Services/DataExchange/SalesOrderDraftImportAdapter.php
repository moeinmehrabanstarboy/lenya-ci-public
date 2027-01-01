<?php

namespace App\Services\DataExchange;

final class SalesOrderDraftImportAdapter extends OrderDraftImportAdapter
{
    public function key(): string
    {
        return 'sales_order_drafts';
    }

    public function label(): string
    {
        return 'پیش‌نویس سفارش‌های فروش (ردیف‌های دارای شناسه مبدأ مشترک یک سفارش چندقلمی می‌سازند)';
    }

    protected function kind(): string
    {
        return 'sale';
    }

    protected function ordersTable(): string
    {
        return 'operations_sales_orders';
    }
}
