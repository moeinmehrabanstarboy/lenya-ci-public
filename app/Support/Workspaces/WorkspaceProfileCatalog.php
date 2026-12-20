<?php

namespace App\Support\Workspaces;

use Illuminate\Validation\ValidationException;

final class WorkspaceProfileCatalog
{
    private const PROFILES = [
        'commercial.retail' => [
            'id' => 'commercial.retail',
            'family' => 'commercial',
            'name' => 'فروشگاه و خرده‌فروشی',
            'name_en' => 'Retail',
            'icon' => 'store',
            'description' => 'مدیریت فروش، موجودی و عملیات فروشگاه.',
            'primary_module' => 'store',
            'modules' => ['store', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/store',
            'business_type' => 'retail',
        ],
        'commercial.restaurant' => [
            'id' => 'commercial.restaurant',
            'family' => 'commercial',
            'name' => 'رستوران',
            'name_en' => 'Restaurant',
            'icon' => 'utensils',
            'description' => 'مدیریت سفارش‌ها، خدمات، شعب و امور مالی رستوران.',
            'primary_module' => 'restaurant',
            'modules' => ['restaurant', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/restaurant',
            'business_type' => 'restaurant',
        ],
        'commercial.cafe' => [
            'id' => 'commercial.cafe',
            'family' => 'commercial',
            'name' => 'کافه',
            'name_en' => 'Cafe',
            'icon' => 'coffee',
            'description' => 'مدیریت سفارش‌ها، خدمات و عملیات کافه.',
            'primary_module' => 'restaurant',
            'modules' => ['restaurant', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/restaurant',
            'business_type' => 'cafe',
        ],
        'commercial.gaming_center' => [
            'id' => 'commercial.gaming_center',
            'family' => 'commercial',
            'name' => 'گیم‌نت و مرکز بازی',
            'name_en' => 'Gaming Center',
            'icon' => 'gamepad-2',
            'description' => 'مدیریت ایستگاه‌ها، جلسات، خدمات و شعب.',
            'primary_module' => 'gaming',
            'modules' => ['gaming', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/gaming',
            'business_type' => 'gaming_center',
        ],
        'commercial.hotel' => [
            'id' => 'commercial.hotel',
            'family' => 'commercial',
            'name' => 'هتل',
            'name_en' => 'Hotel',
            'icon' => 'hotel',
            'description' => 'مدیریت اقامت، پذیرش، خدمات و شعب هتل.',
            'primary_module' => 'hospitality',
            'modules' => ['hospitality', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/hospitality',
            'business_type' => 'hotel',
        ],
        'commercial.guest_house' => [
            'id' => 'commercial.guest_house',
            'family' => 'commercial',
            'name' => 'اقامتگاه و مهمان‌پذیر',
            'name_en' => 'Guest House',
            'icon' => 'bed-double',
            'description' => 'مدیریت رزرو، اقامت و خدمات مجموعه.',
            'primary_module' => 'hospitality',
            'modules' => ['hospitality', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/hospitality',
            'business_type' => 'guest_house',
        ],
        'commercial.rental_goods' => [
            'id' => 'commercial.rental_goods',
            'family' => 'commercial',
            'name' => 'اجاره کالا',
            'name_en' => 'Rental Goods',
            'icon' => 'package',
            'description' => 'مدیریت دارایی‌های اجاره‌ای، رزرو، قرارداد، تحویل و بازگشت کالا.',
            'primary_module' => 'rental',
            'modules' => ['rental', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/rental',
            'business_type' => 'rental_goods',
        ],
        'commercial.auto_service' => [
            'id' => 'commercial.auto_service',
            'family' => 'commercial',
            'name' => 'مرکز خدمات خودرو',
            'name_en' => 'Auto Service',
            'icon' => 'wrench',
            'description' => 'پذیرش خودرو، سفارش سرویس، برآورد، تأیید و تحویل.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'auto_service',
            'workflow_domain' => 'auto_service',
        ],
        'commercial.sports_facility' => [
            'id' => 'commercial.sports_facility',
            'family' => 'commercial',
            'name' => 'مجموعه ورزشی',
            'name_en' => 'Sports Facility',
            'icon' => 'dumbbell',
            'description' => 'عضویت، رزرو کلاس و امکانات، حضور و تمدید.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'sports_facility',
            'workflow_domain' => 'sports_facility',
        ],
        'commercial.medical_practice' => [
            'id' => 'commercial.medical_practice',
            'family' => 'commercial',
            'name' => 'مدیریت اداری مطب',
            'name_en' => 'Medical Practice',
            'icon' => 'calendar-check',
            'description' => 'نوبت‌دهی و مدیریت اداری مطب با حداقل‌سازی داده حساس.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'medical_practice',
            'workflow_domain' => 'medical_practice',
        ],
        'commercial.beauty_clinic' => [
            'id' => 'commercial.beauty_clinic',
            'family' => 'commercial',
            'name' => 'کلینیک زیبایی',
            'name_en' => 'Beauty Clinic',
            'icon' => 'sparkles',
            'description' => 'رزرو خدمات، بسته‌ها، کارکنان و منابع.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'beauty_clinic',
            'workflow_domain' => 'beauty_clinic',
        ],
        'commercial.insurance_agency' => [
            'id' => 'commercial.insurance_agency',
            'family' => 'commercial',
            'name' => 'دفتر نمایندگی بیمه',
            'name_en' => 'Insurance Agency',
            'icon' => 'shield-check',
            'description' => 'سرنخ‌ها، پیشنهادها، بیمه‌نامه‌ها و پیگیری تمدید.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'insurance_agency',
            'workflow_domain' => 'insurance_agency',
        ],
        'commercial.distribution' => [
            'id' => 'commercial.distribution',
            'family' => 'commercial',
            'name' => 'شرکت پخش و توزیع',
            'name_en' => 'Distribution',
            'icon' => 'truck',
            'description' => 'برنامه مسیر، سری ارسال، تحویل جزئی و برگشت.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'distribution',
            'workflow_domain' => 'distribution',
        ],
        'commercial.property_agency' => [
            'id' => 'commercial.property_agency',
            'family' => 'commercial',
            'name' => 'مشاور املاک',
            'name_en' => 'Real Estate Agency',
            'icon' => 'house',
            'description' => 'فایل ملک، بازدید، مذاکره و پیگیری مشتری.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'property_agency',
            'workflow_domain' => 'property_agency',
        ],
        'commercial.hair_salon' => [
            'id' => 'commercial.hair_salon',
            'family' => 'commercial',
            'name' => 'آرایشگاه و سالن خدمات',
            'name_en' => 'Hair Salon',
            'icon' => 'scissors',
            'description' => 'رزرو خدمت، کارکنان و برنامه‌ریزی منابع.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'hair_salon',
            'workflow_domain' => 'hair_salon',
        ],
        'commercial.car_wash' => [
            'id' => 'commercial.car_wash',
            'family' => 'commercial',
            'name' => 'کارواش',
            'name_en' => 'Car Wash',
            'icon' => 'car-front',
            'description' => 'صف سرویس، جایگاه و تکمیل سفارش.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'car_wash',
            'workflow_domain' => 'car_wash',
        ],
        'commercial.after_sales' => [
            'id' => 'commercial.after_sales',
            'family' => 'commercial',
            'name' => 'خدمات پس از فروش',
            'name_en' => 'After-sales Service',
            'icon' => 'headset',
            'description' => 'درخواست خدمات، گارانتی، قطعه و بستن پرونده.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'inventory', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'after_sales',
            'workflow_domain' => 'after_sales',
        ],
        'commercial.confectionery' => [
            'id' => 'commercial.confectionery',
            'family' => 'commercial',
            'name' => 'قنادی، آجیل و خشکبار',
            'name_en' => 'Confectionery & Nuts',
            'icon' => 'cake-slice',
            'description' => 'فروش، موجودی و قیمت‌گذاری کالاهای قنادی و خشکبار.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'confectionery',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.supermarket' => [
            'id' => 'commercial.supermarket',
            'family' => 'commercial',
            'name' => 'سوپرمارکت',
            'name_en' => 'Supermarket',
            'icon' => 'shopping-basket',
            'description' => 'فروش سریع، کالا، بارکد و کنترل موجودی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'supermarket',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.iron' => [
            'id' => 'commercial.iron',
            'family' => 'commercial',
            'name' => 'آهن‌فروشی',
            'name_en' => 'Iron Merchant',
            'icon' => 'hammer',
            'description' => 'فروش آهن‌آلات با واحد و وزن و مدیریت انبار.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'iron',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.tile_ceramic' => [
            'id' => 'commercial.tile_ceramic',
            'family' => 'commercial',
            'name' => 'کاشی و سرامیک',
            'name_en' => 'Tile & Ceramic',
            'icon' => 'blocks',
            'description' => 'فروش کالاهای متراژی، سری ساخت و انبار.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'tile_ceramic',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.glass' => [
            'id' => 'commercial.glass',
            'family' => 'commercial',
            'name' => 'شیشه‌فروشی',
            'name_en' => 'Glass Merchant',
            'icon' => 'panels-top-left',
            'description' => 'فروش شیشه، سفارش مشتری و موجودی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'glass',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.paint_tools' => [
            'id' => 'commercial.paint_tools',
            'family' => 'commercial',
            'name' => 'رنگ و ابزارفروشی',
            'name_en' => 'Paint & Tools',
            'icon' => 'paint-roller',
            'description' => 'فروش اقلام رنگ و ابزار با موجودی و قیمت‌های متنوع.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'paint_tools',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.building_materials' => [
            'id' => 'commercial.building_materials',
            'family' => 'commercial',
            'name' => 'مصالح و لوازم ساختمانی',
            'name_en' => 'Building Materials',
            'icon' => 'brick-wall',
            'description' => 'فروش مصالح، واحدهای سنجش و کنترل انبار.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'building_materials',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.clothing' => [
            'id' => 'commercial.clothing',
            'family' => 'commercial',
            'name' => 'پوشاک',
            'name_en' => 'Apparel',
            'icon' => 'shirt',
            'description' => 'فروش پوشاک با تنوع کالا، ویژگی و موجودی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'clothing',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.bags_shoes' => [
            'id' => 'commercial.bags_shoes',
            'family' => 'commercial',
            'name' => 'کیف و کفش',
            'name_en' => 'Bags & Shoes',
            'icon' => 'footprints',
            'description' => 'فروش و مدیریت تنوع مدل، سایز و رنگ.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'bags_shoes',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.eyewear' => [
            'id' => 'commercial.eyewear',
            'family' => 'commercial',
            'name' => 'عینک‌فروشی',
            'name_en' => 'Eyewear',
            'icon' => 'glasses',
            'description' => 'فروش فریم و محصولات جانبی و مدیریت موجودی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'eyewear',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.textile_trade' => [
            'id' => 'commercial.textile_trade',
            'family' => 'commercial',
            'name' => 'بازرگانی پارچه',
            'name_en' => 'Textile Trade',
            'icon' => 'scroll-text',
            'description' => 'فروش پارچه با واحدهای طولی و مدیریت انبار.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'textile_trade',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.cosmetics' => [
            'id' => 'commercial.cosmetics',
            'family' => 'commercial',
            'name' => 'لوازم آرایشی و بهداشتی',
            'name_en' => 'Cosmetics & Personal Care',
            'icon' => 'spray-can',
            'description' => 'فروش، سری ساخت، تاریخ مصرف و موجودی محصولات.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'cosmetics',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.auto_parts' => [
            'id' => 'commercial.auto_parts',
            'family' => 'commercial',
            'name' => 'لوازم یدکی خودرو',
            'name_en' => 'Auto Parts',
            'icon' => 'settings-2',
            'description' => 'کاتالوگ قطعات، شماره فنی، سازگاری و موجودی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'auto_parts',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.tire' => [
            'id' => 'commercial.tire',
            'family' => 'commercial',
            'name' => 'فروش لاستیک',
            'name_en' => 'Tire Sales',
            'icon' => 'circle',
            'description' => 'موجودی و فروش لاستیک با مشخصات فنی و سری کالا.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'tire',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.battery' => [
            'id' => 'commercial.battery',
            'family' => 'commercial',
            'name' => 'باطری‌فروشی',
            'name_en' => 'Battery Sales',
            'icon' => 'battery-full',
            'description' => 'موجودی، فروش و ثبت سریال محصولات.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'battery',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.computer_mobile' => [
            'id' => 'commercial.computer_mobile',
            'family' => 'commercial',
            'name' => 'کامپیوتر، موبایل و ماشین‌های اداری',
            'name_en' => 'Computer & Mobile',
            'icon' => 'laptop',
            'description' => 'فروش کالاهای دیجیتال با سریال و گارانتی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'computer_mobile',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.home_appliances' => [
            'id' => 'commercial.home_appliances',
            'family' => 'commercial',
            'name' => 'لوازم خانگی',
            'name_en' => 'Home Appliances',
            'icon' => 'refrigerator',
            'description' => 'فروش لوازم خانگی، سریال، گارانتی و خدمات.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'home_appliances',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.electronics' => [
            'id' => 'commercial.electronics',
            'family' => 'commercial',
            'name' => 'فروشگاه الکترونیک',
            'name_en' => 'Electronics',
            'icon' => 'circuit-board',
            'description' => 'فروش قطعات و کالاهای الکترونیک با سریال و موجودی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'electronics',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.watch' => [
            'id' => 'commercial.watch',
            'family' => 'commercial',
            'name' => 'فروشندگان ساعت',
            'name_en' => 'Watch Retail',
            'icon' => 'watch',
            'description' => 'فروش ساعت و لوازم جانبی با سریال و موجودی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'watch',
            'workflow_domain' => 'retail_trade',
        ],
        'commercial.gold_jewelry' => [
            'id' => 'commercial.gold_jewelry',
            'family' => 'commercial',
            'name' => 'طلا و جواهرفروشی',
            'name_en' => 'Jewelry Retail',
            'icon' => 'gem',
            'description' => 'ثبت کالا، وزن و واحدهای سنجش و فروش با کنترل دسترسی مالی.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'store', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'gold_jewelry',
            'workflow_domain' => 'retail_trade',
        ],
        'industrial.bakery_grains' => [
            'id' => 'industrial.bakery_grains',
            'family' => 'industrial',
            'name' => 'نان و فرآورده‌های غلات',
            'name_en' => 'Bakery & Grains',
            'icon' => 'wheat',
            'description' => 'برنامه‌ریزی بچ تولید، مقدار واقعی، ضایعات و تاریخ مصرف.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'store', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'bakery_grains',
            'workflow_domain' => 'bakery_grains',
        ],
        'industrial.recycling' => [
            'id' => 'industrial.recycling',
            'family' => 'industrial',
            'name' => 'بازیافت و ضایعات',
            'name_en' => 'Recycling',
            'icon' => 'recycle',
            'description' => 'دریافت محموله، وزن، درجه‌بندی، نرخ و تسویه.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'operations', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'recycling',
            'workflow_domain' => 'recycling',
        ],
        'industrial.wood_mdf' => [
            'id' => 'industrial.wood_mdf',
            'family' => 'industrial',
            'name' => 'چوب و MDF',
            'name_en' => 'Wood & MDF',
            'icon' => 'layers',
            'description' => 'اندازه‌گیری سفارش، برنامه مواد، ورق و برآورد پرت.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'store', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'wood_mdf',
            'workflow_domain' => 'wood_mdf',
        ],
        'industrial.stone_processing' => [
            'id' => 'industrial.stone_processing',
            'family' => 'industrial',
            'name' => 'سنگ‌بری و سنگ‌فروشی',
            'name_en' => 'Stone Processing',
            'icon' => 'mountain',
            'description' => 'سفارش سنگ، مشخصات، برش‌سپاری و موجودی از مسیرهای تأییدشده.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'stone_processing',
            'workflow_domain' => 'stone_processing',
        ],
        'commercial.currency_exchange' => [
            'id' => 'commercial.currency_exchange',
            'family' => 'commercial',
            'name' => 'دفتر خدمات ارزی',
            'name_en' => 'Currency Exchange Services',
            'icon' => 'coins',
            'description' => 'ثبت و پیگیری اداری درخواست‌های خدمات ارزی در چارچوب مجوزهای معتبر.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'currency_exchange',
            'workflow_domain' => 'currency_exchange',
        ],
        'commercial.other_services' => [
            'id' => 'commercial.other_services',
            'family' => 'commercial',
            'name' => 'سایر مشاغل خدماتی',
            'name_en' => 'Other Service Businesses',
            'icon' => 'briefcase-business',
            'description' => 'قالب عمومی مدیریت درخواست‌ها و پرونده‌های خدماتی قابل‌توسعه.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'business_type' => 'other_services',
            'workflow_domain' => 'general_service',
        ],
        'industrial.other_manufacturing' => [
            'id' => 'industrial.other_manufacturing',
            'family' => 'industrial',
            'name' => 'سایر واحدهای تولیدی',
            'name_en' => 'Other Manufacturing',
            'icon' => 'factory',
            'description' => 'قالب عمومی ثبت سفارش تولید، مقدار واقعی، ضایعات و کنترل کیفیت.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'other_manufacturing',
            'workflow_domain' => 'general_manufacturing',
        ],
        'commercial.legacy' => [
            'id' => 'commercial.legacy',
            'family' => 'commercial',
            'name' => 'سایر فعالیت‌های تجاری',
            'name_en' => 'Other Commercial',
            'icon' => 'building-2',
            'description' => 'پروفایل سازگار برای سوابق تجاری قدیمی و فعالیت‌های عمومی.',
            'primary_module' => 'operations',
            'modules' => ['operations', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/operations',
            'business_type' => null,
        ],
        'industrial.factory' => [
            'id' => 'industrial.factory',
            'family' => 'industrial',
            'name' => 'کارخانه',
            'name_en' => 'Factory',
            'icon' => 'factory',
            'description' => 'مدیریت تولید، مواد اولیه، انبار و فرایندهای کارخانه.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'factory',
            'workflow_domain' => 'general_manufacturing',
        ],
        'industrial.workshop' => [
            'id' => 'industrial.workshop',
            'family' => 'industrial',
            'name' => 'کارگاه تولیدی',
            'name_en' => 'Workshop',
            'icon' => 'factory',
            'description' => 'مدیریت سفارش ساخت، منابع و فعالیت کارگاه.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'workshop',
            'workflow_domain' => 'general_manufacturing',
        ],
        'industrial.production_unit' => [
            'id' => 'industrial.production_unit',
            'family' => 'industrial',
            'name' => 'واحد تولید',
            'name_en' => 'Production Unit',
            'icon' => 'factory',
            'description' => 'مدیریت ظرفیت و مراحل تولید.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'production_unit',
            'workflow_domain' => 'general_manufacturing',
        ],
        'industrial.assembly_unit' => [
            'id' => 'industrial.assembly_unit',
            'family' => 'industrial',
            'name' => 'واحد مونتاژ',
            'name_en' => 'Assembly Unit',
            'icon' => 'factory',
            'description' => 'مدیریت فرایند مونتاژ، مواد و خروجی تولید.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'manufacturing', 'inventory', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'industry_type' => 'assembly_unit',
            'workflow_domain' => 'general_manufacturing',
        ],
        'contracting.independent' => [
            'id' => 'contracting.independent',
            'family' => 'contracting',
            'name' => 'پیمانکار مستقل',
            'name_en' => 'Independent Contractor',
            'icon' => 'folder-kanban',
            'description' => 'مدیریت پروژه‌ها، قراردادها و هزینه‌های پیمانکار.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'projects', 'project_accounting', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'contracting_type' => 'independent',
            'workflow_domain' => 'contracting_projects',
        ],
        'contracting.company' => [
            'id' => 'contracting.company',
            'family' => 'contracting',
            'name' => 'شرکت پیمانکاری',
            'name_en' => 'Contracting Company',
            'icon' => 'folder-kanban',
            'description' => 'مدیریت قراردادها، پروژه‌ها، ارزیابی و صورت‌وضعیت‌ها.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'projects', 'project_accounting', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'contracting_type' => 'company',
            'workflow_domain' => 'contracting_projects',
        ],
        'contracting.project_team' => [
            'id' => 'contracting.project_team',
            'family' => 'contracting',
            'name' => 'مجموعه پروژه‌محور',
            'name_en' => 'Project-based Organization',
            'icon' => 'folder-kanban',
            'description' => 'مدیریت تیم‌ها، برنامه‌ها و هزینه‌های پروژه.',
            'primary_module' => 'industry_workflows',
            'modules' => ['industry_workflows', 'projects', 'project_accounting', 'finance', 'branches', 'members', 'reports'],
            'dashboard_path' => '/workspaces/{workspace}/industry-workflows',
            'contracting_type' => 'project_team',
            'workflow_domain' => 'contracting_projects',
        ],
    ];

    private const FAMILIES = [
        [
            'id' => 'commercial',
            'name' => 'تجاری',
            'name_en' => 'Commercial',
            'description' => 'خرده‌فروشی، غذا، خدمات خودرو، ورزش، مطب، زیبایی، بیمه، توزیع و سایر مشاغل خدماتی و تجاری.',
        ],
        [
            'id' => 'industrial',
            'name' => 'صنعتی',
            'name_en' => 'Industrial',
            'description' => 'کارخانه، کارگاه، نان و غلات، بازیافت، چوب و MDF، سنگ‌بری و سایر واحدهای تولیدی.',
        ],
        [
            'id' => 'contracting',
            'name' => 'پیمانکاری',
            'name_en' => 'Contracting',
            'description' => 'پیمانکار مستقل، شرکت پیمانکاری و مجموعه پروژه‌محور.',
        ],
    ];

    /** Canonical module allow-list shared by plan seeding and platform administration. */
    private const MODULE_LABELS = [
        'operations' => 'عملیات مشترک',
        'store' => 'فروشگاه',
        'restaurant' => 'رستوران و کافه',
        'gaming' => 'گیم‌نت',
        'hospitality' => 'هتل و اقامتگاه',
        'rental' => 'اجاره کالا',
        'industry_workflows' => 'گردش‌کارهای تخصصی مشاغل',
        'manufacturing' => 'تولید و ساخت',
        'inventory' => 'انبار',
        'projects' => 'مدیریت پروژه',
        'project_accounting' => 'حسابداری پروژه',
        'finance' => 'امور مالی',
        'branches' => 'شعب',
        'members' => 'اعضای تیم',
        'reports' => 'گزارش‌ها',
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::PROFILES;
    }

    /** @return list<array{id: string, name: string, name_en: string, description: string}> */
    public static function families(): array
    {
        return self::FAMILIES;
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::PROFILES);
    }

    /**
     * Profiles available for creating a new business Workspace.
     *
     * Legacy compatibility profiles remain resolvable for existing data but
     * must never be selectable for new Workspace creation.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function selectableProfiles(): array
    {
        return array_diff_key(self::PROFILES, [
            'commercial.legacy' => true,
        ]);
    }

    /** @return list<string> */
    public static function selectableIds(): array
    {
        return array_keys(self::selectableProfiles());
    }

    /** @return array<string, mixed>|null */
    public static function find(string $profileId): ?array
    {
        return self::PROFILES[$profileId] ?? null;
    }

    public static function familyOf(?string $profileId): ?string
    {
        if ($profileId === null) {
            return null;
        }

        return self::PROFILES[$profileId]['family'] ?? null;
    }

    public static function profileForBusinessType(?string $businessType): string
    {
        if ($businessType === null || trim($businessType) === '') {
            return 'commercial.legacy';
        }

        try {
            $canonical = OrganizationBusinessType::normalize($businessType);
        } catch (ValidationException) {
            return 'commercial.legacy';
        }

        $profileId = 'commercial.'.$canonical;

        return isset(self::PROFILES[$profileId]) ? $profileId : 'commercial.legacy';
    }

    /** @return list<string> */
    public static function moduleIds(): array
    {
        return array_keys(self::MODULE_LABELS);
    }

    /** @return list<array{key: string, label: string}> */
    public static function moduleOptions(): array
    {
        $options = [];

        foreach (self::MODULE_LABELS as $key => $label) {
            $options[] = [
                'key' => $key,
                'label' => $label,
            ];
        }

        return $options;
    }

    /** @return list<string> */
    public static function industryTypes(): array
    {
        return ['factory', 'workshop', 'production_unit', 'assembly_unit', 'bakery_grains', 'recycling', 'wood_mdf', 'stone_processing', 'other_manufacturing'];
    }

    /** @return list<string> */
    public static function contractingTypes(): array
    {
        return ['independent', 'company', 'project_team'];
    }
}
