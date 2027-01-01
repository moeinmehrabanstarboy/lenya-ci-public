<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Projects\ProjectAccountingService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class ProjectAccountingActionToolProvider implements ExecutableAiToolProvider
{
    private const TITLES = [
        'projects.daily_log.create' => 'ثبت گزارش روزانه پروژه',
        'projects.stage.create' => 'ایجاد مرحله پروژه',
        'projects.stage.update' => 'ویرایش مرحله پیش‌نویس پروژه',
        'projects.wbs.revision.create' => 'ایجاد نسخه جدید ساختار شکست پروژه',
        'projects.wbs.revision.approve' => 'تصویب ساختار شکست پروژه',
        'projects.wbs.revision.cancel' => 'لغو نسخه پیش‌نویس ساختار شکست',
        'projects.progress_report.submit' => 'ثبت گزارش پیشرفت پروژه',
        'projects.progress_report.approve' => 'تصویب گزارش پیشرفت پروژه',
        'projects.progress_report.reject' => 'برگشت گزارش پیشرفت پروژه',
        'projects.contract.revision.create' => 'ایجاد نسخه پیش‌نویس قرارداد پروژه',
        'projects.contract.revision.cancel' => 'لغو نسخه پیش‌نویس قرارداد پروژه',
        'projects.valuation.draft.create' => 'ایجاد پیش‌نویس صورت‌وضعیت پروژه',
        'projects.valuation.draft.cancel' => 'لغو پیش‌نویس صورت‌وضعیت پروژه',
        'projects.contract.draft.create' => 'ایجاد پیش‌نویس قرارداد پروژه',
    ];

    public function __construct(
        private readonly ProjectAccountingService $projects,
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        $scope = $trustedContext === [] ? null : $this->workspaceScope($trustedContext);
        if ($trustedContext !== [] && $scope === null) {
            return [];
        }

        if ($trustedContext !== []) {
            [, , $workspace] = $scope;
            try {
                $this->profileAccess->assertSupportsModule($workspace, 'projects');
            } catch (AuthorizationException) {
                return [];
            }
        }

        $base = [
            'version' => '1.0.0',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['projects.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'business_write',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->outputSchema(),
        ];

        return [
            [
                ...$base,
                'key' => 'projects.daily_log.create',
                'title' => self::TITLES['projects.daily_log.create'],
                'description' => 'Create an auditable daily work log for a project. It does not approve progress reports or post costs. Requires explicit preview and approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'log_date', 'work_description'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'stage_id' => ['type' => 'integer', 'minimum' => 1],
                        'log_date' => ['type' => 'string', 'format' => 'date'],
                        'work_description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                        'issues' => ['type' => 'string', 'maxLength' => 5000],
                        'weather' => ['type' => 'string', 'maxLength' => 120],
                        'workforce_count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.stage.create',
                'title' => self::TITLES['projects.stage.create'],
                'description' => 'Create a stage in the project work-breakdown draft. Budget values are metadata only and require finance.manage when positive. This does not approve the WBS or post costs.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'title'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'wbs_revision_id' => ['type' => 'integer', 'minimum' => 1],
                        'parent_stage_id' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                        'weight_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                        'budget_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'planned_start_on' => ['type' => 'string', 'format' => 'date'],
                        'planned_finish_on' => ['type' => 'string', 'format' => 'date'],
                        'notes' => ['type' => 'string', 'maxLength' => 3000],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.stage.update',
                'title' => self::TITLES['projects.stage.update'],
                'description' => 'Update only a stage in a draft WBS revision. Missing fields are preserved; the assistant cannot set a budget.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'stage_id', 'title'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'stage_id' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                        'parent_stage_id' => ['type' => 'integer', 'minimum' => 1],
                        'weight_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                        'planned_start_on' => ['type' => 'string', 'format' => 'date'],
                        'planned_finish_on' => ['type' => 'string', 'format' => 'date'],
                        'sort_order' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.wbs.revision.create',
                'title' => self::TITLES['projects.wbs.revision.create'],
                'description' => 'Create a draft WBS revision by cloning the latest approved revision. The active approved revision is unchanged until separately approved.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'reason'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.wbs.revision.approve',
                'title' => self::TITLES['projects.wbs.revision.approve'],
                'description' => 'Approve a draft WBS only after the domain service validates that final-stage weights total exactly 100 percent.',
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'revision_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'revision_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.wbs.revision.cancel',
                'title' => self::TITLES['projects.wbs.revision.cancel'],
                'description' => 'Cancel a draft WBS revision only. Approved and historical revisions are immutable.',
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['revision_id'],
                    'properties' => [
                        'revision_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.progress_report.submit',
                'title' => self::TITLES['projects.progress_report.submit'],
                'description' => 'Submit progress for every final stage in the latest approved WBS. Submission is separate from approval and does not post money to the ledger.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'period_start', 'period_end', 'items'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'period_start' => ['type' => 'string', 'format' => 'date'],
                        'period_end' => ['type' => 'string', 'format' => 'date'],
                        'correction_of_id' => ['type' => 'integer', 'minimum' => 1],
                        'summary' => ['type' => 'string', 'maxLength' => 5000],
                        'items' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['stage_id', 'physical_progress_percent'],
                                'properties' => [
                                    'stage_id' => ['type' => 'integer', 'minimum' => 1],
                                    'physical_progress_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                                    'financial_progress_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                                    'notes' => ['type' => 'string', 'maxLength' => 2000],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.progress_report.approve',
                'title' => self::TITLES['projects.progress_report.approve'],
                'description' => 'Approve a submitted progress report after the domain service validates all WBS final stages and weighted progress.',
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['report_id'],
                    'properties' => [
                        'report_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.progress_report.reject',
                'title' => self::TITLES['projects.progress_report.reject'],
                'description' => 'Reject a submitted progress report with a required reason. The report remains immutable; corrections use a new report.',
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['report_id', 'reason'],
                    'properties' => [
                        'report_id' => ['type' => 'integer', 'minimum' => 1],
                        'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.contract.revision.create',
                'title' => self::TITLES['projects.contract.revision.create'],
                'description' => 'Create a financial contract revision in draft state only. It does not activate or sign the contract. Requires finance management permission and explicit approval to create the draft.',
                'permissions' => ['projects.manage', 'finance.manage'],
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['contract_id', 'contract_amount', 'currency'],
                    'properties' => [
                        'contract_id' => ['type' => 'integer', 'minimum' => 1],
                        'contract_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'advance_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                        'retention_percent' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}(?:\\.[0-9]{1,4})?$'],
                        'guarantee_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                        'terms' => ['type' => 'string', 'maxLength' => 5000],
                        'change_summary' => ['type' => 'string', 'maxLength' => 500],
                        'milestones' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['title', 'amount'],
                                'properties' => [
                                    'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                                    'amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                                    'planned_on' => ['type' => 'string', 'format' => 'date'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.contract.revision.cancel',
                'title' => self::TITLES['projects.contract.revision.cancel'],
                'description' => 'Cancel only an open draft contract revision. Approved and superseded contract revisions are immutable. Requires finance management permission and explicit approval.',
                'permissions' => ['projects.manage', 'finance.manage'],
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['revision_id'],
                    'properties' => [
                        'revision_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.valuation.draft.create',
                'title' => self::TITLES['projects.valuation.draft.create'],
                'description' => 'Create a project valuation as a finance-controlled draft only. It does not approve the valuation or post a ledger journal entry.',
                'permissions' => ['projects.manage', 'finance.manage'],
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'contract_id', 'period_start', 'period_end', 'items'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'contract_id' => ['type' => 'integer', 'minimum' => 1],
                        'valuation_type' => ['type' => 'string', 'enum' => ['interim', 'final']],
                        'period_start' => ['type' => 'string', 'format' => 'date'],
                        'period_end' => ['type' => 'string', 'format' => 'date'],
                        'due_on' => ['type' => 'string', 'format' => 'date'],
                        'advance_recovery' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'retention_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'deductions_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'items' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 200,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['description', 'quantity', 'unit_rate'],
                                'properties' => [
                                    'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                                    'quantity' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                                    'unit_rate' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                                    'stage_id' => ['type' => 'integer', 'minimum' => 1],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.valuation.draft.cancel',
                'title' => self::TITLES['projects.valuation.draft.cancel'],
                'description' => 'Cancel only a draft valuation that has not been posted or settled. This does not reverse or alter any approved ledger entry.',
                'permissions' => ['projects.manage', 'finance.manage'],
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['valuation_id'],
                    'properties' => [
                        'valuation_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'projects.contract.draft.create',
                'title' => self::TITLES['projects.contract.draft.create'],
                'permissions' => ['projects.manage', 'finance.manage'],
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'description' => 'Create a draft project contract with a workspace party. This does not approve, sign, activate or financially post the contract.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'contract_number', 'contract_type', 'counterparty_party_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'contract_number' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 80],
                        'contract_type' => ['type' => 'string', 'enum' => ['main', 'subcontract']],
                        'counterparty_party_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! isset(self::TITLES[$toolKey])) {
            throw new AuthorizationException('The requested project action is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $subject = match ($toolKey) {
            'projects.daily_log.create' => 'پروژه شماره '.(int) $arguments['project_id'].' — '.trim((string) $arguments['log_date']),
            'projects.stage.create' => 'مرحله «'.trim((string) $arguments['title']).'» برای پروژه شماره '.(int) $arguments['project_id'],
            'projects.stage.update' => 'ویرایش مرحله شماره '.(int) $arguments['stage_id'].' در پروژه شماره '.(int) $arguments['project_id'],
            'projects.wbs.revision.create' => 'نسخه جدید ساختار شکست پروژه شماره '.(int) $arguments['project_id'].' — '.trim((string) $arguments['reason']),
            'projects.wbs.revision.approve' => 'تصویب نسخه ساختار شکست شماره '.(int) $arguments['revision_id'].' برای پروژه شماره '.(int) $arguments['project_id'],
            'projects.wbs.revision.cancel' => 'لغو نسخه پیش‌نویس ساختار شکست شماره '.(int) $arguments['revision_id'],
            'projects.progress_report.submit' => 'گزارش پیشرفت پروژه شماره '.(int) $arguments['project_id'].' — '.trim((string) $arguments['period_start']).' تا '.trim((string) $arguments['period_end']).' — '.count($arguments['items']).' مرحله',
            'projects.progress_report.approve' => 'تصویب گزارش پیشرفت شماره '.(int) $arguments['report_id'],
            'projects.progress_report.reject' => 'برگشت گزارش پیشرفت شماره '.(int) $arguments['report_id'].' — '.trim((string) $arguments['reason']),
            'projects.contract.revision.create' => 'ایجاد نسخه مالی پیش‌نویس برای قرارداد شماره '.(int) $arguments['contract_id'],
            'projects.contract.revision.cancel' => 'لغو نسخه پیش‌نویس قرارداد شماره '.(int) $arguments['revision_id'],
            'projects.valuation.draft.create' => 'صورت‌وضعیت پروژه شماره '.(int) $arguments['project_id'].' برای قرارداد شماره '.(int) $arguments['contract_id'].' — '.trim((string) $arguments['period_start']).' تا '.trim((string) $arguments['period_end']).' — '.count($arguments['items']).' ردیف',
            'projects.valuation.draft.cancel' => 'لغو پیش‌نویس صورت‌وضعیت شماره '.(int) $arguments['valuation_id'],
            'projects.contract.draft.create' => 'قرارداد '.trim((string) $arguments['contract_number']).' برای پروژه شماره '.(int) $arguments['project_id'],
            default => '',
        };

        if ($subject === '') {
            throw ValidationException::withMessages(['title' => 'عنوان یا شرح عملیات الزامی است.']);
        }

        return [
            'operation' => $toolKey,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
            'summary' => mb_substr(self::TITLES[$toolKey].' «'.$subject.'»', 0, 400, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $workspaceId = (int) $workspace->getKey();
        $idempotencyKey = $this->actionIdempotencyKey($trustedContext);

        if ($toolKey === 'projects.stage.update') {
            $this->projects->updateStage($workspaceId, (int) $arguments['project_id'], (int) $arguments['stage_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]);
            $recordId = (int) $arguments['stage_id'];
        } elseif ($toolKey === 'projects.wbs.revision.approve') {
            $this->projects->approveStageWeights($workspaceId, (int) $arguments['project_id'], $actor, (int) $arguments['revision_id']);
            $recordId = (int) $arguments['revision_id'];
        } elseif ($toolKey === 'projects.wbs.revision.cancel') {
            $this->projects->cancelWbsRevision($workspaceId, (int) $arguments['revision_id'], $actor);
            $recordId = (int) $arguments['revision_id'];
        } elseif ($toolKey === 'projects.progress_report.approve') {
            $this->projects->approveProgressReport($workspaceId, (int) $arguments['report_id'], $actor);
            $recordId = (int) $arguments['report_id'];
        } elseif ($toolKey === 'projects.progress_report.reject') {
            $this->projects->rejectProgressReport($workspaceId, (int) $arguments['report_id'], $actor, (string) $arguments['reason']);
            $recordId = (int) $arguments['report_id'];
        } elseif ($toolKey === 'projects.contract.revision.cancel') {
            $this->projects->cancelContractRevision($workspaceId, (int) $arguments['revision_id'], $actor);
            $recordId = (int) $arguments['revision_id'];
        } elseif ($toolKey === 'projects.valuation.draft.cancel') {
            $this->projects->cancelValuationDraft($workspaceId, (int) $arguments['valuation_id'], $actor);
            $recordId = (int) $arguments['valuation_id'];
        } else {
            $recordId = match ($toolKey) {
                'projects.daily_log.create' => $this->projects->createDailyLog($workspaceId, (int) $arguments['project_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
                'projects.stage.create' => $this->projects->createStage($workspaceId, (int) $arguments['project_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
                'projects.wbs.revision.create' => $this->projects->createWbsRevision($workspaceId, (int) $arguments['project_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
                'projects.progress_report.submit' => $this->projects->submitProgressReport($workspaceId, (int) $arguments['project_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
                'projects.contract.revision.create' => $this->projects->createContractRevision($workspaceId, (int) $arguments['contract_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
                'projects.valuation.draft.create' => $this->projects->createValuation($workspaceId, (int) $arguments['project_id'], (int) $arguments['contract_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
                'projects.contract.draft.create' => $this->projects->createContract($workspaceId, (int) $arguments['project_id'], $actor, [...$arguments, 'idempotency_key' => $idempotencyKey]),
                default => throw new AuthorizationException('The requested project action is unavailable.'),
            };
        }

        $name = match ($toolKey) {
            'projects.daily_log.create' => 'گزارش روزانه پروژه شماره '.(int) $arguments['project_id'],
            'projects.stage.create' => trim((string) $arguments['title']),
            'projects.stage.update' => 'مرحله ویرایش‌شده شماره '.(int) $arguments['stage_id'],
            'projects.wbs.revision.create' => 'نسخه پیش‌نویس ساختار شکست پروژه شماره '.(int) $arguments['project_id'],
            'projects.wbs.revision.approve' => 'ساختار شکست مصوب پروژه شماره '.(int) $arguments['project_id'],
            'projects.wbs.revision.cancel' => 'نسخه لغوشده ساختار شکست شماره '.(int) $arguments['revision_id'],
            'projects.progress_report.submit' => 'گزارش پیشرفت پروژه شماره '.(int) $arguments['project_id'],
            'projects.progress_report.approve' => 'گزارش پیشرفت مصوب شماره '.(int) $arguments['report_id'],
            'projects.progress_report.reject' => 'گزارش پیشرفت برگشتی شماره '.(int) $arguments['report_id'],
            'projects.contract.revision.create' => 'نسخه پیش‌نویس قرارداد شماره '.(int) $arguments['contract_id'],
            'projects.contract.revision.cancel' => 'نسخه لغوشده قرارداد شماره '.(int) $arguments['revision_id'],
            'projects.valuation.draft.create' => 'پیش‌نویس صورت‌وضعیت پروژه شماره '.(int) $arguments['project_id'],
            'projects.valuation.draft.cancel' => 'صورت‌وضعیت لغوشده شماره '.(int) $arguments['valuation_id'],
            'projects.contract.draft.create' => 'پیش‌نویس قرارداد '.trim((string) $arguments['contract_number']),
            default => '',
        };

        return [
            'record_id' => (int) $recordId,
            'name' => mb_substr($name, 0, 180, 'UTF-8'),
            'kind' => match ($toolKey) {
                'projects.daily_log.create' => 'daily_log',
                'projects.stage.create', 'projects.stage.update' => 'stage',
                'projects.wbs.revision.create', 'projects.wbs.revision.approve', 'projects.wbs.revision.cancel' => 'wbs_revision',
                'projects.progress_report.submit', 'projects.progress_report.approve', 'projects.progress_report.reject' => 'progress_report',
                'projects.contract.revision.create', 'projects.contract.revision.cancel' => 'contract_revision',
                'projects.valuation.draft.create', 'projects.valuation.draft.cancel' => 'valuation',
                default => 'contract',
            },
            'status' => match ($toolKey) {
                'projects.stage.create', 'projects.contract.draft.create', 'projects.wbs.revision.create', 'projects.contract.revision.create', 'projects.valuation.draft.create' => 'draft_created',
                'projects.stage.update' => 'updated',
                'projects.wbs.revision.approve', 'projects.progress_report.approve' => 'approved',
                'projects.wbs.revision.cancel', 'projects.contract.revision.cancel', 'projects.valuation.draft.cancel' => 'cancelled',
                'projects.progress_report.submit' => 'submitted',
                'projects.progress_report.reject' => 'rejected',
                default => 'created',
            },
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->tenantContext->id() !== (int) $tenant->getKey()
            || $this->workspaceContext->id() !== (int) $workspace->getKey()
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
        ) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business workspace is required.');
    }

    /** @param array<string, mixed> $trustedContext */
    private function actionIdempotencyKey(array $trustedContext): string
    {
        $publicId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($publicId) || preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
            throw new AuthorizationException('A trusted action identity is required for write execution.');
        }

        return 'ai-action:'.$publicId;
    }

    /** @return array<string, mixed> */
    private function previewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'subject_name' => ['type' => 'string', 'maxLength' => 180],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function outputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'kind', 'status'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 180],
                'kind' => ['type' => 'string', 'enum' => ['project', 'daily_log', 'stage', 'contract', 'contract_revision', 'valuation', 'wbs_revision', 'progress_report']],
                'status' => ['type' => 'string', 'enum' => ['created', 'draft_created', 'updated', 'approved', 'cancelled', 'submitted', 'rejected']],
            ],
        ];
    }
}
