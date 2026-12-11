<?php

namespace App\Services\Growth;

class GrowthDemoSandbox
{
    /** @return array<string, array{industry: string, title: string, description: string}> */
    public function scenarios(): array
    {
        return [
            'retail' => ['industry' => 'خرده‌فروشی', 'title' => 'تحلیل فروش و موجودی', 'description' => 'مرور فروش و کالاهای نیازمند بررسی با داده مصنوعی.'],
            'restaurant' => ['industry' => 'رستوران', 'title' => 'گزارش عملکرد شیفت', 'description' => 'خلاصه سفارش‌ها و فروش یک شیفت فرضی.'],
            'manufacturing' => ['industry' => 'تولید', 'title' => 'تحلیل تولید و WIP', 'description' => 'مرور سفارش‌های در جریان ساخت و هزینه فرضی.'],
            'hospitality' => ['industry' => 'اقامتگاه', 'title' => 'تحلیل رزرو و اتاق', 'description' => 'بررسی ظرفیت و رزروهای ساختگی.'],
            'gaming' => ['industry' => 'گیمینگ', 'title' => 'تحلیل استفاده تجهیزات', 'description' => 'مرور سانس‌ها و تجهیزات فرضی مجموعه بازی.'],
            'services' => ['industry' => 'خدمات', 'title' => 'اولویت‌بندی درخواست‌ها', 'description' => 'خلاصه درخواست‌های خدماتی مصنوعی.'],
            'enterprise' => ['industry' => 'سازمانی', 'title' => 'گزارش چندواحدی', 'description' => 'نمای تجمیعی شاخص‌های چند واحد فرضی.'],
            'finance' => ['industry' => 'مالی', 'title' => 'مرور بودجه', 'description' => 'مقایسه بودجه و هزینه‌های نمونه.'],
            'personal' => ['industry' => 'شخصی', 'title' => 'خلاصه دخل‌وخرج', 'description' => 'مرور درآمد، هزینه و هدف پس‌انداز فرضی.'],
            'ai-automation' => ['industry' => 'اتوماسیون هوشمند', 'title' => 'گردش Agent کنترل‌شده', 'description' => 'نمایش چرخه تحلیل، پیشنهاد و تأیید انسانی.'],
        ];
    }

    /** @return array<string, mixed> */
    public function run(string $scenario): array
    {
        return match ($scenario) {
            'retail' => $this->retail(),
            'restaurant' => $this->restaurant(),
            'manufacturing' => $this->manufacturing(),
            'hospitality' => $this->hospitality(),
            'gaming' => $this->gaming(),
            'services' => $this->services(),
            'enterprise' => $this->enterprise(),
            'finance' => $this->finance(),
            'personal' => $this->personal(),
            'ai-automation' => $this->automation(),
            default => throw new \InvalidArgumentException('Unknown Growth demo scenario.'),
        };
    }

    private function retail(): array
    {
        $products = [
            ['name' => 'قهوه ۲۵۰ گرمی', 'stock' => 4, 'minimum' => 8, 'sold' => 32, 'unit_value' => 1850000],
            ['name' => 'ماگ سرامیکی', 'stock' => 18, 'minimum' => 6, 'sold' => 11, 'unit_value' => 920000],
            ['name' => 'فیلتر کاغذی', 'stock' => 3, 'minimum' => 10, 'sold' => 25, 'unit_value' => 310000],
        ];
        $lowStock = array_values(array_filter($products, fn (array $product): bool => $product['stock'] < $product['minimum']));

        return [
            'title' => 'گزارش نمونه فروشگاه',
            'summary' => ['کالاهای نمونه' => count($products), 'کالاهای نیازمند بررسی' => count($lowStock), 'فروش ثبت‌شده نمونه' => array_sum(array_column($products, 'sold'))],
            'details' => $lowStock,
            'recommendation' => 'موجودی دو قلم را بررسی کنید؛ پیشنهاد سفارش صرفاً پیش‌نویس است و هیچ خریدی اجرا نشده است.',
        ];
    }

