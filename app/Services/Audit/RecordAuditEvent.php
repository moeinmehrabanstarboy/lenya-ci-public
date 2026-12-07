<?php

namespace App\Services\Audit;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Operations\Decimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

class RecordAuditEvent
{
    private const SUBJECT_TYPES = [
        'tenant.switched' => 'tenant',
        'workspace.updated' => 'workspace',
        'workspace.archived' => 'workspace',
        'workspace.restored' => 'workspace',
        'workspace.organization.updated' => 'organization',
        'workspace.role.created' => 'workspace_role',
        'workspace.role.deleted' => 'workspace_role',
        'workspace.member.added' => 'user',
        'workspace.member.updated' => 'user',
        'workspace.member.reactivated' => 'user',
        'workspace.member.removed' => 'user',
        'workspace.ownership_transfer.requested' => 'workspace_ownership_transfer',
        'workspace.ownership_transfer.accepted' => 'workspace_ownership_transfer',
        'workspace.ownership_transfer.declined' => 'workspace_ownership_transfer',
        'workspace.ownership_transfer.cancelled' => 'workspace_ownership_transfer',
        'workspace.ownership_transfer.expired' => 'workspace_ownership_transfer',
        'workspace.invitation.created' => 'workspace_invitation',
        'workspace.invitation.accepted' => 'workspace_invitation',
        'workspace.invitation.revoked' => 'workspace_invitation',
        'workspace.invitation.declined' => 'workspace_invitation',
        'workspace.invitation.delivery_failed' => 'workspace_invitation',
        'workspace.branch.created' => 'branch',
        'workspace.branch.updated' => 'branch',
        'workspace.branch.deleted' => 'branch',
        'workspace.branch.member.added' => 'user',
        'workspace.branch.member.updated' => 'user',
        'workspace.branch.member.transferred_out' => 'user',
        'workspace.branch.member.transferred_in' => 'user',
        'workspace.branch.member.default_changed' => 'user',
        'workspace.branch.member.workspace_access_revoked' => 'user',
        'branch.operation_transfer.draft_created' => 'branch_operation_transfer',
        'branch.operation_transfer.requested' => 'branch_operation_transfer',
        'branch.operation_transfer.approved' => 'branch_operation_transfer',
        'branch.operation_transfer.rejected' => 'branch_operation_transfer',
        'branch.operation_transfer.in_transit' => 'branch_operation_transfer',
        'branch.operation_transfer.received' => 'branch_operation_transfer',
        'branch.operation_transfer.completed' => 'branch_operation_transfer',
        'branch.operation_transfer.cancelled' => 'branch_operation_transfer',
        'financial.transaction.recorded' => 'ledger_entry',
        'financial.transaction.reversed' => 'ledger_entry',
        'payroll.employee.created' => 'payroll_employee',
        'payroll.employee.terminated' => 'payroll_employee',
        'payroll.employee.reactivated' => 'payroll_employee',
        'payroll.contract.activated' => 'payroll_contract',
        'payroll.contract.created' => 'payroll_contract',
        'payroll.contract.revised' => 'payroll_contract_revision',
        'payroll.contract.terminated' => 'payroll_contract_termination',
        'tax_invoice.profile.saved' => 'tax_invoice_profile',
        'tax_invoice.profile.review_requested' => 'tax_invoice_profile',
        'tax_invoice.profile.reviewed' => 'tax_invoice_profile',
        'tax_invoice.profile.rejected' => 'tax_invoice_profile',
        'tax_invoice.profile.submitted' => 'tax_invoice_profile',
        'tax_invoice.profile.approved_for_sandbox' => 'tax_invoice_profile',
        'taxpayer.profile.created' => 'taxpayer_profile',
        'taxpayer.profile.verified' => 'taxpayer_profile',
        'tax.fiscal_memory.created' => 'tax_fiscal_memory',
        'tax.fiscal_memory.verified' => 'tax_fiscal_memory',
        'tax.credential.reference_registered' => 'tax_credential',
        'tax.credential.activated' => 'tax_credential',
        'tax.credential.signed' => 'tax_credential',
        'tax.credential.revoked' => 'tax_credential',
        'tax.invoice_document.created' => 'tax_invoice_document',
        'payroll.period.created' => 'payroll_period',
        'payroll.run.created' => 'payroll_run',
        'payroll.rule_set.created' => 'payroll_rule_set',
        'payroll.rule_set.activated' => 'payroll_rule_set',
        'payroll.run.calculated' => 'payroll_run',
        'payroll.run.approved' => 'payroll_run',
        'payroll.run.ledger_posted' => 'payroll_run',
        'payroll.run.correction.created' => 'payroll_run_correction',
        'payroll.run.correction.submitted' => 'payroll_run_correction',
        'payroll.run.correction.approved' => 'payroll_run_correction',
        'payroll.run.correction.rejected' => 'payroll_run_correction',
        'payroll.run.correction.cancelled' => 'payroll_run_correction',
        'payroll.run.correction.posted' => 'payroll_run_correction',
        'payroll.disbursement.payables_created' => 'payroll_run',
        'payroll.period.locked' => 'payroll_period',
        'financial.account.created' => 'financial_account',
        'financial.account.updated' => 'financial_account',
        'financial.account.status_changed' => 'financial_account',
        'financial.category.created' => 'financial_category',
        'financial.category.status_changed' => 'financial_category',
        'financial.cost_center.created' => 'cost_center',
        'financial.cost_center.status_changed' => 'cost_center',
        'financial.budget.created' => 'financial_budget',
        'financial.budget.status_changed' => 'financial_budget',
        'financial.saving_goal.created' => 'personal_saving_goal',
        'financial.saving_goal.status_changed' => 'personal_saving_goal',
        'subscription.plan_changed' => 'subscription',
        'subscription.cancellation_scheduled' => 'subscription',
        'subscription.cancellation_resumed' => 'subscription',
        'subscription.expired' => 'subscription',
        'subscription.canceled' => 'subscription',
        'restaurant.menu_category.created' => 'restaurant_menu_category',
        'restaurant.menu_item.created' => 'restaurant_menu_item',
        'restaurant.dining_area.created' => 'restaurant_dining_area',
        'restaurant.dining_table.created' => 'restaurant_dining_table',
        'restaurant.order.created' => 'restaurant_order',
        'restaurant.order.status_changed' => 'restaurant_order',
        'restaurant.modifier_group.created' => 'restaurant_modifier_group',
        'restaurant.modifier.created' => 'restaurant_modifier',
        'restaurant.menu_item.modifier_group_attached' => 'restaurant_menu_item',
        'gaming.tariff.created' => 'gaming_tariff',
        'gaming.tariff.updated' => 'gaming_tariff',
        'gaming.tariff.status_changed' => 'gaming_tariff',
        'gaming.station.created' => 'gaming_station',
        'gaming.station.updated' => 'gaming_station',
        'gaming.station.status_changed' => 'gaming_station',
        'gaming.service.created' => 'gaming_catalog_service',
        'gaming.time_package.created' => 'gaming_time_package',
        'gaming.session.started' => 'gaming_session',
        'gaming.session.service_added' => 'gaming_session',
        'gaming.session.bill_paid' => 'gaming_session_bill',
        'gaming.session.ended' => 'gaming_session',
        'gaming.session.result_recorded' => 'gaming_session_result',
        'gaming.session.result_corrected' => 'gaming_session_result_correction',
        'gaming.reservation.created' => 'gaming_reservation',
        'gaming.reservation.confirmed' => 'gaming_reservation',
        'gaming.reservation.status_changed' => 'gaming_reservation',
        'gaming.waitlist.created' => 'gaming_waitlist_entry',
        'manufacturing.work_center.created' => 'manufacturing_work_center',
        'manufacturing.work_center.weekly_calendar_updated' => 'manufacturing_work_center',
        'manufacturing.work_center.date_override_set' => 'manufacturing_work_center',
        'manufacturing.work_center.date_override_cleared' => 'manufacturing_work_center',
        'manufacturing.work_station.created' => 'manufacturing_work_station',
        'manufacturing.bom.created' => 'manufacturing_bom',
        'manufacturing.bom.alternative_added' => 'manufacturing_bom',
        'manufacturing.bom.operation_added' => 'manufacturing_bom',
        'manufacturing.bom.approved' => 'manufacturing_bom',
        'manufacturing.production_order.created' => 'manufacturing_production_order',
        'manufacturing.production_order.reserved' => 'manufacturing_production_order',
        'manufacturing.production_order.status_changed' => 'manufacturing_production_order',
        'manufacturing.production_order.material_consumed' => 'manufacturing_production_order',
        'manufacturing.production_order.output_recorded' => 'manufacturing_production_order',
        'manufacturing.production_order.cost_recorded' => 'manufacturing_production_order',
        'manufacturing.production_order.operation_status_changed' => 'manufacturing_production_order',
        'manufacturing.production_order.time_recorded' => 'manufacturing_production_order',
        'manufacturing.production_order.schedule_planned' => 'manufacturing_production_order',
        'manufacturing.production_order.schedule_cleared' => 'manufacturing_production_order',
        'manufacturing.production_order.wip_variance_closed' => 'manufacturing_production_order',
        'projects.project.created' => 'project_accounting_project',
        'projects.contract.created' => 'project_accounting_contract',
        'projects.contract.revision.created' => 'project_accounting_contract_revision',
        'projects.contract.revision.approved' => 'project_accounting_contract_revision',
        'projects.contract.revision.superseded' => 'project_accounting_contract_revision',
        'projects.contract.revision.cancelled' => 'project_accounting_contract_revision',
        'projects.stage.created' => 'project_accounting_stage',
        'projects.stage.updated' => 'project_accounting_stage',
        'projects.stage.approved' => 'project_accounting_stage',
        'projects.wbs.revision.created' => 'project_accounting_wbs_revision',
        'projects.wbs.revision.approved' => 'project_accounting_wbs_revision',
        'projects.wbs.revision.cancelled' => 'project_accounting_wbs_revision',
        'projects.progress.submitted' => 'project_accounting_progress_report',
        'projects.progress.rejected' => 'project_accounting_progress_report',
        'projects.progress.approved' => 'project_accounting_progress_report',
        'projects.daily_log.created' => 'project_accounting_daily_log',
        'projects.document.uploaded' => 'project_accounting_document',
        'projects.document.integrity_failed' => 'project_accounting_document',
        'projects.valuation.created' => 'project_accounting_valuation',
        'projects.valuation.draft_cancelled' => 'project_accounting_valuation',
        'projects.valuation.approved' => 'project_accounting_valuation',
        'projects.valuation.payment_recorded' => 'project_accounting_valuation_payment',
        'projects.valuation.retention_released' => 'project_accounting_valuation',
        'projects.contract.guarantee.issued' => 'project_accounting_contract_guarantee',
        'projects.contract.guarantee.released' => 'project_accounting_contract_guarantee',
        'projects.ledger.allocated' => 'project_accounting_ledger_allocation',
        'gaming.waitlist.status_changed' => 'gaming_waitlist_entry',
    ];

