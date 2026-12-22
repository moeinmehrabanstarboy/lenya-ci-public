<?php

namespace App\Ai\Actions;

use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\Models\AiActionWorkflow;
use App\Ai\Actions\Models\AiActionWorkflowEvent;
use App\Ai\Actions\Models\AiActionWorkflowStep;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AiActionWorkflowService
{
    public function __construct(
        private readonly Container $container,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly WorkspacePermission $permissions,
    ) {}

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function previewPlan(array $arguments, array $trustedContext): array
    {
        $plan = $this->validatedPlan($arguments, $trustedContext);

        return [
            'operation' => 'workflow.sequence.prepare',
            'summary' => 'گردش‌کار شامل '.$plan['count'].' مرحله مستقل است. هر مرحله پس از پیش‌نمایش تازه، تأیید جداگانه می‌خواهد.',
            'step_total' => $plan['count'],
            'steps' => array_map(static fn (array $step): array => [
                'key' => $step['key'],
                'tool_key' => $step['tool_key'],
                'title' => $step['title'],
                'summary' => $step['summary'],
                'risk' => $step['risk'],
            ], $plan['steps']),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function createWorkflow(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);
        $plan = $this->validatedPlan($arguments, $trustedContext);
        $parentActionId = $trustedContext['action_public_id'] ?? null;

        if (! is_string($parentActionId) || ! Str::isUuid($parentActionId)) {
            throw new AuthorizationException('A trusted parent action identifier is required to create a workflow.');
        }

        $idempotencyHash = hash_hmac(
            'sha256',
            'ai-action-workflow:'.$parentActionId,
            (string) config('app.key'),
        );
        $planHash = hash('sha256', $this->canonicalJson($arguments));

        $existing = $this->workflowQuery($actor, $tenant, $workspace)
            ->where('idempotency_key_hash', $idempotencyHash)
            ->first();

        if ($existing) {
            if (! hash_equals((string) $existing->plan_hash, $planHash)) {
                throw ValidationException::withMessages([
                    'workflow' => 'شناسه یکتای گردش‌کار قبلاً برای برنامه دیگری استفاده شده است.',
                ]);
            }

            return $this->present($existing->fresh());
        }

        $workflow = DB::transaction(function () use (
            $actor,
            $tenant,
            $workspace,
            $plan,
            $idempotencyHash,
            $planHash,
            $parentActionId,
            $trustedContext,
        ): AiActionWorkflow {
            $workflow = AiActionWorkflow::query()->create([
                'public_id' => $parentActionId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $actor->getKey(),
                'idempotency_key_hash' => $idempotencyHash,
                'plan_hash' => $planHash,
                'status' => 'preparing',
                'steps_total' => $plan['count'],
                'steps_completed' => 0,
                'current_step_sequence' => 1,
            ]);

            foreach ($plan['steps'] as $index => $step) {
                AiActionWorkflowStep::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'workflow_id' => $workflow->getKey(),
                    'sequence' => $index + 1,
                    'step_key' => $step['key'],
                    'tool_key' => $step['tool_key'],
                    'title' => $step['title'],
                    'status' => 'waiting',
                    'arguments' => $step['arguments'],
                    'bindings' => $step['bindings'],
                ]);
            }

            $this->recordEvent($workflow, $actor, 'workflow.created', [
                'steps_total' => $plan['count'],
                'request_id' => (string) ($trustedContext['request_id'] ?? ''),
            ]);

            $firstStep = $workflow->steps()->where('sequence', 1)->firstOrFail();
            $this->prepareStep($workflow, $firstStep, $actor, $trustedContext);

            return $workflow->fresh();
        }, 3);

        return $this->present($workflow);
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function show(string $publicId, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);
        $workflow = $this->workflowQuery($actor, $tenant, $workspace)
            ->where('public_id', $publicId)
            ->firstOrFail();

        $this->reconcileInterruptedStep($workflow, $actor, $trustedContext);

        return $this->present($workflow->fresh());
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function approveStep(
        string $workflowPublicId,
        string $stepPublicId,
        string $snapshotHash,
        array $trustedContext,
    ): array {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        return DB::transaction(function () use (
            $workflowPublicId,
            $stepPublicId,
            $snapshotHash,
            $actor,
            $tenant,
            $workspace,
            $trustedContext,
        ): array {
            $workflow = $this->workflowQuery($actor, $tenant, $workspace)
                ->where('public_id', $workflowPublicId)
                ->lockForUpdate()
                ->firstOrFail();
            $step = $workflow->steps()->where('public_id', $stepPublicId)->lockForUpdate()->firstOrFail();

            if ($workflow->status !== 'awaiting_step_approval'
                || (int) $workflow->current_step_sequence !== (int) $step->sequence
                || $step->status !== 'pending_approval'
                || ! $step->actionRun) {
                throw ValidationException::withMessages([
                    'workflow_step' => 'این مرحله اکنون در انتظار تأیید نیست.',
                ]);
            }

            $action = $this->actions()->approve(
                (string) $step->actionRun->public_id,
                $snapshotHash,
                $trustedContext,
            );

            if ($action->status !== 'approved') {
                throw ValidationException::withMessages([
                    'workflow_step' => 'تأیید مرحله از سوی سرور ثبت نشد.',
                ]);
            }

            $step->forceFill(['status' => 'approved'])->save();
            $workflow->forceFill(['status' => 'awaiting_step_execution'])->save();
            $this->recordEvent($workflow, $actor, 'step.approved', [
                'step_key' => $step->step_key,
                'sequence' => (int) $step->sequence,
                'action_public_id' => (string) $action->public_id,
            ], $step);

            return $this->present($workflow->fresh());
        }, 3);
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function executeStep(
        string $workflowPublicId,
        string $stepPublicId,
        array $trustedContext,
    ): array {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);

        $workflow = $this->workflowQuery($actor, $tenant, $workspace)
            ->where('public_id', $workflowPublicId)
            ->firstOrFail();
        $step = $workflow->steps()->where('public_id', $stepPublicId)->firstOrFail();

        if ($step->status === 'failed' && ! $step->action_run_id) {
            $this->prepareStep($workflow, $step, $actor, $trustedContext);

            return $this->present($workflow->fresh());
        }

        if (! in_array($workflow->status, ['awaiting_step_execution', 'failed'], true)
            || (int) $workflow->current_step_sequence !== (int) $step->sequence
            || ! in_array($step->status, ['approved', 'failed'], true)
            || ! $step->actionRun
            || ($step->status === 'failed' && $step->actionRun->status !== 'approved')) {
            throw ValidationException::withMessages([
                'workflow_step' => 'این مرحله برای اجرا آماده نیست یا دیگر مرحله جاری گردش‌کار نیست.',
            ]);
        }

        $action = $step->actionRun;
        DB::transaction(function () use ($workflow, $step, $actor): void {
            $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
            $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($lockedWorkflow->status, ['awaiting_step_execution', 'failed'], true)
                || ! in_array($lockedStep->status, ['approved', 'failed'], true)
                || (int) $lockedWorkflow->current_step_sequence !== (int) $lockedStep->sequence) {
                throw ValidationException::withMessages([
                    'workflow_step' => 'وضعیت مرحله پیش از اجرا تغییر کرده است.',
                ]);
            }

            $lockedStep->forceFill([
                'status' => 'executing',
                'started_at' => $lockedStep->started_at ?? now(),
            ])->save();
            $lockedWorkflow->forceFill(['status' => 'executing'])->save();
            $this->recordEvent($lockedWorkflow, $actor, 'step.execution.started', [
                'step_key' => $lockedStep->step_key,
                'sequence' => (int) $lockedStep->sequence,
            ], $lockedStep);
        }, 3);

        try {
            $executed = $this->actions()->execute(
                (string) $action->public_id,
                (string) $action->approved_snapshot_hash,
                $trustedContext,
            );
        } catch (Throwable $exception) {
            DB::transaction(function () use ($workflow, $step, $actor, $exception): void {
                $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
                $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();
                $failureCode = $exception instanceof AuthorizationException
                    ? 'authorization_failed'
                    : ($exception instanceof ValidationException ? 'validation_failed' : 'execution_failed');

                $lockedStep->forceFill([
                    'status' => 'failed',
                    'failure_code' => $failureCode,
                ])->save();
                $lockedWorkflow->forceFill([
                    'status' => 'failed',
                    'failure_code' => $failureCode,
                ])->save();
                $this->recordEvent($lockedWorkflow, $actor, 'step.execution.failed', [
                    'step_key' => $lockedStep->step_key,
                    'sequence' => (int) $lockedStep->sequence,
                    'failure_code' => $failureCode,
                ], $lockedStep);
            }, 3);

            throw $exception;
        }

        if ($executed->status === 'completed') {
            $this->completeStepAndAdvance($workflow->fresh(), $step->fresh(), $executed, $actor, $trustedContext);

            return $this->present($workflow->fresh());
        }

        if ($executed->status === 'pending_approval') {
            DB::transaction(function () use ($workflow, $step, $actor): void {
                $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
                $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();
                $lockedStep->forceFill(['status' => 'pending_approval'])->save();
                $lockedWorkflow->forceFill(['status' => 'awaiting_step_approval'])->save();
                $this->recordEvent($lockedWorkflow, $actor, 'step.preview.changed', [
                    'step_key' => $lockedStep->step_key,
                    'sequence' => (int) $lockedStep->sequence,
                ], $lockedStep);
            }, 3);

            return $this->present($workflow->fresh());
        }

        DB::transaction(function () use ($workflow, $step, $actor, $executed): void {
            $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
            $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();
            $lockedStep->forceFill([
                'status' => 'failed',
                'failure_code' => $executed->failure_code ?: 'execution_not_completed',
            ])->save();
            $lockedWorkflow->forceFill([
                'status' => 'failed',
                'failure_code' => $executed->failure_code ?: 'execution_not_completed',
            ])->save();
            $this->recordEvent($lockedWorkflow, $actor, 'step.execution.failed', [
                'step_key' => $lockedStep->step_key,
                'sequence' => (int) $lockedStep->sequence,
                'failure_code' => $executed->failure_code ?: 'execution_not_completed',
            ], $lockedStep);
        }, 3);

        return $this->present($workflow->fresh());
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function cancel(string $workflowPublicId, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedScope($trustedContext);
        $workflow = $this->workflowQuery($actor, $tenant, $workspace)
            ->where('public_id', $workflowPublicId)
            ->firstOrFail();

        DB::transaction(function () use ($workflow, $actor, $trustedContext): void {
            $locked = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['completed', 'cancelled'], true)) {
                return;
            }

            $currentStep = $locked->steps()
                ->where('sequence', $locked->current_step_sequence)
                ->lockForUpdate()
                ->first();

            if ($locked->status === 'executing' || $currentStep?->status === 'executing') {
                throw ValidationException::withMessages([
                    'workflow' => 'تا پایان اجرای مرحله جاری، لغو گردش‌کار مجاز نیست.',
                ]);
            }

            if ($currentStep?->actionRun
                && in_array($currentStep->actionRun->status, ['pending_approval', 'approved', 'failed'], true)) {
                $this->actions()->cancel((string) $currentStep->actionRun->public_id, $trustedContext);
            }

            foreach ($locked->steps()->whereIn('status', ['waiting', 'pending_approval', 'approved', 'failed'])->lockForUpdate()->get() as $step) {
                $step->forceFill(['status' => 'cancelled'])->save();
            }

            $locked->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'failure_code' => null,
            ])->save();

            $this->recordEvent($locked, $actor, 'workflow.cancelled', [
                'completed_steps' => (int) $locked->steps()->where('status', 'completed')->count(),
                'completed_steps_are_not_reversed' => true,
            ], $currentStep);
        }, 3);

        return $this->present($workflow->fresh());
    }

    /** @return array{count:int,steps:list<array<string,mixed>>} */
    private function validatedPlan(array $arguments, array $trustedContext): array
    {
        $this->trustedScope($trustedContext);
        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            throw new AuthorizationException('Sequential workflows are available only in workspace conversations.');
        }

        $steps = $arguments['steps'] ?? null;
        if (! is_array($steps) || ! array_is_list($steps) || count($steps) < 2 || count($steps) > 8) {
            throw ValidationException::withMessages([
                'steps' => 'گردش‌کار باید بین ۲ تا ۸ مرحله مرتب داشته باشد.',
            ]);
        }

        $tools = $this->tools();
        $guard = $this->container->make(ToolPermissionGuard::class);
        $validator = $this->container->make(ToolSchemaValidator::class);
        $available = [];
        foreach ($tools->availableTo($trustedContext) as $definition) {
            $available[(string) $definition['key']] = true;
        }

        $validated = [];
        $priorSteps = [];

        foreach ($steps as $index => $rawStep) {
            if (! is_array($rawStep) || array_is_list($rawStep)) {
                throw ValidationException::withMessages([
                    'steps.'.$index => 'هر مرحله باید یک شیء معتبر باشد.',
                ]);
            }

            $key = $rawStep['key'] ?? null;
            $toolKey = $rawStep['tool_key'] ?? null;
            $arguments = $rawStep['arguments'] ?? null;
            $bindings = $rawStep['bindings'] ?? [];

            if (! is_string($key)
                || preg_match('/^[a-z][a-z0-9_-]{0,39}$/D', $key) !== 1
                || isset($priorSteps[$key])
                || ! is_string($toolKey)
                || preg_match('/^[a-z][a-z0-9_.-]{1,99}$/D', $toolKey) !== 1
                || ! is_array($arguments)
                || ($arguments !== [] && array_is_list($arguments))
                || ! is_array($bindings)
                || ! array_is_list($bindings)) {
                throw ValidationException::withMessages([
                    'steps.'.$index => 'شناسه، ابزار، ورودی یا وابستگی مرحله معتبر نیست.',
                ]);
            }

            if (! isset($available[$toolKey])) {
                throw new AuthorizationException('A workflow step references a tool that is unavailable to the current user.');
            }

            $definition = $tools->definition($toolKey);
            if (($definition['operation'] ?? null) !== 'write'
                || ($definition['requires_approval'] ?? false) !== true) {
                throw new AuthorizationException('A workflow can contain only registered approval-gated write tools.');
            }
            ToolRiskPolicy::assertApprovalAllowed($definition);
            $guard->assertCanUse($definition, $trustedContext);

            $inputSchema = $definition['input_schema'] ?? [];
            $properties = $inputSchema['properties'] ?? [];
            $required = $inputSchema['required'] ?? [];
            if (! is_array($properties) || ! is_array($required)) {
                throw new AuthorizationException('The selected write tool has an invalid input contract.');
            }

            foreach ($arguments as $argumentKey => $value) {
                if (! is_string($argumentKey) || ! is_array($properties[$argumentKey] ?? null)) {
                    throw ValidationException::withMessages([
                        'steps.'.$index.'.arguments' => 'یکی از ورودی‌های مرحله در قرارداد ابزار ثبت نشده است.',
                    ]);
                }
                $validator->assertValid($properties[$argumentKey], $value, 'steps.'.$index.'.arguments.'.$argumentKey);
            }

            if (count($bindings) > 12) {
                throw ValidationException::withMessages([
                    'steps.'.$index.'.bindings' => 'تعداد وابستگی‌های هر مرحله از حد مجاز بیشتر است.',
                ]);
            }

            $bindingTargets = [];
            $normalizedBindings = [];

            foreach ($bindings as $bindingIndex => $binding) {
                if (! is_array($binding) || array_is_list($binding)) {
                    throw ValidationException::withMessages([
                        'steps.'.$index.'.bindings.'.$bindingIndex => 'ساختار وابستگی معتبر نیست.',
                    ]);
                }

                $target = $binding['target_argument'] ?? null;
                $sourceStep = $binding['source_step'] ?? null;
                $sourceKey = $binding['source_result_key'] ?? null;
                if (! is_string($target)
                    || ! is_string($sourceStep)
                    || ! is_string($sourceKey)
                    || isset($bindingTargets[$target])
                    || array_key_exists($target, $arguments)
                    || ! in_array($target, $required, true)
                    || ! is_array($properties[$target] ?? null)
                    || ! isset($priorSteps[$sourceStep])) {
                    throw ValidationException::withMessages([
                        'steps.'.$index.'.bindings.'.$bindingIndex => 'مقصد یا مبدأ وابستگی معتبر نیست.',
                    ]);
                }

                $sourceOutput = $priorSteps[$sourceStep]['definition']['output_schema'] ?? [];
                $sourceProperties = $sourceOutput['properties'] ?? [];
                $sourceRequired = $sourceOutput['required'] ?? [];
                $sourceSchema = $sourceProperties[$sourceKey] ?? null;
                $targetSchema = $properties[$target];
                $sourceType = is_array($sourceSchema) ? ($sourceSchema['type'] ?? null) : null;
                $targetType = $targetSchema['type'] ?? null;
                $supportedTypes = ['integer', 'number', 'string', 'boolean'];
                $compatible = $sourceType === $targetType
                    || ($sourceType === 'integer' && $targetType === 'number');

                if (! is_array($sourceSchema)
                    || ! in_array($sourceKey, $sourceRequired, true)
                    || ! in_array($sourceType, $supportedTypes, true)
                    || ! in_array($targetType, $supportedTypes, true)
                    || ! $compatible) {
                    throw ValidationException::withMessages([
                        'steps.'.$index.'.bindings.'.$bindingIndex => 'نوع داده مبدأ با ورودی مقصد سازگار یا تضمین‌شده نیست.',
                    ]);
                }

                $bindingTargets[$target] = true;
                $normalizedBindings[] = [
                    'target_argument' => $target,
                    'source_step' => $sourceStep,
                    'source_result_key' => $sourceKey,
                ];
            }

            foreach ($required as $requiredKey) {
                if (! array_key_exists($requiredKey, $arguments) && ! isset($bindingTargets[$requiredKey])) {
                    throw ValidationException::withMessages([
                        'steps.'.$index.'.arguments.'.$requiredKey => 'این ورودی باید مشخص یا از یک مرحله قبلی دریافت شود.',
                    ]);
                }
            }

            $title = $rawStep['title'] ?? mb_substr((string) ($definition['title'] ?? $toolKey), 0, 120, 'UTF-8');
            if (! is_string($title) || trim($title) === '' || mb_strlen($title) > 120) {
                throw ValidationException::withMessages([
                    'steps.'.$index.'.title' => 'عنوان مرحله معتبر نیست.',
                ]);
            }

            $validatedStep = [
                'key' => $key,
                'tool_key' => $toolKey,
                'title' => trim($title),
                'summary' => mb_substr((string) ($definition['description'] ?? 'مرحله عملیاتی تأییدشده'), 0, 400, 'UTF-8'),
                'risk' => (string) ($definition['risk'] ?? 'high'),
                'arguments' => $arguments,
                'bindings' => $normalizedBindings,
                'definition' => $definition,
            ];
            $validated[] = $validatedStep;
            $priorSteps[$key] = $validatedStep;
        }

        return ['count' => count($validated), 'steps' => $validated];
    }

    private function prepareStep(
        AiActionWorkflow $workflow,
        AiActionWorkflowStep $step,
        User $actor,
        array $trustedContext,
    ): void {
        DB::transaction(function () use ($workflow, $step, $actor, $trustedContext): void {
            $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
            $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($lockedWorkflow->status, ['preparing', 'failed'], true)
                || (int) $lockedWorkflow->current_step_sequence !== (int) $lockedStep->sequence
                || ! in_array($lockedStep->status, ['waiting', 'failed'], true)
                || $lockedStep->action_run_id !== null) {
                throw ValidationException::withMessages([
                    'workflow_step' => 'این مرحله دیگر برای آماده‌سازی پیش‌نمایش در دسترس نیست.',
                ]);
            }

            $resolvedArguments = $this->resolveArguments($lockedWorkflow, $lockedStep);
            $idempotencyKey = hash('sha256', implode(':', [
                'ai-action-workflow-step',
                (string) $lockedWorkflow->public_id,
                (string) $lockedStep->sequence,
            ]));
            $action = $this->actions()->createPreview(
                $lockedStep->tool_key,
                $resolvedArguments,
                $idempotencyKey,
                $trustedContext,
            );

            $lockedStep->forceFill([
                'status' => 'pending_approval',
                'action_run_id' => $action->getKey(),
                'failure_code' => null,
            ])->save();
            $lockedWorkflow->forceFill([
                'status' => 'awaiting_step_approval',
                'current_step_sequence' => $lockedStep->sequence,
                'failure_code' => null,
            ])->save();
            $this->recordEvent($lockedWorkflow, $actor, 'step.preview.created', [
                'step_key' => $lockedStep->step_key,
                'sequence' => (int) $lockedStep->sequence,
                'tool_key' => $lockedStep->tool_key,
                'action_public_id' => (string) $action->public_id,
            ], $lockedStep);
        }, 3);
    }

    private function resolveArguments(AiActionWorkflow $workflow, AiActionWorkflowStep $step): array
    {
        $arguments = is_array($step->arguments) ? $step->arguments : [];

        foreach (is_array($step->bindings) ? $step->bindings : [] as $binding) {
            $source = $workflow->steps()
                ->where('step_key', $binding['source_step'])
                ->first();
            if (! $source || $source->status !== 'completed' || ! is_array($source->result)) {
                throw ValidationException::withMessages([
                    'workflow_step' => 'نتیجه مرحله پیشین برای تکمیل وابستگی در دسترس نیست.',
                ]);
            }

            $sourceKey = (string) $binding['source_result_key'];
            $value = $source->result[$sourceKey] ?? null;
            if (! is_scalar($value)) {
                throw ValidationException::withMessages([
                    'workflow_step' => 'خروجی موردنیاز مرحله پیشین معتبر نیست.',
                ]);
            }

            $arguments[(string) $binding['target_argument']] = $value;
        }

        return $arguments;
    }

    private function completeStepAndAdvance(
        AiActionWorkflow $workflow,
        AiActionWorkflowStep $step,
        AiActionRun $action,
        User $actor,
        array $trustedContext,
    ): void {
        $nextStep = null;
        DB::transaction(function () use ($workflow, $step, $action, $actor, &$nextStep): void {
            $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
            $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedWorkflow->status !== 'executing'
                || (int) $lockedWorkflow->current_step_sequence !== (int) $lockedStep->sequence
                || $lockedStep->status !== 'executing') {
                return;
            }

            $lockedStep->forceFill([
                'status' => 'completed',
                'result' => is_array($action->result) ? $action->result : [],
                'failure_code' => null,
                'completed_at' => now(),
            ])->save();

            $completed = (int) $lockedWorkflow->steps()->where('status', 'completed')->count();
            $nextStep = $lockedWorkflow->steps()->where('sequence', '>', $lockedStep->sequence)->orderBy('sequence')->first();
            $lockedWorkflow->forceFill([
                'steps_completed' => $completed,
                'current_step_sequence' => $nextStep?->sequence,
                'status' => $nextStep ? 'preparing' : 'completed',
                'completed_at' => $nextStep ? null : now(),
                'failure_code' => null,
            ])->save();
            $this->recordEvent($lockedWorkflow, $actor, 'step.execution.completed', [
                'step_key' => $lockedStep->step_key,
                'sequence' => (int) $lockedStep->sequence,
                'completed_steps' => $completed,
            ], $lockedStep);

            if (! $nextStep) {
                $this->recordEvent($lockedWorkflow, $actor, 'workflow.completed', [
                    'steps_completed' => $completed,
                ]);
            }
        }, 3);

        if ($nextStep) {
            try {
                $this->prepareStep($workflow->fresh(), $nextStep->fresh(), $actor, $trustedContext);
            } catch (Throwable $exception) {
                DB::transaction(function () use ($workflow, $nextStep, $actor, $exception): void {
                    $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
                    $lockedStep = $lockedWorkflow->steps()->whereKey($nextStep->getKey())->lockForUpdate()->firstOrFail();
                    $lockedStep->forceFill([
                        'status' => 'failed',
                        'failure_code' => 'step_preview_failed',
                    ])->save();
                    $lockedWorkflow->forceFill([
                        'status' => 'failed',
                        'failure_code' => 'step_preview_failed',
                    ])->save();
                    $this->recordEvent($lockedWorkflow, $actor, 'step.preview.failed', [
                        'step_key' => $lockedStep->step_key,
                        'sequence' => (int) $lockedStep->sequence,
                        'exception_type' => class_basename($exception),
                    ], $lockedStep);
                }, 3);
            }
        }
    }

    private function reconcileInterruptedStep(
        AiActionWorkflow $workflow,
        User $actor,
        array $trustedContext,
    ): void {
        if ($workflow->status !== 'executing') {
            return;
        }

        $step = $workflow->steps()->where('sequence', $workflow->current_step_sequence)->first();
        if (! $step || ! $step->actionRun) {
            return;
        }

        $action = $step->actionRun;
        if ($action->status === 'completed') {
            $this->completeStepAndAdvance($workflow, $step, $action, $actor, $trustedContext);

            return;
        }

        $mapped = match ($action->status) {
            'approved' => ['step' => 'approved', 'workflow' => 'awaiting_step_execution'],
            'pending_approval' => ['step' => 'pending_approval', 'workflow' => 'awaiting_step_approval'],
            'failed' => ['step' => 'failed', 'workflow' => 'failed'],
            'cancelled', 'expired' => ['step' => 'failed', 'workflow' => 'failed'],
            default => null,
        };
        if ($mapped === null) {
            return;
        }

        DB::transaction(function () use ($workflow, $step, $actor): void {
            $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
            $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedWorkflow->status !== 'executing'
                || $lockedStep->status !== 'executing'
                || (int) $lockedWorkflow->current_step_sequence !== (int) $lockedStep->sequence) {
                return;
            }

            $currentAction = $lockedStep->actionRun;
            if (! $currentAction) {
                return;
            }

            $currentMapping = match ($currentAction->status) {
                'approved' => ['step' => 'approved', 'workflow' => 'awaiting_step_execution'],
                'pending_approval' => ['step' => 'pending_approval', 'workflow' => 'awaiting_step_approval'],
                'failed', 'cancelled', 'expired' => ['step' => 'failed', 'workflow' => 'failed'],
                default => null,
            };
            if ($currentMapping === null) {
                return;
            }

            $lockedStep->forceFill(['status' => $currentMapping['step']])->save();
            $lockedWorkflow->forceFill([
                'status' => $currentMapping['workflow'],
                'failure_code' => $currentMapping['workflow'] === 'failed' ? 'interrupted_step_failed' : null,
            ])->save();
            $this->recordEvent($lockedWorkflow, $actor, 'workflow.reconciled', [
                'step_key' => $lockedStep->step_key,
                'sequence' => (int) $lockedStep->sequence,
                'action_status' => $currentAction->status,
            ], $lockedStep);
        }, 3);
    }

    /** @return array<string, mixed> */
    private function present(AiActionWorkflow $workflow): array
    {
        $workflow->load(['steps.actionRun']);
        $steps = $workflow->steps->map(static fn (AiActionWorkflowStep $step): array => [
            'id' => (string) $step->public_id,
            'key' => $step->step_key,
            'sequence' => (int) $step->sequence,
            'title' => (string) $step->title,
            'tool_key' => (string) $step->tool_key,
            'status' => (string) $step->status,
        ])->values()->all();

        $current = $workflow->steps->first(
            static fn (AiActionWorkflowStep $step): bool => (int) $step->sequence === (int) $workflow->current_step_sequence,
        );
        $currentView = null;
        if ($current) {
            $action = $current->actionRun;
            $preview = is_array($action?->preview) ? $action->preview : [];
            $currentView = [
                'id' => (string) $current->public_id,
                'key' => (string) $current->step_key,
                'sequence' => (int) $current->sequence,
                'title' => (string) $current->title,
                'status' => (string) $current->status,
                'can_retry' => $current->status === 'failed' && $action === null,
                'action_preview' => $action ? [
                    'id' => (string) $action->public_id,
                    'snapshot_hash' => (string) $action->snapshot_hash,
                    'status' => (string) $action->status,
                    'title' => (string) ($preview['title'] ?? $current->title),
                    'summary' => mb_substr((string) ($preview['summary'] ?? ''), 0, 500, 'UTF-8'),
                    'risk' => (string) ($preview['risk'] ?? 'high'),
                    'impact' => collect($preview['impact'] ?? $preview['effects'] ?? [])
                        ->filter(static fn (mixed $item): bool => is_array($item)
                            && is_string($item['label'] ?? null)
                            && is_scalar($item['value'] ?? $item['after'] ?? $item['amount'] ?? null))
                        ->take(32)
                        ->map(static fn (array $item): array => [
                            'label' => mb_substr($item['label'], 0, 120, 'UTF-8'),
                            'value' => mb_substr((string) ($item['value'] ?? $item['after'] ?? $item['amount']), 0, 180, 'UTF-8'),
                        ])->values()->all(),
                ] : null,
            ];
        }

        $result = [
            'workflow_id' => (string) $workflow->public_id,
            'status' => (string) $workflow->status,
            'steps_total' => (int) $workflow->steps_total,
            'steps_completed' => (int) $workflow->steps_completed,
            'steps' => $steps,
            'current_step' => $currentView,
            'completed_effects_reversed' => false,
        ];
        if (is_string($workflow->failure_code) && $workflow->failure_code !== '') {
            $result['failure_code'] = $workflow->failure_code;
        }
        if ($workflow->completed_at !== null) {
            $result['completed_at'] = $workflow->completed_at->toIso8601String();
        }
        if ($workflow->cancelled_at !== null) {
            $result['cancelled_at'] = $workflow->cancelled_at->toIso8601String();
        }

        return $result;
    }

    private function recordEvent(
        AiActionWorkflow $workflow,
        User $actor,
        string $eventKey,
        array $metadata,
        ?AiActionWorkflowStep $step = null,
    ): void {
        AiActionWorkflowEvent::query()->create([
            'tenant_id' => $workflow->tenant_id,
            'workspace_id' => $workflow->workspace_id,
            'workflow_id' => $workflow->getKey(),
            'workflow_step_id' => $step?->getKey(),
            'actor_user_id' => $actor->getKey(),
            'event_key' => $eventKey,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    /** @return array{0:User,1:Tenant,2:Workspace} */
    private function trustedScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('گردش‌کار به زمینه معتبر کاربر، سازمان و فضای کاری نیاز دارد.');
        }

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $tenantMembershipIsActive = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();
        $workspaceIsAvailable = DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $workspace->getKey())
            ->whereNull('archived_at')
            ->exists();
        $workspaceMembership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (
            ! $accountIsEnabled
            || ! $tenantMembershipIsActive
            || ! $workspaceIsAvailable
            || ! $workspaceMembership
            || ! $this->permissions->allows(
                (string) $workspaceMembership->role,
                'workspace.view',
                (int) $workspace->getKey(),
            )
        ) {
            throw new AuthorizationException('عضویت فعال و مجوز مشاهده Workspace برای دسترسی به گردش‌کار الزامی است.');
        }

        return [$actor, $tenant, $workspace];
    }

    private function workflowQuery(User $actor, Tenant $tenant, Workspace $workspace)
    {
        return AiActionWorkflow::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey());
    }

    private function workflowQueryForModel(AiActionWorkflow $workflow)
    {
        return AiActionWorkflow::query()
            ->where('tenant_id', $workflow->tenant_id)
            ->where('workspace_id', $workflow->workspace_id)
            ->where('user_id', $workflow->user_id)
            ->whereKey($workflow->getKey());
    }

    private function tools(): ToolRegistry
    {
        return $this->container->make(ToolRegistry::class);
    }

    private function actions(): ActionLifecycleService
    {
        return $this->container->make(ActionLifecycleService::class);
    }

    private function completeWorkflowFailure(
        AiActionWorkflow $workflow,
        AiActionWorkflowStep $step,
        User $actor,
        string $failureCode,
    ): void {
        DB::transaction(function () use ($workflow, $step, $actor, $failureCode): void {
            $lockedWorkflow = $this->workflowQueryForModel($workflow)->lockForUpdate()->firstOrFail();
            $lockedStep = $lockedWorkflow->steps()->whereKey($step->getKey())->lockForUpdate()->firstOrFail();
            $lockedStep->forceFill(['status' => 'failed', 'failure_code' => $failureCode])->save();
            $lockedWorkflow->forceFill(['status' => 'failed', 'failure_code' => $failureCode])->save();
            $this->recordEvent($lockedWorkflow, $actor, 'workflow.failed', [
                'step_key' => $lockedStep->step_key,
                'sequence' => (int) $lockedStep->sequence,
                'failure_code' => $failureCode,
            ], $lockedStep);
        }, 3);
    }

    private function canonicalJson(mixed $value): string
    {
        return json_encode($this->normalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $child) {
            $value[$key] = $this->normalize($child);
        }

        return $value;
    }
}