    private function restaurant(): array
    {
        $orders = [
            ['item' => 'صبحانه ایرانی', 'quantity' => 18, 'amount' => 54000000],
            ['item' => 'لاته', 'quantity' => 26, 'amount' => 39000000],
            ['item' => 'ساندویچ مرغ', 'quantity' => 12, 'amount' => 42000000],
        ];

        return [
            'title' => 'گزارش شیفت نمونه رستوران',
            'summary' => ['تعداد سفارش' => array_sum(array_column($orders, 'quantity')), 'فروش نمونه (ریال)' => array_sum(array_column($orders, 'amount'))],
            'details' => $orders,
            'recommendation' => 'لاته بیشترین تعداد فروش نمونه را دارد؛ ترکیب فروش با هزینه مواد و ظرفیت شیفت بررسی شود.',
        ];
    }

    private function manufacturing(): array
    {
        $orders = [
            ['order' => 'MO-DEMO-101', 'stage' => 'مونتاژ', 'wip_value' => 185000000],
            ['order' => 'MO-DEMO-102', 'stage' => 'کنترل کیفیت', 'wip_value' => 92000000],
            ['order' => 'MO-DEMO-103', 'stage' => 'آماده‌سازی', 'wip_value' => 64000000],
        ];

        return [
            'title' => 'گزارش نمونه تولید و WIP',
            'summary' => ['سفارش‌های باز' => count($orders), 'ارزش فرضی WIP (ریال)' => array_sum(array_column($orders, 'wip_value'))],
            'details' => $orders,
            'recommendation' => 'سفارش‌های نمونه در سه مرحله قرار دارند؛ زمان توقف و مصرف واقعی باید در داده عملیاتی بررسی شود.',
        ];
    }

    private function hospitality(): array
    {
        $rooms = [
            ['room' => '۱۰۱', 'type' => 'دو تخته', 'status' => 'occupied'],
            ['room' => '۱۰۲', 'type' => 'یک تخته', 'status' => 'available'],
            ['room' => '۲۰۱', 'type' => 'سوئیت', 'status' => 'cleaning'],
            ['room' => '۲۰۲', 'type' => 'دو تخته', 'status' => 'occupied'],
        ];
        $occupied = count(array_filter($rooms, fn (array $room): bool => $room['status'] === 'occupied'));

        return [
            'title' => 'گزارش نمونه اقامتگاه',
            'summary' => ['کل اتاق‌ها' => count($rooms), 'اتاق اشغال' => $occupied, 'درصد اشغال نمونه' => round($occupied / count($rooms) * 100)],
            'details' => $rooms,
            'recommendation' => 'اتاق ۲۰۱ پیش از تخصیص بعدی به تأیید آماده‌سازی نیاز دارد.',
        ];
    }

    private function gaming(): array
    {
        $devices = [
            ['device' => 'کنسول A', 'minutes' => 410, 'sessions' => 9],
            ['device' => 'کنسول B', 'minutes' => 285, 'sessions' => 6],
            ['device' => 'PC Zone 1', 'minutes' => 520, 'sessions' => 11],
        ];

        return [
            'title' => 'گزارش نمونه مجموعه بازی',
            'summary' => ['تجهیزات' => count($devices), 'دقیقه استفاده' => array_sum(array_column($devices, 'minutes')), 'سانس ثبت‌شده' => array_sum(array_column($devices, 'sessions'))],
            'details' => $devices,
            'recommendation' => 'PC Zone 1 بیشترین زمان استفاده نمونه را دارد؛ وضعیت ظرفیت و نگهداری تجهیزات بررسی شود.',
        ];
    }

