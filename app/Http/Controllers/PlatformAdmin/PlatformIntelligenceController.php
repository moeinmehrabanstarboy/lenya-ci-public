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

        $data = match ($section) {
            'overview' => $metrics->overview($from, $to),
            'customers' => $metrics->customers($validated['search'] ?? null),
            'behavior', 'trends' => $metrics->behavior($from, $to),
            'products' => $metrics->products($from, $to),
            'growth' => $metrics->growth($from, $to),
            'health' => [
                'status' => 'insufficient_data',
                'message' => 'برای امتیاز سلامت قابل‌اتکا، رویدادهای استفاده از قابلیت، تکمیل گردش‌کار، پشتیبانی و رضایت باید به‌صورت ساختاریافته ثبت شوند. بازدید صفحه به‌تنهایی مبنای امتیاز سلامت نیست.',
            ],
            'needs' => [
                'status' => 'insufficient_data',
                'message' => 'داده ساختاریافته کافی از جست‌وجوهای بدون نتیجه، درخواست‌های پشتیبانی و نیازهای اعلام‌شده به این موتور متصل نشده است.',
            ],
            'flame' => $metrics->flame($from, $to),
            'opportunities' => [
                'status' => 'insufficient_data',
                'message' => 'فرصت‌های فروش پس از اتصال سیگنال‌های معتبر رفتار، وضعیت اشتراک و استفاده از قابلیت‌ها امتیازدهی خواهند شد.',
            ],
            'personalization' => [
                'status' => 'insufficient_data',
                'message' => 'پیشنهاد شخصی‌سازی تا زمان وجود رویدادهای معتبر نیاز و استفاده، فعال نشده است.',
            ],
            'feedback' => [
                'status' => 'insufficient_data',
                'message' => 'منبع نظرسنجی و بازخورد ساختاریافته هنوز به این موتور متصل نشده است.',
            ],
            'experiments' => [
                'status' => 'insufficient_data',
                'message' => 'آزمایش‌های Growth موجود مستقل هستند؛ اتصال تخصیص آزمایش و نتیجه آن به رویدادهای محصول در مرحله بعد انجام می‌شود.',
            ],
            'privacy' => [
                'status' => 'available',
                'retention_days' => (int) config('intelligence.retention_days', 180),
                'stored_fields' => [
                    'user_id', 'tenant_id', 'workspace_id', 'module',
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

        return Inertia::render('admin/intelligence/index', [
            'section' => $section,
            'sectionLabel' => self::LABELS[$section],
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'search' => $validated['search'] ?? '',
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
            'request_id' => $request->headers->get('X-Request-ID'),
            'created_at' => now(),
        ]);

        return Inertia::render('admin/intelligence/customer', [
            'data' => $data,
            'generatedAt' => now()->toIso8601String(),
        ]);
    }


}
