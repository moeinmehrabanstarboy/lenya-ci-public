<?php

namespace App\Services\Audit;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\UserActivity\RecordUserActivityEvent;
use App\Support\Operations\Decimal;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;

class RecordAuditEvent
{
    private const SUBJECT_TYPES = [
        'tenant.switched' => 'tenant',
        'tenant.member.status_changed' => 'user',
        'workspace.updated' => 'workspace',
        'workspace.archived' => 'workspace',
        'workspace.restored' => 'workspace',
        'workspace.organization.updated' => 'organization',
        'workspace.brand.updated' => 'workspace_brand',
        'workspace.brand.logo_uploaded' => 'workspace_brand_asset',
        'workspace.role.created' => 'workspace_role',
        'workspace.role.updated' => 'workspace_role',
        'workspace.role.copied' => 'workspace_role',
        'workspace.role.deleted' => 'workspace_role',
        'workspace.permission.created' => 'workspace_permission',
        'workspace.permission.deleted' => 'workspace_permission',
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
        'financial.exchange_rate.recorded' => 'financial_exchange_rate',
        'financial.accounting_period.closed' => 'financial_accounting_period_closure',
        'financial.legacy_fx_snapshot.recorded' => 'financial_legacy_ledger_fx_snapshot',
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
        'financial.cost_center.renamed' => 'cost_center',
        'financial.budget.created' => 'financial_budget',
        'financial.budget.updated' => 'financial_budget',
        'financial.budget.status_changed' => 'financial_budget',
        'financial.saving_goal.created' => 'personal_saving_goal',
        'financial.saving_goal.updated' => 'personal_saving_goal',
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
        'restaurant.order.inventory_reserved' => 'restaurant_order',
        'restaurant.inventory.warehouse_assigned' => 'restaurant_inventory_setting',
        'restaurant.menu.recipe_revision_created' => 'restaurant_menu_item_recipe',
        'restaurant.modifier_group.created' => 'restaurant_modifier_group',
        'restaurant.modifier.created' => 'restaurant_modifier',
        'restaurant.menu_item.modifier_group_attached' => 'restaurant_menu_item',
        'restaurant.menu.entity_updated' => 'restaurant_menu_entity',
        'restaurant.menu.state_changed' => 'restaurant_menu_entity',
        'restaurant.dining_table.updated' => 'restaurant_dining_table',
        'restaurant.dining_table.status_changed' => 'restaurant_dining_table',
        'restaurant.reservation.created' => 'restaurant_reservation',
        'restaurant.reservation.confirmed' => 'restaurant_reservation',
        'restaurant.reservation.status_changed' => 'restaurant_reservation',
        'restaurant.waitlist.created' => 'restaurant_waitlist_entry',
        'restaurant.waitlist.status_changed' => 'restaurant_waitlist_entry',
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
        'manufacturing.production_order.wip_source_reversed' => 'manufacturing_production_order',
        'manufacturing.costing_policy.approved' => 'manufacturing_costing_policy',
        'manufacturing.ledger_account_mapping.created' => 'manufacturing_ledger_account_mapping',
        'projects.project.created' => 'project_accounting_project',
        'projects.contract.created' => 'project_accounting_contract',
        'projects.contract.revision.created' => 'project_accounting_contract_revision',
        'projects.contract.revision.approved' => 'project_accounting_contract_revision',
        'projects.contract.revision.superseded' => 'project_accounting_contract_revision',
        'projects.contract.revision.cancelled' => 'project_accounting_contract_revision',
        'projects.stage.created' => 'project_accounting_stage',
        'projects.stage.updated' => 'project_accounting_stage',
        'projects.stage.assignment_changed' => 'project_accounting_stage',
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
        'tenant.member.status_changed' => ['status_before', 'status_after'],
        'workspace.updated' => ['changed_fields'],
        'workspace.archived' => [],
        'workspace.restored' => [],
        'workspace.organization.updated' => ['changed_fields'],
        'workspace.brand.updated' => ['changed_fields'],
        'workspace.brand.logo_uploaded' => ['variant', 'mime_type', 'size_bytes'],
        'workspace.role.created' => ['name', 'permission_count'],
        'workspace.role.updated' => ['name_before', 'name_after', 'permissions_before', 'permissions_after', 'role_id_before', 'role_id_after', 'role_key_before', 'role_key_after'],
        'workspace.role.copied' => ['source_role_id', 'name', 'permission_count'],
        'workspace.role.deleted' => ['name'],
        'workspace.permission.created' => ['name', 'permission_key'],
        'workspace.permission.deleted' => ['name', 'permission_key'],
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
        'financial.transaction.recorded' => ['type', 'currency', 'base_currency', 'exchange_rate', 'base_amount'],
        'financial.transaction.reversed' => ['currency', 'base_currency', 'exchange_rate', 'base_amount', 'reversal_of_id'],
        'financial.exchange_rate.recorded' => ['base_currency', 'quote_currency', 'rate', 'effective_on', 'revision', 'source', 'has_source_reference'],
        'financial.accounting_period.closed' => ['period_start', 'period_end', 'entry_count', 'line_count', 'currency_count', 'snapshot_hash'],
        'financial.legacy_fx_snapshot.recorded' => ['ledger_entry_id', 'source_rate_id', 'base_currency', 'quote_currency', 'rate', 'base_amount', 'effective_on', 'revision', 'source', 'reason_length'],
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
        'financial.cost_center.renamed' => ['name_before', 'name_after'],
        'financial.budget.created' => ['currency', 'starts_on', 'ends_on', 'branch_scoped'],
        'financial.budget.updated' => ['changed_fields'],
        'financial.budget.status_changed' => ['before', 'after'],
        'financial.saving_goal.created' => ['currency', 'has_target_date'],
        'financial.saving_goal.updated' => ['changed_fields'],
        'financial.saving_goal.status_changed' => ['before', 'after'],
        'subscription.plan_changed' => [
            'from_plan',
            'to_plan',
            'change_type',
            'existing_business_workspaces',
            'target_business_workspace_limit',
            'over_quota_business_workspaces',
            'workspace_capacity_downgrade',
            'retained_business_workspace_ids',
            'read_only_business_workspace_ids',
        ],
        'subscription.cancellation_scheduled' => ['effective_at'],
        'subscription.cancellation_resumed' => ['effective_at'],
        'subscription.expired' => ['from_status', 'to_status', 'effective_at'],
        'subscription.canceled' => ['from_status', 'to_status', 'effective_at'],
        'restaurant.menu_category.created' => ['sort_order'],
        'restaurant.menu_item.created' => ['currency', 'is_available'],
        'restaurant.dining_area.created' => ['branch_id'],
        'restaurant.dining_table.created' => ['branch_id', 'capacity'],
        'restaurant.order.created' => ['branch_id', 'channel', 'currency', 'line_count'],
        'restaurant.order.status_changed' => ['branch_id', 'before', 'after', 'revision', 'has_reason'],
        'restaurant.order.inventory_reserved' => ['branch_id', 'reservation_count', 'product_count'],
        'restaurant.inventory.warehouse_assigned' => ['branch_id', 'warehouse_id', 'revision'],
        'restaurant.menu.recipe_revision_created' => ['branch_id', 'menu_item_id', 'revision', 'ingredient_count', 'is_active'],
        'restaurant.modifier_group.created' => ['min_selections', 'max_selections'],
        'restaurant.modifier.created' => ['currency'],
        'restaurant.menu_item.modifier_group_attached' => ['modifier_group_id'],
        'restaurant.menu.entity_updated' => ['subject_type', 'revision', 'name', 'sort_order', 'category_id', 'description', 'price', 'currency', 'min_selections', 'max_selections', 'group_id', 'price_delta'],
        'restaurant.menu.state_changed' => ['subject_type', 'from', 'to'],
        'restaurant.dining_table.updated' => ['branch_id', 'area_id', 'table_number', 'capacity', 'previous_revision'],
        'restaurant.dining_table.status_changed' => ['branch_id', 'before', 'after', 'reason'],
        'restaurant.reservation.created' => ['branch_id', 'party_size', 'starts_at'],
        'restaurant.reservation.confirmed' => ['branch_id', 'table_id'],
        'restaurant.reservation.status_changed' => ['branch_id', 'from', 'to', 'table_id'],
        'restaurant.waitlist.created' => ['branch_id', 'party_size'],
        'restaurant.waitlist.status_changed' => ['branch_id', 'from', 'to'],
        'gaming.tariff.created' => ['branch_id', 'device_type', 'currency', 'billing_unit_minutes', 'minimum_units'],
        'gaming.tariff.updated' => ['branch_id', 'revision', 'device_type', 'currency'],
        'gaming.tariff.status_changed' => ['branch_id', 'is_active', 'revision'],
        'gaming.service.created' => ['branch_id', 'category', 'currency'],
        'gaming.time_package.created' => ['branch_id', 'tariff_id', 'included_minutes', 'currency'],
        'gaming.station.created' => ['branch_id', 'device_type', 'capacity'],
        'gaming.station.updated' => ['branch_id', 'revision', 'device_type', 'capacity'],
        'gaming.station.status_changed' => ['branch_id', 'before', 'after', 'has_reason'],
        'gaming.session.started' => ['branch_id', 'station_id', 'device_type'],
        'gaming.session.service_added' => ['branch_id', 'service_line_id', 'service_id', 'quantity', 'total_amount', 'currency'],
        'gaming.session.bill_paid' => ['branch_id', 'session_id', 'ledger_entry_id', 'amount', 'currency', 'status'],
        'gaming.session.ended' => ['branch_id', 'duration_seconds'],
        'gaming.session.result_recorded' => ['branch_id', 'session_id'],
        'gaming.session.result_corrected' => ['branch_id', 'session_id', 'revision'],
        'gaming.reservation.created' => ['branch_id', 'device_type', 'party_size', 'starts_at', 'duration_minutes'],
        'gaming.reservation.confirmed' => ['branch_id', 'station_id'],
        'gaming.reservation.status_changed' => ['branch_id', 'from', 'to', 'station_id'],
        'gaming.waitlist.created' => ['branch_id', 'device_type', 'party_size'],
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
        'manufacturing.production_order.wip_source_reversed' => ['reversal_id', 'original_wip_entry_id', 'source_type', 'quantity', 'amount', 'currency', 'reason', 'role'],
        'manufacturing.costing_policy.approved' => ['inventory_valuation_method', 'reason', 'role'],
        'manufacturing.ledger_account_mapping.created' => ['mapping_role', 'chart_account_id', 'revision', 'reason', 'role'],
        'projects.project.created' => ['code', 'branch_scoped', 'role'],
        'projects.contract.created' => ['contract_type', 'role'],
        'projects.contract.revision.created' => ['revision_number', 'change_summary', 'role'],
        'projects.contract.revision.approved' => ['revision_number', 'change_summary', 'superseded_revision_ids', 'role'],
        'projects.contract.revision.superseded' => ['superseded_by_revision_id', 'revision_number', 'role'],
        'projects.contract.revision.cancelled' => ['contract_id', 'revision_number', 'change_summary', 'role'],
        'projects.stage.created' => ['wbs_revision_id', 'parent_stage_id', 'weight_percent', 'role'],
        'projects.stage.updated' => ['revision_id', 'before', 'after', 'role'],
        'projects.stage.assignment_changed' => ['from_user_id', 'to_user_id', 'role'],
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
        'gaming.waitlist.status_changed' => ['branch_id', 'from', 'to', 'station_id'],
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
            'workspace_permission' => DB::table('workspace_permission_definitions')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'organization' => DB::table('organizations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'workspace_brand' => DB::table('workspace_brands')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'workspace_brand_asset' => DB::table('workspace_brand_assets')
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
            'financial_accounting_period_closure' => DB::table('financial_accounting_period_closures')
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
            'financial_exchange_rate' => DB::table('financial_exchange_rates')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists(),
            'financial_legacy_ledger_fx_snapshot' => DB::table('financial_legacy_ledger_fx_snapshots')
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
            'restaurant_inventory_setting' => DB::table('restaurant_inventory_settings')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'restaurant_menu_item_recipe' => DB::table('restaurant_menu_item_recipes')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('menu_item_id', $metadata['menu_item_id'] ?? 0)
                ->exists(),
            'restaurant_dining_area' => DB::table('restaurant_dining_areas')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'restaurant_dining_table' => DB::table('restaurant_dining_tables')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'restaurant_order' => DB::table('restaurant_orders')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'restaurant_menu_entity' => $this->restaurantMenuEntityExists(
                $subjectId,
                $tenant,
                $workspace,
                $metadata,
            ),
            'restaurant_reservation' => DB::table('restaurant_reservations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'restaurant_waitlist_entry' => DB::table('restaurant_waitlist_entries')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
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
                ->where('branch_id', $metadata['branch_id'] ?? null)
                ->exists(),
            'gaming_catalog_service' => DB::table('gaming_catalog_services')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'gaming_time_package' => DB::table('gaming_time_packages')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'gaming_station' => DB::table('gaming_stations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'gaming_session_bill' => DB::table('gaming_session_bills')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'gaming_session' => DB::table('gaming_sessions')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'gaming_session_result' => DB::table('gaming_session_results')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'gaming_session_result_correction' => DB::table('gaming_session_result_corrections')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'gaming_reservation' => DB::table('gaming_reservations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $metadata['branch_id'] ?? 0)
                ->exists(),
            'manufacturing_work_center' => DB::table('manufacturing_work_centers')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_work_station' => DB::table('manufacturing_work_stations')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_bom' => DB::table('manufacturing_boms')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_production_order' => DB::table('manufacturing_production_orders')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_costing_policy' => DB::table('manufacturing_costing_policies')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
            'manufacturing_ledger_account_mapping' => DB::table('manufacturing_ledger_account_mappings')->where('id', $subjectId)->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->exists(),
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
                ->where('branch_id', $metadata['branch_id'] ?? 0)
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
                ->where('branch_id', $metadata['branch_id'] ?? 0)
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
                && (int) $payment->branch_id === (int) ($metadata['branch_id'] ?? 0)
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

        $safeMetadata = $this->normalizeMetadata($eventKey, $metadata, $tenant, $workspace);
        $encodedMetadata = json_encode(
            $safeMetadata,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        $maximumMetadataBytes = $eventKey === 'workspace.role.updated' ? 4096 : 2048;

        if (strlen($encodedMetadata) > $maximumMetadataBytes) {
            throw new InvalidArgumentException('Audit metadata is too large.');
        }

        $timestamp = now();

        DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $eventKey,
            $subjectType,
            $subjectId,
            $encodedMetadata,
            $timestamp,
        ): void {
            $auditEventId = (int) DB::table('audit_events')->insertGetId([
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

            if ($actor !== null) {
                app(RecordUserActivityEvent::class)->execute(
                    $actor,
                    (int) $tenant->getKey(),
                    $auditEventId,
                    $eventKey,
                    $subjectType,
                    $subjectId,
                    $timestamp,
                );
            }
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function normalizeMetadata(
        string $eventKey,
        array $metadata,
        Tenant $tenant,
        Workspace $workspace,
    ): array {
        if (in_array($eventKey, ['tenant.switched', 'workspace.archived', 'workspace.restored'], true)) {
            return [];
        }

        if ($eventKey === 'tenant.member.status_changed') {
            $before = $metadata['status_before'] ?? null;
            $after = $metadata['status_after'] ?? null;

            if (! in_array($before, ['active', 'inactive'], true)
                || ! in_array($after, ['active', 'inactive'], true)) {
                throw new InvalidArgumentException('Invalid Tenant membership status audit metadata.');
            }

            return [
                'status_before' => $before,
                'status_after' => $after,
            ];
        }

        if (in_array($eventKey, ['workspace.permission.created', 'workspace.permission.deleted'], true)) {
            $name = $metadata['name'] ?? null;
            $permissionKey = $metadata['permission_key'] ?? null;

            if (! is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100
                || ! is_string($permissionKey)
                || ! preg_match('/\\Aworkspace\\.custom\\.[a-z][a-z0-9_]{2,39}\\z/D', $permissionKey)) {
                throw new InvalidArgumentException('Invalid Workspace permission definition audit metadata.');
            }

            return [
                'name' => trim($name),
                'permission_key' => $permissionKey,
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

        if ($eventKey === 'workspace.role.updated') {
            $beforeName = $metadata['name_before'] ?? null;
            $afterName = $metadata['name_after'] ?? null;
            $beforePermissions = $metadata['permissions_before'] ?? null;
            $afterPermissions = $metadata['permissions_after'] ?? null;

            foreach ([$beforeName, $afterName] as $name) {
                if (! is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100) {
                    throw new InvalidArgumentException('Invalid Workspace role update audit name.');
                }
            }

            $roleIdBefore = $this->positiveIdentifier($metadata['role_id_before'] ?? null);
            $roleIdAfter = $this->positiveIdentifier($metadata['role_id_after'] ?? null);
            $roleKeyBefore = $metadata['role_key_before'] ?? null;
            $roleKeyAfter = $metadata['role_key_after'] ?? null;

            foreach ([$roleKeyBefore, $roleKeyAfter] as $roleKey) {
                if (! is_string($roleKey) || ! Str::isUuid($roleKey)) {
                    throw new InvalidArgumentException('Invalid Workspace role update audit identity.');
                }
            }

            return [
                'name_before' => trim($beforeName),
                'name_after' => trim($afterName),
                'permissions_before' => $this->workspaceRolePermissions($beforePermissions, $tenant, $workspace),
                'permissions_after' => $this->workspaceRolePermissions($afterPermissions, $tenant, $workspace),
                'role_id_before' => $roleIdBefore,
                'role_id_after' => $roleIdAfter,
                'role_key_before' => $roleKeyBefore,
                'role_key_after' => $roleKeyAfter,
            ];
        }

        if ($eventKey === 'workspace.role.copied') {
            $name = $metadata['name'] ?? null;

            if (! is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 100) {
                throw new InvalidArgumentException('Invalid copied Workspace role audit name.');
            }

            return [
                'source_role_id' => $this->positiveIdentifier($metadata['source_role_id'] ?? null),
                'name' => trim($name),
                'permission_count' => $this->boundedCount($metadata['permission_count'] ?? null, 1, 100),
            ];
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

        if ($eventKey === 'workspace.brand.updated') {
            return [
                'changed_fields' => $this->workspaceBrandChangedFields($metadata['changed_fields'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.brand.logo_uploaded') {
            $variant = $metadata['variant'] ?? null;
            $mimeType = $metadata['mime_type'] ?? null;

            if (! is_string($variant) || ! in_array($variant, ['primary', 'light', 'dark', 'symbol'], true)
                || ! is_string($mimeType) || ! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw new InvalidArgumentException('Invalid Workspace brand asset audit metadata.');
            }

            return [
                'variant' => $variant,
                'mime_type' => $mimeType,
                'size_bytes' => $this->boundedCount($metadata['size_bytes'] ?? null, 1, 5_242_880),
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
                    'payroll_payable_adjustment_count' => $this->boundedCount($metadata['payroll_payable_adjustment_count'] ?? null, 0, 100000),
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

        if ($eventKey === 'financial.accounting_period.closed') {
            return [
                'period_start' => $this->date($metadata['period_start'] ?? null),
                'period_end' => $this->date($metadata['period_end'] ?? null),
                'entry_count' => $this->boundedCount($metadata['entry_count'] ?? null, 0, 100000000),
                'line_count' => $this->boundedCount($metadata['line_count'] ?? null, 0, 100000000),
                'currency_count' => $this->boundedCount($metadata['currency_count'] ?? null, 0, 100),
                'snapshot_hash' => $this->snapshotHash($metadata['snapshot_hash'] ?? null),
            ];
        }

        if ($eventKey === 'financial.exchange_rate.recorded') {
            $baseCurrency = $this->currency($metadata['base_currency'] ?? null);
            $quoteCurrency = $this->currency($metadata['quote_currency'] ?? null);
            $rate = $this->auditDecimal($metadata['rate'] ?? null, 16);
            $source = $metadata['source'] ?? null;

            if ($baseCurrency === $quoteCurrency
                || $rate === null
                || Decimal::compare($rate, '0') <= 0
                || ! is_string($source)
                || ! in_array($source, ['manual', 'central_bank_reference', 'licensed_provider_reference', 'contractual_reference'], true)) {
                throw new InvalidArgumentException('Invalid financial exchange-rate audit metadata.');
            }

            return [
                'base_currency' => $baseCurrency,
                'quote_currency' => $quoteCurrency,
                'rate' => $rate,
                'effective_on' => $this->date($metadata['effective_on'] ?? null),
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 1, 1000000),
                'source' => $source,
                'has_source_reference' => $this->boolean($metadata['has_source_reference'] ?? null),
            ];
        }

        if ($eventKey === 'financial.legacy_fx_snapshot.recorded') {
            $baseCurrency = $this->currency($metadata['base_currency'] ?? null);
            $quoteCurrency = $this->currency($metadata['quote_currency'] ?? null);
            $rate = $this->auditDecimal($metadata['rate'] ?? null, 16);
            $baseAmount = $this->auditDecimal($metadata['base_amount'] ?? null, 16);
            $source = $metadata['source'] ?? null;

            if ($baseCurrency === $quoteCurrency
                || $rate === null
                || Decimal::compare($rate, '0') <= 0
                || $baseAmount === null
                || Decimal::compare($baseAmount, '0') < 0
                || ! is_string($source)
                || ! in_array($source, ['manual', 'central_bank_reference', 'licensed_provider_reference', 'contractual_reference'], true)) {
                throw new InvalidArgumentException('Invalid legacy financial FX snapshot audit metadata.');
            }

            return [
                'ledger_entry_id' => $this->positiveIdentifier($metadata['ledger_entry_id'] ?? null),
                'source_rate_id' => $this->positiveIdentifier($metadata['source_rate_id'] ?? null),
                'base_currency' => $baseCurrency,
                'quote_currency' => $quoteCurrency,
                'rate' => $rate,
                'base_amount' => $baseAmount,
                'effective_on' => $this->date($metadata['effective_on'] ?? null),
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 1, 1000000),
                'source' => $source,
                'reason_length' => $this->boundedCount($metadata['reason_length'] ?? null, 1, 255),
            ];
        }

        if ($eventKey === 'financial.transaction.recorded') {
            $baseCurrency = $this->currency($metadata['base_currency'] ?? null);
            $exchangeRate = $this->auditDecimal($metadata['exchange_rate'] ?? null, 16);
            $baseAmount = $this->auditDecimal($metadata['base_amount'] ?? null, 16);

            if ($exchangeRate === null
                || Decimal::compare($exchangeRate, '0') <= 0
                || $baseAmount === null
                || Decimal::compare($baseAmount, '0') < 0) {
                throw new InvalidArgumentException('Invalid financial transaction FX snapshot audit metadata.');
            }

            return [
                'type' => $this->financialTransactionType($metadata['type'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
                'base_currency' => $baseCurrency,
                'exchange_rate' => $exchangeRate,
                'base_amount' => $baseAmount,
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

        if ($eventKey === 'financial.cost_center.renamed') {
            $nameBefore = $metadata['name_before'] ?? null;
            $nameAfter = $metadata['name_after'] ?? null;

            if (! is_string($nameBefore) || trim($nameBefore) === '' || mb_strlen(trim($nameBefore), 'UTF-8') > 120
                || ! is_string($nameAfter) || trim($nameAfter) === '' || mb_strlen(trim($nameAfter), 'UTF-8') > 120) {
                throw new InvalidArgumentException('Invalid cost-center rename audit metadata.');
            }

            return [
                'name_before' => trim($nameBefore),
                'name_after' => trim($nameAfter),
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
            'financial.budget.updated',
            'financial.saving_goal.updated',
        ], true)) {
            return [
                'changed_fields' => $this->financialPlanningChangedFields($metadata['changed_fields'] ?? null),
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

            $fromStatus = $metadata['from_status'] ?? null;
            if (! in_array($fromStatus, ['active', 'past_due'], true)
                || ($metadata['to_status'] ?? null) !== $expectedStatus) {
                throw new InvalidArgumentException('Invalid subscription lifecycle audit metadata.');
            }

            return [
                'from_status' => $fromStatus,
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
                'branch_id' => isset($metadata['branch_id']) ? $this->positiveIdentifier($metadata['branch_id']) : null,
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 2, 4294967295),
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'currency' => $this->currency($metadata['currency'] ?? null),
            ];
        }

        if ($eventKey === 'gaming.tariff.status_changed') {
            return [
                'branch_id' => isset($metadata['branch_id']) ? $this->positiveIdentifier($metadata['branch_id']) : null,
                'is_active' => $this->boolean($metadata['is_active'] ?? null),
                'revision' => $this->boundedCount($metadata['revision'] ?? null, 2, 4294967295),
            ];
        }

        if ($eventKey === 'gaming.station.updated') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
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
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'before' => $before,
                'after' => $after,
                'has_reason' => true,
            ];
        }

        if ($eventKey === 'gaming.station.created') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'capacity' => $this->boundedCount($metadata['capacity'] ?? null, 1, 50),
            ];
        }

        if ($eventKey === 'gaming.reservation.created') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'device_type' => $this->gamingDeviceType($metadata['device_type'] ?? null),
                'party_size' => $this->boundedCount($metadata['party_size'] ?? null, 1, 50),
                'starts_at' => $this->isoTimestamp($metadata['starts_at'] ?? null),
                'duration_minutes' => $this->boundedCount($metadata['duration_minutes'] ?? null, 1, 1440),
            ];
        }

        if ($eventKey === 'gaming.reservation.confirmed') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'station_id' => $this->positiveIdentifier($metadata['station_id'] ?? null),
            ];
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
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'from' => $from,
                'to' => $to,
                'station_id' => $stationId === null ? null : $this->positiveIdentifier($stationId),
            ];
        }

        if ($eventKey === 'gaming.waitlist.created') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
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
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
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

            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'station_id' => $stationId,
                'device_type' => $deviceType,
            ];
        }

        if ($eventKey === 'gaming.session.bill_paid') {
            $amount = $this->auditDecimal($metadata['amount'] ?? null, 12);
            $status = $metadata['status'] ?? null;

            if ($amount === null
                || Decimal::compare($amount, '0') <= 0
                || ! is_string($status)
                || ! in_array($status, ['partial', 'settled'], true)) {
                throw new InvalidArgumentException('Invalid gaming bill payment audit metadata.');
            }

            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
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

            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'duration_seconds' => $duration,
            ];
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

        if ($eventKey === 'restaurant.menu.entity_updated') {
            $subjectType = $metadata['subject_type'] ?? null;
            $revision = $metadata['revision'] ?? null;
            $allowedFields = [
                'menu_category' => ['name', 'sort_order'],
                'menu_item' => ['category_id', 'name', 'description', 'price', 'currency'],
                'modifier_group' => ['name', 'min_selections', 'max_selections'],
                'modifier' => ['group_id', 'name', 'price_delta', 'currency'],
            ];

            if (! is_string($subjectType) || ! isset($allowedFields[$subjectType])
                || ! is_int($revision) || $revision < 2) {
                throw new InvalidArgumentException('Invalid restaurant menu entity audit metadata.');
            }

            $changedFields = array_values(array_intersect(
                array_keys($metadata),
                $allowedFields[$subjectType],
            ));

            if ($changedFields === []) {
                throw new InvalidArgumentException('Restaurant menu entity audit must describe changed fields.');
            }

            return [
                'subject_type' => $subjectType,
                'revision' => $revision,
                'changed_fields' => $changedFields,
            ];
        }

        if ($eventKey === 'restaurant.menu.state_changed') {
            $subjectType = $metadata['subject_type'] ?? null;
            $from = $metadata['from'] ?? null;
            $to = $metadata['to'] ?? null;
            $allowedStates = [
                'menu_category' => ['active', 'inactive'],
                'menu_item' => ['available', 'unavailable'],
                'modifier_group' => ['active', 'inactive'],
                'modifier' => ['available', 'unavailable'],
            ];

            if (! is_string($subjectType) || ! isset($allowedStates[$subjectType])
                || ! is_string($from) || ! in_array($from, $allowedStates[$subjectType], true)
                || ! is_string($to) || ! in_array($to, $allowedStates[$subjectType], true)) {
                throw new InvalidArgumentException('Invalid restaurant menu state audit metadata.');
            }

            return ['subject_type' => $subjectType, 'from' => $from, 'to' => $to];
        }

        if ($eventKey === 'restaurant.dining_table.updated') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $previousRevision = $metadata['previous_revision'] ?? null;

            if (! is_int($previousRevision) || $previousRevision < 1) {
                throw new InvalidArgumentException('Invalid restaurant dining table revision metadata.');
            }

            return [
                'branch_id' => $branchId,
                'area_id' => $this->positiveIdentifier($metadata['area_id'] ?? null),
                'capacity' => $this->boundedCount($metadata['capacity'] ?? null, 1, 100),
                'previous_revision' => $previousRevision,
            ];
        }

        if ($eventKey === 'restaurant.dining_table.status_changed') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $before = $metadata['before'] ?? null;
            $after = $metadata['after'] ?? null;

            if (! is_string($before) || ! in_array($before, ['available', 'out_of_service'], true)
                || ! is_string($after) || ! in_array($after, ['available', 'out_of_service'], true)) {
                throw new InvalidArgumentException('Invalid restaurant dining table status audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'before' => $before,
                'after' => $after,
                'has_reason' => $this->boolean(isset($metadata['reason']) && $metadata['reason'] !== ''),
            ];
        }

        if ($eventKey === 'restaurant.reservation.created') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $partySize = $metadata['party_size'] ?? null;
            $startsAt = $metadata['starts_at'] ?? null;

            if (! is_int($partySize) || $partySize < 1 || $partySize > 100
                || ! is_string($startsAt) || strlen($startsAt) > 40 || strtotime($startsAt) === false) {
                throw new InvalidArgumentException('Invalid restaurant reservation audit metadata.');
            }

            return ['branch_id' => $branchId, 'party_size' => $partySize, 'starts_at' => $startsAt];
        }

        if ($eventKey === 'restaurant.reservation.confirmed') {
            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'table_id' => $this->positiveIdentifier($metadata['table_id'] ?? null),
            ];
        }

        if ($eventKey === 'restaurant.reservation.status_changed') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $from = $metadata['from'] ?? null;
            $to = $metadata['to'] ?? null;

            if (! is_string($from) || ! in_array($from, ['confirmed', 'arrived', 'seated'], true)
                || ! is_string($to) || ! in_array($to, ['arrived', 'cancelled', 'no_show'], true)) {
                throw new InvalidArgumentException('Invalid restaurant reservation status audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'from' => $from,
                'to' => $to,
                'table_id' => isset($metadata['table_id'])
                    ? $this->positiveIdentifier($metadata['table_id'])
                    : null,
            ];
        }

        if ($eventKey === 'restaurant.waitlist.created') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $partySize = $metadata['party_size'] ?? null;

            if (! is_int($partySize) || $partySize < 1 || $partySize > 100) {
                throw new InvalidArgumentException('Invalid restaurant waitlist audit metadata.');
            }

            return ['branch_id' => $branchId, 'party_size' => $partySize];
        }

        if ($eventKey === 'restaurant.waitlist.status_changed') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $from = $metadata['from'] ?? null;
            $to = $metadata['to'] ?? null;

            if (! is_string($from) || ! in_array($from, ['waiting', 'ready'], true)
                || ! is_string($to) || ! in_array($to, ['ready', 'cancelled'], true)) {
                throw new InvalidArgumentException('Invalid restaurant waitlist status audit metadata.');
            }

            return ['branch_id' => $branchId, 'from' => $from, 'to' => $to];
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
            return ['branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null)];
        }

        if ($eventKey === 'restaurant.dining_table.created') {
            $capacity = $metadata['capacity'] ?? null;

            if (! is_int($capacity) || $capacity < 1 || $capacity > 100) {
                throw new InvalidArgumentException('Invalid restaurant table capacity.');
            }

            return [
                'branch_id' => $this->positiveIdentifier($metadata['branch_id'] ?? null),
                'capacity' => $capacity,
            ];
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

        if ($eventKey === 'restaurant.inventory.warehouse_assigned') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $warehouseId = $this->positiveIdentifier($metadata['warehouse_id'] ?? null);
            $revision = $metadata['revision'] ?? null;

            if (! is_int($revision) || $revision < 1) {
                throw new InvalidArgumentException('Invalid restaurant inventory warehouse audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'revision' => $revision,
            ];
        }

        if ($eventKey === 'restaurant.menu.recipe_revision_created') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $menuItemId = $this->positiveIdentifier($metadata['menu_item_id'] ?? null);
            $revision = $metadata['revision'] ?? null;
            $ingredientCount = $metadata['ingredient_count'] ?? null;

            if (
                ! is_int($revision) || $revision < 1
                || ! is_int($ingredientCount) || $ingredientCount < 0 || $ingredientCount > 50
            ) {
                throw new InvalidArgumentException('Invalid restaurant recipe revision audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'menu_item_id' => $menuItemId,
                'revision' => $revision,
                'ingredient_count' => $ingredientCount,
                'is_active' => $this->boolean($metadata['is_active'] ?? null),
            ];
        }

        if ($eventKey === 'restaurant.order.inventory_reserved') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $reservationCount = $metadata['reservation_count'] ?? null;
            $productCount = $metadata['product_count'] ?? null;

            if (
                ! is_int($reservationCount) || $reservationCount < 1 || $reservationCount > 10000
                || ! is_int($productCount) || $productCount < 1 || $productCount > $reservationCount
            ) {
                throw new InvalidArgumentException('Invalid restaurant inventory reservation audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'reservation_count' => $reservationCount,
                'product_count' => $productCount,
            ];
        }

        if ($eventKey === 'restaurant.order.created') {
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $channel = $metadata['channel'] ?? null;
            $lineCount = $metadata['line_count'] ?? null;

            if (! is_string($channel) || ! in_array($channel, ['dine_in', 'takeaway', 'delivery'], true)
                || ! is_int($lineCount) || $lineCount < 1 || $lineCount > 100) {
                throw new InvalidArgumentException('Invalid restaurant order audit metadata.');
            }

            return [
                'branch_id' => $branchId,
                'channel' => $channel,
                'currency' => $this->currency($metadata['currency'] ?? null),
                'line_count' => $lineCount,
            ];
        }

        if ($eventKey === 'restaurant.order.status_changed') {
            $before = $metadata['before'] ?? null;
            $after = $metadata['after'] ?? null;
            $branchId = $this->positiveIdentifier($metadata['branch_id'] ?? null);
            $revision = $metadata['revision'] ?? null;

            if (! is_string($before) || ! in_array($before, ['submitted', 'confirmed', 'preparing', 'ready'], true)
                || ! is_string($after) || ! in_array($after, ['confirmed', 'preparing', 'ready', 'completed', 'cancelled'], true)
                || ! is_int($revision) || $revision < 2) {
                throw new InvalidArgumentException('Invalid restaurant order status audit metadata.');
            }

            return [
                'branch_id' => $branchId,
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
            $totalWeight = $this->auditDecimal($metadata['total_weight_percent'] ?? null, 3);
            if ($totalWeight === null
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

        if ($eventKey === 'projects.stage.assignment_changed') {
            $fromUserId = $metadata['from_user_id'] ?? null;
            $toUserId = $metadata['to_user_id'] ?? null;

            if ($fromUserId === null && $toUserId === null) {
                throw new InvalidArgumentException('A stage assignment audit event must identify a previous or new assignee.');
            }

            return [
                'from_user_id' => $fromUserId === null ? null : $this->positiveIdentifier($fromUserId),
                'to_user_id' => $toUserId === null ? null : $this->positiveIdentifier($toUserId),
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
            $amount = $this->auditDecimal($metadata['amount'] ?? null, 12);
            $guaranteeType = $metadata['guarantee_type'] ?? null;

            if ($amount === null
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
            $amount = $this->auditDecimal($metadata['amount'] ?? null, 12);

            if ($amount === null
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
            $amount = $this->auditDecimal($metadata['retention_amount'] ?? null, 12);
            $valuationNumber = $metadata['valuation_number'] ?? null;
            $releaseNote = $metadata['release_note'] ?? null;

            if ($amount === null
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

    /**
     * Resolve only allowlisted Restaurant menu entity tables before validating the
     * audit subject. Keeping table selection separate avoids an unsafe dynamic table
     * name and ensures unknown subject types fail closed.
     */
    private function restaurantMenuEntityExists(
        int $subjectId,
        Tenant $tenant,
        Workspace $workspace,
        array $metadata,
    ): bool {
        $table = match ($metadata['subject_type'] ?? null) {
            'menu_category' => 'restaurant_menu_categories',
            'menu_item' => 'restaurant_menu_items',
            'modifier_group' => 'restaurant_modifier_groups',
            'modifier' => 'restaurant_modifiers',
            default => null,
        };

        if ($table === null) {
            return false;
        }

        return DB::table($table)
            ->where('id', $subjectId)
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->exists();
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

    private function snapshotHash(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid financial accounting period snapshot hash.');
        }

        return $value;
    }

    private function auditDecimal(mixed $value, int $maximumIntegerDigits = 16): ?string
    {
        if ((! is_string($value) && ! is_int($value) && ! is_float($value))
            || (is_float($value) && ! is_finite($value))) {
            return null;
        }

        try {
            // Database drivers do not agree on the PHP type/scale used for DECIMAL.
            // Convert accepted numeric values to the canonical four-place string.
            $normalized = Decimal::add('0.0000', $value);
        } catch (InvalidArgumentException) {
            return null;
        }

        $integerPart = explode('.', ltrim($normalized, '-'), 2)[0] ?? '';

        return strlen($integerPart) <= $maximumIntegerDigits ? $normalized : null;
    }

    private function auditPercent(mixed $value, int $maximum): string
    {
        $normalized = $this->auditDecimal($value, 3);

        if ($normalized === null
            || Decimal::compare($normalized, '0') < 0
            || Decimal::compare($normalized, (string) $maximum.'.0000') > 0) {
            throw new InvalidArgumentException('Invalid project stage audit percentage.');
        }

        return $normalized;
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
        $weight = $this->auditDecimal($value['weight_percent'] ?? null, 3);
        $sortOrder = $value['sort_order'] ?? null;

        if (($parentId !== null && (! is_int($parentId) || $parentId < 1))
            || ! is_string($code) || trim($code) === '' || strlen($code) > 64
            || ! is_string($title) || trim($title) === '' || mb_strlen($title) > 180
            || $weight === null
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
            $budget = $this->auditDecimal($value['budget_amount'], 16);
            if ($budget === null || Decimal::compare($budget, '0') < 0) {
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
    private function workspaceBrandChangedFields(mixed $fields): array
    {
        if (! is_array($fields) || ! array_is_list($fields)) {
            return [];
        }

        return array_values(array_intersect(
            array_unique(array_filter($fields, 'is_string')),
            ['display_name', 'slogan', 'description'],
        ));
    }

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
            'shared_account_id',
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

    /**
     * @return list<string>
     */
    private function financialPlanningChangedFields(mixed $fields): array
    {
        $allowed = ['name', 'target_amount'];

        if (! is_array($fields) || count($fields) < 1 || count($fields) > count($allowed)) {
            throw new InvalidArgumentException('Invalid personal financial planning changed-fields metadata.');
        }

        foreach ($fields as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                throw new InvalidArgumentException('Invalid personal financial planning changed-fields metadata.');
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

    /**
     * @return list<string>
     */
    private function workspaceRolePermissions(
        mixed $permissions,
        Tenant $tenant,
        Workspace $workspace,
    ): array {
        if (! is_array($permissions) || count($permissions) < 1 || count($permissions) > 63) {
            throw new InvalidArgumentException('Invalid Workspace role permission audit metadata.');
        }

        $allowed = app(WorkspacePermissionCatalog::class)
            ->assignableKeysForWorkspace((int) $tenant->getKey(), (int) $workspace->getKey());
        $normalized = [];

        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! in_array($permission, $allowed, true)) {
                throw new InvalidArgumentException('Invalid Workspace role permission audit metadata.');
            }

            $normalized[] = $permission;
        }

        if (count(array_unique($normalized)) !== count($normalized)) {
            throw new InvalidArgumentException('Duplicate Workspace role permission audit metadata.');
        }

        sort($normalized, SORT_STRING);

        return $normalized;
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
