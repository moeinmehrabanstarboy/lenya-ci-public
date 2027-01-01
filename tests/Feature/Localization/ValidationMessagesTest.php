<?php

namespace Tests\Feature\Localization;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ValidationMessagesTest extends TestCase
{
    public function test_standard_validation_messages_follow_the_active_supported_locale(): void
    {
        $original = App::getLocale();

        try {
            $expectations = [
                'fa' => 'الزامی',
                'en' => 'required',
                'zh' => '必填',
                'fr' => 'obligatoire',
                'ru' => 'обязательно',
            ];

            foreach ($expectations as $locale => $expected) {
                App::setLocale($locale);

                $validator = Validator::make([], [
                    'name' => ['required'],
                ]);

                $message = $validator->errors()->first('name');

                $this->assertNotSame('', $message, "No validation message was returned for [{$locale}].");
                $this->assertStringContainsString(
                    $expected,
                    mb_strtolower($message, 'UTF-8'),
                    "Validation message was not localized for [{$locale}].",
                );
            }
        } finally {
            App::setLocale($original);
        }
    }

    public function test_ai_form_schema_messages_follow_the_active_supported_locale(): void
    {
        $original = App::getLocale();

        try {
            $expectations = [
                'fa' => 'عدد صحیح',
                'en' => 'integer',
                'zh' => '整数',
                'fr' => 'entier',
                'ru' => 'целым числом',
            ];

            foreach ($expectations as $locale => $expected) {
                App::setLocale($locale);

                $message = (string) __('validation.ai.integer', [
                    'attribute' => 'Amount',
                ]);

                $this->assertStringContainsString(
                    $expected,
                    mb_strtolower($message, 'UTF-8'),
                    "AI form validation message was not localized for [{$locale}].",
                );
            }
        } finally {
            App::setLocale($original);
        }
    }
}
