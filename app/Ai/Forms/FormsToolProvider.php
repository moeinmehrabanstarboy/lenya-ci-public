<?php

namespace App\Ai\Forms;

use App\Ai\Contracts\AiToolProvider;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class FormsToolProvider implements AiToolProvider
{
    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            return [];
        }

        $forms = app(FormRegistry::class)->availableTo($trustedContext);
        $formKeys = array_values(array_filter(
            array_column($forms, 'key'),
            static fn (mixed $key): bool => is_string($key) && $key !== '',
        ));

        if ($formKeys === []) {
            return [];
        }

        return [[
            'key' => 'forms.draft.create',
            'description' => 'Create a temporary draft for one of the currently authorized workspace forms. Include only values explicitly supplied by the user; omit unknown values. This does not create a business record or approve any action.',
            'requires_approval' => false,
            'parameters' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['form_key', 'fields'],
                'properties' => [
                    'form_key' => ['type' => 'string', 'enum' => $formKeys],
                    'fields' => [
                        'type' => 'object',
                        'description' => 'A map of field keys to values explicitly supplied by the user. Do not invent missing values.',
                        'additionalProperties' => true,
                    ],
                ],
            ],
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'forms.draft.create') {
            throw new InvalidArgumentException('Unknown form tool.');
        }

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            throw new AuthorizationException('Workspace scope is required to create a form draft.');
        }

        $formKey = $arguments['form_key'] ?? null;
        $fields = $arguments['fields'] ?? null;

        if (! is_string($formKey) || ! is_array($fields)) {
            throw ValidationException::withMessages([
                'form' => 'فرم و مقادیر اولیه معتبر نیستند.',
            ]);
        }

        $forms = app(FormRegistry::class)->availableTo($trustedContext);
        $definition = null;

        foreach ($forms as $form) {
            if (($form['key'] ?? null) === $formKey) {
                $definition = $form;
                break;
            }
        }

        if (! is_array($definition)) {
            throw new AuthorizationException('The requested form is not available to this user.');
        }

        $actor = $trustedContext['user'] ?? null;
        $conversationId = $trustedContext['conversation_id'] ?? null;
        $requestId = $trustedContext['request_id'] ?? null;

        if (! $actor || ! is_string($conversationId) || ! is_string($requestId)) {
            throw new AuthorizationException('A trusted conversation and request context is required.');
        }

        $idempotencyKey = hash('sha256', implode(':', [
            'lenya-ai-form-draft',
            (string) $actor->getAuthIdentifier(),
            $conversationId,
            $requestId,
            $formKey,
        ]));

        $drafts = app(FormDraftService::class);
        $draft = $drafts->create($formKey, $fields, $idempotencyKey, $trustedContext);
        $draftData = is_array($draft->draft_data) ? $draft->draft_data : [];
        $draftFields = [];

        foreach (($definition['fields'] ?? []) as $key => $field) {
            if (! is_string($key) || ! is_array($field)) {
                continue;
            }

            $rawType = (string) ($field['type'] ?? 'text');
            $type = in_array($rawType, ['text', 'number', 'date', 'textarea', 'select'], true)
                ? $rawType
                : ($rawType === 'boolean' || $rawType === 'checkbox' ? 'checkbox' : 'text');
            $value = $draftData[$key] ?? ($field['default'] ?? null);

            if (! is_string($value) && ! is_numeric($value) && ! is_bool($value)) {
                $value = null;
            }

            $draftFields[] = [
                'key' => $key,
                'label' => (string) ($field['label'] ?? $key),
                'type' => $type,
                'required' => (bool) ($field['required'] ?? false),
                'readOnly' => false,
                'placeholder' => (string) ($field['placeholder'] ?? ''),
                'value' => $value,
                'options' => is_array($field['options'] ?? null) ? $field['options'] : [],
            ];
        }

        $missingFields = array_map(
            static fn (array $field): string => (string) ($field['label'] ?? $field['key'] ?? ''),
            $drafts->missingFieldsFor($draft, $trustedContext),
        );

        return [
            'draft' => [
                'id' => (string) $draft->public_id,
                'form_key' => $formKey,
                'title' => (string) $definition['title'],
                'description' => (string) $definition['description'],
                'status' => (string) $draft->status,
                'fields' => $draftFields,
                'missing_fields' => $missingFields,
                'validation_errors' => [],
                'expires_at' => $draft->expires_at?->toIso8601String(),
            ],
        ];
    }
}