    private function services(): array
    {
        $tickets = [
            ['ticket' => 'SRV-201', 'priority' => 'high', 'age_hours' => 22],
            ['ticket' => 'SRV-202', 'priority' => 'normal', 'age_hours' => 5],
            ['ticket' => 'SRV-203', 'priority' => 'high', 'age_hours' => 31],
        ];

        return [
            'title' => 'گزارش نمونه درخواست‌های خدماتی',
            'summary' => ['درخواست‌ها' => count($tickets), 'اولویت بالا' => count(array_filter($tickets, fn (array $ticket): bool => $ticket['priority'] === 'high'))],
            'details' => $tickets,
            'recommendation' => 'دو درخواست با اولویت بالا برای بررسی انسانی در صف قرار می‌گیرند.',
        ];
    }

    private function enterprise(): array
    {
        $units = [
            ['unit' => 'فروش', 'open_items' => 12, 'completed' => 38],
            ['unit' => 'عملیات', 'open_items' => 8, 'completed' => 44],
            ['unit' => 'پشتیبانی', 'open_items' => 15, 'completed' => 51],
        ];

        return [
            'title' => 'نمای نمونه چندواحدی',
            'summary' => ['واحدها' => count($units), 'موارد باز' => array_sum(array_column($units, 'open_items')), 'موارد تکمیل‌شده' => array_sum(array_column($units, 'completed'))],
            'details' => $units,
            'recommendation' => 'پشتیبانی بیشترین موارد باز نمونه را دارد؛ علت و سن پاسخ‌گویی بررسی شود.',
        ];
    }

    private function finance(): array
    {
        $budgets = [
            ['category' => 'عملیات', 'budget' => 300000000, 'actual' => 248000000],
            ['category' => 'بازاریابی', 'budget' => 120000000, 'actual' => 134000000],
            ['category' => 'تجهیزات', 'budget' => 80000000, 'actual' => 51000000],
        ];

        return [
            'title' => 'مرور نمونه بودجه کسب‌وکار',
            'summary' => ['بودجه کل (ریال)' => array_sum(array_column($budgets, 'budget')), 'هزینه نمونه (ریال)' => array_sum(array_column($budgets, 'actual'))],
            'details' => $budgets,
            'recommendation' => 'هزینه بازاریابی از بودجه نمونه عبور کرده است؛ پیش از هر تصمیم، اسناد و دوره ثبت بررسی شوند.',
        ];
    }

    private function personal(): array
    {
        $items = [
            ['category' => 'خوراک', 'budget' => 18000000, 'actual' => 16400000],
            ['category' => 'حمل‌ونقل', 'budget' => 8000000, 'actual' => 9200000],
            ['category' => 'تفریح', 'budget' => 6000000, 'actual' => 3100000],
        ];

        return [
            'title' => 'خلاصه نمونه مالی شخصی',
            'summary' => ['بودجه (ریال)' => array_sum(array_column($items, 'budget')), 'هزینه (ریال)' => array_sum(array_column($items, 'actual'))],
            'details' => $items,
            'recommendation' => 'هزینه حمل‌ونقل از بودجه فرضی فراتر رفته است؛ دسته‌بندی تراکنش‌ها بازبینی شود.',
        ];
    }

    private function automation(): array
    {
        return [
            'title' => 'گردش نمونه Agent',
            'summary' => ['گام‌ها' => 4, 'اقدام خارجی' => 0, 'تأیید انسانی لازم' => 1],
            'details' => [
                ['step' => 'دریافت داده مصنوعی', 'status' => 'completed'],
                ['step' => 'تحلیل و خلاصه‌سازی', 'status' => 'completed'],
                ['step' => 'ساخت پیشنهاد', 'status' => 'completed'],
                ['step' => 'تأیید مدیر', 'status' => 'pending'],
            ],
            'recommendation' => 'Agent پیشنهاد را آماده کرده است؛ هیچ تغییری اعمال نمی‌شود تا مدیر آن را بررسی و تأیید کند.',
        ];
    }
}