    private const METADATA_KEYS = [
        'tenant.switched' => [],
        'workspace.updated' => ['changed_fields'],
        'workspace.archived' => [],
        'workspace.restored' => [],
        'workspace.organization.updated' => ['changed_fields'],
        'workspace.role.created' => ['name', 'permission_count'],
        'workspace.role.deleted' => ['name'],
        'workspace.member.added' => ['role', 'status'],
        'workspace.member.updated' => ['before', 'after'],
        'workspace.member.reactivated' => ['before', 'after'],
        'workspace.member.removed' => ['role', 'status'],
        'workspace.ownership_transfer.requested' => ['from_user_id', 'to_user_id'],
        'workspace.ownership_transfer.accepted' => [],
        'workspace.ownership_transfer.declined' => [],
        'workspace.ownership_transfer.cancelled' => [],
        'workspace.ownership_transfer.expired' => [],
        'workspace.invitation.created' => ['email', 'role', 'expires_at'],
        'workspace.invitation.accepted' => ['role'],
        'workspace.invitation.revoked' => ['email', 'role'],
        'workspace.invitation.declined' => ['email', 'role'],
        'workspace.invitation.delivery_failed' => ['email', 'role'],
        'workspace.branch.created' => ['status', 'is_main'],
        'workspace.branch.updated' => ['before', 'after', 'changed_fields'],
        'workspace.branch.deleted' => ['status', 'is_main'],
        'workspace.branch.member.added' => ['branch_id', 'role', 'status', 'is_default'],
        'workspace.branch.member.updated' => ['branch_id', 'before', 'after'],
        'workspace.branch.member.transferred_out' => ['source_branch_id', 'destination_branch_id', 'role'],
        'workspace.branch.member.transferred_in' => ['source_branch_id', 'destination_branch_id', 'role', 'is_default'],
        'workspace.branch.member.default_changed' => ['branch_id', 'is_default'],
        'workspace.branch.member.workspace_access_revoked' => ['branch_id', 'role', 'was_default'],
        'branch.operation_transfer.draft_created' => ['source_branch_id', 'destination_branch_id', 'item_count'],
        'branch.operation_transfer.requested' => [],
        'branch.operation_transfer.approved' => [],
        'branch.operation_transfer.rejected' => [],
        'branch.operation_transfer.in_transit' => ['transit_warehouse_id', 'item_count'],
        'branch.operation_transfer.received' => ['item_count'],
        'branch.operation_transfer.completed' => [],
        'branch.operation_transfer.cancelled' => ['has_reason'],
        'financial.transaction.recorded' => ['type', 'currency'],
        'financial.transaction.reversed' => ['currency', 'reversal_of_id'],
        'payroll.employee.created' => ['employee_code', 'branch_id', 'cost_center_id', 'has_national_id'],
        'payroll.employee.terminated' => ['employee_code', 'last_working_day', 'termination_id'],
        'payroll.employee.reactivated' => ['employee_code', 'contract_id', 'starts_on'],
        'payroll.contract.activated' => ['contract_number', 'effective_on', 'has_end_date', 'currency'],
        'payroll.contract.created' => ['contract_number', 'employee_id', 'starts_on', 'has_end_date', 'currency', 'branch_id'],
        'payroll.contract.revised' => ['previous_contract_id', 'replacement_contract_id', 'effective_on', 'reason_length'],
        'payroll.contract.terminated' => ['contract_id', 'employee_id', 'last_working_day', 'reason_length'],
        'tax_invoice.profile.saved' => ['branch_id', 'environment'],
        'tax_invoice.profile.review_requested' => ['branch_id', 'environment'],
        'tax_invoice.profile.reviewed' => ['branch_id', 'environment'],
        'tax_invoice.profile.rejected' => ['branch_id', 'environment'],
        'tax_invoice.profile.submitted' => ['branch_id', 'environment'],
        'tax_invoice.profile.approved_for_sandbox' => ['branch_id', 'environment'],
        'taxpayer.profile.created' => ['status'],
        'taxpayer.profile.verified' => ['status', 'verification_method'],
        'tax.fiscal_memory.created' => ['taxpayer_profile_id', 'branch_id', 'status'],
        'tax.fiscal_memory.verified' => ['taxpayer_profile_id', 'branch_id', 'status', 'verification_method'],
        'tax.credential.activated' => ['fiscal_memory_id', 'secret_provider', 'certificate_fingerprint', 'status', 'activation_method'],
        'tax.credential.signed' => ['fiscal_memory_id', 'secret_provider', 'certificate_fingerprint', 'message_length', 'signature_length'],
        'tax.credential.revoked' => ['fiscal_memory_id', 'previous_status', 'reason_code'],
        'tax.credential.reference_registered' => ['fiscal_memory_id', 'secret_provider', 'status', 'certificate_fingerprint_present'],
        'tax.invoice_document.created' => ['taxpayer_profile_id', 'fiscal_memory_id', 'branch_id', 'source_type', 'source_id', 'revision', 'payload_hash', 'document_schema_version'],
        'payroll.period.created' => ['period_code', 'starts_on', 'ends_on', 'has_payable_date'],
        'payroll.run.created' => ['period_id', 'branch_id', 'revision', 'currency'],
        'payroll.rule_set.created' => ['rule_type', 'version', 'effective_from', 'effective_to'],
        'payroll.rule_set.activated' => ['rule_type', 'version', 'source_authority', 'source_reference', 'effective_from', 'effective_to'],
        'payroll.run.calculated' => ['employee_count', 'revision', 'currency', 'tax_rule_version', 'insurance_rule_version'],
        'payroll.run.approved' => ['employee_count', 'revision', 'currency'],
        'payroll.run.ledger_posted' => ['journal_entry_id', 'revision', 'currency'],
        'payroll.run.correction.created' => ['original_run_id', 'original_journal_entry_id', 'line_count', 'currency', 'reason_length'],
        'payroll.run.correction.submitted' => ['original_run_id', 'line_count'],
        'payroll.run.correction.approved' => ['original_run_id', 'created_by', 'submitted_by'],
        'payroll.run.correction.rejected' => ['original_run_id', 'reason_length'],
        'payroll.run.correction.cancelled' => ['original_run_id', 'reason_length'],
        'payroll.run.correction.posted' => ['original_run_id', 'original_journal_entry_id', 'reversal_journal_entry_id', 'replacement_journal_entry_id', 'currency', 'line_count', 'payroll_payable_adjustment_count'],
        'payroll.disbursement.payables_created' => ['period_id', 'journal_entry_id', 'employee_count', 'payable_count', 'currency'],
        'payroll.period.locked' => ['period_code', 'run_count', 'employee_count', 'payable_count'],
        'financial.account.created' => ['type', 'currency', 'is_active', 'branch_scoped'],
        'financial.account.updated' => ['before', 'after', 'changed_fields'],
        'financial.account.status_changed' => ['before', 'after'],
        'financial.category.created' => ['type'],
        'financial.category.status_changed' => ['before', 'after'],
        'financial.cost_center.created' => ['branch_scoped'],
        'financial.cost_center.status_changed' => ['before', 'after'],
        'financial.budget.created' => ['currency', 'starts_on', 'ends_on', 'branch_scoped'],
        'financial.budget.status_changed' => ['before', 'after'],
        'financial.saving_goal.created' => ['currency', 'has_target_date'],
        'financial.saving_goal.status_changed' => ['before', 'after'],
        'subscription.plan_changed' => ['from_plan', 'to_plan', 'change_type', 'existing_business_workspaces', 'over_quota_business_workspaces'],
        'subscription.cancellation_scheduled' => ['effective_at'],
        'subscription.cancellation_resumed' => ['effective_at'],
        'subscription.expired' => ['from_status', 'to_status', 'effective_at'],
        'subscription.canceled' => ['from_status', 'to_status', 'effective_at'],
        'restaurant.menu_category.created' => ['sort_order'],
        'restaurant.menu_item.created' => ['currency', 'is_available'],
        'restaurant.dining_area.created' => [],
        'restaurant.dining_table.created' => ['capacity'],
        'restaurant.order.created' => ['channel', 'currency', 'line_count'],
        'restaurant.order.status_changed' => ['before', 'after', 'revision', 'has_reason'],
        'restaurant.modifier_group.created' => ['min_selections', 'max_selections'],
        'restaurant.modifier.created' => ['currency'],
        'restaurant.menu_item.modifier_group_attached' => ['modifier_group_id'],
        'gaming.tariff.created' => ['branch_id', 'device_type', 'currency', 'billing_unit_minutes', 'minimum_units'],
        'gaming.tariff.updated' => ['revision', 'device_type', 'currency'],
        'gaming.tariff.status_changed' => ['is_active', 'revision'],
        'gaming.service.created' => ['branch_id', 'category', 'currency'],
        'gaming.time_package.created' => ['branch_id', 'tariff_id', 'included_minutes', 'currency'],
        'gaming.station.created' => ['device_type', 'capacity'],
        'gaming.station.updated' => ['revision', 'device_type', 'capacity'],
        'gaming.station.status_changed' => ['before', 'after', 'has_reason'],
        'gaming.session.started' => ['station_id', 'device_type'],
        'gaming.session.service_added' => ['branch_id', 'service_line_id', 'service_id', 'quantity', 'total_amount', 'currency'],
        'gaming.session.bill_paid' => ['session_id', 'ledger_entry_id', 'amount', 'currency', 'status'],
        'gaming.session.ended' => ['duration_seconds'],
        'gaming.session.result_recorded' => ['branch_id', 'session_id'],
        'gaming.session.result_corrected' => ['branch_id', 'session_id', 'revision'],
        'gaming.reservation.created' => ['device_type', 'party_size', 'starts_at', 'duration_minutes'],
        'gaming.reservation.confirmed' => ['station_id'],
        'gaming.reservation.status_changed' => ['from', 'to', 'station_id'],
        'gaming.waitlist.created' => ['device_type', 'party_size'],
        'manufacturing.work_center.created' => ['branch_scoped', 'minutes_per_shift', 'shifts_per_day', 'role'],
        'manufacturing.work_center.weekly_calendar_updated' => ['working_days', 'previous', 'current', 'role'],
        'manufacturing.work_center.date_override_set' => ['calendar_date', 'previous', 'current', 'role'],
        'manufacturing.work_center.date_override_cleared' => ['calendar_date', 'previous', 'role'],
        'manufacturing.work_station.created' => ['work_center_id', 'role'],
        'manufacturing.bom.created' => ['version', 'line_count', 'role'],
        'manufacturing.bom.alternative_added' => ['alternative_count', 'role'],
        'manufacturing.bom.operation_added' => ['operation_id', 'sequence', 'role'],
        'manufacturing.bom.approved' => ['version', 'role'],
        'manufacturing.production_order.created' => ['material_lines', 'role'],
        'manufacturing.production_order.reserved' => ['line_count', 'role'],
        'manufacturing.production_order.status_changed' => ['from', 'to', 'role'],
        'manufacturing.production_order.material_consumed' => ['product_id', 'role'],
        'manufacturing.production_order.output_recorded' => ['output_id', 'role'],
        'manufacturing.production_order.cost_recorded' => ['cost_type', 'role'],
        'manufacturing.production_order.operation_status_changed' => ['operation_id', 'to', 'role'],
        'manufacturing.production_order.time_recorded' => ['operation_id', 'operator_user_id', 'role'],
        'manufacturing.production_order.schedule_planned' => ['revision', 'start_on', 'start_time', 'finish_on', 'allocation_count', 'role'],
        'manufacturing.production_order.schedule_cleared' => ['revision', 'released_center_ids', 'role'],
        'manufacturing.production_order.wip_variance_closed' => ['amount', 'currency', 'reason', 'role'],
        'projects.project.created' => ['code', 'branch_scoped', 'role'],
        'projects.contract.created' => ['contract_type', 'role'],
        'projects.contract.revision.created' => ['revision_number', 'change_summary', 'role'],
        'projects.contract.revision.approved' => ['revision_number', 'change_summary', 'superseded_revision_ids', 'role'],
        'projects.contract.revision.superseded' => ['superseded_by_revision_id', 'revision_number', 'role'],
        'projects.contract.revision.cancelled' => ['contract_id', 'revision_number', 'change_summary', 'role'],
        'projects.stage.created' => ['wbs_revision_id', 'parent_stage_id', 'weight_percent', 'role'],
        'projects.stage.updated' => ['revision_id', 'before', 'after', 'role'],
        'projects.stage.approved' => ['revision_id', 'weight_percent', 'role'],
        'projects.wbs.revision.created' => ['revision_number', 'based_on_revision_id', 'cloned_stage_count', 'has_reason', 'role'],
        'projects.wbs.revision.approved' => ['revision_number', 'based_on_revision_id', 'leaf_count', 'total_weight_percent', 'role'],
        'projects.wbs.revision.cancelled' => ['project_id', 'revision_number', 'change_reason', 'role'],
        'projects.progress.submitted' => ['report_number', 'correction_of_id', 'item_count', 'role'],
        'projects.progress.rejected' => ['report_number', 'rejection_reason', 'role'],
        'projects.progress.approved' => ['report_number', 'weighted_progress', 'role'],
        'projects.daily_log.created' => ['stage_scoped', 'workforce_count', 'role'],
        'projects.document.uploaded' => ['mime_type', 'size_bytes', 'role'],
        'projects.document.integrity_failed' => ['reason', 'role'],
        'projects.valuation.created' => ['valuation_number', 'valuation_type', 'net_amount', 'role'],
        'projects.valuation.draft_cancelled' => ['correction_of_id', 'valuation_number', 'role'],
        'projects.valuation.approved' => ['valuation_number', 'net_amount', 'role'],
        'projects.valuation.payment_recorded' => ['valuation_id', 'amount', 'currency', 'role'],
        'projects.valuation.retention_released' => ['valuation_number', 'retention_amount', 'currency', 'release_note', 'role'],
        'projects.contract.guarantee.issued' => ['contract_id', 'contract_revision_id', 'contract_milestone_id', 'guarantee_type', 'amount', 'currency', 'expires_on', 'role'],
        'projects.contract.guarantee.released' => ['contract_id', 'amount', 'currency', 'role'],
        'projects.ledger.allocated' => ['allocation_type', 'allocated_amount', 'currency', 'role'],
        'gaming.waitlist.status_changed' => ['from', 'to', 'station_id'],
    ];

