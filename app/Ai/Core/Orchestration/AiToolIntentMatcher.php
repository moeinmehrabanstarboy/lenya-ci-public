<?php

namespace App\Ai\Core\Orchestration;

final class AiToolIntentMatcher
{
    /** @var array<string, list<string>> */
    private const GROUPS = [
        '/knowledge|document|source|upload|file|دانش|سند|مدرک|فایل|بارگذاری|آپلود/iu' => ['workspace.knowledge.'],
        '/workspace settings|organization|tenant|فضای کاری|فضای کسب|سازمان|مشخصات مجموعه|تنظیمات فضا|branch|شعبه/iu' => ['workspace.settings.', 'workspace.organization.', 'workspace.branch.', 'workspace.branches.', 'workspace.members.', 'workspace.audit.'],
        '/subscription|billing|plan|اشتراک|صورتحساب|پلن|طرح تجاری/iu' => ['subscription.'],
        '/invitation|invite|invites|دعوت|دعوت.?نامه|عضو جدید/iu' => ['workspace.invitations.'],
        '/ownership|transfer owner|انتقال مالکیت|مالکیت فضای کاری/iu' => ['workspace.ownership.'],
        '/finance|financial|accounting|ledger|payable|receivable|bank|reconcil|invoice|payment|transaction|income|revenue|profit|مالی|حسابداری|دفتر کل|تطبیق بانکی|بانک|فاکتور|تسویه|پرداخت|دریافت|درآمد|سود|هزینه|تراکنش|طلب|بدهی/iu' => ['finance.', 'workspace.finance.'],
        '/cheque|checkbook|دسته.?چک|سررسید چک|یادآوری چک|چک صیادی|چک دریافتی|چک پرداختی|چک برگشتی|برگه چک/iu' => ['finance.cheques.'],
        '/import|export|exchange|ورود اطلاعات|خروجی اطلاعات|درون.?ریزی|برون.?بری/iu' => ['data.exchange.'],
        '/webhook|sms|text message|api token|توکن|وب.?هوک|پیامک|کلید api/iu' => ['integrations.'],
        '/growth|campaign|lead|marketing|کمپین|سرنخ|بازاریابی|رشد کسب.?و.?کار/iu' => ['growth.'],
        '/branch report|branch|شعبه|گزارش شعب/iu' => ['workspace.branch.'],
        '/supplier|vendor|party|طرف حساب|تأمین.?کننده|مشتری/iu' => ['operations.party.'],
        '/store|inventory|stock|product|warehouse|sales order|purchase order|فروشگاه|انبار|موجودی|کالا|محصول|سفارش خرید|سفارش فروش|فروش کالا|فروش|خرید|انبارگردانی/iu' => ['operations.inventory.', 'operations.product.', 'operations.purchase.', 'operations.sale.', 'operations.warehouse.', 'store.', 'workspace.inventory.'],
        '/hotel|hospitality|room|folio|housekeeping|هتل|اتاق|مهمان|فولیو|خانه.?داری|پذیرش/iu' => ['hospitality.', 'vertical.'],
        '/restaurant|table|menu|modifier|kitchen|رستوران|میز|منو|غذا|آشپزخانه|سفارش رستوران/iu' => ['restaurant.', 'vertical.'],
        '/gaming|game center|station|waitlist|گیم|گیمینگ|بازی|کافینت|ایستگاه بازی|صف انتظار/iu' => ['gaming.', 'vertical.'],
        '/project|پروژه|پیشرفت پروژه|برنامه زمان.?بندی پروژه/iu' => ['projects.'],
        '/workflow|sequence|گردش.?کار|فرایند چندمرحله.?ای|مراحل وابسته/iu' => ['workflow.'],
        '/manufactur|production|bom|work center|تولید|ساخت محصول|کارگاه|خط تولید|مواد اولیه|سفارش تولید/iu' => ['manufacturing.'],
        '/payroll|salary|wage|employee|staff|attendance|hr|حقوق|دستمزد|فیش حقوق|کارمند|پرسنل|حضور و غیاب|مرخصی/iu' => ['workspace.payroll.'],
        '/personal finance|personal account|budget|savings|recurring|مدیریت مالی شخصی|حساب شخصی|بودجه|پس.?انداز|هدف مالی|هزینه شخصی|درآمد شخصی|گردش مالی شخصی/iu' => ['personal.finance.', 'personal.profile.'],
        '/memory|حافظه|یادآوری شخصی/iu' => ['personal.memory.', 'workspace.memory.'],
        '/loyalty|rewards|points|باشگاه مشتریان|وفاداری|امتیاز مشتری/iu' => ['loyalty.'],
        '/form|draft|فرم|پیش.?نویس/iu' => ['forms.'],
        '/navigation|navigate|open page|go to|صفحه|باز کن|برو به|رفتن به/iu' => ['navigation.'],
        '/tax|مؤدی|مودیان|اظهارنامه|مالیات|مالیاتی/iu' => ['workspace.tax.', 'finance.'],
        '/flame|visi|فاکی|شعله|حس فاکی|حالت احساسی|حالت چهره/iu' => ['flame.'],
    ];

