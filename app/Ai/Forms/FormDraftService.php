<?php

namespace App\Ai\Forms;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\Exceptions\ToolSchemaValidationException;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Actions\ToolSchemaValidator;
use App\Ai\Forms\Models\AiFormDraft;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FormDraftService
{
    private const DRAFT_TTL_HOURS = 24;

    public function __construct(
        private readonly FormRegistry $forms,
        private readonly ToolRegistry $tools,
        private readonly ActionLifecycleService $actions,
        private readonly ToolSchemaValidator $validator,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $fields
     * @param  array<string, mixed>  $trustedContext
     */
    public function create(
        string $formKey,
        array $fields,
        string $idempotencyKey,
        array $trustedContext,
    ): AiFormDraft {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);
        $definition = $this->authorizedForm($formKey, $trustedContext);

        if (strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 128) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'The idempotency key must contain between 16 and 128 characters.',
            ]);
        }

        $this->validatePartialFields($definition, $fields);
        $idempotencyHash = hash_hmac('sha256', $idempotencyKey, (string) config('app.key'));
        $fieldsHash = hash('sha256', $this->canonicalJson($fields));

        $existing = $this->draftQuery($actor, $tenant, $workspace)
            ->where('idempotency_key_hash', $idempotencyHash)
            ->first();

        if ($existing) {
            $this->assertSameDraftRequest($existing, $formKey, $fieldsHash);

            return $existing;
        }

        try {
            return DB::transaction(function () use (
                $actor,
                $tenant,
                $workspace,
                $formKey,
                $definition,
                $fields,
                $idempotencyHash,
                $fieldsHash,
            ): AiFormDraft {
                return AiFormDraft::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'user_id' => $actor->getKey(),
                    'form_key' => $formKey,
                    'form_version' => (string) $definition['version'],
                    'status' => 'draft',
                    'idempotency_key_hash' => $idempotencyHash,
                    'fields_hash' => $fieldsHash,
                    'initial_fields_hash' => $fieldsHash,
                    'draft_data' => $fields,
                    'expires_at' => now()->addHours(self::DRAFT_TTL_HOURS),
                ]);
            });
        } catch (QueryException $exception) {
            $existing = $this->draftQuery($actor, $tenant, $workspace)
                ->where('idempotency_key_hash', $idempotencyHash)
                ->first();

            if (! $existing) {
                throw $exception;
            }

            $this->assertSameDraftRequest($existing, $formKey, $fieldsHash);

            return $existing;
        }
    }

    /** @param array<string, mixed> $fields
     * @param  array<string, mixed>  $trustedContext
     */
    public function update(
        string $publicId,
        array $fields,
        array $trustedContext,
    ): AiFormDraft {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        return DB::transaction(function () use (
            $publicId,
            $fields,
            $actor,
            $tenant,
            $workspace,
            $trustedContext,
        ): AiFormDraft {
            $draft = $this->draftQuery($actor, $tenant, $workspace)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            $definition = $this->authorizedForm($draft->form_key, $trustedContext);

            if ($draft->status !== 'draft' || $draft->expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'draft' => 'This form draft is no longer editable. Create a new draft.',
                ]);
            }

            $this->validatePartialFields($definition, $fields);
            $merged = $draft->draft_data ?? [];

            foreach ($fields as $key => $value) {
                if ($value === null) {
                    if (in_array($key, $definition['input_schema']['required'] ?? [], true)) {
                        throw ValidationException::withMessages([
                            'fields.'.$key => 'این فیلد الزامی است و نمی‌تواند خالی شود.',
                        ]);
                    }

                    unset($merged[$key]);

                    continue;
                }

                $merged[$key] = $value;
            }

            $this->validatePartialFields($definition, $merged);
            $draft->forceFill([
                'draft_data' => $merged,
                'fields_hash' => hash('sha256', $this->canonicalJson($merged)),
            ])->save();

            return $draft;
        }, 3);
    }

    /** @param array<string, mixed> $trustedContext
     * @return list<array{key: string, label: string}>
     */
    public function missingFieldsFor(AiFormDraft $draft, array $trustedContext): array
    {
        $definition = $this->authorizedForm($draft->form_key, $trustedContext);

        return $this->missingFields($definition, $draft->draft_data ?? []);
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{draft: AiFormDraft, action: AiActionRun}
     */
    public function preview(string $publicId, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        return DB::transaction(function () use (
            $publicId,
            $actor,
            $tenant,
            $workspace,
            $trustedContext,
        ): array {
            $draft = $this->draftQuery($actor, $tenant, $workspace)
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();
            $definition = $this->authorizedForm($draft->form_key, $trustedContext);

            if ($draft->status === 'previewed' && is_string($draft->action_public_id)) {
                return [
                    'draft' => $draft,
                    'action' => $this->actions->find($draft->action_public_id, $trustedContext),
                ];
            }

            if ($draft->status !== 'draft' || $draft->expires_at->isPast()) {
                if ($draft->expires_at->isPast() && $draft->status === 'draft') {
                    $draft->forceFill(['status' => 'expired'])->save();
                }

                throw ValidationException::withMessages([
                    'draft' => 'This form draft has expired or is no longer available for preview.',
                ]);
            }

            $missing = $this->missingFields($definition, $draft->draft_data ?? []);

            if ($missing !== []) {
                $errors = [];

                foreach ($missing as $field) {
                    $errors['fields.'.$field['key']] = 'این فیلد الزامی است.';
                }

                throw ValidationException::withMessages($errors);
            }

            $actionIdempotencyKey = hash_hmac(
                'sha256',
                'ai-form-preview:'.$draft->public_id,
                (string) config('app.key'),
            );
            $action = $this->actions->createPreview(
                $definition['tool_key'],
                $draft->draft_data ?? [],
                $actionIdempotencyKey,
                $trustedContext,
            );

            $draft->forceFill([
                'status' => 'previewed',
                'action_public_id' => $action->public_id,
                'snapshot_hash' => $action->snapshot_hash,
            ])->save();

            return [
                'draft' => $draft,
                'action' => $action,
            ];
        }, 3);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function trustedScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            throw new AuthorizationException('A trusted user, tenant and workspace context is required.');
        }

        if ($this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('The active tenant or workspace context is invalid.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function authorizedForm(string $formKey, array $trustedContext): array
    {
        $definition = $this->forms->definition($formKey);
        $this->tools->assertCanUse($definition['tool_key'], $trustedContext);

        return $definition;
    }

    /** @return Builder<AiFormDraft> */
    private function draftQuery(User $actor, Tenant $tenant, Workspace $workspace)
    {
        return AiFormDraft::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey());
    }

    /** @param array<string, mixed> $fields */
    private function validatePartialFields(array $definition, array $fields): void
    {
        $properties = $definition['input_schema']['properties'] ?? [];

        foreach ($fields as $key => $value) {
            if (! is_string($key) || ! array_key_exists($key, $properties)) {
                throw ValidationException::withMessages([
                    'fields.'.$key => 'این فیلد در فرم تعریف نشده است.',
                ]);
            }

            if ($value === null) {
                continue;
            }

            try {
                $this->validator->assertValid(
                    $properties[$key],
                    $value,
                    'fields.'.$key,
                );
            } catch (ToolSchemaValidationException $exception) {
                $errors = [];

                foreach ($exception->errors() as $fieldPath => $message) {
                    $fieldKey = Str::after($fieldPath, 'fields.');
                    $label = (string) ($definition['fields'][$fieldKey]['label'] ?? 'این فیلد');
                    $errors[$fieldPath] = $this->localizedValidationMessage($message, $label);
                }

                throw ValidationException::withMessages($errors);
            }
        }
    }

    private function localizedValidationMessage(string $message, string $label): string
    {
        $normalized = mb_strtolower($message, 'UTF-8');
        $reason = match (true) {
            str_contains($normalized, 'expected string.') => 'باید متن باشد.',
            str_contains($normalized, 'expected integer.') => 'باید عدد صحیح باشد.',
            str_contains($normalized, 'expected number.') => 'باید عدد باشد.',
            str_contains($normalized, 'expected boolean.') => 'باید به‌صورت بله یا خیر مشخص شود.',
            str_contains($normalized, 'valid iso date') => 'تاریخ معتبری با قالب سال-ماه-روز وارد کنید.',
            str_contains($normalized, 'valid email') => 'نشانی ایمیل معتبری وارد کنید.',
            str_contains($normalized, 'string length') => 'طول متن خارج از محدوده مجاز است.',
            str_contains($normalized, 'string format is invalid') => 'باید با قالب مجاز وارد شود.',
            str_contains($normalized, 'allowed values') => 'یکی از گزینه‌های مجاز را انتخاب کنید.',
            str_contains($normalized, 'below the allowed minimum') => 'از حداقل مجاز کمتر است.',
            str_contains($normalized, 'exceeds the allowed maximum') => 'از حداکثر مجاز بیشتر است.',
            str_contains($normalized, 'too many properties') => 'تعداد مقادیر بیش از حد مجاز است.',
            str_contains($normalized, 'contains too many items') => 'تعداد گزینه‌ها بیش از حد مجاز است.',
            str_contains($normalized, 'nested too deeply') => 'ساختار مقدار بیش از حد پیچیده است.',
            default => 'مقدار واردشده معتبر نیست.',
        };

        return "مقدار فیلد «{$label}» نامعتبر است؛ {$reason}";
    }

    /** @param array<string, mixed> $fields
     * @return list<array{key: string, label: string}>
     */
    private function missingFields(array $definition, array $fields): array
    {
        $missing = [];

        foreach ($definition['input_schema']['required'] ?? [] as $key) {
            if (! array_key_exists($key, $fields) || $fields[$key] === null || $fields[$key] === '') {
                $missing[] = [
                    'key' => $key,
                    'label' => (string) ($definition['fields'][$key]['label'] ?? $key),
                ];
            }
        }

        return $missing;
    }

    private function assertSameDraftRequest(
        AiFormDraft $existing,
        string $formKey,
        string $fieldsHash,
    ): void {
        if ($existing->form_key !== $formKey
            || ! hash_equals($existing->initial_fields_hash, $fieldsHash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key has already been used for a different form draft.',
            ]);
        }
    }

    private function canonicalJson(mixed $value): string
    {
        $normalize = function (mixed $item) use (&$normalize): mixed {
            if (! is_array($item)) {
                return $item;
            }

            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }

            foreach ($item as $key => $child) {
                $item[$key] = $normalize($child);
            }

            return $item;
        };

        return json_encode(
            $normalize($value),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