    /**
     * @param  array<string, mixed>  $metadata
     *
     * @throws JsonException
     */
    public function execute(
        Tenant $tenant,
        Workspace $workspace,
        ?User $actor,
        string $eventKey,
        int $subjectId,
        array $metadata = [],
    ): void {
        $subjectType = self::SUBJECT_TYPES[$eventKey]
            ?? throw new InvalidArgumentException('Unsupported audit event.');

        if ($subjectId < 1) {
            throw new InvalidArgumentException('An audit subject is required.');
        }

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()
            || ! DB::table('workspaces')
                ->where('id', $workspace->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->exists()) {
            throw new AuthorizationException('The workspace does not belong to this tenant.');
        }

        if ($actor !== null) {
            $isTenantMember = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->exists();

            // A recipient may decline an invitation before joining the Tenant.
            // Permit this single audited action only when the invitation itself
            // belongs to the same Workspace and the recipient's email matches.
            $isDecliningOwnInvitation = $eventKey === 'workspace.invitation.declined'
                && DB::table('workspace_invitations')
                    ->where('id', $subjectId)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($actor->email))])
                    ->whereNotNull('declined_at')
                    ->exists();

            if (! $isTenantMember && ! $isDecliningOwnInvitation) {
                throw new AuthorizationException('The audit actor is not a member of this tenant.');
            }
        }

        $subjectExists = match ($subjectType) {
            'tenant' => DB::table('tenants')
                ->where('id', $subjectId)
                ->where('id', $tenant->getKey())
                ->exists(),
            'workspace' => DB::table('workspaces')
                ->where('id', $subjectId)
                ->where('id', $workspace->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->exists(),
            'workspace_role' => DB::table('workspace_roles')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'organization' => DB::table('organizations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'user' => DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $subjectId)
                ->exists(),
            'workspace_invitation' => DB::table('workspace_invitations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'workspace_ownership_transfer' => DB::table('workspace_ownership_transfers')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'branch' => DB::table('branches')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'ledger_entry' => DB::table('ledger_entries')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'payroll_employee' => DB::table('payroll_employees')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'payroll_contract' => DB::table('payroll_contracts')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'payroll_contract_revision' => DB::table('payroll_contract_revisions')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'tax_invoice_profile' => DB::table('tax_invoice_profiles')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'taxpayer_profile' => DB::table('taxpayer_profiles')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'tax_fiscal_memory' => DB::table('tax_fiscal_memories')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'tax_credential' => DB::table('tax_credentials')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'tax_invoice_document' => DB::table('tax_invoice_documents')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'payroll_period' => DB::table('payroll_periods')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'payroll_run' => DB::table('payroll_runs')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'payroll_run_correction' => DB::table('payroll_run_corrections')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'payroll_rule_set' => DB::table('payroll_rule_sets')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'financial_account' => DB::table('financial_accounts')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'financial_category' => DB::table('financial_categories')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'cost_center' => DB::table('cost_centers')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'financial_budget' => DB::table('financial_budgets')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'personal_saving_goal' => DB::table('personal_saving_goals')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'subscription' => DB::table('subscriptions')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->exists()
                && DB::table('workspaces')
                    ->where('id', $workspace->getKey())
                    ->where('tenant_id', $tenant->getKey())
                    ->where('type', 'personal')
                    ->exists(),
            'restaurant_menu_category' => DB::table('restaurant_menu_categories')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'restaurant_menu_item' => DB::table('restaurant_menu_items')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'restaurant_dining_area' => DB::table('restaurant_dining_areas')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'restaurant_dining_table' => DB::table('restaurant_dining_tables')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'restaurant_order' => DB::table('restaurant_orders')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'restaurant_modifier_group' => DB::table('restaurant_modifier_groups')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'restaurant_modifier' => DB::table('restaurant_modifiers')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_tariff' => DB::table('gaming_tariffs')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_catalog_service' => DB::table('gaming_catalog_services')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_catalog_service' => DB::table('gaming_catalog_services')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_time_package' => DB::table('gaming_time_packages')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_station' => DB::table('gaming_stations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_session_bill' => DB::table('gaming_session_bills')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_session' => DB::table('gaming_sessions')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_session_result' => DB::table('gaming_session_results')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_session_result_correction' => DB::table('gaming_session_result_corrections')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'gaming_reservation' => DB::table('gaming_reservations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'manufacturing_work_center' => DB::table('manufacturing_work_centers')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_work_station' => DB::table('manufacturing_work_stations')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_bom' => DB::table('manufacturing_boms')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_production_order' => DB::table('manufacturing_production_orders')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_project' => DB::table('project_accounting_projects')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_contract' => DB::table('project_accounting_contracts')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_contract_revision' => DB::table('project_accounting_contract_revisions')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_stage' => DB::table('project_accounting_stages')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_wbs_revision' => DB::table('project_accounting_wbs_revisions')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_progress_report' => DB::table('project_accounting_progress_reports')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_daily_log' => DB::table('project_accounting_daily_logs')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_document' => DB::table('project_accounting_documents')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_valuation' => DB::table('project_accounting_valuations')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_valuation_payment' => DB::table('project_accounting_valuation_payments')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_contract_guarantee' => DB::table('project_accounting_contract_guarantees')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'project_accounting_ledger_allocation' => DB::table('project_accounting_ledger_allocations')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'gaming_waitlist_entry' => DB::table('gaming_waitlist_entries')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'branch_operation_transfer' => DB::table('branch_operation_transfers')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            default => false,
        };

        if (! $subjectExists) {
            throw new AuthorizationException('The audit subject does not belong to this workspace context.');
        }

        $unknownKeys = array_diff(
            array_keys($metadata),
            self::METADATA_KEYS[$eventKey],
        );

        if ($unknownKeys !== []) {
            throw new InvalidArgumentException('Audit metadata contains unsupported fields.');
        }

        if ($eventKey === 'financial.transaction.reversed') {
            $reversalOfId = $metadata['reversal_of_id'] ?? null;

            if (! is_int($reversalOfId) || $reversalOfId < 1
                || ! DB::table('ledger_entries')
                    ->where('id', $reversalOfId)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->exists()) {
                throw new AuthorizationException('The reversed ledger entry does not belong to this workspace.');
            }
        }

        if (str_starts_with($eventKey, 'workspace.branch.member.')) {
            $this->assertBranchMembershipAuditReferences(
                $eventKey,
                $metadata,
                $tenant,
                $workspace,
            );
        }

        if (in_array($eventKey, ['gaming.service.created', 'gaming.time_package.created', 'gaming.session.service_added', 'gaming.session.result_recorded', 'gaming.session.result_corrected'], true)) {
            $branchId = $metadata['branch_id'] ?? null;

            if (! is_int($branchId)
                || ! DB::table('branches')
                    ->where('id', $branchId)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->exists()) {
                throw new AuthorizationException('The gaming event branch does not belong to this workspace.');
            }
        }

        if ($eventKey === 'gaming.session.result_recorded') {
            $sessionId = $metadata['session_id'] ?? 0;
            $branchId = $metadata['branch_id'] ?? 0;
            $sessionMatches = DB::table('gaming_sessions')
                ->where('id', $sessionId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->exists();
            $resultMatches = DB::table('gaming_session_results')
                ->where('id', $subjectId)
                ->where('session_id', $sessionId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->exists();

            if (! $sessionMatches || ! $resultMatches) {
                throw new AuthorizationException('The gaming session result does not belong to this workspace branch.');
            }
        }

        if ($eventKey === 'gaming.session.result_corrected') {
            $sessionId = $metadata['session_id'] ?? 0;
            $branchId = $metadata['branch_id'] ?? 0;
            $revision = $metadata['revision'] ?? 0;
            $sessionMatches = DB::table('gaming_sessions')
                ->where('id', $sessionId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->exists();
            $correctionMatches = DB::table('gaming_session_result_corrections')
                ->where('id', $subjectId)
                ->where('session_id', $sessionId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->where('revision', $revision)
                ->exists();

            if (! $sessionMatches || ! $correctionMatches) {
                throw new AuthorizationException('The gaming result correction does not belong to this workspace branch.');
            }
        }

        if ($eventKey === 'gaming.session.bill_paid') {
            $bill = DB::table('gaming_session_bills')
                ->where('id', $subjectId)
                ->where('session_id', $metadata['session_id'] ?? 0)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first();

            $payment = $bill ? DB::table('gaming_session_payments')
                ->where('bill_id', $bill->id)
                ->where('session_id', $metadata['session_id'] ?? 0)
                ->where('ledger_entry_id', $metadata['ledger_entry_id'] ?? 0)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first() : null;

            $branchBelongsToWorkspace = $payment && DB::table('branches')
                ->where('id', $payment->branch_id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

            $paymentMatches = $payment
                && Decimal::compare((string) $payment->amount, (string) ($metadata['amount'] ?? '0')) === 0
                && strtoupper((string) $payment->currency) === strtoupper((string) ($metadata['currency'] ?? ''));

            if (! $bill
                || ! $payment
                || ! $branchBelongsToWorkspace
                || ! $paymentMatches) {
                throw new AuthorizationException('The gaming bill payment does not belong to this workspace bill.');
            }
        }

        if ($eventKey === 'gaming.session.service_added') {
            $line = DB::table('gaming_session_services')
                ->where('id', $metadata['service_line_id'] ?? 0)
                ->where('session_id', $subjectId)
                ->where('service_id', $metadata['service_id'] ?? 0)
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first();

            if (! $line) {
                throw new AuthorizationException('The gaming session service does not belong to this workspace session.');
            }
        }

        if ($eventKey === 'gaming.tariff.created') {
            $branchId = $metadata['branch_id'] ?? null;

            if (! is_int($branchId)
                || ! DB::table('branches')
                    ->where('id', $branchId)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->exists()) {
                throw new AuthorizationException('The gaming tariff branch does not belong to this workspace.');
            }
        }

        if ($eventKey === 'branch.operation_transfer.draft_created') {
            $source = DB::table('branches')
                ->where('id', $metadata['source_branch_id'] ?? 0)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['organization_id']);
            $destination = DB::table('branches')
                ->where('id', $metadata['destination_branch_id'] ?? 0)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['organization_id']);

            if (! $source || ! $destination
                || (int) $source->organization_id !== (int) $destination->organization_id) {
                throw new AuthorizationException('Transfer audit branches must belong to the same organization.');
            }
        }

        if ($eventKey === 'branch.operation_transfer.in_transit'
            && ! DB::table('operations_warehouses')
                ->where('id', $metadata['transit_warehouse_id'] ?? 0)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('branch_id')
                ->exists()) {
            throw new AuthorizationException('The transit warehouse does not belong to this workspace.');
        }

        $safeMetadata = $this->normalizeMetadata($eventKey, $subjectId, $metadata, $tenant, $workspace, $actor?->getKey());
        $encodedMetadata = json_encode(
            $safeMetadata,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if (strlen($encodedMetadata) > 2048) {
            throw new InvalidArgumentException('Audit metadata is too large.');
        }

        $timestamp = now();

        DB::table('audit_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $actor?->getKey(),
            'event_key' => $eventKey,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'metadata' => $encodedMetadata,
            'occurred_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function normalizeMetadata(
        string $eventKey,
        int $subjectId,
        array $metadata,
        Tenant $tenant,
        Workspace $workspace,
        ?int $actorId,
    ): array {
        if (in_array($eventKey, ['tenant.switched', 'workspace.archived', 'workspace.restored'], true)) {
            return [];
        }

        if ($eventKey === 'taxpayer.profile.created') {
            return ['status' => 'draft'];
        }

        if ($eventKey === 'taxpayer.profile.verified') {
            $profile = DB::table('taxpayer_profiles')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['status', 'verified_by', 'verified_at']);

            if (! $profile
                || $profile->status !== 'active'
                || $actorId === null
                || (int) $profile->verified_by !== $actorId
                || $profile->verified_at === null
                || ($metadata['status'] ?? null) !== 'active'
                || ($metadata['verification_method'] ?? null) !== 'owner_attested') {
                throw new InvalidArgumentException('Invalid taxpayer verification audit metadata.');
            }

            return [
                'status' => 'active',
                'verification_method' => 'owner_attested',
            ];
        }

        if ($eventKey === 'tax.fiscal_memory.created') {
            $taxpayerProfileId = $this->positiveIdentifier($metadata['taxpayer_profile_id'] ?? null);
            $branchId = ($metadata['branch_id'] ?? null) === null
                ? null
                : $this->positiveIdentifier($metadata['branch_id']);

            $taxpayerMatchesWorkspace = DB::table('taxpayer_profiles')
                ->where('id', $taxpayerProfileId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

            $branchMatchesWorkspace = $branchId === null || DB::table('branches')
                ->where('id', $branchId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

            if (! $taxpayerMatchesWorkspace || ! $branchMatchesWorkspace) {
                throw new InvalidArgumentException('Invalid tax fiscal-memory audit references.');
            }

            return [
                'taxpayer_profile_id' => $taxpayerProfileId,
                'branch_id' => $branchId,
                'status' => 'draft',
            ];
        }

        if ($eventKey === 'tax.fiscal_memory.verified') {
            $taxpayerProfileId = $this->positiveIdentifier($metadata['taxpayer_profile_id'] ?? null);
            $branchId = ($metadata['branch_id'] ?? null) === null
                ? null
                : $this->positiveIdentifier($metadata['branch_id']);

            $memory = DB::table('tax_fiscal_memories')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['taxpayer_profile_id', 'branch_id', 'status', 'verified_by', 'verified_at']);

            $taxpayer = DB::table('taxpayer_profiles')
                ->where('id', $taxpayerProfileId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->first(['verified_by', 'verified_at']);

            $taxpayerIsActive = $taxpayer !== null
                && $taxpayer->verified_by !== null
                && $taxpayer->verified_at !== null;

            if (! $memory
                || (int) $memory->taxpayer_profile_id !== $taxpayerProfileId
                || (int) ($memory->branch_id ?? 0) !== (int) ($branchId ?? 0)
                || $memory->status !== 'active'
                || $actorId === null
                || (int) $memory->verified_by !== $actorId
                || $memory->verified_at === null
                || ! $taxpayerIsActive
                || ($metadata['status'] ?? null) !== 'active'
                || ($metadata['verification_method'] ?? null) !== 'owner_attested') {
                throw new InvalidArgumentException('Invalid tax fiscal-memory verification audit metadata.');
            }

            return [
                'taxpayer_profile_id' => $taxpayerProfileId,
                'branch_id' => $branchId,
                'status' => 'active',
                'verification_method' => 'owner_attested',
            ];
        }

        if ($eventKey === 'tax.credential.reference_registered') {
            $secretProvider = $metadata['secret_provider'] ?? null;
            $fiscalMemoryId = $this->positiveIdentifier($metadata['fiscal_memory_id'] ?? null);
            $memoryMatchesWorkspace = DB::table('tax_fiscal_memories')
                ->where('id', $fiscalMemoryId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

            if (! is_string($secretProvider)
                || preg_match('/^[a-z][a-z0-9._-]{1,39}$/i', $secretProvider) !== 1
                || ! $memoryMatchesWorkspace) {
                throw new InvalidArgumentException('Invalid tax credential audit metadata.');
            }

            return [
                'fiscal_memory_id' => $fiscalMemoryId,
                'secret_provider' => $secretProvider,
                'status' => 'draft',
                'certificate_fingerprint_present' => $this->boolean($metadata['certificate_fingerprint_present'] ?? null),
            ];
        }

        if ($eventKey === 'tax.credential.activated') {
            $fiscalMemoryId = $this->positiveIdentifier($metadata['fiscal_memory_id'] ?? null);
            $secretProvider = $metadata['secret_provider'] ?? null;
            $fingerprint = strtolower((string) ($metadata['certificate_fingerprint'] ?? ''));

            $credential = DB::table('tax_credentials')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first([
                    'fiscal_memory_id',
                    'secret_provider',
                    'public_certificate_fingerprint',
                    'status',
                    'activated_at',
                    'activated_by',
                ]);

            $memory = DB::table('tax_fiscal_memories')
                ->where('id', $fiscalMemoryId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->first(['taxpayer_profile_id', 'verified_by', 'verified_at']);

            $taxpayer = $memory === null ? null : DB::table('taxpayer_profiles')
                ->where('id', $memory->taxpayer_profile_id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->first(['verified_by', 'verified_at']);

            $taxpayerIsActive = $taxpayer !== null
                && $taxpayer->verified_by !== null
                && $taxpayer->verified_at !== null;

            if (! $credential
                || (int) $credential->fiscal_memory_id !== $fiscalMemoryId
                || $credential->status !== 'active'
                || $credential->activated_at === null
                || $actorId === null
                || (int) $credential->activated_by !== $actorId
                || $memory === null
                || $memory->verified_by === null
                || $memory->verified_at === null
                || ! is_string($secretProvider)
                || ! hash_equals((string) $credential->secret_provider, $secretProvider)
                || preg_match('/\\A[a-f0-9]{64}\\z/', $fingerprint) !== 1
                || ! hash_equals(strtolower((string) $credential->public_certificate_fingerprint), $fingerprint)
                || ! $taxpayerIsActive
                || ($metadata['status'] ?? null) !== 'active'
                || ($metadata['activation_method'] ?? null) !== 'provider_certificate_verified') {
                throw new InvalidArgumentException('Invalid tax credential activation audit metadata.');
            }

            return [
                'fiscal_memory_id' => $fiscalMemoryId,
                'secret_provider' => $secretProvider,
                'certificate_fingerprint' => $fingerprint,
                'status' => 'active',
                'activation_method' => 'provider_certificate_verified',
            ];
        }

        if ($eventKey === 'tax.credential.signed') {
            $fiscalMemoryId = $this->positiveIdentifier($metadata['fiscal_memory_id'] ?? null);
            $secretProvider = $metadata['secret_provider'] ?? null;
            $fingerprint = strtolower((string) ($metadata['certificate_fingerprint'] ?? ''));
            $messageLength = $this->positiveIdentifier($metadata['message_length'] ?? null);
            $signatureLength = $this->positiveIdentifier($metadata['signature_length'] ?? null);

            $credential = DB::table('tax_credentials')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['fiscal_memory_id', 'secret_provider', 'public_certificate_fingerprint', 'status', 'activated_at', 'activated_by']);

            $memory = DB::table('tax_fiscal_memories')
                ->where('id', $fiscalMemoryId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->first(['taxpayer_profile_id', 'verified_by', 'verified_at']);

            $taxpayer = $memory === null ? null : DB::table('taxpayer_profiles')
                ->where('id', $memory->taxpayer_profile_id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->first(['verified_by', 'verified_at']);

            $taxpayerIsActive = $taxpayer !== null
                && $taxpayer->verified_by !== null
                && $taxpayer->verified_at !== null;

            if (! $credential
                || (int) $credential->fiscal_memory_id !== $fiscalMemoryId
                || $credential->status !== 'active'
                || $credential->activated_at === null
                || $credential->activated_by === null
                || $memory === null
                || $memory->verified_by === null
                || $memory->verified_at === null
                || ! $taxpayerIsActive
                || ! is_string($secretProvider)
                || ! hash_equals((string) $credential->secret_provider, $secretProvider)
                || preg_match('/\A[a-f0-9]{64}\z/', $fingerprint) !== 1
                || ! hash_equals(strtolower((string) $credential->public_certificate_fingerprint), $fingerprint)
                || $messageLength > 1_000_000
                || $signatureLength > 65_536) {
                throw new InvalidArgumentException('Invalid tax credential signing audit metadata.');
            }

            return [
                'fiscal_memory_id' => $fiscalMemoryId,
                'secret_provider' => $secretProvider,
                'certificate_fingerprint' => $fingerprint,
                'message_length' => $messageLength,
                'signature_length' => $signatureLength,
            ];
        }

        if ($eventKey === 'tax.credential.revoked') {
            $fiscalMemoryId = $this->positiveIdentifier($metadata['fiscal_memory_id'] ?? null);
            $previousStatus = $metadata['previous_status'] ?? null;
            $reasonCode = $metadata['reason_code'] ?? null;
            $memoryMatchesWorkspace = DB::table('tax_fiscal_memories')
                ->where('id', $fiscalMemoryId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

            if (! $memoryMatchesWorkspace
                || ! is_string($previousStatus)
                || ! in_array($previousStatus, ['draft', 'active', 'expired'], true)
                || ! is_string($reasonCode)
                || ! in_array($reasonCode, [
                    'operator_request',
                    'credential_compromised',
                    'key_rotation',
                    'certificate_expired',
                    'taxpayer_offboarding',
                ], true)) {
                throw new InvalidArgumentException('Invalid tax credential revocation audit metadata.');
            }

            return [
                'fiscal_memory_id' => $fiscalMemoryId,
                'previous_status' => $previousStatus,
                'reason_code' => $reasonCode,
                'status' => 'revoked',
            ];
        }

        if ($eventKey === 'tax.invoice_document.created') {
            $taxpayerProfileId = $this->positiveIdentifier($metadata['taxpayer_profile_id'] ?? null);
            $fiscalMemoryId = $this->positiveIdentifier($metadata['fiscal_memory_id'] ?? null);
            $branchId = ($metadata['branch_id'] ?? null) === null
                ? null
                : $this->positiveIdentifier($metadata['branch_id']);
            $sourceId = $this->positiveIdentifier($metadata['source_id'] ?? null);
            $revision = $this->positiveIdentifier($metadata['revision'] ?? null);
            $sourceType = $metadata['source_type'] ?? null;
            $payloadHash = $metadata['payload_hash'] ?? null;
            $schemaVersion = $metadata['document_schema_version'] ?? null;

            $memory = DB::table('tax_fiscal_memories')
                ->where('id', $fiscalMemoryId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['taxpayer_profile_id', 'branch_id']);

            $taxpayerMatchesWorkspace = DB::table('taxpayer_profiles')
                ->where('id', $taxpayerProfileId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

            $branchMatchesWorkspace = $branchId === null || DB::table('branches')
                ->where('id', $branchId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

            $memoryMatchesDocument = $memory !== null
                && (int) $memory->taxpayer_profile_id === $taxpayerProfileId
                && ($memory->branch_id === null || (int) $memory->branch_id === (int) ($branchId ?? 0));

            if (! $taxpayerMatchesWorkspace
                || ! $branchMatchesWorkspace
                || ! $memoryMatchesDocument
                || ! is_string($sourceType)
                || preg_match('/\\A[a-z][a-z0-9_]{1,47}\\z/', $sourceType) !== 1
                || ! is_string($payloadHash)
                || preg_match('/\\A[a-f0-9]{64}\\z/i', $payloadHash) !== 1
                || $schemaVersion !== 'lenya.tax-invoice.internal.v1') {
                throw new InvalidArgumentException('Invalid internal tax invoice document audit metadata.');
            }

            return [
                'taxpayer_profile_id' => $taxpayerProfileId,
                'fiscal_memory_id' => $fiscalMemoryId,
                'branch_id' => $branchId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'revision' => $revision,
                'payload_hash' => strtolower($payloadHash),
                'document_schema_version' => $schemaVersion,
            ];
        }

        if (in_array($eventKey, ['workspace.role.created', 'workspace.role.deleted'], true)) {
            $name = $metadata['name'] ?? null;

            if (! is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100) {
                throw new InvalidArgumentException('Invalid Workspace role audit name.');
            }

            $normalized = ['name' => trim($name)];

            if ($eventKey === 'workspace.role.created') {
                $normalized['permission_count'] = $this->boundedCount(
                    $metadata['permission_count'] ?? null,
                    1,
                    100,
                );
            }

            return $normalized;
        }

        if ($eventKey === 'workspace.updated') {
            return [
                'changed_fields' => $this->workspaceChangedFields($metadata['changed_fields'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.organization.updated') {
            return [
                'changed_fields' => $this->organizationChangedFields($metadata['changed_fields'] ?? null),
            ];
        }

        if (in_array($eventKey, [
            'workspace.member.added',
            'workspace.member.removed',
        ], true)) {
            return [
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
                'status' => $this->status($metadata['status'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.ownership_transfer.requested') {
            return [
                'from_user_id' => $this->positiveIdentifier($metadata['from_user_id'] ?? null),
                'to_user_id' => $this->positiveIdentifier($metadata['to_user_id'] ?? null),
            ];
        }

        if (str_starts_with($eventKey, 'workspace.ownership_transfer.')) {
            return [];
        }

        if (in_array($eventKey, ['workspace.member.updated', 'workspace.member.reactivated'], true)) {
            return [
                'before' => $this->accessState($metadata['before'] ?? null, $tenant, $workspace),
                'after' => $this->accessState($metadata['after'] ?? null, $tenant, $workspace),
            ];
        }

        if (in_array($eventKey, [
            'workspace.branch.created',
            'workspace.branch.deleted',
        ], true)) {
            return [
                'status' => $this->status($metadata['status'] ?? null),
                'is_main' => $this->branchFlag($metadata['is_main'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.branch.updated') {
            return [
                'before' => $this->branchState($metadata['before'] ?? null),
                'after' => $this->branchState($metadata['after'] ?? null),
                'changed_fields' => $this->branchChangedFields($metadata['changed_fields'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.branch.member.added') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'role' => $this->branchMembershipRole($metadata['role'] ?? null),
                'status' => $this->status($metadata['status'] ?? null),
                'is_default' => $this->boolean($metadata['is_default'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.branch.member.updated') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'before' => $this->branchMembershipState($metadata['before'] ?? null),
                'after' => $this->branchMembershipState($metadata['after'] ?? null),
            ];
        }

        if (in_array($eventKey, [
            'workspace.branch.member.transferred_out',
            'workspace.branch.member.transferred_in',
        ], true)) {
            $normalized = [
                'source_branch_id' => $this->positiveIdentifier($metadata['source_branch_id'] ?? null),
                'destination_branch_id' => $this->positiveIdentifier($metadata['destination_branch_id'] ?? null),
                'role' => $this->branchMembershipRole($metadata['role'] ?? null),
            ];

            if ($eventKey === 'workspace.branch.member.transferred_in') {
                $normalized['is_default'] = $this->boolean($metadata['is_default'] ?? null);
            }

            return $normalized;
        }

        if ($eventKey === 'workspace.branch.member.default_changed') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'is_default' => $this->boolean($metadata['is_default'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.branch.member.workspace_access_revoked') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'role' => $this->branchMembershipRole($metadata['role'] ?? null),
                'was_default' => $this->boolean($metadata['was_default'] ?? null),
            ];
        }

        if ($eventKey === 'branch.operation_transfer.draft_created') {
            return [
                'source_branch_id' => $this->positiveIdentifier($metadata['source_branch_id'] ?? null),
                'destination_branch_id' => $this->positiveIdentifier($metadata['destination_branch_id'] ?? null),
                'item_count' => $this->boundedCount($metadata['item_count'] ?? null, 1, 100),
            ];
        }

        if ($eventKey === 'branch.operation_transfer.in_transit') {
            return [
                'transit_warehouse_id' => $this->positiveIdentifier($metadata['transit_warehouse_id'] ?? null),
                'item_count' => $this->boundedCount($metadata['item_count'] ?? null, 1, 100),
            ];
        }

        if ($eventKey === 'branch.operation_transfer.received') {
            return ['item_count' => $this->boundedCount($metadata['item_count'] ?? null, 1, 100)];
        }

        if ($eventKey === 'branch.operation_transfer.cancelled') {
            return ['has_reason' => $this->boolean($metadata['has_reason'] ?? null)];
        }

        if (str_starts_with($eventKey, 'branch.operation_transfer.')) {
            return [];
        }

        if ($eventKey === 'payroll.employee.created') {
            $employeeCode = $metadata['employee_code'] ?? null;
            $branchId = $metadata['branch_id'] ?? null;
            $costCenterId = $metadata['cost_center_id'] ?? null;

            if (! is_string($employeeCode)
                || preg_match('/^[A-Za-z0-9._-]{1,48}$/', $employeeCode) !== 1
                || ($branchId !== null && (! is_int($branchId) || $branchId < 1))
                || ($costCenterId !== null && (! is_int($costCenterId) || $costCenterId < 1))) {
                throw new InvalidArgumentException('Invalid payroll employee audit metadata.');
            }

            return [
                'employee_code' => $employeeCode,
                'branch_id' => $branchId,
                'cost_center_id' => $costCenterId,
                'has_national_id' => $this->boolean($metadata['has_national_id'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.employee.terminated') {
            $employeeCode = $metadata['employee_code'] ?? null;
            $terminationId = $metadata['termination_id'] ?? null;

            if (! is_string($employeeCode)
                || preg_match('/^[A-Za-z0-9._-]{1,48}$/', $employeeCode) !== 1
                || ! is_int($terminationId)
                || $terminationId < 1) {
                throw new InvalidArgumentException('Invalid payroll employee termination audit metadata.');
            }

            return [
                'employee_code' => $employeeCode,
                'last_working_day' => $this->date($metadata['last_working_day'] ?? null),
                'termination_id' => $terminationId,
            ];
        }

        if ($eventKey === 'payroll.employee.reactivated') {
            $employeeCode = $metadata['employee_code'] ?? null;
            $contractId = $metadata['contract_id'] ?? null;

            if (! is_string($employeeCode)
                || preg_match('/^[A-Za-z0-9._-]{1,48}$/', $employeeCode) !== 1
                || ! is_int($contractId)
                || $contractId < 1) {
                throw new InvalidArgumentException('Invalid payroll employee reactivation audit metadata.');
            }

            return [
                'employee_code' => $employeeCode,
                'contract_id' => $contractId,
                'starts_on' => $this->date($metadata['starts_on'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.contract.activated') {
            $contractNumber = $metadata['contract_number'] ?? null;

            if (! is_string($contractNumber)
                || trim($contractNumber) === ''
                || mb_strlen($contractNumber) > 64) {
                throw new InvalidArgumentException('Invalid payroll contract activation audit metadata.');
            }

            return [
                'contract_number' => trim($contractNumber),
                'effective_on' => $this->date($metadata['effective_on'] ?? null),
                'has_end_date' => $this->boolean($metadata['has_end_date'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.contract.created') {
            $contractNumber = $metadata['contract_number'] ?? null;
            $employeeId = $metadata['employee_id'] ?? null;
            $branchId = $metadata['branch_id'] ?? null;

            if (! is_string($contractNumber)
                || trim($contractNumber) === ''
                || mb_strlen($contractNumber) > 64
                || ! is_int($employeeId) || $employeeId < 1
                || ($branchId !== null && (! is_int($branchId) || $branchId < 1))) {
                throw new InvalidArgumentException('Invalid payroll contract audit metadata.');
            }

            return [
                'contract_number' => trim($contractNumber),
                'employee_id' => $employeeId,
                'starts_on' => $this->date($metadata['starts_on'] ?? null),
                'has_end_date' => $this->boolean($metadata['has_end_date'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
                'branch_id' => $branchId,
            ];
        }

        if ($eventKey === 'payroll.contract.revised') {
            $previousContractId = $metadata['previous_contract_id'] ?? null;
            $replacementContractId = $metadata['replacement_contract_id'] ?? null;
            $reasonLength = $metadata['reason_length'] ?? null;

            if (! is_int($previousContractId) || $previousContractId < 1
                || ! is_int($replacementContractId) || $replacementContractId < 1
                || ! is_int($reasonLength) || $reasonLength < 5 || $reasonLength > 500) {
                throw new InvalidArgumentException('Invalid payroll contract revision audit metadata.');
            }

            return [
                'previous_contract_id' => $previousContractId,
                'replacement_contract_id' => $replacementContractId,
                'effective_on' => $this->date($metadata['effective_on'] ?? null),
                'reason_length' => $reasonLength,
            ];
        }

        if (str_starts_with($eventKey, 'tax_invoice.profile.')) {
            $branchId = $metadata['branch_id'] ?? null;
            $environment = $metadata['environment'] ?? null;

            if (($branchId !== null && (! is_int($branchId) || $branchId < 1))
                || $environment !== 'sandbox') {
                throw new InvalidArgumentException('Invalid tax invoice profile audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'environment' => $environment,
            ];
        }

        if ($eventKey === 'tax_invoice.profile.submitted') {
            $branchId = $metadata['branch_id'] ?? null;
            $environment = $metadata['environment'] ?? null;

            if (($branchId !== null && (! is_int($branchId) || $branchId < 1))
                || $environment !== 'sandbox') {
                throw new InvalidArgumentException('Invalid tax invoice profile submission audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'environment' => $environment,
            ];
        }

        if ($eventKey === 'tax_invoice.profile.approved_for_sandbox') {
            $branchId = $metadata['branch_id'] ?? null;
            $environment = $metadata['environment'] ?? null;

            if (($branchId !== null && (! is_int($branchId) || $branchId < 1))
                || $environment !== 'sandbox') {
                throw new InvalidArgumentException('Invalid tax invoice profile approval audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'environment' => $environment,
            ];
        }

        if ($eventKey === 'payroll.period.created') {
            $periodCode = $metadata['period_code'] ?? null;

            if (! is_string($periodCode)
                || preg_match('/^[A-Z0-9._-]{1,40}$/', $periodCode) !== 1) {
                throw new InvalidArgumentException('Invalid payroll period audit metadata.');
            }

            return [
                'period_code' => $periodCode,
                'starts_on' => $this->date($metadata['starts_on'] ?? null),
                'ends_on' => $this->date($metadata['ends_on'] ?? null),
                'has_payable_date' => $this->boolean($metadata['has_payable_date'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.run.created') {
            $periodId = $metadata['period_id'] ?? null;
            $branchId = $metadata['branch_id'] ?? null;
            $revision = $metadata['revision'] ?? null;

            if (! is_int($periodId) || $periodId < 1
                || ! is_int($revision) || $revision < 1
                || ($branchId !== null && (! is_int($branchId) || $branchId < 1))) {
                throw new InvalidArgumentException('Invalid payroll run audit metadata.');
            }

            return [
                'period_id' => $periodId,
                'branch_id' => $branchId,
                'revision' => $revision,
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.rule_set.created') {
            $ruleType = $metadata['rule_type'] ?? null;
            $version = $metadata['version'] ?? null;

            if (! is_string($ruleType)
                || ! in_array($ruleType, ['income_tax', 'social_insurance'], true)
                || ! is_string($version)
                || preg_match('/^[A-Za-z0-9._-]{1,40}$/', $version) !== 1) {
                throw new InvalidArgumentException('Invalid payroll rule-set creation audit metadata.');
            }

            return [
                'rule_type' => $ruleType,
                'version' => $version,
                'effective_from' => $this->date($metadata['effective_from'] ?? null),
                'effective_to' => ($metadata['effective_to'] ?? null) === null
                    ? null
                    : $this->date($metadata['effective_to']),
            ];
        }

        if ($eventKey === 'payroll.rule_set.activated') {
            $ruleType = $metadata['rule_type'] ?? null;
            $version = $metadata['version'] ?? null;
            $authority = $metadata['source_authority'] ?? null;
            $reference = $metadata['source_reference'] ?? null;

            if (! is_string($ruleType)
                || ! in_array($ruleType, ['income_tax', 'social_insurance'], true)
                || ! is_string($version)
                || preg_match('/^[A-Za-z0-9._-]{1,40}$/', $version) !== 1
                || ! is_string($authority)
                || trim($authority) === ''
                || mb_strlen(trim($authority)) > 160
                || ! is_string($reference)
                || trim($reference) === ''
                || mb_strlen(trim($reference)) > 160) {
                throw new InvalidArgumentException('Invalid payroll rule-set activation audit metadata.');
            }

            return [
                'rule_type' => $ruleType,
                'version' => $version,
                'source_authority' => trim($authority),
                'source_reference' => trim($reference),
                'effective_from' => $this->date($metadata['effective_from'] ?? null),
                'effective_to' => ($metadata['effective_to'] ?? null) === null
                    ? null
                    : $this->date($metadata['effective_to']),
            ];
        }

        if ($eventKey === 'payroll.run.calculated') {
            return [
                'employee_count' => $this->boundedCount($metadata['employee_count'] ?? null, 1, 100000),
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 1, 4294967295),
                'currency' => $this->currency($metadata['currency'] ?? null),
                'tax_rule_version' => $this->payrollRuleVersion($metadata['tax_rule_version'] ?? null),
                'insurance_rule_version' => $this->payrollRuleVersion($metadata['insurance_rule_version'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.run.approved') {
            return [
                'employee_count' => $this->boundedCount($metadata['employee_count'] ?? null, 1, 100000),
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 1, 4294967295),
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.run.ledger_posted') {
            return [
                'journal_entry_id' => $this->positiveIdentifier($metadata['journal_entry_id'] ?? null),
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 1, 4294967295),
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if (str_starts_with($eventKey, 'payroll.run.correction.')) {
            $originalRunId = $this->positiveIdentifier($metadata['original_run_id'] ?? null);

            if ($eventKey === 'payroll.run.correction.created') {
                return [
                    'original_run_id' => $originalRunId,
                    'original_journal_entry_id' => $this->positiveIdentifier($metadata['original_journal_entry_id'] ?? null),
                    'line_count' => $this->boundedCount($metadata['line_count'] ?? null, 2, 80),
                    'currency' => $this->currency($metadata['currency'] ?? null),
                    'reason_length' => $this->boundedCount($metadata['reason_length'] ?? null, 5, 500),
                ];
            }

            if ($eventKey === 'payroll.run.correction.submitted') {
                return [
                    'original_run_id' => $originalRunId,
                    'line_count' => $this->boundedCount($metadata['line_count'] ?? null, 2, 80),
                ];
            }

            if ($eventKey === 'payroll.run.correction.approved') {
                return [
                    'original_run_id' => $originalRunId,
                    'created_by' => $this->positiveIdentifier($metadata['created_by'] ?? null),
                    'submitted_by' => $this->positiveIdentifier($metadata['submitted_by'] ?? null),
                ];
            }

            if ($eventKey === 'payroll.run.correction.rejected'
                || $eventKey === 'payroll.run.correction.cancelled') {
                return [
                    'original_run_id' => $originalRunId,
                    'reason_length' => $this->boundedCount($metadata['reason_length'] ?? null, 5, 500),
                ];
            }

            if ($eventKey === 'payroll.run.correction.posted') {
                return [
                    'original_run_id' => $originalRunId,
                    'original_journal_entry_id' => $this->positiveIdentifier($metadata['original_journal_entry_id'] ?? null),
                    'reversal_journal_entry_id' => $this->positiveIdentifier($metadata['reversal_journal_entry_id'] ?? null),
                    'replacement_journal_entry_id' => $this->positiveIdentifier($metadata['replacement_journal_entry_id'] ?? null),
                    'currency' => $this->currency($metadata['currency'] ?? null),
                    'line_count' => $this->boundedCount($metadata['line_count'] ?? null, 2, 40),
                ];
            }
        }

        if ($eventKey === 'payroll.disbursement.payables_created') {
            $employeeCount = $this->boundedCount($metadata['employee_count'] ?? null, 1, 100000);
            $payableCount = $this->boundedCount($metadata['payable_count'] ?? null, 1, 100000);

            if ($payableCount !== $employeeCount) {
                throw new InvalidArgumentException('Payroll payable audit counts must match the payslip count.');
            }

            return [
                'period_id' => $this->positiveIdentifier($metadata['period_id'] ?? null),
                'journal_entry_id' => $this->positiveIdentifier($metadata['journal_entry_id'] ?? null),
                'employee_count' => $employeeCount,
                'payable_count' => $payableCount,
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'payroll.period.locked') {
            $periodCode = $metadata['period_code'] ?? null;
            if (! is_string($periodCode)
                || preg_match('/^[A-Z0-9._-]{1,40}$/', $periodCode) !== 1) {
                throw new InvalidArgumentException('Invalid payroll period lock audit metadata.');
            }

            return [
                'period_code' => $periodCode,
                'run_count' => $this->boundedCount($metadata['run_count'] ?? null, 1, 100000),
                'employee_count' => $this->boundedCount($metadata['employee_count'] ?? null, 1, 100000),
                'payable_count' => $this->boundedCount($metadata['payable_count'] ?? null, 0, 100000),
            ];
        }

        if ($eventKey === 'financial.transaction.recorded') {
            return [
                'type' => $this->financialTransactionType($metadata['type'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'financial.transaction.reversed') {
            $reversalOfId = $metadata['reversal_of_id'] ?? null;

            if (! is_int($reversalOfId) || $reversalOfId < 1) {
                throw new InvalidArgumentException('Invalid financial reversal reference.');
            }

            return [
                'currency' => $this->currency($metadata['currency'] ?? null),
                'reversal_of_id' => $reversalOfId,
            ];
        }

        if ($eventKey === 'financial.category.created') {
            $type = $metadata['type'] ?? null;

            if (! is_string($type) || ! in_array($type, ['income', 'expense'], true)) {
                throw new InvalidArgumentException('Invalid financial category audit type.');
            }

            return ['type' => $type];
        }

        if ($eventKey === 'financial.cost_center.created') {
            return [
                'branch_scoped' => $this->boolean($metadata['branch_scoped'] ?? null),
            ];
        }

        if ($eventKey === 'financial.account.created') {
            return [
                'type' => $this->financialAccountType($metadata['type'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
                'is_active' => $this->boolean($metadata['is_active'] ?? null),
                'branch_scoped' => $this->boolean($metadata['branch_scoped'] ?? null),
            ];
        }

        if ($eventKey === 'financial.account.updated') {
            return [
                'before' => $this->financialAccountState($metadata['before'] ?? null),
                'after' => $this->financialAccountState($metadata['after'] ?? null),
                'changed_fields' => $this->financialAccountChangedFields($metadata['changed_fields'] ?? null),
            ];
        }

        if (in_array($eventKey, [
            'financial.account.status_changed',
            'financial.category.status_changed',
            'financial.cost_center.status_changed',
            'financial.budget.status_changed',
            'financial.saving_goal.status_changed',
        ], true)) {
            return [
                'before' => $this->boolean($metadata['before'] ?? null),
                'after' => $this->boolean($metadata['after'] ?? null),
            ];
        }

        if ($eventKey === 'financial.saving_goal.created') {
            return [
                'currency' => $this->currency($metadata['currency'] ?? null),
                'has_target_date' => $this->boolean($metadata['has_target_date'] ?? null),
            ];
        }

        if ($eventKey === 'financial.budget.created') {
            return [
                'currency' => $this->currency($metadata['currency'] ?? null),
                'starts_on' => $this->date($metadata['starts_on'] ?? null),
                'ends_on' => $this->date($metadata['ends_on'] ?? null),
                'branch_scoped' => $this->boolean($metadata['branch_scoped'] ?? null),
            ];
        }

        if (in_array($eventKey, [
            'subscription.cancellation_scheduled',
            'subscription.cancellation_resumed',
        ], true)) {
            return [
                'effective_at' => $this->isoTimestamp($metadata['effective_at'] ?? null),
            ];
        }

        if (in_array($eventKey, [
            'subscription.expired',
            'subscription.canceled',
        ], true)) {
            $expectedStatus = $eventKey === 'subscription.canceled' ? 'canceled' : 'expired';

            if (($metadata['from_status'] ?? null) !== 'active'
                || ($metadata['to_status'] ?? null) !== $expectedStatus) {
                throw new InvalidArgumentException('Invalid subscription lifecycle audit metadata.');
            }

            return [
                'from_status' => 'active',
                'to_status' => $expectedStatus,
                'effective_at' => $this->isoTimestamp($metadata['effective_at'] ?? null),
            ];
        }

        if ($eventKey === 'gaming.tariff.created') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
                'billing_unit_minutes' => $this->boundedCount($metadata['billing_unit_minutes'] ?? null, 1, 1440),
                'minimum_units' => $this->boundedCount($metadata['minimum_units'] ?? null, 1, 1000),
            ];
        }

        if ($eventKey === 'gaming.tariff.updated') {
            return [
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 2, 4294967295),
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'gaming.tariff.status_changed') {
            return [
                'is_active' => $this->boolean($metadata['is_active'] ?? null),
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 2, 4294967295),
            ];
        }

        if ($eventKey === 'gaming.station.updated') {
            return [
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 2, 4294967295),
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'capacity' => $this->boundedCount($metadata['capacity'] ?? null, 1, 50),
            ];
        }

        if ($eventKey === 'gaming.station.status_changed') {
            $allowedStatuses = ['available', 'needs_review', 'out_of_service'];
            $before = $metadata['before'] ?? null;
            $after = $metadata['after'] ?? null;

            if (! is_string($before)
                || ! in_array($before, $allowedStatuses, true)
                || ! is_string($after)
                || ! in_array($after, $allowedStatuses, true)
                || $before === $after
                || ($metadata['has_reason'] ?? null) !== true) {
                throw new InvalidArgumentException('Invalid gaming station status audit metadata.');
            }

            return [
                'before' => $before,
                'after' => $after,
                'has_reason' => true,
            ];
        }

        if ($eventKey === 'gaming.station.created') {
            return [
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'capacity' => $this->boundedCount($metadata['capacity'] ?? null, 1, 50),
            ];
        }

        if ($eventKey === 'gaming.reservation.created') {
            return [
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'party_size' => $this->boundedCount($metadata['party_size'] ?? null, 1, 50),
                'starts_at' => $this->isoTimestamp($metadata['starts_at'] ?? null),
                'duration_minutes' => $this->boundedCount($metadata['duration_minutes'] ?? null, 1, 1440),
            ];
        }

        if ($eventKey === 'gaming.reservation.confirmed') {
            return ['station_id' => $this->positiveIdentifier($metadata['station_id'] ?? null)];
        }

        if ($eventKey === 'gaming.reservation.status_changed') {
            $from = $metadata['from'] ?? null;
            $to = $metadata['to'] ?? null;
            $allowedTransitions = [
                'pending' => ['cancelled'],
                'confirmed' => ['arrived', 'cancelled', 'no_show'],
                'arrived' => ['cancelled'],
            ];

            if (! is_string($from)
                || ! isset($allowedTransitions[$from])
                || ! is_string($to)
                || ! in_array($to, $allowedTransitions[$from], true)) {
                throw new InvalidArgumentException('Invalid gaming reservation status audit metadata.');
            }

            $stationId = $metadata['station_id'] ?? null;

            return [
                'from' => $from,
                'to' => $to,
                'station_id' => $stationId === null ? null : $this->positiveIdentifier($stationId),
            ];
        }

        if ($eventKey === 'gaming.waitlist.created') {
            return [
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'party_size' => $this->boundedCount($metadata['party_size'] ?? null, 1, 50),
            ];
        }

        if ($eventKey === 'gaming.waitlist.status_changed') {
            $from = $metadata['from'] ?? null;
            $to = $metadata['to'] ?? null;
            $allowedTransitions = [
                'waiting' => ['ready', 'cancelled'],
                'ready' => ['assigned', 'cancelled'],
            ];

            if (! is_string($from)
                || ! isset($allowedTransitions[$from])
                || ! is_string($to)
                || ! in_array($to, $allowedTransitions[$from], true)) {
                throw new InvalidArgumentException('Invalid gaming waitlist status audit metadata.');
            }

            $stationId = $metadata['station_id'] ?? null;

            return [
                'from' => $from,
                'to' => $to,
                'station_id' => $stationId === null ? null : $this->positiveIdentifier($stationId),
            ];
        }

        if ($eventKey === 'gaming.session.started') {
            $stationId = $metadata['station_id'] ?? null;
            $deviceType = $metadata['device_type'] ?? null;

            if (! is_int($stationId)
                || $stationId < 1
                || ! is_string($deviceType)
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1) {
                throw new InvalidArgumentException('Invalid gaming session start audit metadata.');
            }

            return ['station_id' => $stationId, 'device_type' => $deviceType];
        }

        if ($eventKey === 'gaming.session.bill_paid') {
            $amount = $metadata['amount'] ?? null;
            $status = $metadata['status'] ?? null;

            if (! is_string($amount)
                || preg_match('/^(?:0|[1-9][0-9]{0,11})\\.[0-9]{4}$/', $amount) !== 1
                || Decimal::compare($amount, '0') <= 0
                || ! is_string($status)
                || ! in_array($status, ['partial', 'settled'], true)) {
                throw new InvalidArgumentException('Invalid gaming bill payment audit metadata.');
            }

            return [
                'session_id' => $this->positiveIdentifier($metadata['session_id'] ?? null),
                'ledger_entry_id' => $this->positiveIdentifier($metadata['ledger_entry_id'] ?? null),
                'amount' => $amount,
                'currency' => $this->currency($metadata['currency'] ?? null),
                'status' => $status,
            ];
        }

        if ($eventKey === 'gaming.session.service_added') {
            $quantity = $metadata['quantity'] ?? null;
            $totalAmount = $metadata['total_amount'] ?? null;

            if (! is_string($quantity)
                || preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,4})?$/', $quantity) !== 1
                || ! is_string($totalAmount)
                || preg_match('/^(?:0|[1-9][0-9]{0,11})\\.[0-9]{4}$/', $totalAmount) !== 1) {
                throw new InvalidArgumentException('Invalid gaming session service audit amounts.');
            }

            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'service_line_id' => $this->positiveIdentifier($metadata['service_line_id'] ?? null),
                'service_id' => $this->positiveIdentifier($metadata['service_id'] ?? null),
                'quantity' => $quantity,
                'total_amount' => $totalAmount,
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'gaming.session.ended') {
            $duration = $metadata['duration_seconds'] ?? null;

            if (! is_int($duration) || $duration < 0 || $duration > 31536000) {
                throw new InvalidArgumentException('Invalid gaming session duration audit metadata.');
            }

            return ['duration_seconds' => $duration];
        }

        if ($eventKey === 'gaming.session.result_recorded') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'session_id' => $this->positiveIdentifier($metadata['session_id'] ?? null),
            ];
        }

        if ($eventKey === 'gaming.session.result_corrected') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'session_id' => $this->positiveIdentifier($metadata['session_id'] ?? null),
                'revision' => $this->positiveIdentifier($metadata['revision'] ?? null),
            ];
        }

        if ($eventKey === 'restaurant.menu_category.created') {
            $sortOrder = $metadata['sort_order'] ?? null;

            if (! is_int($sortOrder) || $sortOrder < 0 || $sortOrder > 65535) {
                throw new InvalidArgumentException('Invalid restaurant category sort order.');
            }

            return ['sort_order' => $sortOrder];
        }

        if ($eventKey === 'restaurant.menu_item.created') {
            return [
                'currency' => $this->currency($metadata['currency'] ?? null),
                'is_available' => $this->boolean($metadata['is_available'] ?? null),
            ];
        }

        if ($eventKey === 'restaurant.dining_area.created') {
            return [];
        }

        if ($eventKey === 'restaurant.dining_table.created') {
            $capacity = $metadata['capacity'] ?? null;

            if (! is_int($capacity) || $capacity < 1 || $capacity > 100) {
                throw new InvalidArgumentException('Invalid restaurant table capacity.');
            }

            return ['capacity' => $capacity];
        }

        if ($eventKey === 'restaurant.modifier_group.created') {
            $minimum = $metadata['min_selections'] ?? null;
            $maximum = $metadata['max_selections'] ?? null;

            if (! is_int($minimum) || ! is_int($maximum)
                || $minimum < 0 || $maximum < 1 || $minimum > $maximum || $maximum > 20) {
                throw new InvalidArgumentException('Invalid restaurant modifier group audit metadata.');
            }

            return [
                'min_selections' => $minimum,
                'max_selections' => $maximum,
            ];
        }

        if ($eventKey === 'restaurant.modifier.created') {
            return ['currency' => $this->currency($metadata['currency'] ?? null)];
        }

        if ($eventKey === 'restaurant.menu_item.modifier_group_attached') {
            $groupId = $metadata['modifier_group_id'] ?? null;

            if (! is_int($groupId) || $groupId < 1) {
                throw new InvalidArgumentException('Invalid restaurant modifier group reference.');
            }

            return ['modifier_group_id' => $groupId];
        }

        if ($eventKey === 'restaurant.order.created') {
            $channel = $metadata['channel'] ?? null;
            $lineCount = $metadata['line_count'] ?? null;

            if (! is_string($channel) || ! in_array($channel, ['dine_in', 'takeaway', 'delivery'], true)
                || ! is_int($lineCount) || $lineCount < 1 || $lineCount > 100) {
                throw new InvalidArgumentException('Invalid restaurant order audit metadata.');
            }

            return [
                'channel' => $channel,
                'currency' => $this->currency($metadata['currency'] ?? null),
                'line_count' => $lineCount,
            ];
        }

        if ($eventKey === 'restaurant.order.status_changed') {
            $before = $metadata['before'] ?? null;
            $after = $metadata['after'] ?? null;
            $revision = $metadata['revision'] ?? null;

            if (! is_string($before) || ! in_array($before, ['submitted', 'confirmed', 'preparing', 'ready'], true)
                || ! is_string($after) || ! in_array($after, ['confirmed', 'preparing', 'ready', 'completed', 'cancelled'], true)
                || ! is_int($revision) || $revision < 2) {
                throw new InvalidArgumentException('Invalid restaurant order status audit metadata.');
            }

            return [
                'before' => $before,
                'after' => $after,
                'revision' => $revision,
                'has_reason' => $this->boolean($metadata['has_reason'] ?? null),
            ];
        }

        if ($eventKey === 'subscription.plan_changed') {
            $changeType = $metadata['change_type'] ?? null;
            $existingCount = $metadata['existing_business_workspaces'] ?? null;
            $overQuotaCount = $metadata['over_quota_business_workspaces'] ?? null;

            if (! is_string($changeType) || ! in_array($changeType, ['upgrade', 'downgrade'], true)
                || ! is_int($existingCount) || $existingCount < 0
                || ! is_int($overQuotaCount) || $overQuotaCount < 0 || $overQuotaCount > $existingCount) {
                throw new InvalidArgumentException('Invalid subscription audit metadata.');
            }

            return [
                'from_plan' => $this->planCode($metadata['from_plan'] ?? null),
                'to_plan' => $this->planCode($metadata['to_plan'] ?? null),
                'change_type' => $changeType,
                'existing_business_workspaces' => $existingCount,
                'over_quota_business_workspaces' => $overQuotaCount,
            ];
        }

        if ($eventKey === 'gaming.service.created') {
            $branchId = $metadata['branch_id'] ?? null;
            $category = $metadata['category'] ?? null;

            if (! is_int($branchId) || $branchId < 1
                || ! is_string($category)
                || ! in_array($category, ['food', 'drink', 'accessory', 'rental', 'other'], true)) {
                throw new InvalidArgumentException('Invalid gaming service audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'category' => $category,
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'gaming.service.created') {
            $branchId = $metadata['branch_id'] ?? null;
            $category = $metadata['category'] ?? null;

            if (! is_int($branchId) || $branchId < 1
                || ! is_string($category)
                || ! in_array($category, ['food', 'drink', 'accessory', 'rental', 'other'], true)) {
                throw new InvalidArgumentException('Invalid gaming service audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'category' => $category,
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'gaming.time_package.created') {
            $branchId = $metadata['branch_id'] ?? null;
            $tariffId = $metadata['tariff_id'] ?? null;
            $includedMinutes = $metadata['included_minutes'] ?? null;

            if (! is_int($branchId) || $branchId < 1
                || ! is_int($tariffId) || $tariffId < 1
                || ! is_int($includedMinutes) || $includedMinutes < 1) {
                throw new InvalidArgumentException('Invalid gaming time package audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'tariff_id' => $tariffId,
                'included_minutes' => $includedMinutes,
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'projects.contract.revision.approved') {
            $changeSummary = $metadata['change_summary'] ?? null;
            $supersededIds = $metadata['superseded_revision_ids'] ?? null;
            if (($changeSummary !== null
                    && (! is_string($changeSummary) || mb_strlen(trim($changeSummary)) > 500))
                || ! is_array($supersededIds)
                || count($supersededIds) > 1000) {
                throw new InvalidArgumentException('Invalid approved contract revision audit metadata.');
            }

            $normalizedSupersededIds = [];
            foreach ($supersededIds as $supersededId) {
                $normalizedSupersededIds[] = $this->positiveIdentifier($supersededId);
            }
            if (count(array_unique($normalizedSupersededIds)) !== count($normalizedSupersededIds)) {
                throw new InvalidArgumentException('Duplicate superseded contract revision audit identifiers.');
            }

            return [
                'revision_number' => $this->boundedCount($metadata['revision_number'] ?? null, 1, 1000000),
                'change_summary' => $changeSummary === null || trim($changeSummary) === ''
                    ? null
                    : trim($changeSummary),
                'superseded_revision_ids' => $normalizedSupersededIds,
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.contract.revision.superseded') {
            return [
                'superseded_by_revision_id' => $this->positiveIdentifier($metadata['superseded_by_revision_id'] ?? null),
                'revision_number' => $this->boundedCount($metadata['revision_number'] ?? null, 1, 1000000),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.progress.submitted') {
            $reportNumber = $metadata['report_number'] ?? null;
            $correctionOfId = $metadata['correction_of_id'] ?? null;
            if (! is_string($reportNumber)
                || trim($reportNumber) === ''
                || strlen($reportNumber) > 80
                || ($correctionOfId !== null && (! is_int($correctionOfId) || $correctionOfId < 1))) {
                throw new InvalidArgumentException('Invalid submitted progress report audit metadata.');
            }

            return [
                'report_number' => trim($reportNumber),
                'correction_of_id' => $correctionOfId,
                'item_count' => $this->boundedCount($metadata['item_count'] ?? null, 1, 200),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.wbs.revision.created') {
            $basedOnRevisionId = $metadata['based_on_revision_id'] ?? null;

            return [
                'revision_number' => $this->boundedCount($metadata['revision_number'] ?? null, 1, 1000000),
                'based_on_revision_id' => $basedOnRevisionId === null
                    ? null
                    : $this->positiveIdentifier($basedOnRevisionId),
                'cloned_stage_count' => $this->boundedCount($metadata['cloned_stage_count'] ?? null, 0, 1000),
                'has_reason' => $this->boolean($metadata['has_reason'] ?? null),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.wbs.revision.approved') {
            $totalWeight = $metadata['total_weight_percent'] ?? null;
            if (! is_string($totalWeight)
                || preg_match('/^(?:0|[1-9][0-9]{0,2})\\.[0-9]{4}$/', $totalWeight) !== 1
                || Decimal::compare($totalWeight, '0') < 0
                || Decimal::compare($totalWeight, '100.0000') > 0) {
                throw new InvalidArgumentException('Invalid WBS total weight audit metadata.');
            }
            $basedOnRevisionId = $metadata['based_on_revision_id'] ?? null;

            return [
                'revision_number' => $this->boundedCount($metadata['revision_number'] ?? null, 1, 1000000),
                'based_on_revision_id' => $basedOnRevisionId === null
                    ? null
                    : $this->positiveIdentifier($basedOnRevisionId),
                'leaf_count' => $this->boundedCount($metadata['leaf_count'] ?? null, 1, 1000),
                'total_weight_percent' => $totalWeight,
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.stage.created') {
            $parentId = $metadata['parent_stage_id'] ?? null;

            return [
                'wbs_revision_id' => $this->positiveIdentifier($metadata['wbs_revision_id'] ?? null),
                'parent_stage_id' => $parentId === null ? null : $this->positiveIdentifier($parentId),
                'weight_percent' => $this->auditPercent($metadata['weight_percent'] ?? null, 100),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.stage.approved') {
            return [
                'revision_id' => $this->positiveIdentifier($metadata['revision_id'] ?? null),
                'weight_percent' => $this->auditPercent($metadata['weight_percent'] ?? null, 100),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.stage.updated') {
            return [
                'revision_id' => $this->positiveIdentifier($metadata['revision_id'] ?? null),
                'before' => $this->wbsStageState($metadata['before'] ?? null),
                'after' => $this->wbsStageState($metadata['after'] ?? null),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.contract.revision.cancelled') {
            $changeSummary = $metadata['change_summary'] ?? null;
            if ($changeSummary !== null
                && (! is_string($changeSummary) || mb_strlen(trim($changeSummary)) > 500)) {
                throw new InvalidArgumentException('Invalid cancelled contract revision summary metadata.');
            }

            return [
                'contract_id' => $this->positiveIdentifier($metadata['contract_id'] ?? null),
                'revision_number' => $this->boundedCount($metadata['revision_number'] ?? null, 1, 1000000),
                'change_summary' => $changeSummary === null || trim($changeSummary) === ''
                    ? null
                    : trim($changeSummary),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.wbs.revision.cancelled') {
            $changeReason = $metadata['change_reason'] ?? null;
            if (! is_string($changeReason)
                || mb_strlen(trim($changeReason)) < 5
                || mb_strlen(trim($changeReason)) > 2000) {
                throw new InvalidArgumentException('Invalid cancelled WBS revision reason metadata.');
            }

            return [
                'project_id' => $this->positiveIdentifier($metadata['project_id'] ?? null),
                'revision_number' => $this->boundedCount($metadata['revision_number'] ?? null, 1, 1000000),
                'change_reason' => trim($changeReason),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.progress.rejected') {
            $reportNumber = $metadata['report_number'] ?? null;
            $rejectionReason = $metadata['rejection_reason'] ?? null;
            if (! is_string($reportNumber)
                || trim($reportNumber) === ''
                || strlen($reportNumber) > 80
                || ! is_string($rejectionReason)
                || mb_strlen(trim($rejectionReason)) < 5
                || mb_strlen(trim($rejectionReason)) > 1000) {
                throw new InvalidArgumentException('Invalid rejected progress report audit metadata.');
            }

            return [
                'report_number' => trim($reportNumber),
                'rejection_reason' => trim($rejectionReason),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.valuation.draft_cancelled') {
            $correctionOfId = $metadata['correction_of_id'] ?? null;
            $valuationNumber = $metadata['valuation_number'] ?? null;
            if (($correctionOfId !== null && (! is_int($correctionOfId) || $correctionOfId < 1))
                || ! is_string($valuationNumber)
                || trim($valuationNumber) === ''
                || strlen($valuationNumber) > 80) {
                throw new InvalidArgumentException('Invalid cancelled valuation audit metadata.');
            }

            return [
                'correction_of_id' => $correctionOfId,
                'valuation_number' => trim($valuationNumber),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.contract.guarantee.issued') {
            $amount = $metadata['amount'] ?? null;
            $guaranteeType = $metadata['guarantee_type'] ?? null;

            if (! is_string($amount)
                || preg_match('/^(?:0|[1-9][0-9]{0,11})\\.[0-9]{4}$/', $amount) !== 1
                || Decimal::compare($amount, '0') <= 0
                || ! is_string($guaranteeType)
                || ! in_array($guaranteeType, ['advance', 'performance', 'retention', 'other'], true)) {
                throw new InvalidArgumentException('Invalid contract guarantee issuance audit metadata.');
            }

            $milestoneId = $metadata['contract_milestone_id'] ?? null;

            return [
                'contract_id' => $this->positiveIdentifier($metadata['contract_id'] ?? null),
                'contract_revision_id' => $this->positiveIdentifier($metadata['contract_revision_id'] ?? null),
                'contract_milestone_id' => $milestoneId === null ? null : $this->positiveIdentifier($milestoneId),
                'guarantee_type' => $guaranteeType,
                'amount' => $amount,
                'currency' => $this->currency($metadata['currency'] ?? null),
                'expires_on' => $this->date($metadata['expires_on'] ?? null),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.contract.guarantee.released') {
            $amount = $metadata['amount'] ?? null;

            if (! is_string($amount)
                || preg_match('/^(?:0|[1-9][0-9]{0,11})\\.[0-9]{4}$/', $amount) !== 1
                || Decimal::compare($amount, '0') <= 0) {
                throw new InvalidArgumentException('Invalid contract guarantee release audit amount.');
            }

            return [
                'contract_id' => $this->positiveIdentifier($metadata['contract_id'] ?? null),
                'amount' => $amount,
                'currency' => $this->currency($metadata['currency'] ?? null),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'manufacturing.work_center.created') {
            return [
                'branch_scoped' => $this->boolean($metadata['branch_scoped'] ?? null),
                'minutes_per_shift' => $this->boundedCount($metadata['minutes_per_shift'] ?? null, 1, 1440),
                'shifts_per_day' => $this->boundedCount($metadata['shifts_per_day'] ?? null, 1, 4),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'manufacturing.work_center.weekly_calendar_updated') {
            return [
                'working_days' => $this->boundedCount($metadata['working_days'] ?? null, 0, 7),
                'previous' => $this->workCenterWeeklyCalendarSnapshot($metadata['previous'] ?? null),
                'current' => $this->workCenterWeeklyCalendarSnapshot($metadata['current'] ?? null),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'manufacturing.work_center.date_override_set') {
            return [
                'calendar_date' => $this->date($metadata['calendar_date'] ?? null),
                'previous' => $this->workCenterDateOverrideSnapshot($metadata['previous'] ?? null, true),
                'current' => $this->workCenterDateOverrideSnapshot($metadata['current'] ?? null, false),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'manufacturing.work_center.date_override_cleared') {
            return [
                'calendar_date' => $this->date($metadata['calendar_date'] ?? null),
                'previous' => $this->workCenterDateOverrideSnapshot($metadata['previous'] ?? null, false),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'manufacturing.production_order.schedule_planned') {
            $startOn = $this->date($metadata['start_on'] ?? null);
            $finishOn = $this->date($metadata['finish_on'] ?? null);
            if ($finishOn < $startOn) {
                throw new InvalidArgumentException('Invalid manufacturing schedule date range audit metadata.');
            }

            return [
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 1, 1000000),
                'start_on' => $startOn,
                'finish_on' => $finishOn,
                'allocation_count' => $this->boundedCount($metadata['allocation_count'] ?? null, 1, 1000000),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'manufacturing.production_order.schedule_cleared') {
            $centerIds = $metadata['released_center_ids'] ?? null;
            if (! is_array($centerIds) || count($centerIds) < 1 || count($centerIds) > 500) {
                throw new InvalidArgumentException('Invalid released work-center audit identifiers.');
            }
            $normalizedCenterIds = [];
            foreach ($centerIds as $centerId) {
                $normalizedCenterIds[] = $this->positiveIdentifier($centerId);
            }
            if (count(array_unique($normalizedCenterIds)) !== count($normalizedCenterIds)) {
                throw new InvalidArgumentException('Duplicate released work-center audit identifiers.');
            }

            return [
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 1, 1000000),
                'released_center_ids' => $normalizedCenterIds,
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        if ($eventKey === 'projects.valuation.retention_released') {
            $amount = $metadata['retention_amount'] ?? null;
            $valuationNumber = $metadata['valuation_number'] ?? null;
            $releaseNote = $metadata['release_note'] ?? null;

            if (! is_string($amount)
                || preg_match('/^(?:0|[1-9][0-9]{0,11})\\.[0-9]{4}$/', $amount) !== 1
                || Decimal::compare($amount, '0') <= 0
                || ! is_string($valuationNumber)
                || trim($valuationNumber) === ''
                || strlen($valuationNumber) > 80
                || ! is_string($releaseNote)
                || mb_strlen(trim($releaseNote)) < 5
                || mb_strlen(trim($releaseNote)) > 500) {
                throw new InvalidArgumentException('Invalid project valuation retention release audit metadata.');
            }

            return [
                'valuation_number' => trim($valuationNumber),
                'retention_amount' => $amount,
                'currency' => $this->currency($metadata['currency'] ?? null),
                'release_note' => trim($releaseNote),
                'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
            ];
        }

        $normalized = [
            'role' => $this->workspaceMembershipRole($metadata['role'] ?? null, $tenant, $workspace),
        ];

        if (array_key_exists('email', $metadata)) {
            $normalized['email'] = $this->maskEmail($metadata['email']);
        }

        if ($eventKey === 'workspace.invitation.created') {
            $expiresAt = $metadata['expires_at'] ?? null;

            if (! is_string($expiresAt) || strlen($expiresAt) > 40) {
                throw new InvalidArgumentException('Invalid invitation expiry metadata.');
            }

            $normalized['expires_at'] = $expiresAt;
        }

        return $normalized;
    }

    private function assertBranchMembershipAuditReferences(
        string $eventKey,
        array $metadata,
        Tenant $tenant,
        Workspace $workspace,
    ): void {
        if (in_array($eventKey, [
            'workspace.branch.member.transferred_out',
            'workspace.branch.member.transferred_in',
        ], true)) {
            $sourceId = $this->positiveIdentifier($metadata['source_branch_id'] ?? null);
            $destinationId = $this->positiveIdentifier($metadata['destination_branch_id'] ?? null);

            $source = DB::table('branches')
                ->where('id', $sourceId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['organization_id']);

            $destination = DB::table('branches')
                ->where('id', $destinationId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['organization_id']);

            if (! $source || ! $destination
                || (int) $source->organization_id !== (int) $destination->organization_id) {
                throw new AuthorizationException(
                    'Branch membership audit references must belong to the same organization.'
                );
            }

            return;
        }

        $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);

        if (! DB::table('branches')
            ->where('id', $branchId)
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->exists()) {
            throw new AuthorizationException(
                'The branch membership audit reference does not belong to this workspace.'
            );
        }
    }

    private function auditPercent(mixed $value, int $maximum): string
    {
        if (! is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,2})\\.[0-9]{4}$/', $value) !== 1
            || Decimal::compare($value, '0') < 0
            || Decimal::compare($value, (string) $maximum.'.0000') > 0) {
            throw new InvalidArgumentException('Invalid project stage audit percentage.');
        }

        return $value;
    }

    /**
     * @return array<string, int|string|null>
     */
    private function wbsStageState(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('Invalid WBS stage audit snapshot.');
        }

        $parentId = $value['parent_stage_id'] ?? null;
        $code = $value['code'] ?? null;
        $title = $value['title'] ?? null;
        $weight = $value['weight_percent'] ?? null;
        $sortOrder = $value['sort_order'] ?? null;

        if (($parentId !== null && (! is_int($parentId) || $parentId < 1))
            || ! is_string($code) || trim($code) === '' || strlen($code) > 64
            || ! is_string($title) || trim($title) === '' || mb_strlen($title) > 180
            || ! is_string($weight)
            || preg_match('/^(?:0|[1-9][0-9]{0,2})\\.[0-9]{4}$/', $weight) !== 1
            || Decimal::compare($weight, '0') < 0
            || Decimal::compare($weight, '100.0000') > 0
            || ! is_int($sortOrder) || $sortOrder < 0) {
            throw new InvalidArgumentException('Invalid WBS stage audit snapshot.');
        }

        $normalized = [
            'parent_stage_id' => $parentId,
            'code' => trim($code),
            'title' => trim($title),
            'weight_percent' => $weight,
            'sort_order' => $sortOrder,
        ];

        foreach (['planned_start_on', 'planned_finish_on'] as $dateField) {
            $date = $value[$dateField] ?? null;
            $normalized[$dateField] = $date === null ? null : $this->date($date);
        }

        if (array_key_exists('budget_amount', $value)) {
            $budget = $value['budget_amount'];
            if (! is_string($budget)
                || preg_match('/^(?:0|[1-9][0-9]{0,15})\\.[0-9]{4}$/', $budget) !== 1) {
                throw new InvalidArgumentException('Invalid WBS stage budget audit metadata.');
            }
            $normalized['budget_amount'] = $budget;
        }

        return $normalized;
    }

    private function boundedCount(mixed $value, int $minimum, int $maximum): int
    {
        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException('Invalid audit count metadata.');
        }

        return $value;
    }

    /**
     * @return list<array{weekday: int, is_working_day: bool, capacity_minutes: int}>
     */
    private function workCenterWeeklyCalendarSnapshot(mixed $value): array
    {
        if (! is_array($value) || count($value) !== 7) {
            throw new InvalidArgumentException('Invalid work-center weekly calendar audit snapshot.');
        }

        $normalized = [];
        $seenWeekdays = [];
        foreach ($value as $day) {
            if (! is_array($day)) {
                throw new InvalidArgumentException('Invalid work-center weekly calendar day snapshot.');
            }

            $weekday = $this->boundedCount($day['weekday'] ?? null, 1, 7);
            $isWorking = $this->boolean($day['is_working_day'] ?? null);
            $capacity = $this->boundedCount($day['capacity_minutes'] ?? null, 0, 5760);
            if (isset($seenWeekdays[$weekday])
                || ($isWorking && $capacity < 1)
                || (! $isWorking && $capacity !== 0)) {
                throw new InvalidArgumentException('Inconsistent work-center weekly calendar audit day.');
            }

            $seenWeekdays[$weekday] = true;
            $normalized[] = [
                'weekday' => $weekday,
                'is_working_day' => $isWorking,
                'capacity_minutes' => $capacity,
            ];
        }

        if (count($seenWeekdays) !== 7) {
            throw new InvalidArgumentException('Incomplete work-center weekly calendar audit snapshot.');
        }

        usort($normalized, static fn (array $left, array $right): int => $left['weekday'] <=> $right['weekday']);

        return $normalized;
    }

    /**
     * @return array{is_working_day: bool, capacity_minutes: int, note: ?string}|null
     */
    private function workCenterDateOverrideSnapshot(mixed $value, bool $nullable): ?array
    {
        if ($value === null && $nullable) {
            return null;
        }
        if (! is_array($value)) {
            throw new InvalidArgumentException('Invalid work-center date override audit snapshot.');
        }

        $isWorking = $this->boolean($value['is_working_day'] ?? null);
        $capacity = $this->boundedCount($value['capacity_minutes'] ?? null, 0, 5760);
        $note = $value['note'] ?? null;
        if (($isWorking && $capacity < 1)
            || (! $isWorking && $capacity !== 0)
            || ($note !== null && (! is_string($note) || mb_strlen($note) > 500))) {
            throw new InvalidArgumentException('Inconsistent work-center date override audit metadata.');
        }

        return [
            'is_working_day' => $isWorking,
            'capacity_minutes' => $capacity,
            'note' => $note === null ? null : trim($note),
        ];
    }

    private function positiveIdentifier(mixed $value): int
    {
        if (! is_int($value) || $value < 1) {
            throw new InvalidArgumentException('Invalid audit identifier.');
        }

        return $value;
    }

    private function branchMembershipRole(mixed $role): string
    {
        if (! is_string($role)
            || ! in_array($role, [
                'organization_manager',
                'branch_manager',
                'supervisor',
                'employee',
                'viewer',
            ], true)) {
            throw new InvalidArgumentException('Invalid branch membership audit role.');
        }

        return $role;
    }

    /**
     * @return array{role: string, status: string, is_default: bool}
     */
    private function branchMembershipState(mixed $state): array
    {
        if (! is_array($state)) {
            throw new InvalidArgumentException('Invalid branch membership audit state.');
        }

        return [
            'role' => $this->branchMembershipRole($state['role'] ?? null),
            'status' => $this->status($state['status'] ?? null),
            'is_default' => $this->boolean($state['is_default'] ?? null),
        ];
    }

    /**
     * @return array{role: string, status: string}
     */
    private function accessState(mixed $state, Tenant $tenant, Workspace $workspace): array
    {
        if (! is_array($state)) {
            throw new InvalidArgumentException('Invalid access state metadata.');
        }

        return [
            'role' => $this->workspaceMembershipRole($state['role'] ?? null, $tenant, $workspace),
            'status' => $this->status($state['status'] ?? null),
        ];
    }

    /**
     * @return array{status: string, is_main: bool}
     */
    private function branchState(mixed $state): array
    {
        if (! is_array($state)) {
            throw new InvalidArgumentException('Invalid branch state metadata.');
        }

        return [
            'status' => $this->status($state['status'] ?? null),
            'is_main' => $this->branchFlag($state['is_main'] ?? null),
        ];
    }

    /**
     * @return list<string>
     */
    private function branchChangedFields(mixed $fields): array
    {
        $allowed = [
            'name',
            'code',
            'phone',
            'email',
            'country_code',
            'province',
            'city',
            'address',
            'postal_code',
            'status',
            'is_main',
        ];

        if (! is_array($fields) || count($fields) > count($allowed)) {
            throw new InvalidArgumentException('Invalid branch changed-fields metadata.');
        }

        foreach ($fields as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                throw new InvalidArgumentException('Invalid branch changed-fields metadata.');
            }
        }

        return array_values(array_unique($fields));
    }

    /**
     * @return list<string>
     */
    /**
     * @return list<string>
     */
    private function workspaceChangedFields(mixed $fields): array
    {
        $allowed = ['name', 'slug'];

        if (! is_array($fields) || count($fields) > count($allowed)) {
            throw new InvalidArgumentException('Invalid workspace changed-fields metadata.');
        }

        foreach ($fields as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                throw new InvalidArgumentException('Invalid workspace changed-fields metadata.');
            }
        }

        return array_values(array_unique($fields));
    }

    private function organizationChangedFields(mixed $fields): array
    {
        $allowed = [
            'name',
            'legal_name',
            'business_type',
            'registration_number',
            'tax_id',
            'email',
            'phone',
            'website',
            'country_code',
            'province',
            'city',
            'address',
            'postal_code',
            'timezone',
            'currency',
            'status',
        ];

        if (! is_array($fields) || count($fields) > count($allowed)) {
            throw new InvalidArgumentException('Invalid organization changed-fields metadata.');
        }

        foreach ($fields as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                throw new InvalidArgumentException('Invalid organization changed-fields metadata.');
            }
        }

        return array_values(array_unique($fields));
    }

    private function branchFlag(mixed $value): bool
    {
        if (! is_bool($value)) {
            throw new InvalidArgumentException('Invalid branch main-state metadata.');
        }

        return $value;
    }

    /**
     * @return array{type: string, currency: string, is_active: bool, branch_scoped: bool}
     */
    private function financialAccountState(mixed $state): array
    {
        if (! is_array($state)) {
            throw new InvalidArgumentException('Invalid financial account audit state.');
        }

        return [
            'type' => $this->financialAccountType($state['type'] ?? null),
            'currency' => $this->currency($state['currency'] ?? null),
            'is_active' => $this->boolean($state['is_active'] ?? null),
            'branch_scoped' => $this->boolean($state['branch_scoped'] ?? null),
        ];
    }

    /**
     * @return list<string>
     */
    private function financialAccountChangedFields(mixed $fields): array
    {
        $allowed = [
            'name',
            'type',
            'currency',
            'branch_id',
            'institution_name',
            'reference_hint',
        ];

        if (! is_array($fields) || count($fields) > count($allowed)) {
            throw new InvalidArgumentException('Invalid financial account changed-fields metadata.');
        }

        foreach ($fields as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                throw new InvalidArgumentException('Invalid financial account changed-fields metadata.');
            }
        }

        return array_values(array_unique($fields));
    }

    private function financialAccountType(mixed $type): string
    {
        if (! is_string($type) || ! in_array($type, ['cash', 'bank', 'wallet', 'other'], true)) {
            throw new InvalidArgumentException('Invalid financial account audit type.');
        }

        return $type;
    }

    private function boolean(mixed $value): bool
    {
        if (! is_bool($value)) {
            throw new InvalidArgumentException('Invalid boolean audit metadata.');
        }

        return $value;
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $value) !== 1) {
            throw new InvalidArgumentException('Invalid date audit metadata.');
        }

        return $value;
    }

    private function isoTimestamp(mixed $value): string
    {
        if (! is_string($value)
            || strlen($value) > 40
            || preg_match('/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}(?:\\.\\d+)?(?:Z|[+-]\\d{2}:?\\d{2})$/', $value) !== 1) {
            throw new InvalidArgumentException('Invalid subscription lifecycle timestamp.');
        }

        return $value;
    }

    private function planCode(mixed $code): string
    {
        if (! is_string($code) || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $code) !== 1) {
            throw new InvalidArgumentException('Invalid subscription plan audit code.');
        }

        return $code;
    }

    private function gamingDeviceType(mixed $deviceType): string
    {
        if (! is_string($deviceType)
            || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1) {
            throw new InvalidArgumentException('Invalid gaming device type audit metadata.');
        }

        return $deviceType;
    }

    private function financialTransactionType(mixed $type): string
    {
        if (! is_string($type) || ! in_array($type, ['income', 'expense', 'transfer'], true)) {
            throw new InvalidArgumentException('Invalid financial transaction audit type.');
        }

        return $type;
    }

    private function currency(mixed $currency): string
    {
        if (! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Invalid financial transaction audit currency.');
        }

        return $currency;
    }

    private function payrollRuleVersion(mixed $version): string
    {
        if (! is_string($version) || preg_match('/^[A-Za-z0-9._-]{1,40}$/', $version) !== 1) {
            throw new InvalidArgumentException('Invalid payroll rule version audit metadata.');
        }

        return $version;
    }

    private function workspaceMembershipRole(mixed $role, Tenant $tenant, Workspace $workspace): string
    {
        if (! is_string($role) || trim($role) === '' || strlen($role) > 64) {
            throw new InvalidArgumentException('Invalid audit role metadata.');
        }

        if (in_array($role, ['owner', 'admin', 'manager', 'member'], true)) {
            return $role;
        }

        $belongsToWorkspace = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('role_key', $role)
            ->exists();

        if (! $belongsToWorkspace) {
            throw new InvalidArgumentException('Invalid audit role metadata.');
        }

        return $role;
    }

    private function role(mixed $role): string
    {
        if (! is_string($role) || ! in_array($role, ['owner', 'admin', 'manager', 'member'], true)) {
            throw new InvalidArgumentException('Invalid audit role metadata.');
        }

        return $role;
    }

    private function status(mixed $status): string
    {
        if (! is_string($status) || ! in_array($status, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('Invalid audit status metadata.');
        }

        return $status;
    }

    private function maskEmail(mixed $email): string
    {
        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Invalid invitation email metadata.');
        }

        [$localPart, $domain] = explode('@', mb_strtolower(trim($email)), 2);

        return mb_substr($localPart, 0, 1).'***@'.$domain;
    }
}
