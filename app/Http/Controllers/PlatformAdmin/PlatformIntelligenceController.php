<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Services\PlatformIntelligence\PlatformIntelligenceMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PlatformIntelligenceController extends Controller
{
    private const SECTIONS = [
        'overview', 'customers', 'behavior', 'needs', 'products',
        'growth', 'flame', 'health', 'opportunities', 'personalization',
        'feedback', 'trends', 'experiments', 'privacy', 'reports',
    ];

    private const LABELS = [
        'overview' => 'نمای کلی',
        'customers' => 'شناخت مشتریان',
        'behavior' => 'رفتار کاربران',
        'needs' => 'کشف نیازها',
        'products' => 'عملکرد محصولات',
        'growth' => 'فروش و رشد',
        'flame' => 'هوشمندی شعله',
        'health' => 'سلامت مشتری',
        'opportunities' => 'فرصت‌های رشد',
        'personalization' => 'شخصی‌سازی',
        'feedback' => 'بازخوردها',
        'trends' => 'روندها',
        'experiments' => 'آزمایش‌ها',
        'privacy' => 'حریم خصوصی',
        'reports' => 'گزارش‌ها',
    ];

    /**
     * Only aggregate, non-identifying datasets may leave the Intelligence Center.
     * Customer rows, individual workspaces, recent activity and private AI content
     * are intentionally excluded from CSV exports.
     */
    private const EXPORT_SUMMARY_LABELS = [
        'users' => 'کاربران ثبت‌شده',
        'tenants' => 'سازمان‌ها',
        'workspaces' => 'فضاهای کاری',
        'tracked_events' => 'رویدادهای رفتاری',
        'active_users' => 'کاربران فعال',
        'active_workspaces' => 'فضاهای کاری فعال',
        'events' => 'رویدادهای ثبت‌شده',
        'tracked_users' => 'کاربران دارای رویداد',
        'subscriptions' => 'اشتراک‌ها',
        'plans' => 'پلن‌ها',
        'pricing_views' => 'بازدید صفحه قیمت‌گذاری',
        'pricing_visitors' => 'بازدیدکنندگان قیمت‌گذاری',
        'payments' => 'پرداخت‌ها',
        'subscription_events' => 'رویدادهای اشتراک',
        'leads' => 'سرنخ‌ها',
        'conversions' => 'تبدیل‌ها',
        'requests' => 'درخواست‌های شعله',
        'request_users' => 'کاربران یکتای شعله',
        'actions' => 'اجرای عملیات شعله',
        'action_users' => 'کاربران یکتای عملیات شعله',
        'average_response_ms' => 'میانگین زمان پاسخ (میلی‌ثانیه)',
        'latency_sample_size' => 'حجم نمونه زمان پاسخ',
        'measured_users' => 'حساب‌های دارای داده سلامت',
        'healthy' => 'حساب‌های سالم',
        'watch' => 'حساب‌های نیازمند توجه',
        'at_risk' => 'حساب‌های با نشانه خطر',
        'observed_modules' => 'ماژول‌های مشاهده‌شده',
        'repeated_feature_signals' => 'نشانه‌های تکرارشونده قابلیت',
        'total_feedback' => 'بازخوردها',
        'unique_users' => 'کاربران یکتای بازخورد',
        'average_rating' => 'میانگین امتیاز بازخورد',
        'eligible_workspaces' => 'فضاهای واجد شرایط',
        'workspaces_with_unused_licensed_modules' => 'فضاهای دارای ماژول استفاده‌نشده',
        'unused_module_slots' => 'ظرفیت ماژول‌های استفاده‌نشده',
        'experiments' => 'آزمایش‌ها',
        'running' => 'آزمایش‌های فعال',
        'assignments' => 'تخصیص‌های آزمایش',
    ];

    /** @var array<string, array{label: string, columns: list<string>}> */
    private const EXPORT_COLLECTIONS = [
        'trend' => ['label' => 'روند روزانه', 'columns' => ['date', 'count']],
        'modules' => ['label' => 'عملکرد ماژول', 'columns' => ['module', 'views', 'users']],
        'feature_usage' => ['label' => 'استفاده از قابلیت', 'columns' => ['feature_key', 'uses', 'users']],
        'event_breakdown' => ['label' => 'نوع رویداد', 'columns' => ['event_name', 'total']],
        'subscription_statuses' => ['label' => 'وضعیت اشتراک', 'columns' => ['status', 'total']],
        'subscription_events' => ['label' => 'رویداد اشتراک', 'columns' => ['event_type', 'total']],
        'payment_statuses' => ['label' => 'وضعیت پرداخت', 'columns' => ['status', 'total']],
        'public_funnel' => ['label' => 'قیف عمومی', 'columns' => ['event_name', 'event_count', 'unique_visitors']],
        'conversion_types' => ['label' => 'نوع تبدیل', 'columns' => ['conversion_type', 'total']],
        'lead_pipeline' => ['label' => 'مرحله سرنخ', 'columns' => ['stage', 'status', 'total']],
        'request_statuses' => ['label' => 'وضعیت درخواست شعله', 'columns' => ['status', 'total']],
        'action_statuses' => ['label' => 'وضعیت اجرای عملیات شعله', 'columns' => ['status', 'total']],
        'tool_usage' => ['label' => 'استفاده از ابزار شعله', 'columns' => ['tool_key', 'total']],
        'observed_modules' => ['label' => 'ماژول‌های مورد توجه', 'columns' => ['module', 'views', 'users']],
        'repeated_features' => ['label' => 'قابلیت‌های پرتکرار', 'columns' => ['feature_key', 'uses', 'users']],
        'reported_needs' => ['label' => 'نیازهای اعلام‌شده', 'columns' => ['module', 'feature_key', 'reports', 'users']],
        'module_interests' => ['label' => 'علاقه به ماژول', 'columns' => ['module', 'views', 'users']],
        'feature_interests' => ['label' => 'علاقه به قابلیت', 'columns' => ['feature_key', 'uses', 'users']],
        'categories' => ['label' => 'دسته‌بندی بازخورد', 'columns' => ['category', 'total', 'average_rating']],
        'feedback_modules' => ['label' => 'بازخورد بر اساس ماژول', 'columns' => ['module', 'total', 'average_rating']],
    ];

    public function __invoke(
        Request $request,
        PlatformIntelligenceMetrics $metrics,
        ?string $section = 'overview',
    ): Response {
        $section = $section ?: 'overview';
        abort_unless(in_array($section, self::SECTIONS, true), 404);

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:80'],
            'cohort' => ['nullable', 'in:all,new,active,tracked,consented'],
        ]);

        $to = isset($validated['to'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['to'])->endOfDay()
            : CarbonImmutable::now()->endOfDay();
        $from = isset($validated['from'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['from'])->startOfDay()
            : $to->subDays(29)->startOfDay();
        $cohort = $validated['cohort'] ?? 'all';

        if ($from->diffInDays($to) > 365) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش نمی‌تواند بیشتر از ۳۶۶ روز باشد.',
            ]);
        }

        $data = $this->resolveSectionData(
            $metrics,
            $section,
            $from,
            $to,
            $validated['search'] ?? null,
            $cohort,
        );

        return Inertia::render('admin/intelligence/index', [
            'section' => $section,
            'sectionLabel' => self::LABELS[$section],
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'search' => $validated['search'] ?? '',
                'cohort' => $cohort,
            ],
            'data' => $data,
            'navigation' => array_map(
                fn (string $key): array => [
                    'key' => $key,
                    'label' => self::LABELS[$key],
                ],
                self::SECTIONS,
            ),
            'generatedAt' => now()->toIso8601String(),
        ]);
    }

    /**
     * Stream an audited CSV containing aggregate metrics only.
     * Individual customer, workspace, experiment assignment, and private AI records
     * are deliberately not part of this download contract.
     */
    public function export(
        Request $request,
        PlatformIntelligenceMetrics $metrics,
        string $section,
    ): StreamedResponse {
        abort_unless(in_array($section, self::SECTIONS, true), 404);
        abort_unless(! in_array($section, ['customers', 'privacy'], true), 404);

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($validated['to'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['to'])->endOfDay()
            : CarbonImmutable::now()->endOfDay();
        $from = isset($validated['from'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['from'])->startOfDay()
            : $to->subDays(29)->startOfDay();

        if ($from->diffInDays($to) > 365) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش نمی‌تواند بیشتر از ۳۶۶ روز باشد.',
            ]);
        }

        $data = $this->resolveSectionData($metrics, $section, $from, $to);
        $rows = [
            ['گروه', 'شاخص', 'مقدار', 'یادداشت'],
            ['گزارش', 'بخش', self::LABELS[$section], 'خروجی تجمیعی؛ بدون شناسه یا اطلاعات هویتی'],
            ['گزارش', 'از تاریخ', $from->toDateString(), ''],
            ['گزارش', 'تا تاریخ', $to->toDateString(), ''],
            ['گزارش', 'زمان تولید', now()->toIso8601String(), ''],
            ['گزارش', 'وضعیت داده', ($data['status'] ?? '') === 'available' ? 'داده موجود' : 'داده کافی وجود ندارد', ''],
        ];

        foreach (($data['summary'] ?? []) as $key => $value) {
            if (isset(self::EXPORT_SUMMARY_LABELS[$key]) && is_scalar($value)) {
                $rows[] = ['خلاصه', self::EXPORT_SUMMARY_LABELS[$key], $this->safeCsvCell($value), ''];
            }
        }

        foreach (self::EXPORT_COLLECTIONS as $field => $definition) {
            $items = $data[$field] ?? null;
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $values = [];
                foreach ($definition['columns'] as $column) {
                    $value = $item[$column] ?? null;
                    if (is_scalar($value) || $value === null) {
                        $values[] = $this->safeCsvCell($value);
                    }
                }

                if ($values !== []) {
                    $rows[] = ['جزئیات تجمیعی', $definition['label'], implode(' | ', $values), ''];
                }
            }
        }

        $measurementNote = $data['measurement_note'] ?? null;
        if (is_string($measurementNote) && $measurementNote !== '') {
            $rows[] = ['روش محاسبه', 'یادداشت', $this->safeCsvCell($measurementNote), ''];
        } elseif (is_string($data['message'] ?? null) && $data['message'] !== '') {
            $rows[] = ['روش محاسبه', 'یادداشت', $this->safeCsvCell($data['message']), ''];
        }

        GrowthAuditLog::query()->create([
            'actor_id' => (int) $request->user()->getAuthIdentifier(),
            'action' => 'intelligence.report.exported',
            'subject_type' => 'intelligence_report',
            'subject_id' => null,
            'after' => [
                'section' => $section,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'format' => 'csv',
                'aggregate_only' => true,
            ],
            'created_at' => now(),
        ]);

        $filename = 'lenya-intelligence-'.$section.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(static function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            // UTF-8 BOM makes Persian text readable in common spreadsheet applications.
            fwrite($stream, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($stream, array_map(
                    static fn (mixed $value): string => (string) $value,
                    $row,
                ), ',', '"', '');
            }
            fclose($stream);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (! is_scalar($value)) {
            return '';
        }

        $cell = (string) $value;

        // Defuse spreadsheet formula prefixes in data-backed labels.
        if (preg_match('/\A[\p{Z}\s\p{Cf}]*[=+\-@]/u', $cell) === 1) {
            return "'".$cell;
        }

        return $cell;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveSectionData(
        PlatformIntelligenceMetrics $metrics,
        string $section,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $search = null,
        string $cohort = 'all',
    ): array {
        return match ($section) {
            'overview' => $metrics->overview($from, $to),
            'customers' => $metrics->customers($search, $from, $to, $cohort),
            'behavior', 'trends' => $metrics->behavior($from, $to),
            'products' => $metrics->products($from, $to),
            'growth' => $metrics->growth($from, $to),
            'health' => $metrics->health($from, $to),
            'needs' => $metrics->needs($from, $to),
            'flame' => $metrics->flame($from, $to),
            'opportunities' => $metrics->opportunities($from, $to),
            'personalization' => $metrics->personalization($from, $to),
            'feedback' => $metrics->feedback($from, $to),
            'experiments' => $metrics->experiments($from, $to),
            'privacy' => [
                'status' => 'available',
                'retention_days' => (int) config('intelligence.retention_days', 180),
                'stored_fields' => [
                    'user_id', 'tenant_id', 'workspace_id', 'module', 'feature_key',
                    'event_name', 'source', 'session_fingerprint',
                    'occurred_at', 'schema_version', 'allowlisted_properties',
                ],
                'excluded_fields' => [
                    'passwords', 'tokens', 'payment_details',
                    'private_conversation_content', 'raw_search_text',
                    'full_page_url', 'ip_address', 'raw_session_id',
                ],
                'message' => 'شناسه نشست فقط به‌صورت HMAC ذخیره می‌شود؛ مسیر کامل صفحه و متن آزاد کاربر دریافت نمی‌شود.',
            ],
            'reports' => $metrics->overview($from, $to),
            default => ['status' => 'insufficient_data'],
        };
    }

    public function customer(
        Request $request,
        int $userId,
        PlatformIntelligenceMetrics $metrics,
    ): Response {
        $data = $metrics->customerProfile($userId);

        GrowthAuditLog::query()->create([
            'actor_id' => (int) $request->user()->getAuthIdentifier(),
            'action' => 'intelligence.customer_profile.viewed',
            'subject_type' => 'user',
            'subject_id' => $userId,
            'after' => [
                'surface' => 'customer_360',
                'tenant_count' => $data['summary']['tenants'],
                'workspace_count' => $data['summary']['workspaces'],
            ],
            'created_at' => now(),
        ]);

        return Inertia::render('admin/intelligence/customer', [
            'data' => $data,
            'generatedAt' => now()->toIso8601String(),
        ]);
    }
}