    /** @param array<int|string, array<string, mixed>> $definitions
     * @return array<string, array<string, mixed>>
     */
    public function prioritizeCatalog(array $definitions, string $input): array
    {
        $write = $this->requestsWrite($input);
        $prefixes = $this->prefixesFor($input, $write);
        $inventory = preg_match('/inventory|stock|warehouse|product|انبار|موجودی|کالا|محصول|انبارگردانی/iu', $input) === 1;
        $report = preg_match('/report|reports|گزارش|داشبورد|آمار|شاخص عملکرد/iu', $input) === 1;
        $preferredInventoryWritePrefix = $this->preferredInventoryWritePrefix($input);
        $ranked = [];

        foreach ($definitions as $definition) {
            $key = (string) ($definition['key'] ?? '');
            $isWrite = $this->isWrite($definition);
            $matches = $this->matches($key, $prefixes);

            if ($matches && $write && $isWrite
                && $preferredInventoryWritePrefix !== null
                && str_starts_with($key, $preferredInventoryWritePrefix)) {
                $priority = -30;
            } elseif ($matches && $write && $isWrite && $key !== 'forms.draft.create') {
                $priority = -20;
            } elseif ($write && $key === 'forms.draft.create') {
                $priority = 10;
            } elseif ($matches && ! $isWrite && $inventory && $key === 'store.inventory.read') {
                $priority = -10;
            } elseif ($matches && ! $isWrite && $inventory
                && preg_match('/(^|\.)(inventory|stock|warehouse|product|catalog)(\.|$)/i', $key) === 1) {
                $priority = 0;
            } elseif ($matches && ! $isWrite && $report
                && preg_match('/(^|\.)(reports?|dashboard|summary)(\.|$)/i', $key) === 1) {
                $priority = 1;
            } elseif ($matches && ! $isWrite) {
                $priority = 5;
            } elseif ($matches && $isWrite) {
                $priority = 100;
            } elseif (! $write && $isWrite) {
                $priority = 100;
            } else {
                $priority = 50;
            }

            $ranked[] = ['definition' => $definition, 'priority' => $priority, 'order' => count($ranked)];
        }

        usort($ranked, static fn (array $a, array $b): int =>
            ($a['priority'] <=> $b['priority']) ?: ($a['order'] <=> $b['order'])
        );

        $ordered = [];
        foreach ($ranked as $item) {
            $definition = $item['definition'];
            $ordered[(string) ($definition['key'] ?? '')] = $definition;
        }

        return $ordered;
    }

    public function hasPotentialToolIntent(string $input): bool
    {
        return $this->prefixesFor($input, $this->requestsWrite($input)) !== [];
    }

    /** @param array<int, array<string, mixed>> $definitions
     * @return array<int, array<string, mixed>>
     */
    public function selectRelevantToolDefinitions(array $definitions, string $input): array
    {
        $write = $this->requestsWrite($input);
        $prefixes = $this->prefixesFor($input, $write);
        $matched = [];
        $forms = [];

        foreach ($definitions as $definition) {
            $key = (string) ($definition['key'] ?? '');
            $prefixMatch = $this->matches($key, $prefixes);
            $isWrite = $this->isWrite($definition);

            if ($key === 'forms.draft.create' && $write) {
                $forms[] = $definition;
            } elseif ($prefixMatch && ($write || ! $isWrite)) {
                $matched[] = $definition;
            }
        }

        $maximum = max(1, min(24, (int) config('ai.runtime.max_tools_per_request', 8)));
        if ($forms !== [] && count($matched) >= $maximum) {
            $matched = array_slice($matched, 0, max(0, $maximum - 1));
        }

        return array_slice(array_merge($matched, $forms), 0, $maximum);
    }


