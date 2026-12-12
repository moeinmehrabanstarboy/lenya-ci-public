<?php

namespace App\Ai\Forms;

use App\Ai\Actions\ToolRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class FormRegistry
{
    /** @var array<string, array<string, mixed>> */
    private const FORMS = [
        'projects.project.create' => [
            'title' => 'ثبت پروژه',
            'description' => 'اطلاعات پایه پروژه را وارد کنید؛ ثبت نهایی فقط پس از پیش‌نمایش و تأیید انجام می‌شود.',
            'tool_key' => 'projects.project.create',
            'fields' => [
                'code' => [
                    'label' => 'کد پروژه',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'مثلاً PRJ-002',
                ],
                'title' => [
                    'label' => 'عنوان پروژه',
                    'type' => 'text',
                    'required' => true,
                ],
                'branch_id' => [
                    'label' => 'شناسه شعبه (اختیاری)',
                    'type' => 'number',
                    'required' => false,
                ],
                'client_party_id' => [
                    'label' => 'شناسه کارفرما (اختیاری)',
                    'type' => 'number',
                    'required' => false,
                ],
                'contractor_party_id' => [
                    'label' => 'شناسه پیمانکار (اختیاری)',
                    'type' => 'number',
                    'required' => false,
                ],
                'location' => [
                    'label' => 'محل اجرای پروژه',
                    'type' => 'text',
                    'required' => false,
                ],
                'starts_on' => [
                    'label' => 'تاریخ شروع',
                    'type' => 'date',
                    'required' => false,
                ],
                'ends_on' => [
                    'label' => 'تاریخ پایان',
                    'type' => 'date',
                    'required' => false,
                ],
            ],
        ],
        'workspace.branch.create' => [
            'title' => 'ایجاد شعبه',
            'description' => 'اطلاعات شعبه جدید را تکمیل و پیش از ثبت، پیش‌نمایش آن را بررسی کنید.',
            'tool_key' => 'workspace.branch.create',
            'fields' => [
                'name' => [
                    'label' => 'نام شعبه',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'مثلاً شعبه مرکزی',
                ],
                'code' => [
                    'label' => 'کد شعبه',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'مثلاً BR-002',
                ],
                'phone' => [
                    'label' => 'تلفن',
                    'type' => 'tel',
                    'required' => false,
                ],
                'email' => [
                    'label' => 'ایمیل',
                    'type' => 'email',
                    'required' => false,
                ],
                'country_code' => [
                    'label' => 'کد کشور',
                    'type' => 'text',
                    'required' => false,
                    'default' => 'IR',
                ],
                'province' => [
                    'label' => 'استان',
                    'type' => 'text',
                    'required' => false,
                ],
                'city' => [
                    'label' => 'شهر',
                    'type' => 'text',
                    'required' => false,
                ],
                'address' => [
                    'label' => 'نشانی',
                    'type' => 'textarea',
                    'required' => false,
                ],
                'postal_code' => [
                    'label' => 'کد پستی',
                    'type' => 'text',
                    'required' => false,
                ],
                'is_main' => [
                    'label' => 'شعبه اصلی',
                    'type' => 'boolean',
                    'required' => false,
                ],
                'status' => [
                    'label' => 'وضعیت',
                    'type' => 'select',
                    'required' => false,
                    'options' => [
                        ['value' => 'active', 'label' => 'فعال'],
                        ['value' => 'inactive', 'label' => 'غیرفعال'],
                    ],
                ],
            ],
        ],
        'workspace.branch.update' => [
            'title' => 'ویرایش مشخصات شعبه',
            'description' => 'ابتدا شعبه را از فهرست مجاز فضای کاری با نام انتخاب کنید. اگر چند شعبه نام یکسان دارند، کد شعبه را نیز از همان فهرست وارد کنید. سپس نام، استان یا شهر را تغییر دهید؛ اجرا فقط پس از پیش‌نمایش و تأیید انجام می‌شود.',
            'tool_key' => 'workspace.branch.update',
            'fields' => [
                'branch_name' => [
                    'label' => 'نام شعبه از فهرست مجاز',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'نام دقیق شعبه را از فهرست شعب بردارید',
                ],
                'branch_code' => [
                    'label' => 'کد شعبه (فقط در صورت نام تکراری)',
                    'type' => 'text',
                    'required' => false,
                    'placeholder' => 'برای تفکیک شعب هم‌نام',
                ],
                'name' => [
                    'label' => 'نام جدید شعبه',
                    'type' => 'text',
                    'required' => false,
                ],
                'province' => [
                    'label' => 'استان جدید',
                    'type' => 'text',
                    'required' => false,
                ],
                'city' => [
                    'label' => 'شهر جدید',
                    'type' => 'text',
                    'required' => false,
                ],
            ],
        ],
    ];

    public function __construct(
        private readonly ToolRegistry $tools,
    ) {}

    /** @return list<array<string, mixed>> */
    public function availableTo(array $trustedContext): array
    {
        $forms = [];

        foreach (array_keys(self::FORMS) as $formKey) {
            try {
                $definition = $this->definition($formKey);
                $this->tools->assertCanUse($definition['tool_key'], $trustedContext);
                $forms[] = $definition;
            } catch (AuthorizationException|ModelNotFoundException) {
                // Inaccessible tools do not reveal their corresponding forms.
            }
        }

        return $forms;
    }

    /** @return array<string, mixed> */
    public function definition(string $formKey): array
    {
        $form = self::FORMS[$formKey] ?? null;

        if ($form === null) {
            throw (new ModelNotFoundException)->setModel('AI form', [$formKey]);
        }

        $tool = $this->tools->definition($form['tool_key']);

        return [
            'key' => $formKey,
            'version' => '1.0.0',
            'title' => $form['title'],
            'description' => $form['description'],
            'tool_key' => $form['tool_key'],
            'fields' => $form['fields'],
            'input_schema' => $tool['input_schema'],
        ];
    }
}
