<?php

namespace App\Ai\Forms;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Contracts\IntentAwareAiContextProvider;

final class FormCatalogContextProvider implements AiContextProvider, IntentAwareAiContextProvider
{
    public function supportsContext(string $userMessage, string $conversationScope): bool
    {
        if ($conversationScope !== 'workspace') {
            return false;
        }

        return preg_match(
            '/form|draft|form field|template|فرم|پیش.?نویس|قالب فرم|فیلدهای فرم|تکمیل فرم|پر کردن فرم|ثبت درخواست|آماده‌سازی فرم/iu',
            $userMessage,
        ) === 1
            || preg_match(
                '/create|update|delete|approve|record|assign|ایجاد|ثبت|تغییر|ویرایش|حذف|تأیید|تخصیص|بساز|آماده کن|ذخیره کن/iu',
                $userMessage,
            ) === 1;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function buildContext(array $trustedContext): array
    {
        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            return [];
        }

        $forms = app(FormRegistry::class)->availableTo($trustedContext);
        $availableForms = [];

        foreach ($forms as $form) {
            $fields = [];

            foreach (($form['fields'] ?? []) as $key => $field) {
                if (! is_string($key) || ! is_array($field)) {
                    continue;
                }

                $fields[] = [
                    'key' => $key,
                    'label' => (string) ($field['label'] ?? $key),
                    'type' => (string) ($field['type'] ?? 'text'),
                    'required' => (bool) ($field['required'] ?? false),
                    'placeholder' => (string) ($field['placeholder'] ?? ''),
                    'options' => is_array($field['options'] ?? null) ? $field['options'] : [],
                ];
            }

            $availableForms[] = [
                'key' => (string) $form['key'],
                'title' => (string) $form['title'],
                'description' => (string) $form['description'],
                'fields' => $fields,
            ];
        }

        return $availableForms === [] ? [] : [
            'form_catalog' => [
                'trust_boundary' => 'server_authorized_form_metadata',
                'available_forms' => $availableForms,
            ],
        ];
    }
}