    /**
     * Return a permission-filtered, explicit read-only fast path for a single
     * stock snapshot. Never fast-path writes or cross-domain/comparison asks.
     *
     * @param  array<int, array<string, mixed>>  $definitions
     */
    public function isSingleDomainInventorySnapshotRequest(string $input): bool
    {
        return ! $this->requestsWrite($input)
            && preg_match('/\s+و\s+|\b(?:and|both|compare|across)\b|مالی|حسابداری|درآمد|سود|فروش|خرید|مشتری|تأمین.?کننده|قیمت|شعبه|branch|transfer|stocktake|adjustment|انتقال|جابجایی|جابه‌جایی|اصلاح|تعدیل|انبارگردانی/iu', $input) !== 1
            && preg_match('/\b(?:last|previous|this|today|yesterday|since|between|from|to)\b|از تاریخ|تا تاریخ|امروز|دیروز|هفته|ماه|سال|بازه|روز/iu', $input) !== 1
            && preg_match('/گزارش\s+موجودی\s+انبار|وضعیت\s+موجودی\s+انبار|موجودی\s+انبار\s+(?:رو|را)\s+(?:چک کن|بررسی کن)|(?:stock|inventory)\s+(?:balance|report)/iu', $input) === 1;
    }

    /**
     * Return a permission-filtered, explicit read-only fast path for a single
     * stock snapshot. Never fast-path writes or cross-domain/comparison asks.
     *
     * @param  array<int, array<string, mixed>>  $definitions
     */
    public function fastReadToolKey(array $definitions, string $input): ?string
    {
        if (! $this->isSingleDomainInventorySnapshotRequest($input)) {
            return null;
        }

        foreach ($definitions as $definition) {
            if (($definition['key'] ?? null) === 'store.inventory.read'
                && ($definition['operation'] ?? null) === 'read'
                && ! (bool) ($definition['requires_approval'] ?? false)) {
                return 'store.inventory.read';
            }
        }

        return null;
    }

    private function preferredInventoryWritePrefix(string $input): ?string
    {
        if (preg_match('/adjust|adjustment|inventory adjustment|اصلاح موجودی|اصلاح|تعدیل/iu', $input) === 1) {
            return 'operations.inventory.adjust.';
        }

        if (preg_match('/transfer|stock transfer|inventory transfer|انتقال|جابجایی|جابه‌جایی/iu', $input) === 1) {
            return 'operations.inventory.transfer.';
        }

        if (preg_match('/stocktake|cycle count|inventory count|ثبت شمارش|شمارش موجودی|انبارگردانی/iu', $input) === 1) {
            return 'operations.inventory.stocktake.';
        }

        return null;
    }

    private function requestsWrite(string $input): bool
    {
        $standardWriteIntent = preg_match(
            '/create|update|delete|change|set|assign|transition|approve|record|prepare action|ایجاد|ثبت|تغییر|ویرایش|حذف|فعال.?سازی|غیرفعال.?سازی|تخصیص|تأیید|رزرو کن|بساز|آماده کن/iu',
            $input,
        ) === 1;
        $inventoryCommandIntent = preg_match(
            '/\b(?:adjust|transfer)\s+(?:the\s+)?(?:inventory|stock|warehouse)\b|\b(?:perform|record|start|complete)\s+(?:a\s+|the\s+)?(?:stocktake|cycle count|inventory count)\b|(?:اصلاح|تعدیل).{0,16}(?:موجودی|کالا).{0,16}(?:کن|بده|انجام|ثبت|آماده)|(?:موجودی|کالا).{0,16}(?:اصلاح|تعدیل).{0,16}(?:کن|بده|انجام|ثبت|آماده)|انتقال.{0,16}(?:موجودی|کالا|انبار).{0,16}(?:بده|کن|انجام|ثبت|آماده)|(?:موجودی|کالا|انبار).{0,16}انتقال.{0,16}(?:بده|کن|انجام|ثبت|آماده)|انبارگردانی.{0,16}(?:کن|بده|انجام|ثبت|آماده)|(?:ثبت|انجام|شروع|تکمیل).{0,16}انبارگردانی/iu',
            $input,
        ) === 1;

        return $standardWriteIntent || $inventoryCommandIntent;
    }

    /** @param array<string, mixed> $definition */
    private function isWrite(array $definition): bool
    {
        return ($definition['operation'] ?? null) === 'write'
            || (bool) ($definition['requires_approval'] ?? false);
    }

    /** @param list<string> $prefixes */
    private function matches(string $key, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if ($key === $prefix || str_starts_with($key, $prefix)) return true;
        }

        return false;
    }

    /** @return list<string> */
    private function prefixesFor(string $input, bool $write): array
    {
        $prefixes = [];
        $hasDomain = false;
        if ($write) $prefixes[] = 'forms.';

        foreach (self::GROUPS as $pattern => $groupPrefixes) {
            if (preg_match($pattern, $input) === 1) {
                array_push($prefixes, ...$groupPrefixes);
                $hasDomain = true;
            }
        }

        if (! $hasDomain && $write
            && preg_match('/report|reports|گزارش|داشبورد|آمار|شاخص عملکرد/iu', $input) === 1) {
            $prefixes[] = 'workspace.create_report';
        }

        return array_values(array_unique($prefixes));
    }
}
