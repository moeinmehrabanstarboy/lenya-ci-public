<?php

namespace App\Http\Controllers;

use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\LenyaClub\LenyaClubFlameLabQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LenyaClubFlameLabController extends Controller
{
    private const IDEAS = [
        [
            'key' => 'customer-experience',
            'title' => 'تجربه بهتر مشتری',
            'description' => 'یک نقطه تماس کوچک را انتخاب کن که می‌تواند خرید را برای مشتری ساده‌تر کند.',
            'prompt' => 'برای یک کسب‌وکار کوچک، سه تغییر کم‌هزینه و عملی پیشنهاد بده که تجربه مشتری را بهتر کند. برای هرکدام اثر مورد انتظار، مراحل اجرا و یک معیار سنجش بنویس.',
        ],
        [
            'key' => 'product-story',
            'title' => 'داستان محصول',
            'description' => 'ارزش اصلی یکی از محصولاتت را از نگاه مشتری بازنویسی کن.',
            'prompt' => 'کمکم کن برای یکی از محصولاتم یک معرفی کوتاه و قانع‌کننده بنویسم. ابتدا پرسش‌های ضروری درباره مخاطب، ویژگی واقعی و مزیت قابل اثبات محصول را بپرس؛ ادعای ساختگی نساز.',
        ],
        [
            'key' => 'weekly-growth',
            'title' => 'رشد این هفته',
            'description' => 'یک آزمایش کوچک و قابل اندازه‌گیری برای هفت روز آینده طراحی کن.',
            'prompt' => 'یک آزمایش رشد هفت‌روزه برای یک کسب‌وکار کوچک پیشنهاد بده. هدف، فرضیه، اقدام روزانه، هزینه تقریبی، معیار موفقیت و شرط توقف را مشخص کن.',
        ],
        [
            'key' => 'simplify-work',
            'title' => 'ساده‌سازی کارها',
            'description' => 'یک کار تکراری روزانه را پیدا کن و راه ساده‌تری برای آن بساز.',
            'prompt' => 'برای شناسایی و ساده‌سازی کارهای تکراری یک کسب‌وکار، یک روش کوتاه مرحله‌ای بده. قبل از پیشنهاد ابزار، محدودیت زمان و بودجه را در نظر بگیر.',
        ],
    ];

    private const PROMPTS = [
        [
            'key' => 'marketing-copy',
            'title' => 'متن تبلیغاتی',
            'description' => 'یک متن روشن و متناسب با مخاطب بنویس.',
            'prompt' => 'برای کمپین تبلیغاتی من چند نسخه متن کوتاه بساز. قبل از نوشتن، محصول، مخاطب، کانال انتشار و پیشنهاد واقعی را بپرس. از وعده اغراق‌آمیز استفاده نکن.',
        ],
        [
            'key' => 'brand-name',
            'title' => 'ایده نام برند',
            'description' => 'نام‌های قابل تلفظ با دلیل انتخاب.',
            'prompt' => 'برای کسب‌وکارم نام برند پیشنهاد بده. ابتدا حوزه، مخاطب، زبان و حال‌وهوای موردنظر را بپرس و برای هر نام دلیل انتخاب و نکته بررسی علامت تجاری را بنویس.',
        ],
        [
            'key' => 'product-description',
            'title' => 'معرفی محصول',
            'description' => 'ویژگی‌ها را به مزیت‌های قابل فهم تبدیل کن.',
            'prompt' => 'یک معرفی محصول برای صفحه فروش آماده کن. اطلاعات واقعی محصول را از من بگیر و متن را در نسخه کوتاه، کامل و فهرست ویژگی‌ها تنظیم کن.',
        ],
        [
            'key' => 'business-analysis',
            'title' => 'تحلیل سناریو',
            'description' => 'یک تصمیم فرضی را از چند زاویه بررسی کن.',
            'prompt' => 'یک مسئله کسب‌وکار را که برایت توضیح می‌دهم با روش مسئله، فرض‌ها، گزینه‌ها، ریسک‌ها و اقدام بعدی تحلیل کن. واقعیت را از حدس جدا نگه دار.',
        ],
    ];

    public function __invoke(Request $request, LenyaClubExperienceService $experience, LenyaClubFlameLabQuota $quota): Response
    {
        $ideas = self::IDEAS;
        $dayIndex = now(config('platform_missions.timezone', 'UTC'))->dayOfYear % count($ideas);

        abort_unless($experience->isEnabled() && $experience->settingBool('flame_lab_enabled', true), 404);

        return Inertia::render('club/flame/index', [
            'dailySuggestion' => $ideas[$dayIndex],
            'prompts' => self::PROMPTS,
            'quota' => $quota->snapshot($request->user()),
        ]);
    }

    public function reserve(
        Request $request,
        LenyaClubExperienceService $experience,
        LenyaClubFlameLabQuota $quota,
    ): JsonResponse {
        abort_unless($experience->isEnabled() && $experience->settingBool('flame_lab_enabled', true), 404);

        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
        ]);

        $result = $quota->reserve($request->user(), $data['request_key']);

        return response()->json($result, $result['allowed'] ? 200 : 429);
    }
}
