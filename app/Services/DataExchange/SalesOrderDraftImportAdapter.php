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
        return 'پیش‌نویس سفارش‌های فروش (هر ردیف یک سفارش تک‌قلمی)';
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
