import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const read = (path) => readFileSync(resolve(process.cwd(), path), 'utf8');

const reportPage = read(
    'resources/js/pages/workspaces/industry-workflows/reports.tsx',
);
const reportService = read(
    'app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php',
);
const reportRoutes = read('routes/industry-workflows.php');
const reportController = read(
    'app/Http/Controllers/Workspaces/WorkspaceIndustryWorkflowController.php',
);
const workflowPage = read(
    'resources/js/pages/workspaces/industry-workflows/index.tsx',
);
const workflowCatalog = read(
    'app/Support/IndustryWorkflows/IndustryWorkflowCatalog.php',
);
const workflowService = read(
    'app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php',
);


await test(
    'generic Industry CSV exports only allow-listed fields and omits free-form titles',
    () => {
        const exportProjection = reportService.match(
            /public function reportExportData\([\s\S]*?public function create\(/,
        );
        assert.ok(exportProjection, 'Expected the generic report projection.');
        assert.doesNotMatch(exportProjection[0], /'title'/);
        assert.doesNotMatch(reportController, /'عنوان'/);
        assert.doesNotMatch(reportController, /\$safe\(\$item->title\)/);
        assert.match(reportController, /'جزئیات تخصصی مجاز'/);
        assert.match(reportController, /Cache-Control' => 'private, no-store'/);
    },
);

await test(
    'Insurance report renders branch-scoped aggregate policy and claim metrics',
    () => {
        assert.match(reportPage, /type InsuranceAnalytics = \{/);
        assert.match(
            reportPage,
            /insuranceAnalytics: InsuranceAnalytics \| null/,
        );
        assert.match(reportPage, /وضعیت اداری نمایندگی بیمه/);
        assert.match(reportPage, /insuranceAnalytics\.totalPolicies/);
        assert.match(reportPage, /insuranceAnalytics\.totalClaims/);
        assert.match(reportPage, /reports\/insurance-evidence\.csv/);
        assert.match(
            reportService,
            /'insuranceAnalytics' => \$insuranceAnalytics/,
        );
        assert.match(reportController, /exportInsuranceOperationalEvidence/);
        assert.match(
            reportRoutes,
            /workspaces\.industry-workflows\.insurance-evidence\.export/,
        );
    },
);

await test(
    'Sports report checks branch-scoped membership, bookings, and attendance',
    () => {
        assert.match(reportPage, /type SportsAnalytics = \{/);
        assert.match(reportPage, /sportsAnalytics: SportsAnalytics \| null/);
        assert.match(reportPage, /وضعیت عملیاتی مجموعه ورزشی/);
        assert.match(reportPage, /sportsAnalytics\.totalMemberships/);
        assert.match(reportPage, /sportsAnalytics\.totalBookings/);
        assert.match(reportPage, /sportsAnalytics\.totalAttendanceEntries/);
        assert.match(reportPage, /reports\/sports-evidence\.csv/);
        assert.match(reportService, /'sportsAnalytics' => \$sportsAnalytics/);
        assert.match(reportController, /exportSportsOperationalEvidence/);
        assert.match(
            reportRoutes,
            /workspaces\.industry-workflows\.sports-evidence\.export/,
        );
    },
);

await test(
    'Insurance and Sports reports exclude sensitive operational values',
    () => {
        assert.match(
            reportPage,
            /مبلغ حق بیمه و کارمزد، شناسه بیمه‌نامه و خسارت/,
        );
        assert.match(reportPage, /شناسه اعضا، نام مربیان و محل رزرو/);
        assert.match(
            reportService,
            /where\('branch_id', \$lockedBranch->getKey\(\)\)/,
        );
        assert.match(
            reportService,
            /details->insurer_quote_reference as insurer_quote_reference/,
        );
        assert.match(
            reportService,
            /details->member_reference as member_reference/,
        );
        assert.match(
            reportService,
            /details->attendance_result as attendance_result/,
        );
        assert.match(reportController, /Cache-Control' => 'private, no-store'/);
        assert.match(reportController, /X-Content-Type-Options' => 'nosniff'/);
    },
);

await test(
    'Bakery and MDF reports render aggregate production and evidence metrics',
    () => {
        assert.match(reportPage, /type BakeryAnalytics = \{/);
        assert.match(reportPage, /bakeryAnalytics: BakeryAnalytics \| null/);
        assert.match(reportPage, /گزارش تولید نانوایی و غلات/);
        assert.match(reportPage, /bakeryAnalytics\.totalsByUnit/);
        assert.match(reportPage, /reports\/bakery-evidence\.csv/);
        assert.match(reportPage, /type WoodMdfAnalytics = \{/);
        assert.match(reportPage, /woodMdfAnalytics: WoodMdfAnalytics \| null/);
        assert.match(reportPage, /وضعیت سفارش‌های ساخت MDF/);
        assert.match(reportPage, /woodMdfAnalytics\.totalSheets/);
        assert.match(reportPage, /reports\/wood-mdf-evidence\.csv/);
        assert.match(reportService, /'bakeryAnalytics' => \$bakeryAnalytics/);
        assert.match(reportService, /'woodMdfAnalytics' => \$woodMdfAnalytics/);
        assert.match(reportController, /exportBakeryOperationalEvidence/);
        assert.match(reportController, /exportWoodMdfOperationalEvidence/);
    },
);

await test(
    'Medical and beauty reports remain administrative-only and aggregate-only',
    () => {
        assert.match(reportPage, /type MedicalAnalytics = \{/);
        assert.match(reportPage, /medicalAnalytics: MedicalAnalytics \| null/);
        assert.match(reportPage, /گزارش نوبت‌های اداری مطب/);
        assert.match(reportPage, /medicalAnalytics\.totalAppointments/);
        assert.match(reportPage, /reports\/medical-administration\.csv/);
        assert.match(reportPage, /type BeautyAnalytics = \{/);
        assert.match(reportPage, /beautyAnalytics: BeautyAnalytics \| null/);
        assert.match(reportPage, /گزارش رزرو و بسته خدمات کلینیک/);
        assert.match(reportPage, /beautyAnalytics\.totalPackages/);
        assert.match(reportPage, /reports\/beauty-evidence\.csv/);
        assert.match(reportPage, /هیچ شناسه بیمار/);
        assert.match(reportPage, /نام مراجعه‌کننده/);
        assert.match(reportService, /'medicalAnalytics' => \$medicalAnalytics/);
        assert.match(reportService, /'beautyAnalytics' => \$beautyAnalytics/);
        assert.match(reportController, /exportMedicalAdministrativeEvidence/);
        assert.match(reportController, /exportBeautyOperationalEvidence/);
    },
);

await test(
    'Auto Service report exposes branch-scoped approved labor totals',
    () => {
        assert.match(reportPage, /submittedLaborEntries/);
        assert.match(reportPage, /approvedLaborEntries/);
        assert.match(reportPage, /approvedLaborMinutes/);
        assert.match(reportPage, /approvedLaborByWorkType\.map/);
        assert.match(reportPage, /نام تکنسین، متن کار و شناسه سفارش/);
        assert.match(reportService, /details->work_type as work_type/);
        assert.match(reportService, /details->started_at as started_at/);
        assert.match(reportService, /details->ended_at as ended_at/);
        assert.match(reportService, /details->break_minutes as break_minutes/);
        assert.match(
            reportService,
            /approvedLaborByWorkType.*array_values/,
        );
        assert.match(reportController, /approvedLaborByWorkType/);
        assert.match(reportController, /دقایق تأییدشده/);

        const serviceOrderProjection = reportService.match(
            new RegExp(
                String.raw`\$autoServiceRows = \(clone \$baseQuery\)` +
                    String.raw`([\s\S]*?)` +
                    String.raw`->toBase\(\)->cursor\(\);`,
            ),
        );
        assert.ok(
            serviceOrderProjection,
            'Expected an aggregate-safe projection.',
        );
        for (const privateField of [
            'inspection_summary',
            'estimate_reference',
            'customer_approval_reference',
            'technician',
            'quality_check_reference',
            'delivery_reference',
            'delivered_on',
        ]) {
            const privateFieldSelection = new RegExp(
                `details->${privateField}\\s+as\\s+${privateField}`,
            );
            assert.doesNotMatch(
                serviceOrderProjection[1],
                privateFieldSelection,
            );
        }
        assert.match(serviceOrderProjection[1], /promised_date/);
        assert.match(reportService, /countMissingServiceEvidence/);
    },
);

await test(
    'Auto Service scheduling exposes resource and timing fields',
    () => {
        const domainsStart = workflowCatalog.indexOf(
            'public static function domains()',
        );
        assert.notEqual(
            domainsStart,
            -1,
            'Industry workflow domain catalogue must remain registered.',
        );
        const autoServiceDefinition = workflowCatalog.slice(domainsStart).match(
            /'auto_service' => \[([\s\S]*?)'sports_facility' => \[/,
        );
        assert.ok(
            autoServiceDefinition,
            'Auto Service workflow definition must remain registered.',
        );
        for (const field of [
            'service_bay_name',
            'scheduled_at',
            'duration_minutes',
            'technician',
        ]) {
            assert.match(
                autoServiceDefinition[1],
                new RegExp("'" + field + "'"),
            );
        }

        assert.match(workflowPage, /selectedRecordType\.fields\.map/);
        assert.match(workflowPage, /field\.type/);
        assert.match(
            workflowPage,
            /updateDetail\(field\.key, event\.target\.value\)/,
        );
        assert.match(
            workflowService,
            /auto_service.*service_order.*service_bay_name.*technician/,
        );
        assert.match(
            workflowService,
            /\$requiresScheduledResources && \$hasScheduledAt !== \$hasDuration/,
        );
        assert.match(
            workflowService,
            /\$requiresScheduledResources && \$hasScheduledAt && \$hasDuration/,
        );
        assert.match(workflowService, /'scheduled_at' => \$updatedScheduledAt/);
    },
);

await test(
    'Car Wash scheduling exposes bay, staff and timing fields',
    () => {
        const domainsStart = workflowCatalog.indexOf(
            'public static function domains()',
        );
        const carWashDefinition = workflowCatalog.slice(domainsStart).match(
            /'car_wash' => \[([\s\S]*?)'wash_membership' => \[/,
        );
        assert.ok(
            carWashDefinition,
            'Car Wash service-order definition must remain registered.',
        );

        for (const field of [
            'bay_name',
            'wash_staff_reference',
            'scheduled_at',
            'duration_minutes',
        ]) {
            assert.match(
                carWashDefinition[1],
                new RegExp("'" + field + "'"),
            );
        }

        assert.match(
            workflowService,
            /car_wash.*service_order.*bay_name.*wash_staff_reference/,
        );
        assert.match(workflowService, /\$isCarWashServiceOrder/);
        assert.match(
            workflowService,
            /\$requiresScheduledResources && \$hasScheduledAt !== \$hasDuration/,
        );
        assert.match(
            workflowService,
            /\$requiresScheduledResources && \$hasScheduledAt && \$hasDuration/,
        );
        assert.match(workflowPage, /selectedRecordType\.fields\.map/);
    },
);

await test(
    'Car Wash report hides private vehicle and staff details',
    () => {
        const carWashStart = reportService.indexOf(
            "if ($definition['key'] === 'car_wash')",
        );
        const distributionStart = reportService.indexOf(
            "if ($definition['key'] === 'distribution')",
            carWashStart,
        );
        assert.ok(carWashStart >= 0);
        assert.ok(distributionStart > carWashStart);
        const carWashReport = reportService.slice(
            carWashStart,
            distributionStart,
        );
        assert.ok(carWashReport, 'Expected the Car Wash analytics block.');
        assert.ok(carWashReport.length > 0, 'Expected a non-empty Car Wash analytics block.');
        assert.match(carWashReport, /'status'/);
        assert.match(carWashReport, /'scheduled_at'/);
        assert.match(carWashReport, /details->duration_minutes/);
        for (const privateField of [
            'vehicle_plate',
            'vehicle_type',
            'bay_name',
            'wash_staff_reference',
            'service_name',
            'contact_name',
            'contact_phone',
        ]) {
            assert.doesNotMatch(carWashReport, new RegExp(privateField));
        }

        const allowlistStart = workflowCatalog.indexOf(
            'private const REPORT_EXPORT_FIELD_ALLOWLISTS = [',
        );
        const allowlistEnd = workflowCatalog.indexOf(
            '\n    ];',
            allowlistStart,
        );
        assert.ok(allowlistStart >= 0 && allowlistEnd > allowlistStart);
        const exportAllowlist = workflowCatalog.slice(
            allowlistStart,
            allowlistEnd,
        );
        const carWashCsvStart = exportAllowlist.indexOf("'car_wash' => [");
        const washMembershipStart = exportAllowlist.indexOf(
            "'wash_membership' =>",
            carWashCsvStart,
        );
        assert.ok(
            carWashCsvStart >= 0 && washMembershipStart > carWashCsvStart,
        );
        const carWashExportFields = exportAllowlist.slice(
            carWashCsvStart,
            washMembershipStart,
        );
        for (const privateField of [
            'vehicle_plate',
            'bay_name',
            'wash_staff_reference',
        ]) {
            assert.doesNotMatch(carWashExportFields, new RegExp(privateField));
        }

        const aggregateDomains = reportService.match(
            /\$aggregateOnlyReportDomains = \[([\s\S]*?)\];/,
        );
        assert.ok(aggregateDomains);
        assert.match(aggregateDomains[1], /'car_wash'/);
        assert.match(reportService, /'carWashAnalytics' => \$carWashAnalytics/);
        assert.match(reportPage, /type CarWashAnalytics =/);
        assert.match(reportPage, /carWashAnalytics \? \(/);
        assert.match(reportPage, /'car_wash'/);
    },
);

await test(
    'aggregate-only specialist reports omit individual records',
    () => {
        const restrictedDomains = [
            'auto_service',
            'car_wash',
            'after_sales',
            'insurance_agency',
            'sports_facility',
            'bakery_grains',
            'wood_mdf',
            'medical_practice',
            'beauty_clinic',
            'food_retail',
            'recycling',
            'print_service',
            'hvac_service',
            'catering_service',
        ];
        for (const domain of restrictedDomains) {
            assert.match(reportService, new RegExp("'" + domain + "'"));
        }
        assert.match(
            reportService,
            /aggregateOnlyReportDomains, true/,
        );
        assert.match(
            reportService,
            /\$overdueItems = \[\];\s*\$upcomingItems = \[\];/,
        );
        assert.match(reportPage, /const showRecordLists = !\[/);
        assert.match(reportPage, /showRecordLists \? \(/);
    },
);
