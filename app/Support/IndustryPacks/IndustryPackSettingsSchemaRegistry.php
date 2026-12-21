<?php

namespace App\Support\IndustryPacks;

use InvalidArgumentException;

/**
 * Server-owned allow-list for data-only Workspace settings schemas.
 *
 * The registry deliberately contains no executable callbacks or user-supplied
 * validation rules. A manifest can reference only an identifier defined here.
 */
final class IndustryPackSettingsSchemaRegistry
{
    /**
     * Schema definitions use a deliberately small, auditable JSON-schema subset.
     *
     * @var array<string, array{label:string,fields:array<string,array<string,mixed>>}>
     */
    private const SCHEMAS = [
        'workspace.reporting_preferences' => [
            'label' => 'پیش‌فرض‌های گزارش',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
            ],
        ],
        'rental.operations' => [
            'label' => 'تنظیمات عملیاتی اجاره',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'default_booking_duration_days' => [
                    'type' => 'integer',
                    'label' => 'مدت پیش‌فرض رزرو (روز)',
                    'min' => 1,
                    'max' => 90,
                    'default' => 7,
                ],
                'calendar_start_day' => [
                    'type' => 'enum',
                    'label' => 'اولین روز تقویم',
                    'values' => ['saturday', 'sunday', 'monday'],
                    'default' => 'saturday',
                ],
            ],
        ],
        'distribution.operations' => [
            'label' => 'تنظیمات عملیاتی پخش و توزیع',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'allow_partial_delivery' => [
                    'type' => 'boolean',
                    'label' => 'مجاز بودن تحویل جزئی',
                    'default' => true,
                ],
                'require_proof_of_delivery' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع رسید تحویل',
                    'default' => false,
                ],
            ],
        ],
        'food_retail.traceability' => [
            'label' => 'تنظیمات رهگیری و ماندگاری مواد غذایی',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_expiry_date' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت تاریخ انقضا',
                    'default' => false,
                ],
                'minimum_remaining_shelf_life_days' => [
                    'type' => 'integer',
                    'label' => 'حداقل ماندگاری هنگام دریافت (روز)',
                    'min' => 0,
                    'max' => 365,
                    'default' => 0,
                ],
                'require_quality_reference_before_release' => [
                    'type' => 'boolean',
                    'label' => 'الزام مرجع کنترل کیفیت پیش از عرضه',
                    'default' => false,
                ],
            ],
        ],
        'bakery_grains.production' => [
            'label' => 'تنظیمات کنترل تولید نان و غلات',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'maximum_waste_percentage' => [
                    'type' => 'integer',
                    'label' => 'حداکثر درصد مجاز ضایعات نسبت به برنامه',
                    'min' => 0,
                    'max' => 100,
                    'default' => 100,
                ],
            ],
        ],
        'auto_service.operations' => [
            'label' => 'تنظیمات عملیاتی مرکز خدمات خودرو',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_parts_summary_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت خلاصه قطعات پیش از شروع سرویس',
                    'default' => false,
                ],
                'require_promised_date_before_approval' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت تاریخ وعده تحویل پیش از تأیید سفارش',
                    'default' => false,
                ],
                'require_odometer_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت کارکرد خودرو پیش از شروع سرویس',
                    'default' => false,
                ],
            ],
        ],
        'sports_facility.operations' => [
            'label' => 'تنظیمات عملیاتی مجموعه ورزشی',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_instructor_before_confirmation' => [
                    'type' => 'boolean',
                    'label' => 'الزام تعیین مربی پیش از تأیید رزرو',
                    'default' => false,
                ],
                'maximum_booking_duration_minutes' => [
                    'type' => 'integer',
                    'label' => 'حداکثر مدت هر رزرو (دقیقه)',
                    'min' => 1,
                    'max' => 1440,
                    'default' => 1440,
                ],
            ],
        ],
        'beauty_clinic.appointments' => [
            'label' => 'تنظیمات رزرو کلینیک زیبایی',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_room_reference_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام تعیین اتاق پیش از شروع خدمت',
                    'default' => false,
                ],
                'require_commission_policy_reference_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع سیاست کارمزد پیش از شروع خدمت',
                    'default' => false,
                ],
                'maximum_appointment_duration_minutes' => [
                    'type' => 'integer',
                    'label' => 'حداکثر مدت هر نوبت (دقیقه)',
                    'min' => 5,
                    'max' => 600,
                    'default' => 600,
                ],
            ],
        ],
        'wood_mdf.production' => [
            'label' => 'تنظیمات کنترل ضایعات تولید چوب و MDF',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'maximum_waste_percentage' => [
                    'type' => 'integer',
                    'label' => 'حداکثر درصد پرت برآوردی مجاز',
                    'min' => 0,
                    'max' => 100,
                    'default' => 100,
                ],
            ],
        ],
        'recycling.traceability' => [
            'label' => 'تنظیمات رهگیری محموله‌های بازیافت',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_source_reference_before_weighing' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع مبدأ پیش از وزن‌کشی',
                    'default' => false,
                ],
            ],
        ],
        'hair_salon.appointments' => [
            'label' => 'تنظیمات رزرو سالن خدمات',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'maximum_appointment_duration_minutes' => [
                    'type' => 'integer',
                    'label' => 'حداکثر مدت هر نوبت (دقیقه)',
                    'min' => 5,
                    'max' => 600,
                    'default' => 600,
                ],
                'require_staff_schedule_reference_before_confirmation' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع برنامه کاری پیش از تأیید رزرو',
                    'default' => false,
                ],
                'require_service_price_reference_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع قیمت خدمت پیش از شروع',
                    'default' => false,
                ],
            ],
        ],
        'property_agency.pipeline' => [
            'label' => 'تنظیمات گردش فایل املاک',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_visit_schedule_before_negotiation' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت زمان بازدید پیش از مذاکره',
                    'default' => false,
                ],
                'require_listing_reference_before_reservation' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع فایل پیش از رزرو',
                    'default' => false,
                ],
            ],
        ],
        'medical_practice.administrative_appointments' => [
            'label' => 'تنظیمات نوبت‌دهی اداری مطب',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'maximum_appointment_duration_minutes' => [
                    'type' => 'integer',
                    'label' => 'حداکثر مدت نوبت اداری (دقیقه)',
                    'min' => 5,
                    'max' => 480,
                    'default' => 480,
                ],
            ],
        ],
        'car_wash.operations' => [
            'label' => 'تنظیمات عملیاتی کارواش',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_bay_before_assignment' => [
                    'type' => 'boolean',
                    'label' => 'الزام تخصیص جایگاه پیش از تعیین وضعیت',
                    'default' => false,
                ],
                'require_wash_staff_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام تعیین مسئول شست‌وشو پیش از شروع خدمت',
                    'default' => false,
                ],
                'require_service_price_reference_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع قیمت خدمت پیش از شروع',
                    'default' => false,
                ],
            ],
        ],
        'after_sales.operations' => [
            'label' => 'تنظیمات عملیاتی خدمات پس از فروش',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_warranty_reference_before_triage' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع ضمانت پیش از بررسی درخواست',
                    'default' => false,
                ],
                'require_inspection_summary_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت خلاصه بررسی پیش از شروع خدمت',
                    'default' => false,
                ],
                'require_resolution_type_before_ready' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت نوع نتیجه پیش از آماده تحویل',
                    'default' => false,
                ],
            ],
        ],
        'stone_processing.operations' => [
            'label' => 'تنظیمات عملیاتی سفارش سنگ',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_dimensions_before_quotation' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مبنای ابعاد پیش از برآورد',
                    'default' => false,
                ],
                'require_quality_reference_before_ready' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع کنترل کیفیت پیش از آماده تحویل',
                    'default' => false,
                ],
            ],
        ],
        'print_service.operations' => [
            'label' => 'تنظیمات سفارش چاپ و تکثیر',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_file_reference_before_approval' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع فایل پیش از تأیید سفارش',
                    'default' => false,
                ],
                'require_promised_date_before_approval' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت تاریخ وعده تحویل پیش از تأیید سفارش',
                    'default' => false,
                ],
                'require_finishing_type_before_finishing' => [
                    'type' => 'boolean',
                    'label' => 'الزام تعیین نوع تکمیل پیش از مرحله تکمیل',
                    'default' => false,
                ],
            ],
        ],
        'hvac_service.operations' => [
            'label' => 'تنظیمات سفارش خدمات تأسیسات',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_site_location_before_scheduling' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت محل خدمت پیش از برنامه‌ریزی بازدید',
                    'default' => false,
                ],
                'require_equipment_reference_before_inspection' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت شناسه تجهیز پیش از ثبت بازدید',
                    'default' => false,
                ],
                'require_technician_before_service' => [
                    'type' => 'boolean',
                    'label' => 'الزام تعیین مسئول خدمات پیش از شروع کار',
                    'default' => false,
                ],
            ],
        ],
        'catering_service.operations' => [
            'label' => 'تنظیمات سفارش خدمات پذیرایی',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_menu_reference_before_confirmation' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع منو پیش از تأیید سفارش',
                    'default' => false,
                ],
                'require_preparation_reference_before_preparing' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع برنامه آماده‌سازی',
                    'default' => false,
                ],
                'require_food_safety_reference_before_ready' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع کنترل ایمنی غذایی پیش از آماده تحویل',
                    'default' => false,
                ],
            ],
        ],
        'general_manufacturing.production' => [
            'label' => 'تنظیمات کنترل سفارش تولید',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_actual_quantity_before_release' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مقدار واقعی پیش از آزادسازی تولید',
                    'default' => false,
                ],
                'require_quality_reference_before_release' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع کنترل کیفیت پیش از آزادسازی',
                    'default' => false,
                ],
            ],
        ],
        'contracting_projects.workflow' => [
            'label' => 'تنظیمات گردش‌کار پروژه و پیمان',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_due_date_before_approval' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت تاریخ هدف پیش از تأیید پیمان',
                    'default' => false,
                ],
                'require_valuation_reference_before_certification' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع صورت‌وضعیت پیش از تأیید پیشرفت',
                    'default' => false,
                ],
                'require_approval_reference_before_completion' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع تأیید پیش از تکمیل پیمان',
                    'default' => false,
                ],
            ],
        ],
        'insurance_agency.administration' => [
            'label' => 'تنظیمات اداری نمایندگی بیمه',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_policy_reference_before_activation' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت شناسه بیمه‌نامه پیش از فعال‌سازی',
                    'default' => false,
                ],
                'require_documentation_before_claim_submission' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع مستندات پیش از ارسال پرونده خسارت',
                    'default' => false,
                ],
                'require_insurer_decision_before_claim_closure' => [
                    'type' => 'boolean',
                    'label' => 'الزام ثبت مرجع تصمیم بیمه‌گر پیش از بستن پرونده',
                    'default' => false,
                ],
            ],
        ],
        'insurance_agency.policies' => [
            'label' => 'تنظیمات اداری صدور بیمه‌نامه',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
                'require_quote_reference_before_issuance' => [
                    'type' => 'boolean',
                    'label' => 'الزام مرجع پیشنهاد بیمه‌گر پیش از صدور',
                    'default' => false,
                ],
                'require_commission_policy_reference_before_issuance' => [
                    'type' => 'boolean',
                    'label' => 'الزام مرجع قرارداد کارمزد پیش از صدور',
                    'default' => false,
                ],
                'require_installment_plan_reference_before_activation' => [
                    'type' => 'boolean',
                    'label' => 'الزام مرجع برنامه اقساط پیش از فعال‌سازی',
                    'default' => false,
                ],
            ],
        ],
    ];

    public static function has(string $schemaId): bool
    {
        return isset(self::SCHEMAS[$schemaId]);
    }

    /**
     * @return array{label:string,fields:array<string,array<string,mixed>>}
     */
    public static function find(string $schemaId): array
    {
        $schema = self::SCHEMAS[$schemaId] ?? null;

        if (! is_array($schema)) {
            throw new InvalidArgumentException('Industry pack settings schema is not registered.');
        }

        self::assertSafeSchema($schema);

        return $schema;
    }

    /**
     * Return a normalized settings object with all schema defaults.
     *
     * @param  array<string,mixed>  $settings
     * @return array<string,bool|int|string>
     */
    public static function normalize(string $schemaId, array $settings): array
    {
        $schema = self::find($schemaId);
        $fields = $schema['fields'];
        $unknownKeys = array_diff(array_keys($settings), array_keys($fields));

        if ($unknownKeys !== []) {
            throw new InvalidArgumentException('Settings contain keys that are not declared in the selected schema.');
        }

        $normalized = [];

        foreach ($fields as $key => $field) {
            $value = array_key_exists($key, $settings)
                ? $settings[$key]
                : $field['default'];

            if ($field['type'] === 'boolean') {
                if (! is_bool($value)) {
                    throw new InvalidArgumentException("Setting [{$key}] must be a boolean.");
                }
            } elseif ($field['type'] === 'enum') {
                if (! is_string($value) || ! in_array($value, $field['values'], true)) {
                    throw new InvalidArgumentException("Setting [{$key}] must use a registered option.");
                }
            } elseif ($field['type'] === 'integer') {
                if (! is_int($value) || $value < $field['min'] || $value > $field['max']) {
                    throw new InvalidArgumentException("Setting [{$key}] must be an integer within the registered range.");
                }
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * @return array<string,bool|int|string>
     */
    public static function defaults(string $schemaId): array
    {
        return self::normalize($schemaId, []);
    }

    /**
     * @return list<string>
     */
    public static function ids(): array
    {
        return array_keys(self::SCHEMAS);
    }

    /**
     * Validate the registry's declarative contract during manifest loading.
     *
     * @param  array<string,mixed>  $schema
     */
    private static function assertSafeSchema(array $schema): void
    {
        if (array_diff(['label', 'fields'], array_keys($schema)) !== []
            || array_diff(array_keys($schema), ['label', 'fields']) !== []
            || ! is_string($schema['label'])
            || trim($schema['label']) === ''
            || ! is_array($schema['fields'])
            || $schema['fields'] === []) {
            throw new InvalidArgumentException('Industry pack settings schema definition is malformed.');
        }

        foreach ($schema['fields'] as $key => $field) {
            if (! is_string($key)
                || preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $key) !== 1
                || ! is_array($field)
                || ! is_string($field['label'] ?? null)
                || trim($field['label']) === '') {
                throw new InvalidArgumentException('Industry pack settings field definition is malformed.');
            }

            $type = $field['type'] ?? null;

            if ($type === 'boolean') {
                if (array_diff(array_keys($field), ['type', 'label', 'default']) !== []
                    || ! is_bool($field['default'] ?? null)) {
                    throw new InvalidArgumentException('Boolean settings require only a boolean default.');
                }

                continue;
            }

            if ($type === 'enum') {
                $values = $field['values'] ?? null;

                if (array_diff(array_keys($field), ['type', 'label', 'values', 'default']) !== []
                    || ! is_array($values)
                    || ! array_is_list($values)
                    || $values === []
                    || count($values) !== count(array_unique($values))
                    || ! is_string($field['default'] ?? null)
                    || ! in_array($field['default'], $values, true)) {
                    throw new InvalidArgumentException('Enum settings require unique options and a valid default.');
                }

                foreach ($values as $value) {
                    if (! is_string($value) || $value === '') {
                        throw new InvalidArgumentException('Enum setting options must be non-empty strings.');
                    }
                }

                continue;
            }

            if ($type === 'integer') {
                $minimum = $field['min'] ?? null;
                $maximum = $field['max'] ?? null;
                $default = $field['default'] ?? null;

                if (array_diff(array_keys($field), ['type', 'label', 'min', 'max', 'default']) !== []
                    || ! is_int($minimum)
                    || ! is_int($maximum)
                    || ! is_int($default)
                    || $minimum < 0
                    || $maximum < $minimum
                    || $maximum - $minimum > 10000
                    || $default < $minimum
                    || $default > $maximum) {
                    throw new InvalidArgumentException('Integer settings require a bounded integer range and default.');
                }

                continue;
            }

            throw new InvalidArgumentException('Industry pack settings schema uses an unsupported field type.');
        }
    }
}
