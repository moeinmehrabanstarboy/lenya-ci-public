<?php

namespace App\Support\Workspaces;

use Illuminate\Validation\ValidationException;

final class OrganizationBusinessType
{
    /** @var list<string> */
    private const CANONICAL = [
        'retail',
        'restaurant',
        'cafe',
        'gaming_center',
        'hotel',
        'guest_house',
        'rental_goods',
        'auto_service', 'sports_facility', 'medical_practice', 'beauty_clinic', 'insurance_agency', 'distribution',
        'property_agency', 'hair_salon', 'car_wash', 'after_sales', 'confectionery', 'supermarket', 'iron',
        'tile_ceramic', 'glass', 'paint_tools', 'building_materials', 'clothing', 'bags_shoes', 'eyewear',
        'textile_trade', 'cosmetics', 'auto_parts', 'tire', 'battery', 'computer_mobile', 'home_appliances',
        'electronics', 'watch', 'gold_jewelry', 'currency_exchange', 'other_services', 'stationery', 'bedding', 'carpet', 'protein_foods', 'safety_equipment', 'haberdashery', 'medical_supplies', 'trading_company', 'print_copy_center', 'heating_cooling', 'produce_market', 'catering',
        'china_crystal', 'kitchenware', 'baby_goods', 'sporting_goods', 'handicrafts', 'disposable_goods', 'animal_feed', 'butcher',
    ];

    /** @var array<string, string> */
    private const LEGACY_ALIASES = [
        'gaming' => 'gaming_center',
        'game_net' => 'gaming_center',
        'game-net' => 'gaming_center',
        'گیم نت' => 'gaming_center',
        'گیم‌نت' => 'gaming_center',
        'hospitality' => 'hotel',
        'accommodation' => 'hotel',
        'lodging' => 'hotel',
        'resort' => 'hotel',
        'hotel_guesthouse' => 'hotel',
        'guesthouse' => 'guest_house',
        'هتل' => 'hotel',
        'اقامتگاه' => 'guest_house',
        'هتل و اقامتگاه' => 'hotel',
        'فروشگاه' => 'retail',
        'خرده‌فروشی' => 'retail',
        'رستوران' => 'restaurant',
        'کافه' => 'cafe',
        'rental' => 'rental_goods',
        'اجاره کالا' => 'rental_goods',
        'اجاره‌کالا' => 'rental_goods',
    ];

    /**
     * Values accepted from existing integrations and older records.
     *
     * @return list<string>
     */
    public static function acceptedValues(): array
    {
        return array_values(array_unique([
            ...self::CANONICAL,
            ...array_keys(self::LEGACY_ALIASES),
        ]));
    }

    /**
     * Return the canonical key while keeping old persisted values readable.
     */
    public static function normalize(string $value): string
    {
        $normalized = mb_strtolower(trim($value), 'UTF-8');
        $canonical = self::LEGACY_ALIASES[$normalized] ?? $normalized;

        if (! in_array($canonical, self::CANONICAL, true)) {
            throw ValidationException::withMessages([
                'business_type' => 'نوع کسب‌وکار انتخاب‌شده پشتیبانی نمی‌شود.',
            ]);
        }

        return $canonical;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'retail' => 'فروشگاه',
            'restaurant' => 'رستوران',
            'cafe' => 'کافه',
            'gaming_center' => 'گیم‌نت',
            'hotel' => 'هتل',
            'guest_house' => 'اقامتگاه',
            'rental_goods' => 'اجاره کالا',
            'auto_service' => 'خدمات خودرو',
            'sports_facility' => 'مجموعه ورزشی',
            'medical_practice' => 'مطب و مدیریت نوبت',
            'beauty_clinic' => 'کلینیک زیبایی',
            'insurance_agency' => 'نمایندگی بیمه',
            'distribution' => 'پخش و توزیع',
            'property_agency' => 'مشاور املاک',
            'hair_salon' => 'آرایشگاه',
            'car_wash' => 'کارواش',
            'after_sales' => 'خدمات پس از فروش',
            'confectionery' => 'قنادی و خشکبار',
            'supermarket' => 'سوپرمارکت',
            'iron' => 'آهن‌فروشی',
            'tile_ceramic' => 'کاشی و سرامیک',
            'glass' => 'شیشه‌فروشی',
            'paint_tools' => 'رنگ و ابزار',
            'building_materials' => 'مصالح ساختمانی',
            'clothing' => 'پوشاک',
            'bags_shoes' => 'کیف و کفش',
            'eyewear' => 'عینک',
            'textile_trade' => 'بازرگانی پارچه',
            'cosmetics' => 'لوازم آرایشی و بهداشتی',
            'auto_parts' => 'لوازم یدکی',
            'tire' => 'فروش لاستیک',
            'battery' => 'باطری‌فروشی',
            'computer_mobile' => 'کامپیوتر و موبایل',
            'home_appliances' => 'لوازم خانگی',
            'electronics' => 'الکترونیک',
            'watch' => 'فروش ساعت',
            'gold_jewelry' => 'طلا و جواهر',
            'currency_exchange' => 'دفتر خدمات ارزی',
            'other_services' => 'سایر مشاغل خدماتی',
            'stationery' => 'لوازم‌التحریر و کمک‌آموزشی',
            'bedding' => 'کالای خواب',
            'carpet' => 'فرش و موکت',
            'protein_foods' => 'فرآورده‌های پروتئینی',
            'safety_equipment' => 'لوازم ایمنی و آتش‌نشانی',
            'haberdashery' => 'خرازی',
            'medical_supplies' => 'لوازم پزشکی و آزمایشگاهی',
            'trading_company' => 'شرکت بازرگانی',
            'print_copy_center' => 'چاپ و فتوکپی',
            'heating_cooling' => 'گرمایش و سرمایش',
            'produce_market' => 'میوه و تره‌بار',
            'catering' => 'تهیه غذا و خدمات پذیرایی',
            'china_crystal' => 'چینی و بلور',
            'kitchenware' => 'لوازم آشپزخانه',
            'baby_goods' => 'کالا و ملزومات کودک',
            'sporting_goods' => 'لوازم ورزشی',
            'handicrafts' => 'صنایع دستی',
            'disposable_goods' => 'ظروف و ملزومات یک‌بارمصرف',
            'animal_feed' => 'خوراک دام و طیور',
            'butcher' => 'قصابی و خرده‌فروشی گوشت',
        ];
    }
}
