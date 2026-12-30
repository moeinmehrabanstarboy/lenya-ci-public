<?php

namespace App\Support\IndustryWorkflows;

use App\Support\Operations\Decimal;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class IndustryWorkflowCatalog
{
    /**
     * A shared domain schema may serve several business profiles, but the
     * user-facing record types must remain specific to the selected trade.
     *
     * @var array<string, list<string>>
     */
    private const PROFILE_RECORD_TYPE_ALLOWLISTS = [
        'commercial.confectionery' => ['food_lot', 'food_batch'],
        'commercial.supermarket' => ['food_lot'],
        'commercial.protein_foods' => ['food_lot'],
        'commercial.produce_market' => ['food_lot'],
        'commercial.iron' => ['item_specification', 'measured_goods', 'special_order'],
        'commercial.tile_ceramic' => ['item_specification', 'measured_goods', 'special_order'],
        'commercial.glass' => ['item_specification', 'measured_goods', 'special_order'],
        'commercial.paint_tools' => ['item_specification', 'expiry_lot', 'special_order'],
        'commercial.building_materials' => ['item_specification', 'measured_goods', 'special_order'],
        'commercial.clothing' => ['item_specification', 'special_order'],
        'commercial.bags_shoes' => ['item_specification', 'special_order'],
        'commercial.eyewear' => ['item_specification', 'special_order'],
        'commercial.textile_trade' => ['item_specification', 'measured_goods', 'special_order'],
        'commercial.cosmetics' => ['item_specification', 'expiry_lot'],
        'commercial.auto_parts' => ['auto_part', 'item_specification', 'special_order'],
        'commercial.tire' => ['auto_part', 'item_specification'],
        'commercial.battery' => ['auto_part', 'item_specification', 'expiry_lot'],
        'commercial.computer_mobile' => ['item_specification', 'special_order', 'assembly_job'],
        'commercial.home_appliances' => ['item_specification', 'special_order'],
        'commercial.electronics' => ['item_specification', 'special_order'],
        'commercial.watch' => ['item_specification', 'valuable_item'],
        'commercial.gold_jewelry' => ['valuable_item'],
        'commercial.stationery' => ['item_specification', 'special_order'],
        'commercial.bedding' => ['item_specification', 'special_order'],
        'commercial.carpet' => ['item_specification', 'measured_goods', 'special_order'],
        'commercial.safety_equipment' => ['item_specification', 'expiry_lot'],
        'commercial.haberdashery' => ['item_specification', 'measured_goods'],
        'commercial.medical_supplies' => ['item_specification', 'expiry_lot'],
        'commercial.trading_company' => ['item_specification', 'measured_goods', 'expiry_lot', 'special_order'],
        'commercial.china_crystal' => ['item_specification', 'special_order'],
        'commercial.kitchenware' => ['item_specification', 'special_order'],
        'commercial.baby_goods' => ['item_specification', 'special_order'],
        'commercial.sporting_goods' => ['item_specification', 'special_order'],
        'commercial.handicrafts' => ['item_specification', 'special_order'],
        'commercial.disposable_goods' => ['item_specification', 'special_order'],
        'commercial.animal_feed' => ['item_specification', 'expiry_lot'],
        'commercial.butcher' => ['food_lot'],
    ];

    /**
     * Only explicitly reviewed, operational fields are included in specialist CSV
     * exports. Free text, personal identifiers and financial amounts stay excluded
     * by default, including for administrative-only healthcare workflows.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const REPORT_EXPORT_FIELD_ALLOWLISTS = [
        'auto_service' => [
            'service_order' => [
                'vehicle_model', 'odometer', 'service_bay_name', 'duration_minutes',
                'estimate_reference', 'customer_approval_reference',
                'quality_check_reference', 'manufacturing_order_reference', 'manufacturing_product_sku',
                'delivery_reference', 'delivered_on', 'promised_date',
            ],
            'part_request' => [
                'service_order_reference', 'part_reference', 'requested_quantity', 'unit',
                'required_by_stage',
            ],
            'labor_entry' => ['service_order_reference'],
        ],
        'sports_facility' => [
            'membership' => ['plan_name', 'start_date', 'end_date', 'sessions_included'],
            'facility_booking' => [
                'facility_name', 'capacity', 'service_category', 'scheduled_at',
                'duration_minutes', 'booking_reference', 'attendance_reference',
            ],
            'attendance_entry' => [
                'booking_reference', 'attendance_date', 'attendance_result',
            ],
        ],
        'medical_practice' => [
            'appointment' => ['appointment_type', 'scheduled_at', 'duration_minutes', 'confirmation_reference', 'attendance_reference'],
        ],
        'bakery_grains' => [
            'production_batch' => [
                'product_name', 'formula_reference', 'production_lot', 'input_material_reference',
                'quality_check_reference', 'planned_quantity', 'actual_quantity', 'waste_quantity',
                'unit', 'production_date', 'best_before', 'sale_reference',
            ],
        ],
        'distribution' => [
            'delivery_run' => ['route_name', 'vehicle_label', 'dispatch_date', 'stop_count', 'dispatch_slip_reference'],
            'delivery_stop' => [
                'run_reference', 'stop_sequence', 'order_reference', 'quantity_delivered',
                'quantity_returned', 'proof_of_delivery_reference',
            ],
        ],
        'recycling' => [
            'material_lot' => [
                'material_group', 'net_weight', 'weight_unit', 'quality_grade',
                'weigh_ticket_reference', 'supplier_reference', 'settled_on',
            ],
        ],
        'insurance_agency' => [
            'policy_record' => [
                'insurer_name', 'policy_type', 'policy_reference', 'insurer_quote_reference',
                'effective_date', 'expires_on', 'renewal_due_on',
            ],
            'claim_case' => ['claim_reference', 'policy_reference', 'reported_on'],
        ],
        'property_agency' => [
            'property_listing' => [
                'property_reference', 'property_type', 'city_area', 'area_sqm',
                'bedrooms', 'visit_at', 'listing_purpose', 'listing_reference',
            ],
        ],
        'wood_mdf' => [
            'production_job' => [
                'board_material', 'thickness_mm', 'length_mm', 'width_mm', 'sheet_count',
                'edge_finish', 'waste_percent', 'work_order_reference', 'formula_reference',
                'quotation_reference', 'customer_approval_reference', 'material_issue_reference',
                'material_grade', 'quality_check_reference', 'delivery_reference', 'delivery_date',
            ],
        ],
        'stone_processing' => [
            'stone_job' => [
                'stone_type', 'finish_type', 'length_mm', 'width_mm', 'thickness_mm',
                'diameter_mm', 'area_sqm', 'quality_check_reference', 'quantity', 'unit',
            ],
        ],
        'currency_exchange' => [
            'exchange_service_case' => ['service_reference', 'requested_service'],
        ],
        'beauty_clinic' => [
            'appointment' => [
                'service_name', 'room_name', 'service_code', 'scheduled_at',
                'duration_minutes', 'service_completion_reference',
            ],
            'service_package' => ['package_name', 'sessions_included', 'valid_until'],
        ],
        'print_service' => [
            'print_job' => [
                'print_product', 'paper_size', 'color_mode', 'page_count',
                'copy_count', 'finishing_type', 'promised_date',
            ],
        ],
        'hvac_service' => [
            'service_order' => [
                'equipment_category', 'equipment_reference', 'serial_number',
                'site_location', 'warranty_reference',
            ],
        ],
        'catering_service' => [
            'catering_order' => [
                'event_reference', 'event_date', 'guest_count', 'menu_reference',
                'delivery_time', 'preparation_reference', 'food_safety_check_reference',
            ],
        ],
        'general_manufacturing' => [
            'production_job' => [
                'product_name', 'planned_quantity', 'actual_quantity',
                'waste_quantity', 'quality_check_reference', 'manufacturing_order_reference',
                'manufacturing_product_sku', 'unit',
            ],
        ],
        'car_wash' => [
            'service_order' => [
                'vehicle_type', 'service_name', 'visit_sequence',
                'service_price_reference', 'duration_minutes',
            ],
            'wash_membership' => ['plan_name', 'visits_included', 'valid_until'],
        ],
        'after_sales' => [
            'support_case' => [
                'product_name', 'serial_number', 'warranty_reference',
                'purchase_reference', 'resolution_type',
            ],
        ],
        'contracting_projects' => [
            'contract_record' => [
                'contract_reference', 'contract_type', 'site_location', 'start_date',
                'due_date', 'progress_percent', 'milestone_reference', 'approval_reference',
            ],
        ],
        'food_retail' => [
            'food_lot' => [
                'product_reference', 'lot_reference', 'supplier_reference', 'received_on',
                'expires_on', 'quantity_received', 'unit', 'quality_reference',
            ],
            'food_batch' => [
                'product_reference', 'recipe_reference', 'batch_reference', 'planned_quantity',
                'actual_quantity', 'waste_quantity', 'unit', 'production_date',
                'best_before', 'quality_check_reference',
            ],
        ],
        'general_service' => [
            'service_case' => ['service_category', 'requested_for'],
        ],
        'hair_salon' => [
            'appointment' => [
                'service_name', 'staff_schedule_reference', 'membership_reference',
                'scheduled_at', 'duration_minutes', 'service_package_reference',
                'staff_commission_reference', 'reminder_reference', 'service_price_reference',
            ],
            'service_package' => [
                'package_name', 'included_sessions', 'valid_from', 'valid_until',
                'membership_reference',
            ],
        ],
        'retail_trade' => [
            'item_specification' => [
                'sku_reference', 'brand', 'model', 'variant', 'size', 'color',
                'material', 'grade', 'unit', 'packaging_unit', 'warranty_reference', 'expires_on',
            ],
            'auto_part' => [
                'sku_reference', 'part_number', 'oem_reference',
                'vehicle_fitment_reference', 'brand', 'supplier_reference',
            ],
            'valuable_item' => [
                'sku_reference', 'material', 'weight_grams', 'purity_reference',
                'stone_reference', 'serial_number', 'custody_reference',
            ],
            'expiry_lot' => [
                'sku_reference', 'lot_reference', 'received_on', 'expires_on',
                'quantity_received', 'unit',
            ],
            'measured_goods' => [
                'sku_reference', 'measurement_kind', 'measured_quantity', 'unit',
                'width_mm', 'length_mm', 'weight_kg', 'grade',
            ],
            'special_order' => [
                'sku_reference', 'requested_variant', 'quantity_requested',
                'unit', 'expected_ready_on', 'order_reference',
            ],
            'assembly_job' => [
                'device_reference', 'target_model', 'assembly_reference',
                'technician_reference', 'quality_check_reference', 'warranty_reference',
            ],
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function domains(): array
    {
        return [
            'auto_service' => [
                'title' => 'مرکز خدمات خودرو',
                'description' => 'پذیرش خودرو، برآورد خدمات، تأیید مشتری، اجرای سفارش و تحویل.',
                'record_types' => [
                    'service_order' => [
                        'label' => 'سفارش سرویس خودرو',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'پذیرش‌شده', 'inspection' => 'در حال بررسی', 'estimate_pending' => 'در انتظار تأیید برآورد', 'approved' => 'تأیید مشتری', 'in_service' => 'در حال انجام', 'quality_check' => 'کنترل نهایی', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['received' => ['inspection', 'cancelled'], 'inspection' => ['estimate_pending', 'cancelled'], 'estimate_pending' => ['approved', 'cancelled'], 'approved' => ['in_service', 'cancelled'], 'in_service' => ['quality_check'], 'quality_check' => ['in_service', 'ready'], 'ready' => ['delivered'], 'delivered' => [], 'cancelled' => []],
                        'fields' => [
                            'vehicle_plate' => ['label' => 'شماره پلاک', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                            'vehicle_model' => ['label' => 'مدل خودرو', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'odometer' => ['label' => 'کارکرد ثبت‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:0']],
                            'service_summary' => ['label' => 'شرح درخواست مشتری', 'type' => 'textarea', 'required' => true, 'rules' => ['required', 'string', 'max:1200']],
                            'inspection_summary' => ['label' => 'خلاصه بازبینی اولیه', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1500']],
                            'estimate_reference' => ['label' => 'مرجع برآورد خدمات', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'customer_approval_reference' => ['label' => 'مرجع تأیید مشتری', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'labor_summary' => ['label' => 'خلاصه خدمات و نیروی کار', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1200']],
                            'technician' => ['label' => 'مسئول سفارش (متن آزاد / سازگاری قدیمی)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'service_bay_name' => ['label' => 'باکس یا جایگاه سرویس (متن آزاد / سازگاری قدیمی)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'service_bay_resource_id' => ['label' => 'باکس ثبت‌شده در ظرفیت کارگاه', 'type' => 'select', 'required' => false, 'options' => [], 'option_labels' => [], 'rules' => ['nullable', 'integer', 'min:1']],
                            'technician_resource_id' => ['label' => 'تکنسین ثبت‌شده در ظرفیت کارگاه', 'type' => 'select', 'required' => false, 'options' => [], 'option_labels' => [], 'rules' => ['nullable', 'integer', 'min:1']],
                            'scheduled_at' => ['label' => 'زمان برنامه‌ریزی سرویس', 'type' => 'datetime-local', 'required' => false, 'rules' => ['nullable', 'date']],
                            'duration_minutes' => ['label' => 'مدت برنامه‌ریزی‌شده (دقیقه)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:1', 'max:1440']],
                            'quality_check_reference' => ['label' => 'مرجع کنترل کیفیت نهایی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'manufacturing_order_reference' => ['label' => 'شماره سفارش در ماژول تولید لنیا', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:64']],
                            'manufacturing_product_sku' => ['label' => 'شناسه کالای سفارش تولید', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'delivery_reference' => ['label' => 'مرجع رسید تحویل خودرو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'delivered_on' => ['label' => 'تاریخ تحویل خودرو', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'promised_date' => ['label' => 'تاریخ وعده تحویل', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'parts_summary' => ['label' => 'اقلام و قطعات موردنیاز', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1200']],
                        ],
                    ],
                    'part_request' => [
                        'label' => 'درخواست قطعه برای سفارش سرویس',
                        'initial_status' => 'requested',
                        'statuses' => [
                            'requested' => 'درخواست ثبت شد',
                            'reserved' => 'موجودی رزرو شد',
                            'consumed' => 'قطعه از موجودی مصرف شد',
                            'cancelled' => 'لغوشده',
                        ],
                        'transitions' => [
                            'requested' => ['reserved', 'cancelled'],
                            'reserved' => ['consumed', 'cancelled'],
                            'consumed' => [],
                            'cancelled' => [],
                        ],
                        'fields' => [
                            'service_order_reference' => ['label' => 'مرجع سفارش سرویس', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:40']],
                            'part_reference' => ['label' => 'شناسه ردیف قطعه', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'store_sku' => ['label' => 'SKU قطعه در Store (اختیاری)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'store_warehouse_id' => ['label' => 'انبار قطعه برای رزرو', 'type' => 'select', 'required' => false, 'options' => [], 'option_labels' => [], 'rules' => ['nullable', 'integer', 'min:1']],
                            'store_lot_number' => ['label' => 'شماره بچ/لات قطعه (اختیاری)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'store_serial_numbers' => ['label' => 'شماره‌سریال‌ها (برای کالای سریالی، هر شماره در یک خط)', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:50000']],
                            'requested_quantity' => ['label' => 'مقدار درخواستی', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'decimal:0,4', 'max:1000000']],
                            'unit' => ['label' => 'واحد کالا', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:32']],
                            'required_by_stage' => ['label' => 'مرحله نیاز به قطعه', 'type' => 'select', 'required' => true, 'option_labels' => ['in_service' => 'حین انجام سرویس', 'quality_check' => 'کنترل نهایی'], 'options' => ['in_service', 'quality_check'], 'rules' => ['required', 'string', 'in:in_service,quality_check']],
                        ],
                    ],
                    'labor_entry' => [
                        'label' => 'ثبت زمان نیروی کار',
                        'initial_status' => 'draft',
                        'statuses' => [
                            'draft' => 'پیش‌نویس',
                            'submitted' => 'ارسال برای تأیید',
                            'approved' => 'تأیید مدیر',
                            'rejected' => 'نیازمند اصلاح',
                            'cancelled' => 'لغوشده',
                        ],
                        'transitions' => [
                            'draft' => ['submitted', 'cancelled'],
                            'submitted' => ['approved', 'rejected'],
                            'approved' => [],
                            'rejected' => ['draft', 'cancelled'],
                            'cancelled' => [],
                        ],
                        'fields' => [
                            'service_order_reference' => ['label' => 'مرجع سفارش سرویس', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:40']],
                            'technician' => ['label' => 'نام تکنسین', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'work_type' => [
                                'label' => 'نوع فعالیت',
                                'type' => 'select',
                                'required' => true,
                                'options' => ['inspection', 'diagnosis', 'repair', 'testing'],
                                'option_labels' => ['inspection' => 'بازرسی', 'diagnosis' => 'عیب‌یابی', 'repair' => 'تعمیر', 'testing' => 'آزمایش و کنترل'],
                                'rules' => ['required', 'string', 'in:inspection,diagnosis,repair,testing'],
                            ],
                            'started_at' => ['label' => 'زمان شروع کار', 'type' => 'datetime-local', 'required' => true, 'rules' => ['required', 'date']],
                            'ended_at' => ['label' => 'زمان پایان کار', 'type' => 'datetime-local', 'required' => true, 'rules' => ['required', 'date']],
                            'break_minutes' => ['label' => 'وقفه (دقیقه)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:0', 'max:1440']],
                            'work_summary' => ['label' => 'خلاصه کار انجام‌شده', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1200']],
                        ],
                    ],
                ],
            ],
            'sports_facility' => [
                'title' => 'مجموعه ورزشی',
                'description' => 'مدیریت عضویت، ظرفیت کلاس‌ها، رزرو امکانات و حضور اعضا؛ بدون شرط‌بندی یا پیش‌بینی نتیجه مسابقه.',
                'record_types' => [
                    'membership' => [
                        'label' => 'عضویت',
                        'initial_status' => 'pending',
                        'statuses' => ['pending' => 'در انتظار شروع', 'active' => 'فعال', 'suspended' => 'موقتاً متوقف', 'expired' => 'منقضی', 'cancelled' => 'لغوشده'],
                        'transitions' => ['pending' => ['active', 'cancelled'], 'active' => ['suspended', 'expired', 'cancelled'], 'suspended' => ['active', 'expired', 'cancelled'], 'expired' => ['active'], 'cancelled' => []],
                        'fields' => [
                            'plan_name' => ['label' => 'عنوان طرح عضویت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'start_date' => ['label' => 'شروع عضویت', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'end_date' => ['label' => 'پایان عضویت', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date', 'after_or_equal:details.start_date']],
                            'sessions_included' => ['label' => 'تعداد جلسات', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:0', 'max:10000']],
                            'member_reference' => ['label' => 'شناسه عضویت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'coach_reference' => ['label' => 'شناسه مربی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'facility_booking' => [
                        'label' => 'رزرو کلاس یا مجموعه',
                        'initial_status' => 'booked',
                        'statuses' => ['booked' => 'رزرو شده', 'confirmed' => 'تأیید شده', 'checked_in' => 'حضور ثبت شد', 'completed' => 'پایان یافته', 'cancelled' => 'لغوشده'],
                        'transitions' => ['booked' => ['confirmed', 'cancelled'], 'confirmed' => ['checked_in', 'cancelled'], 'checked_in' => ['completed'], 'completed' => [], 'cancelled' => []],
                        'fields' => [
                            'facility_name' => ['label' => 'امکان یا کلاس', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'instructor_name' => ['label' => 'مربی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'capacity' => ['label' => 'ظرفیت برنامه‌ریزی‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:1', 'max:10000']],
                            'service_category' => ['label' => 'دسته خدمت ورزشی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'scheduled_at' => ['label' => 'زمان رزرو', 'type' => 'datetime-local', 'required' => true, 'rules' => ['required', 'date']],
                            'duration_minutes' => ['label' => 'مدت (دقیقه)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:1440']],
                            'booking_reference' => ['label' => 'مرجع رزرو یا برنامه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'attendance_reference' => ['label' => 'مرجع حضور ثبت‌شده', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'attendance_entry' => [
                        'label' => 'ثبت حضور عضو',
                        'initial_status' => 'recorded',
                        'statuses' => ['recorded' => 'ثبت شده'],
                        'transitions' => ['recorded' => []],
                        'fields' => [
                            'booking_reference' => ['label' => 'مرجع رزرو یا برنامه', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'member_reference' => ['label' => 'شناسه عضویت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'attendance_date' => ['label' => 'تاریخ حضور', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'attendance_result' => ['label' => 'وضعیت حضور', 'type' => 'select', 'required' => true, 'option_labels' => ['present' => 'حاضر', 'late' => 'با تأخیر'], 'options' => ['present', 'late'], 'rules' => ['required', 'string', 'in:present,late']],
                        ],
                    ],
                ],
            ],
            'medical_practice' => [
                'title' => 'مدیریت اداری مطب',
                'description' => 'نوبت‌دهی، حضور، ظرفیت و پیگیری اداری؛ پرونده بالینی، تشخیص و نسخه در این ماژول ذخیره نمی‌شود.',
                'privacy_mode' => 'administrative_only',
                'record_types' => [
                    'appointment' => [
                        'label' => 'نوبت مراجعه',
                        'initial_status' => 'scheduled',
                        'statuses' => ['scheduled' => 'برنامه‌ریزی‌شده', 'confirmed' => 'تأیید شده', 'checked_in' => 'مراجعه ثبت شد', 'completed' => 'انجام‌شده', 'no_show' => 'عدم حضور', 'cancelled' => 'لغوشده'],
                        'transitions' => ['scheduled' => ['confirmed', 'cancelled'], 'confirmed' => ['checked_in', 'no_show', 'cancelled'], 'checked_in' => ['completed'], 'completed' => [], 'no_show' => ['scheduled'], 'cancelled' => []],
                        'fields' => [
                            'patient_reference' => ['label' => 'شناسه UUID داخلی مراجعه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'uuid']],
                            'practitioner' => ['label' => 'پزشک یا ارائه‌دهنده خدمت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'appointment_type' => ['label' => 'نوع نوبت اداری', 'type' => 'select', 'required' => true, 'option_labels' => ['مشاوره' => 'مشاوره', 'پیگیری' => 'پیگیری', 'اداری' => 'امور اداری', 'سایر' => 'سایر'],
                                'options' => ['مشاوره', 'پیگیری', 'اداری', 'سایر'], 'rules' => ['required', 'string', 'in:مشاوره,پیگیری,اداری,سایر']],
                            'scheduled_at' => ['label' => 'زمان مراجعه', 'type' => 'datetime-local', 'required' => true, 'rules' => ['required', 'date']],
                            'duration_minutes' => ['label' => 'مدت (دقیقه)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:5', 'max:480']],
                            'confirmation_reference' => ['label' => 'مرجع تأیید نوبت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'attendance_reference' => ['label' => 'مرجع حضور اداری', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                ],
            ],
            'beauty_clinic' => [
                'title' => 'کلینیک زیبایی',
                'description' => 'رزرو خدمات، مدیریت منابع، کارکنان و وضعیت مراجعه؛ یادداشت درمانی یا داده حساس پزشکی در این گردش‌کار ثبت نمی‌شود.',
                'record_types' => [
                    'appointment' => [
                        'label' => 'رزرو خدمت',
                        'initial_status' => 'scheduled',
                        'statuses' => ['scheduled' => 'برنامه‌ریزی‌شده', 'confirmed' => 'تأیید شده', 'checked_in' => 'مراجعه ثبت شد', 'in_service' => 'در حال ارائه خدمت', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['scheduled' => ['confirmed', 'cancelled'], 'confirmed' => ['checked_in', 'cancelled'], 'checked_in' => ['in_service', 'cancelled'], 'in_service' => ['completed'], 'completed' => [], 'cancelled' => []],
                        'fields' => [
                            'service_name' => ['label' => 'نام خدمت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'specialist_name' => ['label' => 'ارائه‌دهنده خدمت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'room_name' => ['label' => 'اتاق یا فضای رزرو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'service_code' => ['label' => 'شناسه خدمت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'commission_policy_reference' => ['label' => 'مرجع سیاست کارمزد کارکنان', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'scheduled_at' => ['label' => 'زمان رزرو', 'type' => 'datetime-local', 'required' => true, 'rules' => ['required', 'date']],
                            'duration_minutes' => ['label' => 'مدت (دقیقه)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:5', 'max:600']],
                            'consent_reference' => ['label' => 'مرجع رضایت ثبت‌شده', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'service_completion_reference' => ['label' => 'مرجع تکمیل خدمت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                        ],
                    ],
                    'service_package' => [
                        'label' => 'بسته خدمات',
                        'initial_status' => 'active',
                        'statuses' => ['active' => 'فعال', 'paused' => 'متوقف', 'consumed' => 'استفاده‌شده', 'expired' => 'منقضی', 'cancelled' => 'لغوشده'],
                        'transitions' => ['active' => ['paused', 'consumed', 'expired', 'cancelled'], 'paused' => ['active', 'cancelled'], 'consumed' => [], 'expired' => [], 'cancelled' => []],
                        'fields' => [
                            'package_name' => ['label' => 'عنوان بسته', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'sessions_included' => ['label' => 'تعداد جلسات', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:1000']],
                            'valid_until' => ['label' => 'اعتبار تا', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                        ],
                    ],
                ],
            ],
            'bakery_grains' => [
                'title' => 'نان و فرآورده‌های غلات',
                'description' => 'برنامه‌ریزی بچ تولید، مقدار برنامه و واقعی، ضایعات و تاریخ تولید/مصرف؛ موجودی و حسابداری از ماژول‌های موجود استفاده می‌کنند.',
                'record_types' => [
                    'production_batch' => [
                        'label' => 'بچ تولید',
                        'initial_status' => 'planned',
                        'statuses' => ['planned' => 'برنامه‌ریزی‌شده', 'preparing' => 'در حال آماده‌سازی', 'produced' => 'تولید شد', 'quality_hold' => 'در انتظار کنترل کیفیت', 'released' => 'آزاد برای فروش', 'sold' => 'فروخته‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['planned' => ['preparing', 'cancelled'], 'preparing' => ['produced', 'cancelled'], 'produced' => ['quality_hold', 'released'], 'quality_hold' => ['released', 'cancelled'], 'released' => ['sold'], 'sold' => [], 'cancelled' => []],
                        'fields' => [
                            'product_name' => ['label' => 'محصول', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:140']],
                            'store_sku' => ['label' => 'SKU محصول خروجی در Store', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'formula_reference' => ['label' => 'شناسه دستور تولید', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'production_lot' => ['label' => 'شناسه بچ تولید', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'input_material_reference' => ['label' => 'مرجع مواد اولیه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'quality_check_reference' => ['label' => 'مرجع کنترل کیفیت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'planned_quantity' => ['label' => 'مقدار برنامه‌ریزی‌شده', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:100000000']],
                            'actual_quantity' => ['label' => 'مقدار تولید واقعی', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100000000']],
                            'waste_quantity' => ['label' => 'مقدار ضایعات', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100000000']],
                            'unit' => ['label' => 'واحد سنجش', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                            'production_date' => ['label' => 'تاریخ تولید', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'best_before' => ['label' => 'بهترین زمان مصرف', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date', 'after_or_equal:details.production_date']],
                            'sale_reference' => ['label' => 'مرجع فروش آزادشده', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                ],
            ],
            'recycling' => [
                'title' => 'بازیافت و خریدوفروش مواد قابل‌بازیافت',
                'description' => 'ثبت محموله‌های مجاز، وزن، درجه‌بندی، قیمت توافقی و تسویه در چارچوب مجوزهای محلی؛ راهنمای جابه‌جایی مواد خطرناک ارائه نمی‌شود.',
                'record_types' => [
                    'material_lot' => [
                        'label' => 'محموله مواد',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'دریافت‌شده', 'weighed' => 'وزن‌کشی ثبت شد', 'graded' => 'درجه‌بندی شد', 'priced' => 'قیمت توافق شد', 'settled' => 'تسویه‌شده', 'rejected' => 'ردشده'],
                        'transitions' => ['received' => ['weighed', 'rejected'], 'weighed' => ['graded', 'rejected'], 'graded' => ['priced', 'rejected'], 'priced' => ['settled', 'rejected'], 'settled' => [], 'rejected' => []],
                        'fields' => [
                            'material_group' => ['label' => 'گروه ماده قابل‌بازیافت', 'type' => 'select', 'required' => true, 'option_labels' => ['paper' => 'کاغذ', 'cardboard' => 'مقوا و کارتن', 'glass' => 'شیشه', 'plastic' => 'پلاستیک', 'ferrous_metal' => 'فلزات آهنی', 'non_ferrous_metal' => 'فلزات غیرآهنی'],
                                'options' => ['paper', 'cardboard', 'glass', 'plastic', 'ferrous_metal', 'non_ferrous_metal'], 'rules' => ['required', 'string', 'in:paper,cardboard,glass,plastic,ferrous_metal,non_ferrous_metal']],
                            'source_reference' => ['label' => 'مرجع تأمین محموله', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'net_weight' => ['label' => 'وزن خالص', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000000']],
                            'weight_unit' => ['label' => 'واحد وزن', 'type' => 'select', 'required' => true, 'option_labels' => ['kg' => 'کیلوگرم', 'ton' => 'تن'],
                                'options' => ['kg', 'ton'], 'rules' => ['required', 'string', 'in:kg,ton']],
                            'quality_grade' => ['label' => 'درجه کیفیت', 'type' => 'select', 'required' => false, 'option_labels' => ['A' => 'درجه A', 'B' => 'درجه B', 'C' => 'درجه C'],
                                'options' => ['A', 'B', 'C'], 'rules' => ['nullable', 'string', 'in:A,B,C']],
                            'agreed_rate' => ['label' => 'نرخ توافقی واحد', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100000000000']],
                            'weigh_ticket_reference' => ['label' => 'شماره قبض باسکول', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'supplier_reference' => ['label' => 'شناسه تأمین‌کننده مجاز', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'store_sku' => ['label' => 'SKU کالای بازیافتی در Store', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'store_lot_number' => ['label' => 'شماره بچ در رهگیری انبار Store', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'supplier_code' => ['label' => 'کد تأمین‌کننده در Operations', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'settlement_reference' => ['label' => 'مرجع تسویه ثبت‌شده بیرونی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'settled_on' => ['label' => 'تاریخ ثبت تسویه بیرونی', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                        ],
                    ],
                ],
            ],
            'insurance_agency' => [
                'title' => 'دفتر نمایندگی بیمه',
                'description' => 'ثبت سرنخ، پیشنهاد، صدور و تمدید بیمه‌نامه؛ محاسبه پوشش، نرخ‌گذاری و صدور قانونی تابع شرکت بیمه و مقررات مربوط است.',
                'record_types' => [
                    'policy_record' => [
                        'label' => 'پرونده اداری بیمه‌نامه',
                        'initial_status' => 'lead',
                        'statuses' => ['lead' => 'سرنخ', 'quoted' => 'پیشنهاد ثبت شد', 'awaiting_documents' => 'در انتظار مدارک', 'issued' => 'صادرشده', 'active' => 'فعال', 'renewal_due' => 'در انتظار تمدید', 'renewed' => 'تمدیدشده', 'expired' => 'منقضی', 'cancelled' => 'لغوشده'],
                        'transitions' => ['lead' => ['quoted', 'cancelled'], 'quoted' => ['awaiting_documents', 'issued', 'cancelled'], 'awaiting_documents' => ['issued', 'cancelled'], 'issued' => ['active', 'cancelled'], 'active' => ['renewal_due', 'expired', 'cancelled'], 'renewal_due' => ['renewed', 'expired', 'cancelled'], 'renewed' => ['active', 'renewal_due'], 'expired' => ['renewed'], 'cancelled' => []],
                        'fields' => [
                            'insurer_name' => ['label' => 'شرکت بیمه', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'policy_type' => ['label' => 'نوع بیمه‌نامه', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'policy_reference' => ['label' => 'شناسه بیمه‌نامه نزد بیمه‌گر', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'insurer_quote_reference' => ['label' => 'مرجع پیشنهاد یا استعلام بیمه‌گر', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'effective_date' => ['label' => 'شروع اعتبار', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'expires_on' => ['label' => 'پایان اعتبار', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date', 'after:details.effective_date']],
                            'premium_amount' => ['label' => 'حق بیمه ثبت‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100000000000']],
                            'commission_amount' => ['label' => 'کارمزد ثبت‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100000000000']],
                            'renewal_due_on' => ['label' => 'تاریخ پیگیری تمدید', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'installment_plan_reference' => ['label' => 'مرجع برنامه اقساط', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'commission_policy_reference' => ['label' => 'مرجع قرارداد کارمزد', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'claim_case' => [
                        'label' => 'پرونده اداری خسارت',
                        'initial_status' => 'reported',
                        'statuses' => ['reported' => 'گزارش‌شده', 'documents_pending' => 'در انتظار مدارک', 'submitted_to_insurer' => 'ارسال به بیمه‌گر', 'under_review' => 'در حال بررسی بیمه‌گر', 'decision_recorded' => 'نتیجه بیمه‌گر ثبت شد', 'closed' => 'بسته‌شده', 'withdrawn' => 'انصراف'],
                        'transitions' => ['reported' => ['documents_pending', 'submitted_to_insurer', 'withdrawn'], 'documents_pending' => ['submitted_to_insurer', 'withdrawn'], 'submitted_to_insurer' => ['under_review', 'withdrawn'], 'under_review' => ['decision_recorded', 'documents_pending'], 'decision_recorded' => ['closed'], 'closed' => [], 'withdrawn' => []],
                        'fields' => [
                            'claim_reference' => ['label' => 'شناسه پرونده خسارت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'policy_reference' => ['label' => 'مرجع بیمه‌نامه', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'reported_on' => ['label' => 'تاریخ گزارش', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'claim_category' => ['label' => 'دسته پرونده', 'type' => 'select', 'required' => true, 'option_labels' => ['property' => 'اموال', 'vehicle' => 'خودرو', 'liability' => 'مسئولیت', 'other' => 'سایر'],
                                'options' => ['property', 'vehicle', 'liability', 'other'], 'rules' => ['required', 'string', 'in:property,vehicle,liability,other']],
                            'insurer_case_reference' => ['label' => 'مرجع پرونده نزد بیمه‌گر', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'documentation_reference' => ['label' => 'مرجع مستندات', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'insurer_decision_reference' => ['label' => 'مرجع تصمیم بیمه‌گر', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'closed_on' => ['label' => 'تاریخ بستن پرونده', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date', 'after_or_equal:details.reported_on']],
                        ],
                    ],
                ],
            ],
            'wood_mdf' => [
                'title' => 'کارگاه چوب و MDF',
                'description' => 'سفارش ساخت، ابعاد، تعداد ورق، برآورد مواد و ضایعات؛ این ماژول تنظیمات ماشین‌آلات یا دستور برش ارائه نمی‌کند.',
                'record_types' => [
                    'production_job' => [
                        'label' => 'سفارش ساخت',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'measured' => 'اندازه‌گیری ثبت شد', 'planned' => 'برنامه‌ریزی‌شده', 'quoted' => 'پیش‌فاکتور ثبت شد', 'approved' => 'تأیید مشتری', 'in_production' => 'در حال ساخت', 'assembled' => 'مونتاژ تکمیل شد', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['draft' => ['measured', 'cancelled'], 'measured' => ['planned', 'cancelled'], 'planned' => ['quoted', 'cancelled'], 'quoted' => ['approved', 'cancelled'], 'approved' => ['in_production', 'cancelled'], 'in_production' => ['assembled'], 'assembled' => ['delivered'], 'delivered' => [], 'cancelled' => []],
                        'fields' => [
                            'board_material' => ['label' => 'نوع ورق', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'store_sku' => ['label' => 'SKU ورق اولیه در Store (مرجع فقط)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'thickness_mm' => ['label' => 'ضخامت (میلی‌متر)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100']],
                            'length_mm' => ['label' => 'طول (میلی‌متر)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:20000']],
                            'width_mm' => ['label' => 'عرض (میلی‌متر)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:20000']],
                            'sheet_count' => ['label' => 'تعداد ورق', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:10000']],
                            'edge_finish' => ['label' => 'نوع پرداخت لبه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'waste_percent' => ['label' => 'درصد پرت برآوردی', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100']],
                            'work_order_reference' => ['label' => 'مرجع سفارش ساخت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'formula_reference' => ['label' => 'مرجع فرمول برآورد مواد', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'quotation_reference' => ['label' => 'مرجع پیش‌فاکتور', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'customer_approval_reference' => ['label' => 'مرجع تأیید مشتری', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'material_issue_reference' => ['label' => 'مرجع حواله مواد اولیه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'material_grade' => ['label' => 'درجه یا سری ورق', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'assembly_notes' => ['label' => 'یادداشت مونتاژ', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1200']],
                            'quality_check_reference' => ['label' => 'مرجع کنترل کیفیت مونتاژ', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'delivery_reference' => ['label' => 'مرجع رسید تحویل', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'delivery_date' => ['label' => 'تاریخ تحویل', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                        ],
                    ],
                ],
            ],
            'distribution' => [
                'title' => 'پخش و توزیع',
                'description' => 'برنامه‌ریزی مسیر، راننده، توقف‌ها، ارسال، تحویل جزئی و برگشت؛ موجودی و حسابداری از ماژول‌های اصلی لنیا استفاده می‌کنند.',
                'record_types' => [
                    'delivery_run' => [
                        'label' => 'سری ارسال',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'planned' => 'برنامه‌ریزی‌شده', 'dispatched' => 'ارسال‌شده', 'in_transit' => 'در مسیر', 'partially_delivered' => 'تحویل جزئی', 'delivered' => 'تحویل کامل', 'returned' => 'برگشت‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['draft' => ['planned', 'cancelled'], 'planned' => ['dispatched', 'cancelled'], 'dispatched' => ['in_transit', 'returned'], 'in_transit' => ['partially_delivered', 'delivered', 'returned'], 'partially_delivered' => ['in_transit', 'delivered', 'returned'], 'delivered' => [], 'returned' => [], 'cancelled' => []],
                        'fields' => [
                            'route_name' => ['label' => 'نام مسیر', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'driver_name' => ['label' => 'راننده', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'vehicle_label' => ['label' => 'شناسه خودرو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'dispatch_date' => ['label' => 'تاریخ ارسال', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'stop_count' => ['label' => 'تعداد توقف', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:500']],
                            'salesperson_name' => ['label' => 'ویزیتور یا مسئول فروش', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'customer_reference' => ['label' => 'مرجع مشتری مقصد', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'order_references' => ['label' => 'مراجع سفارش‌ها', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1500']],
                            'dispatch_slip_reference' => ['label' => 'مرجع حواله پخش', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'collection_reference' => ['label' => 'مرجع وصول', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'sales_target_reference' => ['label' => 'مرجع هدف فروش', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'route_notes' => ['label' => 'توضیحات مسیر', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1500']],
                        ],
                    ],
                    'delivery_stop' => [
                        'label' => 'توقف تحویل',
                        'initial_status' => 'pending',
                        'statuses' => ['pending' => 'در انتظار تحویل', 'arrived' => 'رسیدن ثبت شد', 'partially_delivered' => 'تحویل جزئی', 'delivered' => 'تحویل کامل', 'failed' => 'تحویل ناموفق', 'returned' => 'مرجوع‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['pending' => ['arrived', 'failed', 'cancelled'], 'arrived' => ['partially_delivered', 'delivered', 'failed'], 'partially_delivered' => ['delivered', 'returned', 'failed'], 'delivered' => [], 'failed' => ['pending', 'returned'], 'returned' => [], 'cancelled' => []],
                        'fields' => [
                            'run_reference' => ['label' => 'مرجع سری ارسال', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'stop_sequence' => ['label' => 'ترتیب توقف', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:500']],
                            'customer_reference' => ['label' => 'مرجع مشتری', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'order_reference' => ['label' => 'مرجع سفارش', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'quantity_delivered' => ['label' => 'مقدار تحویل‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100000000']],
                            'quantity_returned' => ['label' => 'مقدار برگشتی', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100000000']],
                            'proof_of_delivery_reference' => ['label' => 'مرجع رسید تحویل', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'failure_reason' => ['label' => 'علت عدم تحویل', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:300']],
                        ],
                    ],
                ],
            ],
            'property_agency' => [
                'title' => 'مشاور املاک',
                'description' => 'مدیریت فایل ملک، درخواست مشتری، بازدید و وضعیت پیگیری؛ ثبت قرارداد نهایی تابع الزامات حقوقی و مجوزهای محل فعالیت است.',
                'record_types' => [
                    'property_listing' => [
                        'label' => 'فایل ملک',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'published' => 'فعال', 'visit_scheduled' => 'بازدید برنامه‌ریزی شد', 'negotiation' => 'در حال مذاکره', 'reserved' => 'رزروشده', 'closed' => 'بسته‌شده', 'withdrawn' => 'خارج‌شده'],
                        'transitions' => ['draft' => ['published', 'withdrawn'], 'published' => ['visit_scheduled', 'reserved', 'withdrawn'], 'visit_scheduled' => ['negotiation', 'published', 'withdrawn'], 'negotiation' => ['reserved', 'published', 'withdrawn'], 'reserved' => ['closed', 'published', 'withdrawn'], 'closed' => [], 'withdrawn' => []],
                        'fields' => [
                            'property_reference' => ['label' => 'شناسه فایل', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:80']],
                            'property_type' => ['label' => 'نوع ملک', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:80']],
                            'city_area' => ['label' => 'شهر / محدوده', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'area_sqm' => ['label' => 'متراژ (مترمربع)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:1000000']],
                            'bedrooms' => ['label' => 'تعداد اتاق', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:0', 'max:100']],
                            'visit_at' => ['label' => 'زمان بازدید', 'type' => 'datetime-local', 'required' => false, 'rules' => ['nullable', 'date']],
                            'listing_purpose' => ['label' => 'نوع فایل', 'type' => 'select', 'required' => true, 'option_labels' => ['sale' => 'فروش', 'rent' => 'اجاره'],
                                'options' => ['sale', 'rent'], 'rules' => ['required', 'string', 'in:sale,rent']],
                            'listing_reference' => ['label' => 'مرجع قرارداد یا فایل', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                        ],
                    ],
                ],
            ],
            'hair_salon' => [
                'title' => 'آرایشگاه و سالن خدمات',
                'description' => 'مدیریت رزرو، کارکنان، فضای ارائه خدمت و وضعیت مراجعه.',
                'record_types' => [
                    'appointment' => [
                        'label' => 'رزرو خدمت',
                        'initial_status' => 'scheduled',
                        'statuses' => ['scheduled' => 'برنامه‌ریزی‌شده', 'confirmed' => 'تأییدشده', 'checked_in' => 'مراجعه ثبت شد', 'in_service' => 'در حال ارائه خدمت', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['scheduled' => ['confirmed', 'cancelled'], 'confirmed' => ['checked_in', 'cancelled'], 'checked_in' => ['in_service', 'cancelled'], 'in_service' => ['completed'], 'completed' => [], 'cancelled' => []],
                        'fields' => [
                            'service_name' => ['label' => 'نام خدمت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'staff_name' => ['label' => 'کارمند', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'staff_schedule_reference' => ['label' => 'مرجع برنامه کاری', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'membership_reference' => ['label' => 'مرجع عضویت یا بسته خدمات', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'scheduled_at' => ['label' => 'زمان رزرو', 'type' => 'datetime-local', 'required' => true, 'rules' => ['required', 'date']],
                            'duration_minutes' => ['label' => 'مدت (دقیقه)', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:5', 'max:600']],
                            'service_package_reference' => ['label' => 'مرجع بسته خدمات', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'staff_commission_reference' => ['label' => 'مرجع پورسانت کارمند', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'reminder_reference' => ['label' => 'مرجع یادآوری رزرو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'service_price_reference' => ['label' => 'مرجع قیمت خدمت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'service_package' => [
                        'label' => 'بسته خدمات سالن',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'active' => 'فعال', 'exhausted' => 'جلسات تمام شد', 'expired' => 'منقضی', 'cancelled' => 'لغوشده'],
                        'transitions' => ['draft' => ['active', 'cancelled'], 'active' => ['exhausted', 'expired', 'cancelled'], 'exhausted' => [], 'expired' => [], 'cancelled' => []],
                        'fields' => [
                            'package_name' => ['label' => 'عنوان بسته', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'included_sessions' => ['label' => 'تعداد جلسات بسته', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:10000']],
                            'valid_from' => ['label' => 'شروع اعتبار', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'valid_until' => ['label' => 'پایان اعتبار', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date', 'after_or_equal:details.valid_from']],
                            'membership_reference' => ['label' => 'مرجع عضویت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                ],
            ],
            'car_wash' => [
                'title' => 'کارواش',
                'description' => 'صف سرویس، تخصیص جایگاه و ثبت تکمیل خدمات.',
                'record_types' => [
                    'service_order' => [
                        'label' => 'سفارش شست‌وشو',
                        'initial_status' => 'queued',
                        'statuses' => ['queued' => 'در صف', 'assigned' => 'جایگاه تعیین شد', 'in_service' => 'در حال سرویس', 'quality_check' => 'کنترل نهایی', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['queued' => ['assigned', 'cancelled'], 'assigned' => ['in_service', 'cancelled'], 'in_service' => ['quality_check'], 'quality_check' => ['in_service', 'ready'], 'ready' => ['delivered'], 'delivered' => [], 'cancelled' => []],
                        'fields' => [
                            'vehicle_plate' => ['label' => 'شماره پلاک', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                            'vehicle_type' => ['label' => 'نوع خودرو', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:80']],
                            'service_name' => ['label' => 'نوع سرویس', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'bay_name' => ['label' => 'جایگاه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'wash_card_reference' => ['label' => 'مرجع کارت اشتراک شست‌وشو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'visit_sequence' => ['label' => 'شماره مراجعه در دوره', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:1', 'max:100000']],
                            'service_price_reference' => ['label' => 'مرجع قیمت خدمت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'wash_staff_reference' => ['label' => 'مرجع مسئول شست‌وشو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'scheduled_at' => ['label' => 'زمان برنامه‌ریزی شست‌وشو', 'type' => 'datetime-local', 'required' => false, 'rules' => ['nullable', 'date']],
                            'duration_minutes' => ['label' => 'مدت برنامه‌ریزی‌شده (دقیقه)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:1', 'max:1440']],
                        ],
                    ],
                    'wash_membership' => [
                        'label' => 'کارت اشتراک کارواش',
                        'initial_status' => 'pending',
                        'statuses' => ['pending' => 'در انتظار فعال‌سازی', 'active' => 'فعال', 'suspended' => 'متوقف', 'exhausted' => 'مراجعات تمام شد', 'expired' => 'منقضی', 'cancelled' => 'لغوشده'],
                        'transitions' => ['pending' => ['active', 'cancelled'], 'active' => ['suspended', 'exhausted', 'expired', 'cancelled'], 'suspended' => ['active', 'expired', 'cancelled'], 'exhausted' => [], 'expired' => [], 'cancelled' => []],
                        'fields' => [
                            'card_reference' => ['label' => 'شناسه کارت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'vehicle_reference' => ['label' => 'مرجع خودرو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'plan_name' => ['label' => 'عنوان طرح', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'visits_included' => ['label' => 'تعداد مراجعات', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:100000']],
                            'valid_until' => ['label' => 'پایان اعتبار', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                        ],
                    ],
                ],
            ],
            'after_sales' => [
                'title' => 'خدمات پس از فروش',
                'description' => 'ثبت درخواست پشتیبانی کالا، شماره سریال، بررسی، تعمیر یا تعویض و بستن درخواست.',
                'record_types' => [
                    'support_case' => [
                        'label' => 'درخواست خدمات',
                        'initial_status' => 'opened',
                        'statuses' => ['opened' => 'ثبت‌شده', 'triaged' => 'در حال بررسی', 'awaiting_parts' => 'در انتظار قطعه', 'in_service' => 'در حال انجام', 'ready' => 'آماده تحویل', 'closed' => 'بسته‌شده', 'rejected' => 'ردشده'],
                        'transitions' => ['opened' => ['triaged', 'rejected'], 'triaged' => ['awaiting_parts', 'in_service', 'rejected'], 'awaiting_parts' => ['in_service', 'rejected'], 'in_service' => ['ready', 'awaiting_parts'], 'ready' => ['closed'], 'closed' => [], 'rejected' => []],
                        'fields' => [
                            'product_name' => ['label' => 'نام کالا', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'store_sku' => ['label' => 'SKU کالای مرجع در Store', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'serial_number' => ['label' => 'شماره سریال', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'issue_summary' => ['label' => 'شرح درخواست', 'type' => 'textarea', 'required' => true, 'rules' => ['required', 'string', 'max:1200']],
                            'warranty_reference' => ['label' => 'مرجع ضمانت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'purchase_reference' => ['label' => 'مرجع خرید اولیه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'rma_reference' => ['label' => 'مرجع درخواست RMA نزد ارائه‌دهنده', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'rma_supplier_code' => ['label' => 'کد مرکز خدمات/تأمین‌کننده RMA در Operations', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'resolution_type' => ['label' => 'نوع نتیجه خدمات', 'type' => 'select', 'required' => false, 'option_labels' => ['repair' => 'تعمیر', 'replacement' => 'تعویض', 'advice' => 'مشاوره', 'rejected' => 'رد درخواست'],
                                'options' => ['repair', 'replacement', 'advice', 'rejected'], 'rules' => ['nullable', 'string', 'in:repair,replacement,advice,rejected']],
                            'inspection_summary' => ['label' => 'خلاصه بررسی فنی', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1200']],
                        ],
                    ],
                ],
            ],

            'stone_processing' => [
                'title' => 'سنگ‌بری و سنگ‌فروشی',
                'description' => 'ثبت سفارش سنگ، مشخصات قطعه، ابعاد، برآورد و کنترل کیفیت؛ بدون دستور کار ماشین‌آلات.',
                'record_types' => [
                    'stone_job' => [
                        'label' => 'سفارش سنگ',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'measured' => 'اندازه‌گیری ثبت شد', 'quoted' => 'برآورد ارائه شد', 'approved' => 'تأیید مشتری', 'in_process' => 'در حال آماده‌سازی', 'quality_check' => 'کنترل کیفیت', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['draft' => ['measured', 'cancelled'], 'measured' => ['quoted', 'cancelled'], 'quoted' => ['approved', 'cancelled'], 'approved' => ['in_process', 'cancelled'], 'in_process' => ['quality_check'], 'quality_check' => ['in_process', 'ready'], 'ready' => ['delivered'], 'delivered' => [], 'cancelled' => []],
                        'fields' => [
                            'stone_type' => ['label' => 'نوع سنگ', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'finish_type' => ['label' => 'نوع پرداخت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'length_mm' => ['label' => 'طول (میلی‌متر)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:30000']],
                            'width_mm' => ['label' => 'عرض (میلی‌متر)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:30000']],
                            'thickness_mm' => ['label' => 'ضخامت (میلی‌متر)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'gt:0', 'max:1000']],
                            'diameter_mm' => ['label' => 'قطر (میلی‌متر)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'gt:0', 'max:30000']],
                            'area_sqm' => ['label' => 'مساحت (مترمربع، ثبت‌شده)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:1000000']],
                            'quality_check_reference' => ['label' => 'مرجع کنترل کیفیت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'quantity' => ['label' => 'تعداد یا مقدار', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000']],
                            'unit' => ['label' => 'واحد', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                        ],
                    ],
                ],
            ],
            'currency_exchange' => [
                'title' => 'دفتر خدمات ارزی',
                'description' => 'ثبت و پیگیری درخواست و مستندات اداری؛ نرخ‌گذاری، اجرای تبدیل ارز، دریافت/پرداخت و تسویه در این گردش‌کار انجام نمی‌شود و نیازمند مجوز و اتصال قانونی جداگانه است.',
                'record_types' => [
                    'exchange_service_case' => [
                        'label' => 'درخواست خدمات ارزی',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'دریافت درخواست', 'compliance_review' => 'بررسی انطباق', 'documents_pending' => 'در انتظار مدارک', 'external_quote_recorded' => 'مرجع پیشنهاد ثبت شد', 'authorized_for_external_service' => 'تأیید مرجع مجاز ثبت شد', 'closed' => 'پرونده بسته شد', 'rejected' => 'ردشده'],
                        'transitions' => ['received' => ['compliance_review', 'rejected'], 'compliance_review' => ['documents_pending', 'external_quote_recorded', 'rejected'], 'documents_pending' => ['compliance_review', 'rejected'], 'external_quote_recorded' => ['authorized_for_external_service', 'rejected'], 'authorized_for_external_service' => ['closed'], 'closed' => [], 'rejected' => []],
                        'fields' => [
                            'service_reference' => ['label' => 'شناسه درخواست', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:80']],
                            'requested_service' => ['label' => 'نوع خدمت درخواستی', 'type' => 'select', 'required' => true, 'option_labels' => ['information' => 'دریافت اطلاعات', 'account_documentation' => 'راهنمایی اسناد اداری', 'licensed_provider_referral' => 'ارجاع به ارائه‌دهنده مجاز'],
                                'options' => ['information', 'account_documentation', 'licensed_provider_referral'], 'rules' => ['required', 'string', 'in:information,account_documentation,licensed_provider_referral']],
                            'source_currency' => ['label' => 'ارز مبدأ (کد)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'size:3']],
                            'target_currency' => ['label' => 'ارز مقصد (کد)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'size:3']],
                            'provider_reference' => ['label' => 'مرجع ارائه‌دهنده مجاز', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'compliance_reference' => ['label' => 'مرجع بررسی انطباق', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'documents_reference' => ['label' => 'مرجع نگهداری مستندات', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                        ],
                    ],
                ],
            ],
            'retail_trade' => [
                'title' => 'مدیریت تخصصی کالا و سفارش فروشگاهی',
                'description' => 'ثبت ویژگی‌های تکمیلی کالا و پیگیری سفارش ویژه؛ ثبت خرید، فروش، موجودی و اسناد مالی در ماژول اصلی Store باقی می‌ماند.',
                'record_types' => [
                    'item_specification' => [
                        'label' => 'مشخصات تکمیلی کالا',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'active' => 'فعال', 'discontinued' => 'توقف عرضه', 'archived' => 'بایگانی'],
                        'transitions' => ['draft' => ['active', 'archived'], 'active' => ['discontinued', 'archived'], 'discontinued' => ['active', 'archived'], 'archived' => []],
                        'fields' => [
                            'sku_reference' => ['label' => 'مرجع کالا در انبار', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'brand' => ['label' => 'برند', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'model' => ['label' => 'مدل یا سری', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'variant' => ['label' => 'گونه یا ویژگی کالا', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:160']],
                            'size' => ['label' => 'سایز یا اندازه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'color' => ['label' => 'رنگ', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'material' => ['label' => 'جنس یا متریال', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'grade' => ['label' => 'درجه یا سری ساخت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'unit' => ['label' => 'واحد اصلی کالا', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:24']],
                            'packaging_unit' => ['label' => 'واحد بسته‌بندی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:24']],
                            'serial_number' => ['label' => 'شماره سریال (در صورت نیاز)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'warranty_reference' => ['label' => 'مرجع ضمانت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'expires_on' => ['label' => 'تاریخ انقضا', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'technical_specification' => ['label' => 'مشخصات تکمیلی', 'type' => 'textarea', 'required' => false, 'rules' => ['nullable', 'string', 'max:1500']],
                        ],
                    ],
                    'auto_part' => [
                        'label' => 'قطعه و لوازم یدکی',
                        'initial_status' => 'active',
                        'statuses' => ['active' => 'قابل عرضه', 'back_order' => 'در انتظار تأمین', 'discontinued' => 'توقف عرضه', 'archived' => 'بایگانی'],
                        'transitions' => ['active' => ['back_order', 'discontinued', 'archived'], 'back_order' => ['active', 'discontinued', 'archived'], 'discontinued' => ['active', 'archived'], 'archived' => []],
                        'fields' => [
                            'sku_reference' => ['label' => 'مرجع کالا در انبار', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'part_number' => ['label' => 'شماره فنی قطعه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'oem_reference' => ['label' => 'مرجع OEM', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'vehicle_fitment_reference' => ['label' => 'مرجع سازگاری خودرو', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:150']],
                            'brand' => ['label' => 'برند قطعه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'supplier_reference' => ['label' => 'مرجع تأمین‌کننده', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'valuable_item' => [
                        'label' => 'کالای ارزشمند و زینتی',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'active' => 'فعال', 'reserved' => 'رزروشده', 'sold' => 'فروخته‌شده', 'withdrawn' => 'خارج از عرضه'],
                        'transitions' => ['draft' => ['active', 'withdrawn'], 'active' => ['reserved', 'sold', 'withdrawn'], 'reserved' => ['active', 'sold', 'withdrawn'], 'sold' => [], 'withdrawn' => ['active']],
                        'fields' => [
                            'sku_reference' => ['label' => 'شناسه کالا', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'material' => ['label' => 'جنس یا فلز', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:80']],
                            'weight_grams' => ['label' => 'وزن ثبت‌شده (گرم)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'gt:0', 'max:100000']],
                            'purity_reference' => ['label' => 'مرجع عیار یا خلوص', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'stone_reference' => ['label' => 'مشخصات سنگ یا نگین', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'serial_number' => ['label' => 'شماره سریال یا شناسه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'custody_reference' => ['label' => 'مرجع ثبت تحویل/امانت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'expiry_lot' => [
                        'label' => 'سری ساخت و تاریخ مصرف',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'دریافت‌شده', 'available' => 'قابل عرضه', 'quality_hold' => 'توقف کنترل کیفیت', 'expired' => 'منقضی', 'withdrawn' => 'از عرضه خارج شد'],
                        'transitions' => ['received' => ['available', 'quality_hold', 'withdrawn'], 'available' => ['quality_hold', 'expired', 'withdrawn'], 'quality_hold' => ['available', 'withdrawn'], 'expired' => ['withdrawn'], 'withdrawn' => []],
                        'fields' => [
                            'sku_reference' => ['label' => 'مرجع کالا', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'lot_reference' => ['label' => 'شناسه سری ساخت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'received_on' => ['label' => 'تاریخ دریافت', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'expires_on' => ['label' => 'تاریخ انقضا', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date', 'after_or_equal:details.received_on']],
                            'quantity_received' => ['label' => 'مقدار دریافت', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000000']],
                            'unit' => ['label' => 'واحد', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                        ],
                    ],
                    'measured_goods' => [
                        'label' => 'کالای متراژی یا وزنی',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'quoted' => 'قیمت ارائه شد', 'confirmed' => 'تأیید مشتری', 'reserved' => 'رزروشده', 'fulfilled' => 'تکمیل و تحویل', 'cancelled' => 'لغوشده'],
                        'transitions' => ['draft' => ['quoted', 'cancelled'], 'quoted' => ['confirmed', 'cancelled'], 'confirmed' => ['reserved', 'fulfilled', 'cancelled'], 'reserved' => ['fulfilled', 'cancelled'], 'fulfilled' => [], 'cancelled' => []],
                        'fields' => [
                            'sku_reference' => ['label' => 'مرجع کالا در انبار', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'measurement_kind' => ['label' => 'نوع اندازه‌گیری', 'type' => 'select', 'required' => true, 'option_labels' => ['length' => 'طول', 'area' => 'مساحت', 'weight' => 'وزن', 'piece' => 'تعداد'],
                                'options' => ['length', 'area', 'weight', 'piece'], 'rules' => ['required', 'string', 'in:length,area,weight,piece']],
                            'measured_quantity' => ['label' => 'مقدار اندازه‌گیری‌شده', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000000']],
                            'unit' => ['label' => 'واحد اندازه‌گیری', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                            'width_mm' => ['label' => 'عرض (میلی‌متر)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'gt:0', 'max:30000']],
                            'length_mm' => ['label' => 'طول (میلی‌متر)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'gt:0', 'max:30000']],
                            'weight_kg' => ['label' => 'وزن (کیلوگرم)', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'gt:0', 'max:100000000']],
                            'grade' => ['label' => 'درجه یا سری کالا', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                        ],
                    ],
                    'special_order' => [
                        'label' => 'سفارش ویژه مشتری',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'quoted' => 'برآورد ارائه شد', 'confirmed' => 'تأیید مشتری', 'in_preparation' => 'در حال آماده‌سازی', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل‌شده', 'returned' => 'برگشتی', 'cancelled' => 'لغوشده'],
                        'transitions' => ['draft' => ['quoted', 'cancelled'], 'quoted' => ['confirmed', 'cancelled'], 'confirmed' => ['in_preparation', 'cancelled'], 'in_preparation' => ['ready'], 'ready' => ['delivered', 'returned'], 'delivered' => ['returned'], 'returned' => [], 'cancelled' => []],
                        'fields' => [
                            'sku_reference' => ['label' => 'مرجع کالا', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'requested_variant' => ['label' => 'ویژگی یا تنوع درخواستی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:160']],
                            'quantity_requested' => ['label' => 'مقدار درخواستی', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000000']],
                            'unit' => ['label' => 'واحد', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                            'expected_ready_on' => ['label' => 'تاریخ آماده‌سازی', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'order_reference' => ['label' => 'مرجع سفارش اصلی Store', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'assembly_job' => [
                        'label' => 'سفارش مونتاژ دستگاه',
                        'initial_status' => 'planned',
                        'statuses' => ['planned' => 'برنامه‌ریزی‌شده', 'components_confirmed' => 'قطعات تأیید شد', 'assembling' => 'در حال مونتاژ', 'quality_check' => 'کنترل کیفیت', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['planned' => ['components_confirmed', 'cancelled'], 'components_confirmed' => ['assembling', 'cancelled'], 'assembling' => ['quality_check'], 'quality_check' => ['assembling', 'ready'], 'ready' => ['delivered'], 'delivered' => [], 'cancelled' => []],
                        'fields' => [
                            'device_reference' => ['label' => 'مرجع دستگاه در Store', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'target_model' => ['label' => 'مدل هدف', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'component_references' => ['label' => 'مراجع قطعات موردنیاز', 'type' => 'textarea', 'required' => true, 'rules' => ['required', 'string', 'max:1500']],
                            'assembly_reference' => ['label' => 'مرجع دستور مونتاژ سازمانی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'technician_reference' => ['label' => 'مرجع مسئول مونتاژ', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'quality_check_reference' => ['label' => 'مرجع کنترل کیفیت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'warranty_reference' => ['label' => 'مرجع ضمانت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                ],
            ],
            'contracting_projects' => [
                'title' => 'مدیریت اداری پروژه و پیمان',
                'description' => 'ثبت مشخصات پیمان، نقاط عطف، صورت‌وضعیت اداری و تأیید پیشرفت؛ ثبت هزینه، پرداخت، درآمد و سند مالی در ماژول Project Accounting و Finance انجام می‌شود.',
                'record_types' => [
                    'contract_record' => [
                        'label' => 'پرونده پیمان',
                        'initial_status' => 'draft',
                        'statuses' => ['draft' => 'پیش‌نویس', 'submitted' => 'ارائه‌شده', 'approved' => 'تأییدشده', 'in_progress' => 'در حال اجرا', 'valuation_pending' => 'در انتظار بررسی صورت‌وضعیت', 'certified' => 'پیشرفت تأیید شد', 'completed' => 'تکمیل‌شده', 'suspended' => 'متوقف', 'cancelled' => 'لغوشده'],
                        'transitions' => ['draft' => ['submitted', 'cancelled'], 'submitted' => ['approved', 'draft', 'cancelled'], 'approved' => ['in_progress', 'suspended'], 'in_progress' => ['valuation_pending', 'completed', 'suspended'], 'valuation_pending' => ['certified', 'in_progress'], 'certified' => ['in_progress', 'completed'], 'completed' => [], 'suspended' => ['in_progress', 'cancelled'], 'cancelled' => []],
                        'fields' => [
                            'contract_reference' => ['label' => 'شناسه پیمان', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'client_reference' => ['label' => 'مرجع کارفرما', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'contract_type' => ['label' => 'نوع پیمان', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'site_location' => ['label' => 'محل پروژه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:180']],
                            'start_date' => ['label' => 'تاریخ شروع', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'due_date' => ['label' => 'تاریخ هدف', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date', 'after_or_equal:details.start_date']],
                            'progress_percent' => ['label' => 'درصد پیشرفت ثبت‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100']],
                            'milestone_reference' => ['label' => 'مرجع نقطه عطف', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'valuation_reference' => ['label' => 'مرجع صورت‌وضعیت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'approval_reference' => ['label' => 'مرجع تأیید ناظر/کارفرما', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                ],
            ],
            'food_retail' => [
                'title' => 'فروش مواد غذایی و فرآورده‌های پروتئینی',
                'description' => 'مدیریت محموله، سری ساخت، تاریخ مصرف و وضعیت عرضه؛ فروش و موجودی مالی در Store باقی می‌ماند.',
                'record_types' => [
                    'food_lot' => [
                        'label' => 'محموله مواد غذایی',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'دریافت‌شده', 'inspected' => 'بررسی اولیه', 'available' => 'آماده عرضه', 'quality_hold' => 'توقف کنترل کیفیت', 'expired' => 'منقضی', 'sold_out' => 'تمام‌شده', 'withdrawn' => 'از عرضه خارج شد'],
                        'transitions' => ['received' => ['inspected', 'quality_hold', 'withdrawn'], 'inspected' => ['available', 'quality_hold', 'withdrawn'], 'available' => ['quality_hold', 'expired', 'sold_out', 'withdrawn'], 'quality_hold' => ['available', 'withdrawn'], 'expired' => ['withdrawn'], 'sold_out' => [], 'withdrawn' => []],
                        'fields' => [
                            'product_reference' => ['label' => 'مرجع کالا در Store', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'store_sku' => ['label' => 'SKU کالای متصل در Store (اختیاری)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'lot_reference' => ['label' => 'شناسه محموله یا سری ساخت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'supplier_reference' => ['label' => 'مرجع تأمین‌کننده', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'supplier_code' => ['label' => 'کد تأمین‌کننده متصل در Operations (اختیاری)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:64']],
                            'received_on' => ['label' => 'تاریخ دریافت', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'expires_on' => ['label' => 'تاریخ مصرف/انقضا', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date', 'after_or_equal:details.received_on']],
                            'quantity_received' => ['label' => 'مقدار دریافت‌شده', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000000']],
                            'unit' => ['label' => 'واحد', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                            'quality_reference' => ['label' => 'مرجع بررسی کیفیت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                    'food_batch' => [
                        'label' => 'بچ آماده‌سازی یا تولید خوراکی',
                        'initial_status' => 'planned',
                        'statuses' => ['planned' => 'برنامه‌ریزی‌شده', 'preparing' => 'در حال آماده‌سازی', 'produced' => 'تولید شد', 'quality_hold' => 'در انتظار کنترل کیفیت', 'released' => 'آماده عرضه', 'withdrawn' => 'از عرضه خارج شد'],
                        'transitions' => ['planned' => ['preparing', 'withdrawn'], 'preparing' => ['produced', 'withdrawn'], 'produced' => ['quality_hold', 'released'], 'quality_hold' => ['released', 'withdrawn'], 'released' => ['withdrawn'], 'withdrawn' => []],
                        'fields' => [
                            'product_reference' => ['label' => 'مرجع محصول در Store', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'store_sku' => ['label' => 'SKU محصول متصل در Store (اختیاری)', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:80']],
                            'recipe_reference' => ['label' => 'مرجع دستور تهیه', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'batch_reference' => ['label' => 'شناسه بچ', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'planned_quantity' => ['label' => 'مقدار برنامه‌ریزی‌شده', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000000']],
                            'actual_quantity' => ['label' => 'مقدار آماده‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100000000']],
                            'waste_quantity' => ['label' => 'مقدار پرت ثبت‌شده', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100000000']],
                            'unit' => ['label' => 'واحد', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                            'production_date' => ['label' => 'تاریخ تولید', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                            'best_before' => ['label' => 'بهترین زمان مصرف', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date', 'after_or_equal:details.production_date']],
                            'quality_check_reference' => ['label' => 'مرجع کنترل کیفیت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                ],
            ],
            'print_service' => [
                'title' => 'چاپ، فتوکپی و خدمات تکثیر',
                'description' => 'مدیریت سفارش چاپ، مشخصات خروجی، تعداد، کاغذ، صحافی یا تکمیل و تحویل.',
                'record_types' => [
                    'print_job' => [
                        'label' => 'سفارش چاپ و تکثیر',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'دریافت سفارش', 'quoted' => 'برآورد ارائه شد', 'approved' => 'تأیید مشتری', 'in_production' => 'در حال انجام', 'finishing' => 'در مرحله تکمیل', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['received' => ['quoted', 'cancelled'], 'quoted' => ['approved', 'cancelled'], 'approved' => ['in_production', 'cancelled'], 'in_production' => ['finishing', 'ready'], 'finishing' => ['ready'], 'ready' => ['delivered'], 'delivered' => [], 'cancelled' => []],
                        'fields' => [
                            'print_product' => ['label' => 'نوع کار چاپی', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'paper_size' => ['label' => 'قطع یا اندازه کاغذ', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:40']],
                            'color_mode' => ['label' => 'نوع چاپ', 'type' => 'select', 'required' => false, 'option_labels' => ['mono' => 'سیاه‌وسفید', 'color' => 'رنگی'],
                                'options' => ['mono', 'color'], 'rules' => ['nullable', 'string', 'in:mono,color']],
                            'page_count' => ['label' => 'تعداد صفحه', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'integer', 'min:1', 'max:100000']],
                            'copy_count' => ['label' => 'تعداد نسخه', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:100000']],
                            'finishing_type' => ['label' => 'نوع تکمیل یا صحافی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'file_reference' => ['label' => 'مرجع فایل سفارش', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'promised_date' => ['label' => 'تاریخ تحویل', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                        ],
                    ],
                ],
            ],
            'hvac_service' => [
                'title' => 'خدمات گرمایش، سرمایش و تهویه',
                'description' => 'پذیرش درخواست سرویس تجهیزات، برنامه‌ریزی بازدید و پیگیری خدمات؛ بدون راهنمای نصب یا دستکاری تجهیزات.',
                'record_types' => [
                    'service_order' => [
                        'label' => 'سفارش خدمات تأسیسات',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'دریافت درخواست', 'scheduled' => 'بازدید برنامه‌ریزی شد', 'inspected' => 'بازدید ثبت شد', 'quoted' => 'برآورد ارائه شد', 'approved' => 'تأیید مشتری', 'in_service' => 'در حال انجام', 'ready' => 'آماده تحویل', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['received' => ['scheduled', 'cancelled'], 'scheduled' => ['inspected', 'cancelled'], 'inspected' => ['quoted', 'cancelled'], 'quoted' => ['approved', 'cancelled'], 'approved' => ['in_service', 'cancelled'], 'in_service' => ['ready'], 'ready' => ['completed'], 'completed' => [], 'cancelled' => []],
                        'fields' => [
                            'equipment_category' => ['label' => 'گروه تجهیز', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'equipment_reference' => ['label' => 'شناسه تجهیز', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'serial_number' => ['label' => 'شماره سریال', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'site_location' => ['label' => 'محل ارائه خدمت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:180']],
                            'service_summary' => ['label' => 'شرح درخواست', 'type' => 'textarea', 'required' => true, 'rules' => ['required', 'string', 'max:1200']],
                            'technician_name' => ['label' => 'مسئول خدمات', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'warranty_reference' => ['label' => 'مرجع ضمانت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],
                ],
            ],
            'catering_service' => [
                'title' => 'تهیه غذا و خدمات پذیرایی',
                'description' => 'مدیریت سفارش تهیه غذا، رویداد، تعداد مهمان، برنامه آماده‌سازی و تحویل.',
                'record_types' => [
                    'catering_order' => [
                        'label' => 'سفارش تهیه غذا',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'دریافت سفارش', 'quoted' => 'برآورد ارائه شد', 'confirmed' => 'تأیید مشتری', 'planned' => 'برنامه‌ریزی‌شده', 'preparing' => 'در حال آماده‌سازی', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل‌شده', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['received' => ['quoted', 'cancelled'], 'quoted' => ['confirmed', 'cancelled'], 'confirmed' => ['planned', 'cancelled'], 'planned' => ['preparing', 'cancelled'], 'preparing' => ['ready'], 'ready' => ['delivered'], 'delivered' => ['completed'], 'completed' => [], 'cancelled' => []],
                        'fields' => [
                            'event_reference' => ['label' => 'شناسه رویداد یا سفارش', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:100']],
                            'event_date' => ['label' => 'تاریخ رویداد', 'type' => 'date', 'required' => true, 'rules' => ['required', 'date']],
                            'guest_count' => ['label' => 'تعداد مهمان', 'type' => 'number', 'required' => true, 'rules' => ['required', 'integer', 'min:1', 'max:100000']],
                            'menu_reference' => ['label' => 'مرجع منو یا سفارش اقلام', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'service_location' => ['label' => 'محل ارائه خدمت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:180']],
                            'delivery_time' => ['label' => 'زمان تحویل', 'type' => 'datetime-local', 'required' => false, 'rules' => ['nullable', 'date']],
                            'preparation_reference' => ['label' => 'مرجع برنامه آماده‌سازی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'food_safety_check_reference' => ['label' => 'مرجع کنترل ایمنی غذایی', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                        ],
                    ],

                ],
            ],
            'general_service' => [
                'title' => 'سایر مشاغل خدماتی',
                'description' => 'قالب عمومی برای مشاغل خدماتی که هنوز گردش‌کار اختصاصی تأییدشده ندارند.',
                'record_types' => [
                    'service_case' => [
                        'label' => 'پرونده خدمت',
                        'initial_status' => 'received',
                        'statuses' => ['received' => 'ثبت‌شده', 'scheduled' => 'برنامه‌ریزی‌شده', 'in_progress' => 'در حال انجام', 'waiting_customer' => 'در انتظار مشتری', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['received' => ['scheduled', 'cancelled'], 'scheduled' => ['in_progress', 'cancelled'], 'in_progress' => ['waiting_customer', 'completed'], 'waiting_customer' => ['in_progress', 'cancelled'], 'completed' => [], 'cancelled' => []],
                        'fields' => [
                            'service_category' => ['label' => 'دسته خدمت', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:120']],
                            'assigned_professional' => ['label' => 'مسئول ارائه خدمت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
                            'service_summary' => ['label' => 'شرح درخواست', 'type' => 'textarea', 'required' => true, 'rules' => ['required', 'string', 'max:1200']],
                            'requested_for' => ['label' => 'تاریخ موردنظر', 'type' => 'date', 'required' => false, 'rules' => ['nullable', 'date']],
                        ],
                    ],
                ],
            ],
            'general_manufacturing' => [
                'title' => 'سایر واحدهای تولیدی',
                'description' => 'قالب عمومی ثبت سفارش تولید، مقدار برنامه و واقعی، ضایعات و کنترل کیفیت.',
                'record_types' => [
                    'production_job' => [
                        'label' => 'سفارش تولید',
                        'initial_status' => 'planned',
                        'statuses' => ['planned' => 'برنامه‌ریزی‌شده', 'in_progress' => 'در حال تولید', 'quality_hold' => 'در انتظار کنترل کیفیت', 'released' => 'آزادشده', 'cancelled' => 'لغوشده'],
                        'transitions' => ['planned' => ['in_progress', 'cancelled'], 'in_progress' => ['quality_hold', 'released'], 'quality_hold' => ['in_progress', 'released'], 'released' => [], 'cancelled' => []],
                        'fields' => [
                            'product_name' => ['label' => 'محصول', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:140']],
                            'planned_quantity' => ['label' => 'مقدار برنامه‌ریزی‌شده', 'type' => 'number', 'required' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:100000000']],
                            'actual_quantity' => ['label' => 'مقدار تولید واقعی', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:100000000']],
                            'waste_quantity' => ['label' => 'مقدار ضایعات', 'type' => 'number', 'required' => false, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100000000']],
                            'quality_check_reference' => ['label' => 'مرجع کنترل کیفیت', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'manufacturing_order_reference' => ['label' => 'شماره سفارش تکمیل‌شده در ماژول تولید', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:64']],
                            'manufacturing_product_sku' => ['label' => 'شناسه کالای متصل به سفارش تولید', 'type' => 'text', 'required' => false, 'rules' => ['nullable', 'string', 'max:100']],
                            'unit' => ['label' => 'واحد سنجش', 'type' => 'text', 'required' => true, 'rules' => ['required', 'string', 'max:24']],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function forDomain(string $domain): array
    {
        $definition = self::domains()[$domain] ?? null;

        if ($definition === null) {
            throw new InvalidArgumentException('The selected Industry workflow domain is not registered.');
        }

        return ['key' => $domain, ...$definition];
    }

    /** @return array<string, mixed> */
    public static function forProfile(array $profile): array
    {
        $domain = $profile['workflow_domain'] ?? null;

        if (! is_string($domain) || $domain === '') {
            throw new InvalidArgumentException('The Workspace profile does not declare an Industry workflow domain.');
        }

        $definition = self::forDomain($domain);
        $profileId = (string) ($profile['id'] ?? '');
        $allowedRecordTypes = self::PROFILE_RECORD_TYPE_ALLOWLISTS[$profileId] ?? null;

        if ($allowedRecordTypes !== null) {
            $unknownTypes = array_values(array_diff($allowedRecordTypes, array_keys($definition['record_types'])));

            if ($unknownTypes !== []) {
                throw new InvalidArgumentException('The Workspace profile declares an unknown Industry workflow record type.');
            }

            $profileRecordTypes = [];

            foreach ($allowedRecordTypes as $recordType) {
                $profileRecordTypes[$recordType] = $definition['record_types'][$recordType];
            }

            $definition['record_types'] = $profileRecordTypes;
        }

        $definition['workflow_title'] = $definition['title'];
        $definition['title'] = (string) ($profile['name'] ?? $definition['title']);
        $definition['profile_name'] = (string) ($profile['name'] ?? $definition['title']);

        return $definition;
    }

    /** @return array<string, mixed> */
    public static function forRecordType(string $domain, string $recordType): array
    {
        $definition = self::forDomain($domain);
        $record = $definition['record_types'][$recordType] ?? null;

        if (! is_array($record)) {
            throw new InvalidArgumentException('The selected record type is not supported by this Industry workflow.');
        }

        return ['key' => $recordType, ...$record];
    }

    /**
     * Reviewed, non-free-text fields that are safe to include in this domain's
     * operational CSV export.
     *
     * @return array<string, string> field key => localized label
     */
    public static function reportExportFields(string $domain, string $recordType): array
    {
        $record = self::forRecordType($domain, $recordType);
        $allowedKeys = self::REPORT_EXPORT_FIELD_ALLOWLISTS[$domain][$recordType] ?? [];
        $fields = [];

        foreach ($allowedKeys as $key) {
            $field = $record['fields'][$key] ?? null;

            if (! is_array($field) || ! isset($field['label'], $field['type'])) {
                throw new InvalidArgumentException(
                    'An Industry report field is not defined by its record schema.',
                );
            }

            if (in_array($field['type'], ['textarea', 'richtext', 'file'], true)) {
                throw new InvalidArgumentException(
                    'Free-text or file fields cannot be added to Industry report exports.',
                );
            }

            $fields[$key] = (string) $field['label'];
        }

        return $fields;
    }

    /** @return array<string, mixed> */
    public static function createRules(string $domain, string $recordType): array
    {
        $record = self::forRecordType($domain, $recordType);
        $rules = [
            'title' => (
                $domain === 'medical_practice'
                || ($domain === 'sports_facility' && $recordType === 'attendance_entry')
                || ($domain === 'auto_service' && in_array($recordType, ['part_request', 'labor_entry'], true))
            ) ? ['prohibited'] : ['required', 'string', 'max:180'],
            'contact_name' => (
                $domain === 'medical_practice'
                || ($domain === 'sports_facility' && $recordType === 'attendance_entry')
                || ($domain === 'auto_service' && in_array($recordType, ['part_request', 'labor_entry'], true))
            ) ? ['prohibited'] : ['nullable', 'string', 'max:180'],
            'contact_phone' => (
                $domain === 'medical_practice'
                || ($domain === 'sports_facility' && $recordType === 'attendance_entry')
                || ($domain === 'auto_service' && in_array($recordType, ['part_request', 'labor_entry'], true))
            ) ? ['prohibited'] : ['nullable', 'string', 'max:40'],
            'scheduled_at' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date'],
            'quantity' => $domain === 'currency_exchange'
                ? ['prohibited']
                : ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'unit' => $domain === 'currency_exchange'
                ? ['prohibited']
                : ['nullable', 'string', 'max:24'],
            'amount' => $domain === 'currency_exchange'
                ? ['prohibited']
                : ['nullable', 'numeric', 'min:0', 'max:100000000000'],
            'currency' => $domain === 'currency_exchange'
                ? ['prohibited']
                : ['nullable', 'string', 'size:3'],
            'idempotency_key' => ['required', 'string', 'min:20', 'max:100'],
            'details' => ['sometimes', 'array:'.implode(',', array_keys($record['fields']))],
        ];

        foreach ($record['fields'] as $key => $field) {
            $rules['details.'.$key] = $field['rules'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function normalizeDetails(string $domain, string $recordType, array $details): array
    {
        $record = self::forRecordType($domain, $recordType);
        $unknown = array_values(array_diff(array_keys($details), array_keys($record['fields'])));

        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown Industry workflow detail fields were supplied.');
        }

        $normalized = [];

        foreach ($details as $key => $value) {
            $field = $record['fields'][$key];

            if (is_string($value) && $field['type'] !== 'datetime-local') {
                $value = trim($value);
            }

            if ($value === null || $value === '') {
                continue;
            }

            if ($field['type'] === 'number' && is_numeric($value)) {
                $hasDecimalRule = array_filter(
                    $field['rules'] ?? [],
                    static fn ($rule): bool => is_string($rule) && str_starts_with($rule, 'decimal:'),
                ) !== [];

                if (in_array('integer', $field['rules'] ?? [], true)) {
                    $value = (int) $value;
                } elseif ($hasDecimalRule) {
                    // Preserve schema-declared decimal precision in JSON details.
                    $value = Decimal::add((string) $value, '0');
                } else {
                    $value = 0 + $value;
                }
            } elseif ($field['type'] === 'date' && is_string($value)) {
                $value = CarbonImmutable::parse($value)->toDateString();
            } elseif ($field['type'] === 'datetime-local' && is_string($value)) {
                $value = CarbonImmutable::parse($value)->format('Y-m-d H:i:s');
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /** @return list<string> */
    public static function allowedTransitions(string $domain, string $recordType, string $status): array
    {
        $record = self::forRecordType($domain, $recordType);

        return $record['transitions'][$status] ?? [];
    }
}
