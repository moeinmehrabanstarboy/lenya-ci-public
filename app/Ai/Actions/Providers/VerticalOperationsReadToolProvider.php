<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Gaming\GamingCenterService;
use App\Services\Hospitality\HospitalityService;
use App\Services\Operations\StoreCatalogExtensionService;
use App\Services\Restaurant\RestaurantService;
use App\Services\Workspaces\BuildOrganizationBranchReport;
use App\Services\Workspaces\BuildVerticalOperationalReport;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class VerticalOperationsReadToolProvider implements AiToolProvider
{
    private const BRANCH_ARGUMENTS = [
        'branch_name',
        'branch_city',
        'branch_province',
    ];

    /** @var array<string, array{module: string, label: string, permission: string, service: string, sample_limit: int, sections: list<string>}> */
    private const MODULES = [
        'hospitality.overview.read' => [
            'module' => 'hospitality',
            'label' => 'هتل و اقامتگاه',
            'permission' => 'hospitality.view',
            'service' => 'hospitality',
            'sample_limit' => 200,
            'sections' => ['rooms', 'room_types', 'rates', 'reservations', 'stays', 'folio_summary', 'housekeeping'],
        ],
        'restaurant.overview.read' => [
            'module' => 'restaurant',
            'label' => 'رستوران و کافه',
            'permission' => 'restaurant.view',
            'service' => 'restaurant',
            'sample_limit' => 100,
            'sections' => ['menu', 'menu_categories', 'modifier_groups', 'modifiers', 'areas', 'tables', 'orders', 'reservations', 'waitlist', 'inventory'],
        ],
        'gaming.overview.read' => [
            'module' => 'gaming',
            'label' => 'مرکز بازی',
            'permission' => 'gaming.view',
            'service' => 'gaming',
            'sample_limit' => 100,
            'sections' => ['stations', 'sessions', 'catalog', 'reservations', 'waitlist'],
        ],
    ];

    public function __construct(
        private readonly CurrentTenant $tenantContext,
        private readonly CurrentWorkspace $workspaceContext,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly WorkspacePermission $permissions,
        private readonly HospitalityService $hospitality,
        private readonly RestaurantService $restaurant,
        private readonly GamingCenterService $gaming,
        private readonly StoreCatalogExtensionService $storeCatalog,
    ) {}

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        $scope = $this->workspaceScope($trustedContext);

        if ($scope === null) {
            return [];
        }

        [$actor, , $workspace] = $scope;
        $definitions = [];
        $availableModules = [];

        if ($this->canSeeStoreReport($actor, $workspace)) {
            $definitions[] = [
                'key' => 'store.reports.read',
                'description' => 'Read a bounded aggregate Store report for the active Workspace and only the branches the current user is authorized to report on. Uses the existing Store report domain service. Returns four operational metrics, up to 31 daily sales-count points and up to 8 top-selling product aggregates. Financial sales totals are included only when the domain service confirms finance.view or finance.manage. No customer identities, order rows, payment records, contact details or internal IDs are returned.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'from' => ['type' => 'string', 'format' => 'date'],
                        'to' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ];

        }

        if ($this->canReadStorePriceLists($actor, $workspace)) {
            $definitions[] = [
                'key' => 'store.price_lists.read',
                'description' => 'Read up to 20 Store price lists and up to 50 product entries per list, scoped to the active Workspace and only the branches the current user can access. Requires Store profile and operations.view or an active branch membership. Shows list metadata and product SKU/name. Unit prices are included only when finance.view or finance.manage is separately authorized. No internal IDs, customer data, payment records or inventory quantities are returned.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
            ];

            $definitions[] = [
                'key' => 'store.stock.reservations.summary.read',
                'description' => 'Read a bounded, branch-scoped aggregate of Store stock reservation lifecycle counts. Returns counts by branch for reserved, released and consumed reservations only. It never returns product or sale-order identities, reservation identifiers, quantities, stock balances, customer details or financial values.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
            ];
        }

        foreach (self::MODULES as $toolKey => $module) {
            try {
                $this->profileAccess->assertSupportsModule($workspace, $module['module']);

                if ($this->defaultBranchId($module['service'], (int) $workspace->getKey(), $actor) === null) {
                    continue;
                }
            } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface) {
                continue;
            }

            $availableModules[$module['module']] = $module;
            $definitions[] = [
                'key' => $toolKey,
                'description' => sprintf(
                    'Read a bounded, privacy-safe operational summary for the authorized %s module in the active workspace. This is read-only. Never infer missing records, expose guest/player personal details, or claim that this tool changed anything. An optional exact branch name can narrow the summary; the server verifies branch access again.',
                    $module['label'],
                ),
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'branch_name' => [
                            'type' => 'string',
                            'minLength' => 1,
                            'maxLength' => 150,
                            'description' => 'Exact active branch name. Omit to use the first branch accessible to the current user.',
                        ],
                        'branch_city' => [
                            'type' => 'string',
                            'maxLength' => 100,
                            'description' => 'Required only when the exact branch name is not unique.',
                        ],
                        'branch_province' => [
                            'type' => 'string',
                            'maxLength' => 100,
                            'description' => 'Optional disambiguation for a repeated branch name.',
                        ],
                    ],
                ],
            ];
        }

        if (isset($availableModules['hospitality'])) {
            $definitions[] = [
                'key' => 'hospitality.availability.read',
                'description' => 'Check room availability for an exact stay window in an authorized Hospitality branch. Maximum stay: 31 nights. Returns room-type availability counts and matching rates; nightly prices are included only when finance.view is authorized. Availability is a point-in-time read, not a reservation or guarantee; the reservation service must recheck before any booking.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['arrival_date', 'departure_date', 'guest_count'],
                    'properties' => [
                        'arrival_date' => ['type' => 'string', 'format' => 'date'],
                        'departure_date' => ['type' => 'string', 'format' => 'date'],
                        'guest_count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                        'room_type_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Optional model-only selector from the active branch room_types read.'],
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ];
        }

        if (isset($availableModules['hospitality'])) {
            $definitions[] = [
                'key' => 'hospitality.calendar.availability.read',
                'description' => 'Read blocked nights for an authorized Hospitality branch across a calendar window of at most 70 days. Requires exact start/end dates and guest count. This is read-only calendar guidance, not a reservation or guarantee.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['start_date', 'end_date', 'guest_count'],
                    'properties' => [
                        'start_date' => ['type' => 'string', 'format' => 'date'],
                        'end_date' => ['type' => 'string', 'format' => 'date'],
                        'guest_count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ];
        }

        if (isset($availableModules['hospitality'])) {
            $definitions[] = [
                'key' => 'hospitality.folios.summary.read',
                'description' => 'Read a complete branch-scoped aggregate summary of Hospitality folio statuses and balances. Accessible Hospitality readers receive all folio counts grouped by status. Per-currency billed, paid, deposit-applied and outstanding totals are returned only when the domain service confirms finance.view or finance.manage. paid_total already includes applied deposits; deposit_applied_total is informational and must not be added again. No guest, room, reservation, folio, payment, account or ledger rows/identifiers are exposed.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ];
        }

        if (isset($availableModules['restaurant'])) {
            $definitions[] = [
                'key' => 'restaurant.table.availability.read',
                'description' => 'Read a bounded list of restaurant tables compatible with an exact future booking window and party size. Maximum booking window: 24 hours; maximum 50 returned table candidates. Requires an accessible Restaurant branch. This is a point-in-time read, not a reservation or table hold; confirmation must recheck the selected table, overlap and active orders.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['starts_at', 'ends_at', 'party_size'],
                    'properties' => [
                        'starts_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ISO-8601 datetime with timezone.'],
                        'ends_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ISO-8601 datetime with timezone.'],
                        'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                        'area_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Optional model-only selector from the active branch areas read.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ];
        }

        if (isset($availableModules['gaming'])) {
            $definitions[] = [
                'key' => 'gaming.station.availability.read',
                'description' => 'Read a bounded list of compatible Gaming stations for an exact future booking window and party size. Maximum booking window: 24 hours; maximum party size: 50 and maximum result count: 50. Requires an accessible Gaming branch. This is a point-in-time read, not a reservation or station hold; confirmation must recheck station status, active sessions, assigned waitlists and overlapping reservations.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['starts_at', 'ends_at', 'device_type', 'party_size'],
                    'properties' => [
                        'starts_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ISO-8601 datetime with timezone.'],
                        'ends_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'ISO-8601 datetime with timezone.'],
                        'device_type' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 40],
                        'party_size' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ];

            $workspaceRole = DB::table('workspace_user')
                ->where('tenant_id', $this->tenantContext->id())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->value('role');

            if ($workspaceRole !== null && $this->permissions->allows((string) $workspaceRole, 'reports.view', (int) $workspace->getKey())) {
                $definitions[] = [
                    'key' => 'gaming.reports.read',
                    'description' => 'Read a bounded aggregate gaming report for a date range of at most 93 days. Requires reports.view; financial totals are returned only when finance.view is also authorized. No player identities or individual session results are returned.',
                    'operation' => 'read',
                    'requires_approval' => false,
                    'parameters' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['from', 'to'],
                        'properties' => [
                            'from' => ['type' => 'string', 'format' => 'date'],
                            'to' => ['type' => 'string', 'format' => 'date'],
                            'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                            'branch_city' => ['type' => 'string', 'maxLength' => 100],
                            'branch_province' => ['type' => 'string', 'maxLength' => 100],
                        ],
                    ],
                ];
            }
        }
        $reportWorkspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $this->tenantContext->id())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canViewReports = $reportWorkspaceRole !== null
            && $this->permissions->allows((string) $reportWorkspaceRole, 'reports.view', (int) $workspace->getKey());
        $canViewBranchReports = $canViewReports || $this->hasBranchReportAssignment($workspace, $actor);

        if ($canViewBranchReports) {
            $definitions[] = [
                'key' => 'workspace.branch.reports.read',
                'description' => 'Read a bounded aggregate operational report for branches the current user is authorized to report on. Uses the existing organization branch report service, which independently enforces tenant, workspace, organization and branch-manager scope. Financial aggregates appear only when finance.view is granted. Branch managers see assigned branches only. Contact/address data, staff/customer identities, transaction rows and internal IDs are excluded.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'from' => ['type' => 'string', 'format' => 'date'],
                        'to' => ['type' => 'string', 'format' => 'date'],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                    ],
                ],
            ];
        }

        if ($canViewReports && isset($availableModules['hospitality'])) {
            $definitions[] = [
                'key' => 'hospitality.reports.read',
                'description' => 'Read a branch-scoped aggregate Hospitality operations report for a date range of at most 93 days. Requires reports.view. Includes room operational statuses, scheduled reservation statuses, actual check-in/check-out counts and housekeeping task statuses. When finance.view or finance.manage is authorized, it also includes recorded folio/deposit/payment totals grouped by currency. Guest identities, contacts, room numbers, folio/payment rows, account details and private notes are always excluded.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['from', 'to'],
                    'properties' => [
                        'from' => ['type' => 'string', 'format' => 'date'],
                        'to' => ['type' => 'string', 'format' => 'date'],
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ];
        }

        if ($canViewReports && isset($availableModules['restaurant'])) {
            $definitions[] = [
                'key' => 'restaurant.reports.read',
                'description' => 'Read a branch-scoped aggregate Restaurant operations report for a date range of at most 93 days. Requires reports.view. Includes order counts by status/channel, reservation counts by status, waitlist counts by status and current table status counts. When the established vertical report builder confirms finance.view or finance.manage, it also returns recorded settlement totals grouped by currency. Guest identities, contacts, private notes, order contents, bill rows and payment records are always excluded.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['from', 'to'],
                    'properties' => [
                        'from' => ['type' => 'string', 'format' => 'date'],
                        'to' => ['type' => 'string', 'format' => 'date'],
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ];
        }

        if (isset($availableModules['restaurant'])) {
            $workspaceRole = DB::table('workspace_user')
                ->where('tenant_id', $this->tenantContext->id())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->value('role');

            if (is_string($workspaceRole)
                && $this->permissions->allows($workspaceRole, 'restaurant.manage', (int) $workspace->getKey())) {
                $definitions[] = [
                    'key' => 'restaurant.inventory.settings.read',
                    'description' => 'Read the active default raw-material warehouse and its revision for the accessible Restaurant branch, plus a bounded list of active warehouses in that same branch. Requires restaurant.manage and a writable Workspace. Returns warehouse selector IDs only for model follow-up; never show selector IDs to the user. This does not read stock valuation or mutate inventory.',
                    'operation' => 'read',
                    'permissions' => ['restaurant.manage'],
                    'requires_approval' => false,
                    'parameters' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => [],
                        'properties' => [],
                    ],
                ];
            }
        }

        if ($availableModules !== []) {
            $allowedSections = array_values(array_unique(array_merge(
                ...array_map(
                    static fn (array $module): array => $module['sections'],
                    array_values($availableModules),
                ),
            )));

            $definitions[] = [
                'key' => 'vertical.records.read',
                'description' => 'Read a bounded list from an authorized section of the active business module. The server verifies the selected profile, branch membership and module permissions. This read-only tool excludes guest/player identity, contact details, private notes and individual financial amounts. It may return model-only selector IDs for records with approved follow-up actions; never present those selectors as user-facing data.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['module', 'section'],
                    'properties' => [
                        'module' => [
                            'type' => 'string',
                            'enum' => array_keys($availableModules),
                            'description' => 'Exact authorized module key for the active Workspace profile.',
                        ],
                        'section' => [
                            'type' => 'string',
                            'enum' => $allowedSections,
                            'description' => 'A section currently supported by at least one authorized module. The server checks the module/section combination.',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'maximum' => 50,
                            'description' => 'Maximum number of returned records; defaults to 20.',
                        ],
                        'branch_name' => [
                            'type' => 'string',
                            'minLength' => 1,
                            'maxLength' => 150,
                            'description' => 'Optional exact active branch name.',
                        ],
                        'branch_city' => [
                            'type' => 'string',
                            'maxLength' => 100,
                            'description' => 'Optional branch disambiguation when its name is repeated.',
                        ],
                        'branch_province' => [
                            'type' => 'string',
                            'maxLength' => 100,
                            'description' => 'Optional branch disambiguation when its name is repeated.',
                        ],
                    ],
                ],
            ];
        }

        return $definitions;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'restaurant.inventory.settings.read') {
            return $this->previewRestaurantInventorySettings($arguments, $trustedContext);
        }

        if ($toolKey === 'store.stock.reservations.summary.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages([
                    'arguments' => 'خلاصه رزرو موجودی فیلتر سفارشی نمی‌پذیرد.',
                ]);
            }

            [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
            if (! $this->canReadStorePriceLists($actor, $workspace)) {
                throw new AuthorizationException('Store reservation access requires operations.view or an active branch assignment.');
            }

            return $this->storeCatalog->assistantStockReservationSummary((int) $workspace->getKey(), $actor);
        }

        if ($toolKey === 'store.price_lists.read') {
            if ($arguments !== []) {
                throw ValidationException::withMessages([
                    'arguments' => 'خواندن فهرست قیمت فیلتر سفارشی نمی‌پذیرد.',
                ]);
            }

            [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
            if (! $this->canReadStorePriceLists($actor, $workspace)) {
                throw new AuthorizationException('Store price-list access requires operations.view or an active branch assignment.');
            }

            return $this->storeCatalog->assistantPriceLists((int) $workspace->getKey(), $actor);
        }

        if ($toolKey === 'store.reports.read') {
            return $this->previewStoreReport($arguments, $trustedContext);
        }

        if ($toolKey === 'workspace.branch.reports.read') {
            return $this->previewWorkspaceBranchReports($arguments, $trustedContext);
        }

        if ($toolKey === 'vertical.records.read') {
            return $this->previewRecords($arguments, $trustedContext);
        }

        if ($toolKey === 'restaurant.table.availability.read') {
            return $this->previewRestaurantTableAvailability($arguments, $trustedContext);
        }

        if ($toolKey === 'hospitality.availability.read') {
            return $this->previewHospitalityAvailability($arguments, $trustedContext);
        }

        if ($toolKey === 'hospitality.calendar.availability.read') {
            return $this->previewHospitalityCalendarAvailability($arguments, $trustedContext);
        }

        if ($toolKey === 'hospitality.folios.summary.read') {
            return $this->previewHospitalityFolioSummary($arguments, $trustedContext);
        }

        if ($toolKey === 'gaming.station.availability.read') {
            return $this->previewGamingStationAvailability($arguments, $trustedContext);
        }

        if ($toolKey === 'hospitality.reports.read') {
            return $this->previewHospitalityReports($arguments, $trustedContext);
        }

        if ($toolKey === 'restaurant.reports.read') {
            return $this->previewRestaurantReports($arguments, $trustedContext);
        }

        if ($toolKey === 'gaming.reports.read') {
            return $this->previewGamingReports($arguments, $trustedContext);
        }

        $module = self::MODULES[$toolKey] ?? null;

        if ($module === null) {
            throw new AuthorizationException('The requested application read tool is unavailable.');
        }

        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, self::BRANCH_ARGUMENTS, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط فیلترهای شعبه مجاز هستند.',
                ]);
            }
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;

        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }

        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, $module['module']);

        $branchId = $this->resolveBranchId(
            $module['service'],
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        $data = match ($module['service']) {
            'hospitality' => $this->hospitality->pageData((int) $workspace->getKey(), $branchId, $actor),
            'restaurant' => $this->restaurant->pageData((int) $workspace->getKey(), $branchId, $actor),
            'gaming' => $this->gaming->pageData((int) $workspace->getKey(), $branchId, $actor),
            default => throw new AuthorizationException('The requested application module is unavailable.'),
        };

        return match ($module['service']) {
            'hospitality' => $this->hospitalitySummary($data),
            'restaurant' => $this->restaurantSummary($data),
            'gaming' => $this->gamingSummary($data),
            default => throw new AuthorizationException('The requested application module is unavailable.'),
        };
    }

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    /**
     * Expose only the active branch's raw-material warehouse selector and setting revision.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewRestaurantInventorySettings(array $arguments, array $trustedContext): array
    {
        if ($arguments !== []) {
            throw ValidationException::withMessages([
                'arguments' => 'این ابزار فقط تنظیم انبار شعبه فعال و پیش‌فرض قابل دسترس را می‌خواند.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'restaurant');

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! is_string($workspaceRole)
            || ! $this->permissions->allows($workspaceRole, 'restaurant.manage', (int) $workspace->getKey())) {
            throw new AuthorizationException('restaurant.manage is required to read inventory warehouse settings.');
        }

        // Match the exact default accessible branch used by VerticalOperationsActionToolProvider.
        $branchId = $this->restaurant->workspaceEntryBranchId((int) $workspace->getKey(), $actor);
        if ($branchId === null) {
            throw new AuthorizationException('An accessible active Restaurant branch is required.');
        }

        $data = $this->restaurant->pageData((int) $workspace->getKey(), $branchId, $actor);
        $inventory = is_array($data['restaurantInventory'] ?? null)
            ? $data['restaurantInventory']
            : [];

        if (($inventory['canManage'] ?? false) !== true) {
            throw new AuthorizationException('The active Workspace plan does not allow Restaurant inventory settings access.');
        }

        $warehouseOptions = collect($inventory['warehouses'] ?? [])
            ->filter(static fn (mixed $warehouse): bool => is_array($warehouse)
                && isset($warehouse['id'], $warehouse['name']))
            ->take(51)
            ->values();
        $truncated = $warehouseOptions->count() > 50;
        $warehouseOptions = $warehouseOptions->take(50);
        $currentWarehouseId = isset($inventory['warehouseId']) ? (int) $inventory['warehouseId'] : null;
        $currentWarehouse = $currentWarehouseId === null
            ? null
            : $warehouseOptions->firstWhere('id', $currentWarehouseId);
        $currentWarehouseName = $currentWarehouse['name'] ?? '';

        if ($currentWarehouseId !== null && $currentWarehouseName === '') {
            $currentWarehouseName = (string) DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->where('id', $currentWarehouseId)
                ->value('name');
        }

        return [
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'current_warehouse_name' => $this->safeLabel($currentWarehouseName),
            'setting_revision' => max(0, (int) ($inventory['settingRevision'] ?? 0)),
            'total_warehouses' => count($inventory['warehouses'] ?? []),
            'truncated' => $truncated,
            'warehouses' => $warehouseOptions->map(static fn (array $warehouse): array => [
                'selector_id' => (int) $warehouse['id'],
                'name' => mb_substr((string) $warehouse['name'], 0, 150, 'UTF-8'),
                'code' => mb_substr((string) ($warehouse['code'] ?? ''), 0, 40, 'UTF-8'),
            ])->values()->all(),
            'privacy' => 'Warehouse selector IDs are model-only. No stock quantities, valuations, product balances or internal setting IDs are returned.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewRestaurantTableAvailability(array $arguments, array $trustedContext): array
    {
        $allowed = [
            'starts_at', 'ends_at', 'party_size', 'area_id', 'limit',
            ...self::BRANCH_ARGUMENTS,
        ];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط بازه زمانی، تعداد نفرات، محدوده سالن و فیلترهای شعبه مجاز هستند.',
                ]);
            }
        }

        $startsAt = $arguments['starts_at'] ?? null;
        $endsAt = $arguments['ends_at'] ?? null;
        $partySize = $arguments['party_size'] ?? null;
        $areaId = $arguments['area_id'] ?? null;
        $limit = $arguments['limit'] ?? 20;

        $dateTimePattern = '/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}(?::\\d{2})?(?:Z|[+-]\\d{2}:\\d{2})$/D';
        if (! is_string($startsAt) || ! is_string($endsAt)
            || preg_match($dateTimePattern, $startsAt) !== 1
            || preg_match($dateTimePattern, $endsAt) !== 1) {
            throw ValidationException::withMessages([
                'starts_at' => 'زمان شروع و پایان باید تاریخ‌وساعت ISO-8601 همراه با منطقه زمانی باشند.',
            ]);
        }

        try {
            $start = CarbonImmutable::parse($startsAt)->utc();
            $end = CarbonImmutable::parse($endsAt)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'starts_at' => 'زمان شروع و پایان معتبر نیستند.',
            ]);
        }

        if ($end->lessThanOrEqualTo($start)
            || $start->lessThanOrEqualTo(now()->utc())
            || $start->diffInMinutes($end) > 1440) {
            throw ValidationException::withMessages([
                'ends_at' => 'بازه میز باید در آینده، مثبت و حداکثر ۲۴ ساعت باشد.',
            ]);
        }
        if (! is_int($partySize) || $partySize < 1 || $partySize > 100) {
            throw ValidationException::withMessages([
                'party_size' => 'تعداد نفرات باید عددی صحیح بین ۱ تا ۱۰۰ باشد.',
            ]);
        }
        if ($areaId !== null && (! is_int($areaId) || $areaId < 1)) {
            throw ValidationException::withMessages([
                'area_id' => 'انتخاب سالن معتبر نیست.',
            ]);
        }
        if (! is_int($limit) || $limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'limit' => 'تعداد میزهای درخواستی باید بین ۱ تا ۵۰ باشد.',
            ]);
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;
        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }
        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'restaurant');
        $branchId = $this->resolveBranchId(
            'restaurant',
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        $availability = $this->restaurant->tableAvailability(
            (int) $workspace->getKey(),
            $branchId,
            $actor,
            $startsAt,
            $endsAt,
            $partySize,
            $areaId,
            $limit,
        );

        return [
            'module' => 'restaurant',
            ...$availability,
        ];
    }

    private function previewHospitalityAvailability(array $arguments, array $trustedContext): array
    {
        $allowed = [
            'arrival_date', 'departure_date', 'guest_count', 'room_type_id',
            ...self::BRANCH_ARGUMENTS,
        ];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط تاریخ اقامت، تعداد مهمان، نوع اتاق و فیلترهای شعبه مجاز هستند.',
                ]);
            }
        }

        $arrival = $arguments['arrival_date'] ?? null;
        $departure = $arguments['departure_date'] ?? null;
        $guestCount = $arguments['guest_count'] ?? null;
        if (! is_string($arrival) || ! is_string($departure)
            || preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $arrival) !== 1
            || preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $departure) !== 1) {
            throw ValidationException::withMessages([
                'arrival_date' => 'تاریخ ورود و خروج باید با قالب YYYY-MM-DD ارسال شوند.',
            ]);
        }

        try {
            $arrivalDate = CarbonImmutable::createFromFormat('!Y-m-d', $arrival);
            $departureDate = CarbonImmutable::createFromFormat('!Y-m-d', $departure);
        } catch (\Throwable) {
            $arrivalDate = null;
            $departureDate = null;
        }
        if (! $arrivalDate || ! $departureDate
            || $arrivalDate->format('Y-m-d') !== $arrival
            || $departureDate->format('Y-m-d') !== $departure
            || $departureDate->lessThanOrEqualTo($arrivalDate)
            || $arrivalDate->diffInDays($departureDate) > 31) {
            throw ValidationException::withMessages([
                'departure_date' => 'بازه اقامت باید معتبر، غیرمعکوس و حداکثر ۳۱ شب باشد.',
            ]);
        }
        if (! is_int($guestCount) || $guestCount < 1 || $guestCount > 20) {
            throw ValidationException::withMessages([
                'guest_count' => 'تعداد مهمان باید عددی صحیح بین ۱ تا ۲۰ باشد.',
            ]);
        }

        $roomTypeId = $arguments['room_type_id'] ?? null;
        if ($roomTypeId !== null && (! is_int($roomTypeId) || $roomTypeId < 1)) {
            throw ValidationException::withMessages([
                'room_type_id' => 'انتخاب نوع اتاق معتبر نیست.',
            ]);
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;
        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }
        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'hospitality');
        $branchId = $this->resolveBranchId(
            'hospitality',
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        $availability = $this->hospitality->availability(
            (int) $workspace->getKey(),
            $branchId,
            $actor,
            $arrival,
            $departure,
            $guestCount,
            $roomTypeId,
        );

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canViewRates = $workspaceRole !== null
            && $this->permissions->allows((string) $workspaceRole, 'finance.view', (int) $workspace->getKey());

        $rooms = collect($availability['rooms'] ?? []);
        $roomTypes = $rooms
            ->groupBy(static fn (array $room): int => (int) ($room['roomTypeId'] ?? 0))
            ->take(30)
            ->map(function (Collection $typeRooms) use ($canViewRates): array {
                $first = $typeRooms->first() ?? [];
                $rates = $typeRooms
                    ->flatMap(static fn (array $room) => collect($room['rates'] ?? []))
                    ->unique(static fn (array $rate): string => (string) ($rate['id'] ?? ''))
                    ->take(5)
                    ->map(static function (array $rate) use ($canViewRates): array {
                        $item = [
                            'name' => mb_substr((string) ($rate['name'] ?? ''), 0, 100, 'UTF-8'),
                            'minimum_nights' => max(1, (int) ($rate['minimumNights'] ?? 1)),
                            'maximum_occupancy' => max(1, (int) ($rate['maxOccupancy'] ?? 1)),
                        ];
                        if ($canViewRates) {
                            $item['nightly_rate'] = Decimal::add('0', (string) ($rate['nightlyRate'] ?? '0'));
                            $item['currency'] = strtoupper(mb_substr((string) ($rate['currency'] ?? ''), 0, 3, 'UTF-8'));
                        }

                        return $item;
                    })->values()->all();

                return [
                    'room_type_name' => mb_substr((string) ($first['roomTypeName'] ?? ''), 0, 120, 'UTF-8'),
                    'room_capacity' => max(0, (int) ($first['capacity'] ?? 0)),
                    'available_rooms' => $typeRooms->count(),
                    'rates' => $rates,
                ];
            })->values()->all();

        return [
            'module' => 'hospitality',
            'branch_name' => (string) data_get($availability, 'branch.name', ''),
            'arrival_date' => (string) ($availability['arrivalDate'] ?? $arrival),
            'departure_date' => (string) ($availability['departureDate'] ?? $departure),
            'nights' => max(0, (int) ($availability['nights'] ?? 0)),
            'guest_count' => $guestCount,
            'room_types' => $roomTypes,
            'available_room_count' => $rooms->count(),
            'rates_include_amounts' => $canViewRates,
            'availability_is_snapshot' => true,
            'notice' => 'این نتیجه فقط وضعیت ظرفیت در لحظه خواندن است؛ هنگام ثبت رزرو، ظرفیت و تعرفه دوباره در سرویس اصلی بررسی می‌شوند.',
            'privacy' => 'Guest identities, contacts, room numbers, internal selectors and booking/payment records are not returned.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewHospitalityCalendarAvailability(array $arguments, array $trustedContext): array
    {
        $allowed = [
            'start_date', 'end_date', 'guest_count',
            ...self::BRANCH_ARGUMENTS,
        ];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط بازه تقویم، تعداد مهمان و فیلترهای شعبه مجاز هستند.',
                ]);
            }
        }

        $start = $arguments['start_date'] ?? null;
        $end = $arguments['end_date'] ?? null;
        $guestCount = $arguments['guest_count'] ?? null;
        if (! is_string($start) || ! is_string($end)
            || preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $start) !== 1
            || preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $end) !== 1) {
            throw ValidationException::withMessages([
                'start_date' => 'تاریخ شروع و پایان باید با قالب YYYY-MM-DD ارسال شوند.',
            ]);
        }

        try {
            $startDate = CarbonImmutable::createFromFormat('!Y-m-d', $start);
            $endDate = CarbonImmutable::createFromFormat('!Y-m-d', $end);
        } catch (\Throwable) {
            $startDate = null;
            $endDate = null;
        }
        if (! $startDate || ! $endDate
            || $startDate->format('Y-m-d') !== $start
            || $endDate->format('Y-m-d') !== $end
            || $endDate->lessThan($startDate)
            || $start < CarbonImmutable::now('UTC')->toDateString()
            || $startDate->diffInDays($endDate) > 70) {
            throw ValidationException::withMessages([
                'end_date' => 'بازه تقویم باید معتبر، غیرمعکوس و حداکثر ۷۰ روز باشد.',
            ]);
        }
        if (! is_int($guestCount) || $guestCount < 1 || $guestCount > 20) {
            throw ValidationException::withMessages([
                'guest_count' => 'تعداد مهمان باید عددی صحیح بین ۱ تا ۲۰ باشد.',
            ]);
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;
        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }
        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'hospitality');
        $branchId = $this->resolveBranchId(
            'hospitality',
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        $calendar = $this->hospitality->calendarAvailability(
            (int) $workspace->getKey(),
            $branchId,
            $actor,
            $start,
            $end,
            $guestCount,
        );
        $resolvedBranchName = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($branchId)
            ->value('name');

        return [
            'module' => 'hospitality',
            'branch_name' => mb_substr((string) ($resolvedBranchName ?? ''), 0, 160, 'UTF-8'),
            'start_date' => (string) ($calendar['startDate'] ?? $start),
            'end_date' => (string) ($calendar['endDate'] ?? $end),
            'guest_count' => $guestCount,
            'blocked_dates' => array_values(array_slice(
                is_array($calendar['blockedDates'] ?? null) ? $calendar['blockedDates'] : [],
                0,
                71,
            )),
            'calendar_is_snapshot' => true,
            'notice' => 'این تقویم راهنمای ظرفیت در لحظه خواندن است؛ بررسی کامل اقامت و رزرو باید دوباره در سرویس اصلی انجام شود.',
            'privacy' => 'Guest identities, contacts, room numbers, internal selectors and booking/payment records are not returned.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewGamingStationAvailability(array $arguments, array $trustedContext): array
    {
        $allowed = [
            'starts_at', 'ends_at', 'device_type', 'party_size', 'limit',
            ...self::BRANCH_ARGUMENTS,
        ];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط بازه زمانی، نوع دستگاه، تعداد نفرات، سقف نتیجه و فیلترهای شعبه مجاز هستند.',
                ]);
            }
        }

        $startsAt = $arguments['starts_at'] ?? null;
        $endsAt = $arguments['ends_at'] ?? null;
        $deviceType = $arguments['device_type'] ?? null;
        $partySize = $arguments['party_size'] ?? null;
        $limit = $arguments['limit'] ?? 20;
        $dateTimePattern = '/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}(?::\\d{2})?(?:Z|[+-]\\d{2}:\\d{2})$/D';

        if (! is_string($startsAt) || ! is_string($endsAt)
            || preg_match($dateTimePattern, $startsAt) !== 1
            || preg_match($dateTimePattern, $endsAt) !== 1) {
            throw ValidationException::withMessages([
                'starts_at' => 'زمان شروع و پایان باید تاریخ‌وساعت ISO-8601 همراه با منطقه زمانی باشند.',
            ]);
        }
        try {
            $start = CarbonImmutable::parse($startsAt)->utc();
            $end = CarbonImmutable::parse($endsAt)->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'starts_at' => 'زمان شروع و پایان معتبر نیستند.',
            ]);
        }

        if ($end->lessThanOrEqualTo($start)
            || $start->lessThanOrEqualTo(now()->utc())
            || $start->diffInMinutes($end) > 1440) {
            throw ValidationException::withMessages([
                'ends_at' => 'بازه ایستگاه باید در آینده، مثبت و حداکثر ۲۴ ساعت باشد.',
            ]);
        }
        if (! is_string($deviceType)
            || preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', strtolower(trim($deviceType))) !== 1) {
            throw ValidationException::withMessages([
                'device_type' => 'نوع دستگاه معتبر نیست.',
            ]);
        }
        if (! is_int($partySize) || $partySize < 1 || $partySize > 50) {
            throw ValidationException::withMessages([
                'party_size' => 'تعداد نفرات باید عددی صحیح بین ۱ تا ۵۰ باشد.',
            ]);
        }
        if (! is_int($limit) || $limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'limit' => 'تعداد ایستگاه‌های درخواستی باید بین ۱ تا ۵۰ باشد.',
            ]);
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;
        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }
        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'gaming');
        $branchId = $this->resolveBranchId(
            'gaming',
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        $availability = $this->gaming->stationAvailability(
            (int) $workspace->getKey(),
            $branchId,
            $actor,
            $startsAt,
            $endsAt,
            $deviceType,
            $partySize,
            $limit,
        );

        return [
            'module' => 'gaming',
            ...$availability,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewHospitalityFolioSummary(array $arguments, array $trustedContext): array
    {
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, self::BRANCH_ARGUMENTS, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط فیلترهای شعبه برای خلاصه فولیو مجاز هستند.',
                ]);
            }
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;

        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }

        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'hospitality');
        $branchId = $this->resolveBranchId(
            'hospitality',
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        return $this->hospitality->folioSummaryData(
            (int) $workspace->getKey(),
            $branchId,
            $actor,
        );
    }

    private function previewHospitalityReports(array $arguments, array $trustedContext): array
    {
        $context = $this->reportReadContext($arguments, $trustedContext, 'hospitality');
        $workspace = $context['workspace'];
        $actor = $context['actor'];
        $branchId = (int) $context['branch_id'];
        $workspaceId = (int) $workspace->getKey();

        $report = $this->hospitality->reportData(
            $workspaceId,
            $branchId,
            $actor,
            $context['from'],
            $context['to'],
        );

        // Reuse the report page's financial aggregation instead of introducing a
        // second definition of deposits, cash receipts and legacy settlements.
        // The builder independently checks finance.view/finance.manage and pins
        // the exact report branch and date window before returning any amounts.
        $financialReport = app(BuildVerticalOperationalReport::class)->execute(
            'hospitality',
            $workspaceId,
            $branchId,
            $actor,
            [
                'from' => $context['from'],
                'to' => $context['to'],
            ],
        );
        $financialDetailsAvailable = (bool) ($financialReport['canViewFinancials'] ?? false);
        $financialTotals = $financialDetailsAvailable
            ? collect($financialReport['financialTotals'] ?? [])
                ->take(20)
                ->filter(static fn (array $total): bool => preg_match('/^[A-Z]{3}$/', strtoupper((string) ($total['currency'] ?? ''))) === 1)
                ->map(static fn (array $total): array => [
                    'currency' => strtoupper((string) $total['currency']),
                    'gross_amount' => (string) ($total['amount'] ?? '0.0000'),
                    'gross_count' => max(0, (int) ($total['count'] ?? 0)),
                    'refund_amount' => (string) ($total['refund_amount'] ?? '0.0000'),
                    'refund_count' => max(0, (int) ($total['refund_count'] ?? 0)),
                    'net_amount' => (string) ($total['net_amount'] ?? $total['amount'] ?? '0.0000'),
                ])
                ->values()
                ->all()
            : [];

        return [
            'module' => 'hospitality',
            ...$report,
            'financial_details_available' => $financialDetailsAvailable,
            'financial_totals' => $financialTotals,
            'financial_note' => $financialDetailsAvailable
                ? 'مبالغ ناخالص شامل پیش‌پرداخت‌ها و دریافت‌های ثبت‌شده است؛ بازپرداخت‌های ثبت‌شده کسر شده‌اند. خالص جریان نقد ثبت‌شده، درآمد شناسایی‌شده یا سود خالص نیست. ارزها جدا هستند.'
                : 'برای مشاهده جمع‌های مالی گزارش هتل، مجوز finance.view یا finance.manage لازم است.',
            'privacy' => 'گزارش عملیاتی و مالی فقط به شعبه و بازه درخواستی محدود است. جمع‌های مالی در صورت وجود مجوز، فقط به تفکیک ارز برگردانده می‌شوند؛ هویت و اطلاعات تماس مهمان، شماره اتاق، شناسه رزرو/دفتر، ردیف‌های پرداخت، اطلاعات حساب و یادداشت خصوصی هرگز برگردانده نمی‌شوند.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewRestaurantReports(array $arguments, array $trustedContext): array
    {
        $context = $this->reportReadContext($arguments, $trustedContext, 'restaurant');
        $workspace = $context['workspace'];
        $actor = $context['actor'];
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $context['branch_id'];

        $report = $this->restaurant->reportData(
            $workspaceId,
            $branchId,
            $actor,
            $context['from'],
            $context['to'],
        );

        // Reuse the report page's settled-payment aggregation and its independent
        // finance/branch authorization. Never derive financial values from order
        // or bill rows inside the AI provider.
        $financialReport = app(BuildVerticalOperationalReport::class)->execute(
            'restaurant',
            $workspaceId,
            $branchId,
            $actor,
            [
                'from' => $context['from'],
                'to' => $context['to'],
            ],
        );
        $financialDetailsAvailable = (bool) ($financialReport['canViewFinancials'] ?? false);
        $financialTotals = $financialDetailsAvailable
            ? collect($financialReport['financialTotals'] ?? [])
                ->take(20)
                ->filter(static fn (array $total): bool => preg_match('/^[A-Z]{3}$/', strtoupper((string) ($total['currency'] ?? ''))) === 1)
                ->map(static fn (array $total): array => [
                    'currency' => strtoupper((string) $total['currency']),
                    'settled_amount' => Decimal::add('0.0000', (string) ($total['amount'] ?? '0.0000')),
                    'settlement_count' => max(0, (int) ($total['count'] ?? 0)),
                ])
                ->values()
                ->all()
            : [];

        return [
            'module' => 'restaurant',
            ...$report,
            'financial_details_available' => $financialDetailsAvailable,
            'financial_totals' => $financialTotals,
            'financial_note' => $financialDetailsAvailable
                ? 'مبالغ فقط جمع تسویه‌های ثبت‌شده در بازه و شعبهٔ گزارش هستند؛ این جمع‌ها لزوماً درآمد شناسایی‌شده یا سود خالص نیستند. ارزها جدا هستند.'
                : 'برای مشاهده جمع تسویه‌های مالی گزارش رستوران، مجوز finance.view یا finance.manage لازم است.',
            'privacy' => 'گزارش فقط به شعبه و بازه درخواستی محدود است. در صورت مجوز مالی فقط جمع تسویه‌های ثبت‌شده به تفکیک ارز برگردانده می‌شوند؛ هویت و اطلاعات تماس مهمان، یادداشت خصوصی، محتوای سفارش، ردیف فاکتور/پرداخت، اطلاعات حساب و شناسه‌های داخلی هرگز برگردانده نمی‌شوند.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array{actor: User, tenant: Tenant, workspace: Workspace, branch_id: int, from: string, to: string}
     */
    private function reportReadContext(array $arguments, array $trustedContext, string $module): array
    {
        $allowed = ['from', 'to', ...self::BRANCH_ARGUMENTS];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط بازه گزارش و فیلترهای شعبه مجاز هستند.',
                ]);
            }
        }

        $from = $arguments['from'] ?? null;
        $to = $arguments['to'] ?? null;
        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;

        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }

        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        if (! is_string($from) || ! is_string($to)) {
            throw ValidationException::withMessages([
                'from' => 'تاریخ شروع و پایان گزارش الزامی است.',
            ]);
        }

        try {
            $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to);
        } catch (\Throwable) {
            $fromDate = null;
            $toDate = null;
        }

        if (! $fromDate
            || ! $toDate
            || $fromDate->format('Y-m-d') !== $from
            || $toDate->format('Y-m-d') !== $to
            || $toDate->lessThan($fromDate)
            || $fromDate->diffInDays($toDate) > 93) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش باید معتبر، غیرمعکوس و حداکثر ۹۳ روز باشد.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, $module);
        $branchId = $this->resolveBranchId(
            $module,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        return [
            'actor' => $actor,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'branch_id' => $branchId,
            'from' => $from,
            'to' => $to,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewWorkspaceBranchReports(array $arguments, array $trustedContext): array
    {
        $allowed = ['from', 'to', 'status'];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط بازه زمانی و وضعیت شعبه برای گزارش مجاز است.',
                ]);
            }
        }

        $to = $arguments['to'] ?? now()->toDateString();
        $from = $arguments['from'] ?? now()->subDays(29)->toDateString();
        $fromDate = $this->strictReportDate($from, 'from');
        $toDate = $this->strictReportDate($to, 'to');

        if ($fromDate->greaterThan($toDate) || $fromDate->diffInDays($toDate) > 92) {
            throw ValidationException::withMessages([
                'to' => 'بازه گزارش شعب باید غیرمعکوس و حداکثر ۹۳ روز باشد.',
            ]);
        }

        $status = $arguments['status'] ?? null;
        if ($status !== null && ! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت شعبه برای گزارش معتبر نیست.',
            ]);
        }

        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $filters = [
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'per_page' => 50,
        ];
        if ($status !== null) {
            $filters['status'] = $status;
        }

        $report = app(BuildOrganizationBranchReport::class)->execute($workspace, $actor, $filters);
        $summary = $report['summary'] ?? [];
        $canViewFinancials = ($report['canViewFinancials'] ?? false) === true;
        $branchesPaginator = $report['branches'] ?? null;

        if (! $branchesPaginator instanceof LengthAwarePaginator) {
            throw new AuthorizationException('The branch report service returned an unsupported result.');
        }

        $branches = [];
        foreach ($branchesPaginator->items() as $branch) {
            $metrics = (array) ($branch->metrics ?? []);
            $item = [
                'name' => $this->safeLabel($branch->name ?? null),
                'status' => in_array(($branch->status ?? null), ['active', 'inactive'], true)
                    ? (string) $branch->status
                    : 'inactive',
                'active_staff' => max(0, (int) ($metrics['uniqueStaff'] ?? 0)),
                'sales_count' => max(0, (int) ($metrics['salesCount'] ?? 0)),
                'purchase_orders' => max(0, (int) ($metrics['purchaseOrders'] ?? 0)),
                'restaurant_orders' => max(0, (int) ($metrics['restaurantOrders'] ?? 0)),
                'gaming_sessions' => max(0, (int) ($metrics['gamingSessions'] ?? 0)),
                'inventory_movements' => max(0, (int) ($metrics['inventoryMovements'] ?? 0)),
                'incoming_transfers' => max(0, (int) ($metrics['incomingTransfers'] ?? 0)),
                'outgoing_transfers' => max(0, (int) ($metrics['outgoingTransfers'] ?? 0)),
            ];

            if ($canViewFinancials) {
                $item['sales_by_currency'] = collect($metrics['sales'] ?? [])
                    ->map(fn (array $row): array => [
                        'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                        'count' => max(0, (int) ($row['count'] ?? 0)),
                        'amount' => (string) ($row['amount'] ?? '0'),
                    ])->values()->all();
                $item['financial_by_currency'] = collect($metrics['financial'] ?? [])
                    ->map(fn (array $row): array => [
                        'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                        'income' => (string) ($row['income'] ?? '0'),
                        'expense' => (string) ($row['expense'] ?? '0'),
                        'net' => (string) ($row['net'] ?? '0'),
                    ])->values()->all();
            }

            $branches[] = $item;
        }

        $result = [
            'workspace_name' => $this->safeLabel(data_get($report, 'workspace.name')),
            'organization_name' => $this->safeLabel(data_get($report, 'organization.name')),
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'total_branches' => max(0, (int) ($summary['totalBranches'] ?? 0)),
            'active_branches' => max(0, (int) ($summary['activeBranches'] ?? 0)),
            'inactive_branches' => max(0, (int) ($summary['inactiveBranches'] ?? 0)),
            'active_staff' => max(0, (int) ($summary['activeStaff'] ?? 0)),
            'sales_count' => max(0, (int) ($summary['salesCount'] ?? 0)),
            'purchase_orders' => max(0, (int) ($summary['purchaseOrders'] ?? 0)),
            'restaurant_orders' => max(0, (int) ($summary['restaurantOrders'] ?? 0)),
            'gaming_sessions' => max(0, (int) ($summary['gamingSessions'] ?? 0)),
            'inventory_movements' => max(0, (int) ($summary['inventoryMovements'] ?? 0)),
            'incoming_transfers' => max(0, (int) ($summary['incomingTransfers'] ?? 0)),
            'outgoing_transfers' => max(0, (int) ($summary['outgoingTransfers'] ?? 0)),
            'transfers' => [
                'total' => max(0, (int) data_get($summary, 'transfers.total', 0)),
                'completed' => max(0, (int) data_get($summary, 'transfers.completed', 0)),
                'in_progress' => max(0, (int) data_get($summary, 'transfers.inProgress', 0)),
                'rejected' => max(0, (int) data_get($summary, 'transfers.rejected', 0)),
                'cancelled' => max(0, (int) data_get($summary, 'transfers.cancelled', 0)),
            ],
            'branches' => $branches,
            'branches_returned' => count($branches),
            'truncated' => $branchesPaginator->total() > count($branches),
        ];

        if ($canViewFinancials) {
            $result['sales_by_currency'] = collect($summary['salesByCurrency'] ?? [])
                ->map(fn (array $row): array => [
                    'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                    'count' => max(0, (int) ($row['count'] ?? 0)),
                    'amount' => (string) ($row['amount'] ?? '0'),
                ])->values()->all();
            $result['financial_by_currency'] = collect($summary['financialByCurrency'] ?? [])
                ->map(fn (array $row): array => [
                    'currency' => strtoupper(mb_substr((string) ($row['currency'] ?? ''), 0, 3, 'UTF-8')),
                    'income' => (string) ($row['income'] ?? '0'),
                    'expense' => (string) ($row['expense'] ?? '0'),
                    'net' => (string) ($row['net'] ?? '0'),
                ])->values()->all();
        }

        return $result;
    }

    private function strictReportDate(mixed $value, string $field): CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'تاریخ باید با قالب YYYY-MM-DD ارسال شود.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $field => 'تاریخ گزارش معتبر نیست.',
            ]);
        }

        return $date;
    }

    private function hasBranchReportAssignment(Workspace $workspace, User $actor): bool
    {
        $organizationId = DB::table('organizations')
            ->where('tenant_id', $this->tenantContext->id())
            ->where('workspace_id', $workspace->getKey())
            ->value('id');

        if (! $organizationId) {
            return false;
        }

        return DB::table('branch_memberships as memberships')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'memberships.branch_id')
                    ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                    ->on('branches.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $this->tenantContext->id())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.user_id', $actor->getKey())
            ->where('memberships.status', 'active')
            ->whereIn('memberships.role', ['branch_manager', 'organization_manager'])
            ->where('branches.organization_id', $organizationId)
            ->exists();
    }

    /**
     * Read the existing Store aggregate report without exposing the underlying
     * sales, purchase, customer or payment records.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreReport(array $arguments, array $trustedContext): array
    {
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, ['from', 'to'], true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط بازه زمانی برای گزارش فروشگاه مجاز است.',
                ]);
            }
        }

        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $to = $this->strictReportDate($arguments['to'] ?? now()->toDateString(), 'to');
        $from = $this->strictReportDate($arguments['from'] ?? now()->subDays(29)->toDateString(), 'from');

        if ($from->greaterThan($to) || $from->diffInDays($to) > 92) {
            throw ValidationException::withMessages([
                'to' => 'بازه گزارش فروشگاه باید غیرمعکوس و حداکثر ۹۳ روز باشد.',
            ]);
        }

        $report = app(BuildVerticalOperationalReport::class)->execute(
            'store',
            (int) $workspace->getKey(),
            null,
            $actor,
            [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
        );

        $metrics = collect($report['metrics'] ?? [])
            ->take(4)
            ->map(static fn (array $metric): array => [
                'label' => mb_substr((string) ($metric['label'] ?? ''), 0, 120, 'UTF-8'),
                'value' => mb_substr((string) ($metric['value'] ?? '0'), 0, 40, 'UTF-8'),
                'hint' => mb_substr((string) ($metric['hint'] ?? ''), 0, 180, 'UTF-8'),
            ])
            ->values()
            ->all();

        $dailySalesTrend = collect($report['trend'] ?? [])
            ->take(31)
            ->map(static fn (array $point): array => [
                'date' => mb_substr((string) ($point['label'] ?? ''), 0, 10, 'UTF-8'),
                'count' => max(0, (int) ($point['count'] ?? 0)),
            ])
            ->values()
            ->all();

        $topSellingProducts = collect($report['breakdown'] ?? [])
            ->take(8)
            ->map(static fn (array $item): array => [
                'name' => mb_substr((string) ($item['name'] ?? ''), 0, 180, 'UTF-8'),
                'quantity' => mb_substr((string) ($item['quantity'] ?? '0'), 0, 40, 'UTF-8'),
            ])
            ->values()
            ->all();

        $canViewFinancials = ($report['canViewFinancials'] ?? false) === true;
        $financialTotals = $canViewFinancials
            ? collect($report['financialTotals'] ?? [])
                ->take(20)
                ->map(static fn (array $total): array => [
                    'currency' => strtoupper(mb_substr((string) ($total['currency'] ?? ''), 0, 3, 'UTF-8')),
                    'amount' => mb_substr((string) ($total['amount'] ?? '0'), 0, 40, 'UTF-8'),
                    'count' => max(0, (int) ($total['count'] ?? 0)),
                ])
                ->values()
                ->all()
            : [];

        return [
            'workspace_name' => mb_substr((string) data_get($report, 'workspace.name', ''), 0, 180, 'UTF-8'),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'metrics' => $metrics,
            'daily_sales_trend' => $dailySalesTrend,
            'top_selling_products' => $topSellingProducts,
            'financial_totals' => $financialTotals,
            'financial_note' => $canViewFinancials
                ? mb_substr((string) ($report['financialNote'] ?? ''), 0, 240, 'UTF-8')
                : 'Financial totals are omitted because the current role does not have the required finance permission.',
        ];
    }

    private function canReadStorePriceLists(User $actor, Workspace $workspace): bool
    {
        try {
            $this->profileAccess->assertSupportsModule($workspace, 'store');
        } catch (AuthorizationException) {
            return false;
        }

        $role = DB::table('workspace_user')
            ->where('tenant_id', $this->tenantContext->id())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (is_string($role)
            && $this->permissions->allows($role, 'operations.view', (int) $workspace->getKey())) {
            return true;
        }

        return DB::table('branch_memberships')
            ->where('tenant_id', $this->tenantContext->id())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();
    }

    private function canSeeStoreReport(User $actor, Workspace $workspace): bool
    {
        try {
            $this->profileAccess->assertSupportsModule($workspace, 'store');
        } catch (AuthorizationException) {
            return false;
        }

        $role = DB::table('workspace_user')
            ->where('tenant_id', $this->tenantContext->id())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (is_string($role) && (
            $this->permissions->allows($role, 'reports.view', (int) $workspace->getKey())
            || $this->permissions->allows($role, 'operations.view', (int) $workspace->getKey())
        )) {
            return true;
        }

        return $this->hasBranchReportAssignment($workspace, $actor);
    }

    private function previewGamingReports(array $arguments, array $trustedContext): array
    {
        $allowed = ['from', 'to', ...self::BRANCH_ARGUMENTS];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(['arguments' => 'فقط بازه گزارش و فیلترهای شعبه مجاز هستند.']);
            }
        }

        $from = $arguments['from'] ?? null;
        $to = $arguments['to'] ?? null;
        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;
        foreach (['branch_name' => [$branchName, 150], 'branch_city' => [$branchCity, 100], 'branch_province' => [$branchProvince, 100]] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([$field => 'مقدار فیلتر شعبه معتبر نیست.']);
            }
        }
        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages(['branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.']);
        }
        if (! is_string($from) || ! is_string($to)) {
            throw ValidationException::withMessages(['from' => 'تاریخ شروع و پایان گزارش الزامی است.']);
        }

        try {
            $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to);
        } catch (\Throwable) {
            $fromDate = null;
            $toDate = null;
        }

        if (! $fromDate || ! $toDate || $fromDate->format('Y-m-d') !== $from || $toDate->format('Y-m-d') !== $to || $toDate->lessThan($fromDate) || $fromDate->diffInDays($toDate) > 93) {
            throw ValidationException::withMessages(['from' => 'بازه گزارش باید معتبر، غیرمعکوس و حداکثر ۹۳ روز باشد.']);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, 'gaming');
        $branchId = $this->resolveBranchId(
            'gaming',
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );
        $report = $this->gaming->reportData((int) $workspace->getKey(), $branchId, $actor, $from, $to);

        return [
            'module' => 'gaming',
            'branch_name' => (string) data_get($report, 'branch.name', ''),
            'filters' => data_get($report, 'filters', []),
            'summary' => data_get($report, 'summary', []),
            'financial' => data_get($report, 'financial'),
            'generated_at' => data_get($report, 'generatedAt'),
            'privacy' => 'Only aggregate completed-session metrics are returned. Financial totals are included only when finance.view is authorized; player identities and individual result rows are never returned.',
        ];
    }

    private function workspaceScope(array $trustedContext): ?array
    {
        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            return null;
        }

        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            return null;
        }

        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();

        if (
            $tenantId < 1
            || $workspaceId < 1
            || (int) $workspace->tenant_id !== $tenantId
            || $this->tenantContext->id() !== $tenantId
            || $this->workspaceContext->id() !== $workspaceId
            || (isset($trustedContext['tenant_id']) && (int) $trustedContext['tenant_id'] !== $tenantId)
            || (isset($trustedContext['workspace_id']) && (int) $trustedContext['workspace_id'] !== $workspaceId)
        ) {
            return null;
        }

        $workspaceIsAvailable = DB::table('workspaces')
            ->where('id', $workspaceId)
            ->where('tenant_id', $tenantId)
            ->where('type', 'business')
            ->whereNull('archived_at')
            ->exists();
        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $tenantMembershipIsActive = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();
        $workspaceMembershipIsActive = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $workspaceIsAvailable || ! $accountIsEnabled || ! $tenantMembershipIsActive || ! $workspaceMembershipIsActive) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active workspace conversation is required.');
    }

    private function defaultBranchId(string $service, int $workspaceId, User $actor): ?int
    {
        $branchId = match ($service) {
            'hospitality' => $this->hospitality->workspaceEntryBranchId($workspaceId, $actor),
            'restaurant' => $this->restaurant->workspaceEntryBranchId($workspaceId, $actor),
            'gaming' => $this->gaming->workspaceEntryBranchId($workspaceId, $actor),
            default => null,
        };

        return $branchId === null ? null : (int) $branchId;
    }

    private function resolveBranchId(
        string $service,
        int $tenantId,
        int $workspaceId,
        User $actor,
        mixed $branchName,
        mixed $branchCity,
        mixed $branchProvince,
    ): int {
        if ($branchName === null) {
            $branchId = $this->defaultBranchId($service, $workspaceId, $actor);

            if ($branchId === null) {
                throw ValidationException::withMessages([
                    'branch_name' => 'در این فضای کاری شعبه فعالی در محدوده دسترسی شما وجود ندارد.',
                ]);
            }

            return $branchId;
        }

        $query = Branch::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->where('name', trim($branchName));

        if (is_string($branchCity)) {
            $query->where('city', trim($branchCity));
        }

        if (is_string($branchProvince)) {
            $query->where('province', trim($branchProvince));
        }

        $matches = $query->limit(2)->get(['id']);

        if ($matches->count() !== 1) {
            throw ValidationException::withMessages([
                'branch_name' => $matches->isEmpty()
                    ? 'شعبه فعال با این مشخصات در فضای کاری جاری پیدا نشد.'
                    : 'نام شعبه تکراری است؛ شهر یا استان دقیق آن را نیز مشخص کنید.',
            ]);
        }

        // Each vertical service independently rechecks branch membership,
        // workspace membership, module state, and current tenant before returning data.
        return (int) $matches->first()->getKey();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function hospitalitySummary(array $data): array
    {
        $rooms = collect($data['rooms'] ?? []);
        $reservations = collect($data['reservations'] ?? []);
        $stays = collect($data['stays'] ?? []);
        $tasks = collect($data['tasks'] ?? []);

        return [
            'module' => 'hospitality',
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'rooms' => [
                'sample_count' => $rooms->count(),
                'by_operational_status' => $this->statusCounts($rooms, 'operational_status'),
            ],
            'reservations' => [
                'recent_sample_count' => $reservations->count(),
                'by_status' => $this->statusCounts($reservations, 'status'),
                'sample_limit' => 200,
            ],
            'stays' => [
                'recent_sample_count' => $stays->count(),
                'by_status' => $this->statusCounts($stays, 'status'),
                'sample_limit' => 200,
            ],
            'housekeeping_tasks' => [
                'recent_sample_count' => $tasks->count(),
                'by_status' => $this->statusCounts($tasks, 'status'),
                'sample_limit' => 200,
            ],
            'privacy' => 'Guest names, contact details, stay notes and individual financial amounts are intentionally excluded.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function restaurantSummary(array $data): array
    {
        $orders = collect($data['orders'] ?? []);
        $menuItems = collect($data['menuItems'] ?? []);
        $tables = collect($data['tables'] ?? []);
        $arrivedReservations = collect($data['arrivedReservations'] ?? []);
        $inventory = is_array($data['restaurantInventory'] ?? null) ? $data['restaurantInventory'] : [];
        $products = collect($inventory['products'] ?? []);

        return [
            'module' => 'restaurant',
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'orders' => [
                'recent_sample_count' => $orders->count(),
                'by_status' => $this->statusCounts($orders, 'status'),
                'sample_limit' => 100,
            ],
            'menu' => [
                'category_count' => collect($data['menuCategories'] ?? [])->count(),
                'item_count' => $menuItems->count(),
                'available_item_count' => $menuItems->filter(
                    static fn (mixed $item): bool => (bool) data_get($item, 'is_available', false),
                )->count(),
            ],
            'dining_tables' => [
                'count' => $tables->count(),
                'by_status' => $this->statusCounts($tables, 'status'),
            ],
            'currently_arrived_reservations_sample_count' => $arrivedReservations->count(),
            'inventory' => [
                'product_sample_count' => $products->count(),
                'sample_limit' => 100,
            ],
            'privacy' => 'Guest details, order notes, employee details and individual payment data are intentionally excluded.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function gamingSummary(array $data): array
    {
        $stations = collect($data['stations'] ?? []);
        $sessions = collect($data['sessions'] ?? []);

        return [
            'module' => 'gaming',
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'stations' => [
                'count' => $stations->count(),
                'by_status' => $this->statusCounts($stations, 'status'),
            ],
            'sessions' => [
                'recent_sample_count' => $sessions->count(),
                'by_status' => $this->statusCounts($sessions, 'status'),
                'active_count' => $sessions->filter(
                    static fn (mixed $session): bool => data_get($session, 'status') === 'active',
                )->count(),
                'sample_limit' => 100,
            ],
            'catalog' => [
                'tariff_count' => collect($data['tariffs'] ?? [])->count(),
                'time_package_count' => collect($data['timePackages'] ?? [])->count(),
                'service_count' => collect($data['catalogServices'] ?? [])->count(),
            ],
            'privacy' => 'Player details, result histories, payment records and individual financial amounts are intentionally excluded.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewRecords(array $arguments, array $trustedContext): array
    {
        $moduleKey = $arguments['module'] ?? null;
        $section = $arguments['section'] ?? null;
        $limit = $arguments['limit'] ?? 20;
        $module = null;

        foreach (self::MODULES as $candidate) {
            if (($candidate['module'] ?? null) === $moduleKey) {
                $module = $candidate;
                break;
            }
        }

        if (! is_array($module)
            || ! is_string($section)
            || ! in_array($section, $module['sections'], true)) {
            throw new AuthorizationException('The requested module section is not available in this Workspace profile.');
        }

        if (! is_int($limit) || $limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'limit' => 'حد تعداد رکوردها باید بین ۱ تا ۵۰ باشد.',
            ]);
        }

        $allowedArguments = [
            'module',
            'section',
            'limit',
            ...self::BRANCH_ARGUMENTS,
        ];

        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowedArguments, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'یکی از فیلترهای ارسالی پشتیبانی نمی‌شود.',
                ]);
            }
        }

        $branchName = $arguments['branch_name'] ?? null;
        $branchCity = $arguments['branch_city'] ?? null;
        $branchProvince = $arguments['branch_province'] ?? null;

        foreach ([
            'branch_name' => [$branchName, 150],
            'branch_city' => [$branchCity, 100],
            'branch_province' => [$branchProvince, 100],
        ] as $field => [$value, $maximum]) {
            if ($value !== null && (! is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum)) {
                throw ValidationException::withMessages([
                    $field => 'مقدار فیلتر شعبه معتبر نیست.',
                ]);
            }
        }

        if (($branchCity !== null || $branchProvince !== null) && $branchName === null) {
            throw ValidationException::withMessages([
                'branch_name' => 'برای استفاده از شهر یا استان، نام دقیق شعبه را نیز وارد کنید.',
            ]);
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->profileAccess->assertSupportsModule($workspace, $module['module']);

        $branchId = $this->resolveBranchId(
            $module['service'],
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $actor,
            $branchName,
            $branchCity,
            $branchProvince,
        );

        $data = match ($module['service']) {
            'hospitality' => $this->hospitality->pageData((int) $workspace->getKey(), $branchId, $actor),
            'restaurant' => in_array($section, ['reservations', 'waitlist'], true)
                ? ($section === 'waitlist'
                    ? $this->restaurant->waitlistData((int) $workspace->getKey(), $branchId, $actor)
                    : $this->restaurant->reservationsData((int) $workspace->getKey(), $branchId, $actor))
                : $this->restaurant->pageData((int) $workspace->getKey(), $branchId, $actor),
            'gaming' => in_array($section, ['reservations', 'waitlist'], true)
                ? ($section === 'waitlist'
                    ? $this->gaming->waitlistData((int) $workspace->getKey(), $branchId, $actor)
                    : $this->gaming->reservationsData((int) $workspace->getKey(), $branchId, $actor))
                : $this->gaming->pageData((int) $workspace->getKey(), $branchId, $actor),
            default => throw new AuthorizationException('The requested application module is unavailable.'),
        };

        $sourceCount = $this->sectionSource($module['module'], $section, $data)->count();
        $records = $this->recordsForSection($module['module'], $section, $data, $limit);
        $sourceLimit = match ([$module['module'], $section]) {
            ['hospitality', 'reservations'], ['hospitality', 'stays'], ['hospitality', 'folio_summary'], ['hospitality', 'housekeeping'] => 200,
            ['restaurant', 'orders'] => 100,
            ['restaurant', 'reservations'], ['restaurant', 'waitlist'], ['gaming', 'reservations'], ['gaming', 'waitlist'] => 200,
            ['gaming', 'sessions'] => 300,
            default => null,
        };

        return [
            'module' => $module['module'],
            'section' => $section,
            'workspace_name' => $this->safeLabel(data_get($data, 'workspace.name')),
            'branch_name' => $this->safeLabel(data_get($data, 'branch.name')),
            'loaded_sample_count' => $sourceCount,
            'returned_count' => count($records),
            'has_more_in_loaded_sample' => $sourceCount > count($records),
            'requested_limit' => $limit,
            'source_sample_limit' => $sourceLimit,
            'source_may_be_truncated' => $sourceLimit !== null && $sourceCount >= $sourceLimit,
            'records' => $records,
            'privacy' => 'Identity, contact details, private notes and individual financial amounts are excluded. Selector IDs are model-only and are returned solely for supported follow-up actions.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function recordsForSection(string $module, string $section, array $data, int $limit): array
    {
        $source = $this->sectionSource($module, $section, $data);

        return match ([$module, $section]) {
            ['hospitality', 'rooms'] => $source->take($limit)->map(fn (mixed $room): array => [
                'selector_id' => (int) data_get($room, 'id', 0),
                'room_id' => (int) data_get($room, 'id', 0),
                'room_type_id' => (int) data_get($room, 'room_type_id', 0),
                'revision' => (int) data_get($room, 'revision', 0),
                'room_number' => $this->safeLabel(data_get($room, 'room_number')),
                'floor' => data_get($room, 'floor') === null ? null : (int) data_get($room, 'floor'),
                'room_type' => $this->safeLabel(data_get($room, 'room_type_name')),
                'capacity' => (int) data_get($room, 'capacity', 0),
                'operational_status' => $this->safeLabel(data_get($room, 'operational_status')),
            ])->values()->all(),
            ['hospitality', 'room_types'] => $source->take($limit)->map(fn (mixed $type): array => [
                'selector_id' => (int) data_get($type, 'id', 0),
                'room_type_id' => (int) data_get($type, 'id', 0),
                'name' => $this->safeLabel(data_get($type, 'name')),
                'code' => $this->safeLabel(data_get($type, 'code')),
                'description' => $this->safeLabel(data_get($type, 'description')),
                'capacity' => (int) data_get($type, 'capacity', 0),
                'bed_configuration' => $this->safeLabel(data_get($type, 'bed_configuration')),
                'amenities' => $this->safeLabel(data_get($type, 'amenities')),
                'is_active' => (bool) data_get($type, 'is_active', false),
            ])->values()->all(),
            ['hospitality', 'rates'] => $source->take($limit)->map(fn (mixed $rate): array => [
                'selector_id' => (int) data_get($rate, 'id', 0),
                'rate_id' => (int) data_get($rate, 'id', 0),
                'room_type_id' => (int) data_get($rate, 'room_type_id', 0),
                'name' => $this->safeLabel(data_get($rate, 'name')),
                'valid_from' => $this->safeLabel(data_get($rate, 'valid_from')),
                'valid_until' => $this->safeLabel(data_get($rate, 'valid_until')),
                'minimum_nights' => (int) data_get($rate, 'minimum_nights', 0),
                'max_occupancy' => (int) data_get($rate, 'max_occupancy', 0),
            ])->values()->all(),
            ['hospitality', 'reservations'] => $source->take($limit)->map(fn (mixed $reservation): array => [
                'room_number' => $this->safeLabel(data_get($reservation, 'room_number')),
                'room_type' => $this->safeLabel(data_get($reservation, 'room_type_name')),
                'guest_count' => (int) data_get($reservation, 'guest_count', 0),
                'arrival_date' => $this->safeLabel(data_get($reservation, 'arrival_date')),
                'departure_date' => $this->safeLabel(data_get($reservation, 'departure_date')),
                'arrival_time' => $this->safeLabel(data_get($reservation, 'arrival_time')),
                'departure_time' => $this->safeLabel(data_get($reservation, 'departure_time')),
                'status' => $this->safeLabel(data_get($reservation, 'status')),
                'revision' => (int) data_get($reservation, 'revision', 0),
                'created_at' => $this->safeLabel(data_get($reservation, 'created_at')),
            ])->values()->all(),
            ['hospitality', 'folio_summary'] => $source
                ->groupBy(fn (mixed $stay): string => $this->safeLabel(data_get($stay, 'folio_status')) ?: 'unavailable')
                ->map(fn (Collection $stays, string $status): array => [
                    'folio_status' => $status,
                    'stay_count' => $stays->count(),
                ])
                ->take($limit)
                ->values()
                ->all(),
            ['hospitality', 'stays'] => $source->take($limit)->map(fn (mixed $stay): array => [
                'room_number' => $this->safeLabel(data_get($stay, 'room_number')),
                'arrival_date' => $this->safeLabel(data_get($stay, 'arrival_date')),
                'departure_date' => $this->safeLabel(data_get($stay, 'departure_date')),
                'arrival_time' => $this->safeLabel(data_get($stay, 'arrival_time')),
                'departure_time' => $this->safeLabel(data_get($stay, 'departure_time')),
                'status' => $this->safeLabel(data_get($stay, 'status')),
                'checked_in_at' => $this->safeLabel(data_get($stay, 'checked_in_at')),
                'checked_out_at' => $this->safeLabel(data_get($stay, 'checked_out_at')),
                'remaining_seconds' => (int) data_get($stay, 'remaining_seconds', 0),
                'elapsed_seconds' => (int) data_get($stay, 'elapsed_seconds', 0),
                'folio_status' => $this->safeLabel(data_get($stay, 'folio_status')),
            ])->values()->all(),
            ['hospitality', 'housekeeping'] => $source->take($limit)->map(fn (mixed $task): array => [
                'selector_id' => (int) data_get($task, 'id', 0),
                'task_id' => (int) data_get($task, 'id', 0),
                'revision' => (int) data_get($task, 'revision', 0),
                'room_number' => $this->safeLabel(data_get($task, 'room_number')),
                'task_type' => $this->safeLabel(data_get($task, 'task_type')),
                'priority' => $this->safeLabel(data_get($task, 'priority')),
                'status' => $this->safeLabel(data_get($task, 'status')),
                'created_at' => $this->safeLabel(data_get($task, 'created_at')),
                'completed_at' => $this->safeLabel(data_get($task, 'completed_at')),
                'elapsed_seconds' => data_get($task, 'elapsed_seconds') === null ? null : (int) data_get($task, 'elapsed_seconds'),
            ])->values()->all(),
            ['restaurant', 'menu'] => $source->take($limit)->map(function (mixed $item) use ($data): array {
                $categories = collect($data['menuCategories'] ?? [])->keyBy('id');
                $category = $categories->get(data_get($item, 'category_id'));

                return [
                    'selector_id' => (int) data_get($item, 'id', 0),
                    'item_id' => (int) data_get($item, 'id', 0),
                    'category_selector_id' => (int) data_get($item, 'category_id', 0),
                    'category_id' => (int) data_get($item, 'category_id', 0),
                    'revision' => (int) data_get($item, 'revision', 0),
                    'name' => $this->safeLabel(data_get($item, 'name')),
                    'category' => $this->safeLabel(data_get($category, 'name')),
                    'category_status' => $this->safeLabel(data_get($item, 'category_status')),
                    'is_available' => (bool) data_get($item, 'is_available', false),
                ];
            })->values()->all(),
            ['restaurant', 'menu_categories'] => $source->take($limit)->map(fn (mixed $category): array => [
                'selector_id' => (int) data_get($category, 'id', 0),
                'category_id' => (int) data_get($category, 'id', 0),
                'revision' => (int) data_get($category, 'revision', 0),
                'name' => $this->safeLabel(data_get($category, 'name')),
                'sort_order' => (int) data_get($category, 'sort_order', 0),
                'status' => $this->safeLabel(data_get($category, 'status')),
            ])->values()->all(),
            ['restaurant', 'modifier_groups'] => $source->take($limit)->map(fn (mixed $group): array => [
                'selector_id' => (int) data_get($group, 'id', 0),
                'group_id' => (int) data_get($group, 'id', 0),
                'revision' => (int) data_get($group, 'revision', 0),
                'name' => $this->safeLabel(data_get($group, 'name')),
                'min_selections' => (int) data_get($group, 'min_selections', 0),
                'max_selections' => (int) data_get($group, 'max_selections', 0),
                'status' => $this->safeLabel(data_get($group, 'status')),
            ])->values()->all(),
            ['restaurant', 'modifiers'] => $source->take($limit)->map(fn (mixed $modifier): array => [
                'selector_id' => (int) data_get($modifier, 'id', 0),
                'modifier_id' => (int) data_get($modifier, 'id', 0),
                'group_selector_id' => (int) data_get($modifier, 'group_id', 0),
                'group_id' => (int) data_get($modifier, 'group_id', 0),
                'revision' => (int) data_get($modifier, 'revision', 0),
                'name' => $this->safeLabel(data_get($modifier, 'name')),
                'group_status' => $this->safeLabel(data_get($modifier, 'group_status')),
                'is_available' => (bool) data_get($modifier, 'is_available', false),
            ])->values()->all(),
            ['restaurant', 'areas'] => $source->take($limit)->map(fn (mixed $area): array => [
                'area_id' => (int) data_get($area, 'id', 0),
                'name' => $this->safeLabel(data_get($area, 'name')),
            ])->values()->all(),
            ['restaurant', 'tables'] => $source->take($limit)->map(fn (mixed $table): array => [
                'table_id' => (int) data_get($table, 'id', 0),
                'area_id' => (int) data_get($table, 'area_id', 0),
                'table_number' => $this->safeLabel(data_get($table, 'table_number')),
                'capacity' => (int) data_get($table, 'capacity', 0),
                'status' => $this->safeLabel(data_get($table, 'status')),
                'revision' => (int) data_get($table, 'revision', 0),
            ])->values()->all(),
            ['restaurant', 'orders'] => $source->take($limit)->map(function (mixed $order): array {
                $items = collect(data_get($order, 'items', []))
                    ->take(20)
                    ->map(fn (mixed $item): array => [
                        'item_name' => $this->safeLabel(data_get($item, 'item_name')),
                        'quantity' => $this->safeText(data_get($item, 'quantity')),
                        'modifiers' => collect(data_get($item, 'modifiers', []))
                            ->take(10)
                            ->map(fn (mixed $modifier): string => $this->safeLabel(data_get($modifier, 'modifier_name')))
                            ->filter()
                            ->values()
                            ->all(),
                    ])
                    ->values()
                    ->all();

                return [
                    'selector_id' => (int) data_get($order, 'id', 0),
                    'order_id' => (int) data_get($order, 'id', 0),
                    'revision' => (int) data_get($order, 'revision', 0),
                    'channel' => $this->safeLabel(data_get($order, 'channel')),
                    'status' => $this->safeLabel(data_get($order, 'status')),
                    'created_at' => $this->safeLabel(data_get($order, 'created_at')),
                    'updated_at' => $this->safeLabel(data_get($order, 'updated_at')),
                    'items' => $items,
                ];
            })->values()->all(),
            ['restaurant', 'reservations'] => $source->take($limit)->map(fn (mixed $reservation): array => [
                'selector_id' => (int) data_get($reservation, 'id', 0),
                'reservation_id' => (int) data_get($reservation, 'id', 0),
                'revision' => (int) data_get($reservation, 'revision', 0),
                'area' => $this->safeLabel(data_get($reservation, 'area_name')),
                'table_number' => $this->safeLabel(data_get($reservation, 'table_number')),
                'party_size' => (int) data_get($reservation, 'party_size', 0),
                'starts_at' => $this->safeLabel(data_get($reservation, 'starts_at')),
                'ends_at' => $this->safeLabel(data_get($reservation, 'ends_at')),
                'status' => $this->safeLabel(data_get($reservation, 'status')),
                'source' => $this->safeLabel(data_get($reservation, 'source')),
            ])->values()->all(),
            ['restaurant', 'waitlist'] => $source->take($limit)->map(fn (mixed $entry): array => [
                'selector_id' => (int) data_get($entry, 'id', 0),
                'entry_id' => (int) data_get($entry, 'id', 0),
                'revision' => (int) data_get($entry, 'revision', 0),
                'area' => $this->safeLabel(data_get($entry, 'area_name')),
                'party_size' => (int) data_get($entry, 'party_size', 0),
                'status' => $this->safeLabel(data_get($entry, 'status')),
                'joined_at' => $this->safeLabel(data_get($entry, 'joined_at')),
                'elapsed_seconds' => (int) data_get($entry, 'elapsed_seconds', 0),
            ])->values()->all(),
            ['gaming', 'reservations'] => $source->take($limit)->map(fn (mixed $reservation): array => [
                'selector_id' => (int) data_get($reservation, 'id', 0),
                'reservation_id' => (int) data_get($reservation, 'id', 0),
                'revision' => (int) data_get($reservation, 'revision', 0),
                'station_code' => $this->safeLabel(data_get($reservation, 'station_code')),
                'station_name' => $this->safeLabel(data_get($reservation, 'station_name')),
                'device_type' => $this->safeLabel(data_get($reservation, 'device_type')),
                'party_size' => (int) data_get($reservation, 'party_size', 0),
                'starts_at' => $this->safeLabel(data_get($reservation, 'starts_at')),
                'ends_at' => $this->safeLabel(data_get($reservation, 'ends_at')),
                'status' => $this->safeLabel(data_get($reservation, 'status')),
            ])->values()->all(),
            ['gaming', 'waitlist'] => $source->take($limit)->map(fn (mixed $entry): array => [
                'selector_id' => (int) data_get($entry, 'id', 0),
                'entry_id' => (int) data_get($entry, 'id', 0),
                'revision' => (int) data_get($entry, 'revision', 0),
                'station_code' => $this->safeLabel(data_get($entry, 'station_code')),
                'station_name' => $this->safeLabel(data_get($entry, 'station_name')),
                'device_type' => $this->safeLabel(data_get($entry, 'device_type')),
                'party_size' => (int) data_get($entry, 'party_size', 0),
                'status' => $this->safeLabel(data_get($entry, 'status')),
                'joined_at' => $this->safeLabel(data_get($entry, 'joined_at')),
                'elapsed_seconds' => (int) data_get($entry, 'elapsed_seconds', 0),
            ])->values()->all(),
            ['restaurant', 'inventory'] => $source->take($limit)->map(fn (mixed $product): array => [
                'sku' => $this->safeLabel(data_get($product, 'sku')),
                'name' => $this->safeLabel(data_get($product, 'name')),
                'unit' => $this->safeLabel(data_get($product, 'unit')),
                'available_quantity' => $this->safeLabel(data_get($product, 'availableQuantity')),
            ])->values()->all(),
            ['gaming', 'stations'] => $source->take($limit)->map(fn (mixed $station): array => [
                'station_id' => (int) data_get($station, 'id', 0),
                'code' => $this->safeLabel(data_get($station, 'code')),
                'name' => $this->safeLabel(data_get($station, 'name')),
                'device_type' => $this->safeLabel(data_get($station, 'deviceType')),
                'capacity' => (int) data_get($station, 'capacity', 0),
                'status' => $this->safeLabel(data_get($station, 'status')),
                'revision' => (int) data_get($station, 'revision', 0),
            ])->values()->all(),
            ['gaming', 'sessions'] => $this->gamingSessionRecords($source, collect(data_get($data ?? [], 'stations', [])), $limit),
            ['gaming', 'catalog'] => $this->gamingCatalogRecords($data, $limit),
            default => throw new AuthorizationException('The requested data section is not supported.'),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, mixed>
     */
    private function sectionSource(string $module, string $section, array $data): Collection
    {
        $source = match ([$module, $section]) {
            ['hospitality', 'rooms'] => $data['rooms'] ?? [],
            ['hospitality', 'room_types'] => $data['roomTypes'] ?? [],
            ['hospitality', 'rates'] => $data['rates'] ?? [],
            ['hospitality', 'reservations'] => $data['reservations'] ?? [],
            ['hospitality', 'stays'], ['hospitality', 'folio_summary'] => $data['stays'] ?? [],
            ['hospitality', 'housekeeping'] => $data['tasks'] ?? [],
            ['restaurant', 'menu'] => $data['menuItems'] ?? [],
            ['restaurant', 'menu_categories'] => $data['menuCategories'] ?? [],
            ['restaurant', 'modifier_groups'] => $data['modifierGroups'] ?? [],
            ['restaurant', 'modifiers'] => $data['modifiers'] ?? [],
            ['restaurant', 'areas'] => $data['areas'] ?? [],
            ['restaurant', 'tables'] => $data['tables'] ?? [],
            ['restaurant', 'orders'] => $data['orders'] ?? [],
            ['restaurant', 'reservations'] => $data['reservations'] ?? $data['arrivedReservations'] ?? [],
            ['restaurant', 'waitlist'] => $data['entries'] ?? [],
            ['restaurant', 'inventory'] => data_get($data, 'restaurantInventory.products', []),
            ['gaming', 'stations'] => $data['stations'] ?? [],
            ['gaming', 'sessions'] => $data['sessions'] ?? [],
            ['gaming', 'reservations'] => $data['reservations'] ?? [],
            ['gaming', 'waitlist'] => $data['entries'] ?? [],
            ['gaming', 'catalog'] => collect($data['tariffs'] ?? [])
                ->concat(collect($data['timePackages'] ?? []))
                ->concat(collect($data['catalogServices'] ?? []))
                ->all(),
            default => [],
        };

        return collect($source);
    }

    /**
     * @param  iterable<mixed>  $sessions
     * @param  iterable<mixed>  $stations
     * @return list<array<string, mixed>>
     */
    private function gamingSessionRecords(iterable $sessions, iterable $stations, int $limit): array
    {
        $stationMap = collect($stations)->keyBy('id');

        return collect($sessions)->take($limit)->map(function (mixed $session) use ($stationMap): array {
            $station = $stationMap->get(data_get($session, 'stationId'));

            return [
                'station_code' => $this->safeLabel(data_get($station, 'code')),
                'station_name' => $this->safeLabel(data_get($station, 'name')),
                'status' => $this->safeLabel(data_get($session, 'status')),
                'started_at' => $this->safeLabel(data_get($session, 'startedAt')),
                'ended_at' => $this->safeLabel(data_get($session, 'endedAt')),
                'elapsed_seconds' => (int) data_get($session, 'elapsedSeconds', 0),
                'duration_seconds' => data_get($session, 'durationSeconds') === null ? null : (int) data_get($session, 'durationSeconds'),
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function gamingCatalogRecords(array $data, int $limit): array
    {
        $records = [];

        foreach (collect($data['tariffs'] ?? [])->take($limit) as $item) {
            $records[] = [
                'type' => 'tariff',
                'selector_id' => (int) data_get($item, 'id', 0),
                'tariff_id' => (int) data_get($item, 'id', 0),
                'revision' => (int) data_get($item, 'revision', 0),
                'branch_id' => data_get($item, 'branch_id') === null ? null : (int) data_get($item, 'branch_id'),
                'name' => $this->safeLabel(data_get($item, 'name')),
                'device_type' => $this->safeLabel(data_get($item, 'device_type')),
                'is_active' => (bool) data_get($item, 'is_active', false),
                'billing_unit_minutes' => (int) data_get($item, 'billing_unit_minutes', 0),
                'minimum_units' => (int) data_get($item, 'minimum_units', 0),
            ];
        }

        foreach (collect($data['timePackages'] ?? []) as $item) {
            if (count($records) >= $limit) {
                break;
            }

            $records[] = [
                'type' => 'time_package',
                'name' => $this->safeLabel(data_get($item, 'name')),
                'device_type' => $this->safeLabel(data_get($item, 'device_type')),
                'included_minutes' => (int) data_get($item, 'included_minutes', 0),
            ];
        }

        foreach (collect($data['catalogServices'] ?? []) as $item) {
            if (count($records) >= $limit) {
                break;
            }

            $records[] = [
                'type' => 'service',
                'name' => $this->safeLabel(data_get($item, 'name')),
                'category' => $this->safeLabel(data_get($item, 'category')),
                'unit_name' => $this->safeLabel(data_get($item, 'unit_name')),
            ];
        }

        return array_slice($records, 0, $limit);
    }

    /**
     * @param  iterable<mixed>  $records
     * @return array<string, int>
     */
    private function statusCounts(iterable $records, string $field): array
    {
        return collect($records)
            ->map(static fn (mixed $record): mixed => data_get($record, $field))
            ->filter(static fn (mixed $status): bool => is_string($status) && $status !== '')
            ->countBy()
            ->sortKeys()
            ->all();
    }

    private function safeLabel(mixed $value): string
    {
        return is_string($value) ? mb_substr($value, 0, 180, 'UTF-8') : '';
    }

    private function safeText(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value)
            ? mb_substr((string) $value, 0, 180, 'UTF-8')
            : '';
    }
}
