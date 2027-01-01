import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as ts from 'typescript';

const root = fileURLToPath(new URL('../../', import.meta.url));
const inventoryPath = resolve(root, 'docs/UI_PAGE_INVENTORY.md');
const outputPath = resolve(
    root,
    'tests/Browser/UX131/page-props.generated.json',
);
const inventory = readFileSync(inventoryPath, 'utf8');
const inventoryPages = [
    ...inventory.matchAll(/^\|\s*(\d+)\s*\|\s*`([^`]+)`\s*\|/gm),
]
    .map(([, number, pagePath]) => ({
        number: Number(number),
        pagePath,
    }))
    .filter(({ number }) => number <= 131)
    .sort((left, right) => left.number - right.number);

if (
    inventoryPages.length !== 131 ||
    new Set(inventoryPages.map(({ pagePath }) => pagePath)).size !== 131
) {
    throw new Error(
        'The UX131 fixture exporter requires the exact unique 1–131 inventory.',
    );
}

const configPath = ts.findConfigFile(
    root,
    (path) => ts.sys.fileExists(path),
    'tsconfig.json',
);

if (!configPath) {
    throw new Error(
        'Unable to find tsconfig.json for UX131 fixture generation.',
    );
}

const configFile = ts.readConfigFile(configPath, (path) =>
    ts.sys.readFile(path),
);

if (configFile.error) {
    throw new Error(
        ts.flattenDiagnosticMessageText(configFile.error.messageText, '\n'),
    );
}

const parsedConfig = ts.parseJsonConfigFileContent(
    configFile.config,
    ts.sys,
    dirname(configPath),
    undefined,
    configPath,
);
const program = ts.createProgram({
    rootNames: parsedConfig.fileNames,
    options: parsedConfig.options,
});
const checker = program.getTypeChecker();

function resolveDefaultExportType(sourceFile) {
    const moduleSymbol = checker.getSymbolAtLocation(sourceFile);

    if (!moduleSymbol) {
        return null;
    }

    const defaultExport = checker
        .getExportsOfModule(moduleSymbol)
        .find((symbol) => symbol.getName() === 'default');

    if (!defaultExport) {
        return null;
    }

    const resolvedExport =
        defaultExport.flags & ts.SymbolFlags.Alias
            ? checker.getAliasedSymbol(defaultExport)
            : defaultExport;
    const declaration =
        resolvedExport.valueDeclaration ?? resolvedExport.declarations?.[0];

    return checker.getTypeOfSymbolAtLocation(
        resolvedExport,
        declaration ?? sourceFile,
    );
}

function resolveReferencedType(typeNode, sourceFile) {
    if (!typeNode) return null;

    const type = checker.getTypeFromTypeNode(typeNode);
    const symbol =
        ts.isTypeReferenceNode(typeNode) && ts.isIdentifier(typeNode.typeName)
            ? checker.getSymbolAtLocation(typeNode.typeName)
            : null;
    const isLocalDeclaration = Boolean(
        symbol?.declarations?.some(
            (declaration) => declaration.getSourceFile() === sourceFile,
        ),
    );

    if (
        type.flags & (ts.TypeFlags.Any | ts.TypeFlags.Unknown) ||
        (!isLocalDeclaration && ts.isTypeReferenceNode(typeNode))
    ) {
        return null;
    }

    return type;
}

function isPagePropsExpression(expression) {
    if (
        ts.isPropertyAccessExpression(expression) &&
        expression.name.text === 'props'
    ) {
        return true;
    }

    if (
        ts.isAsExpression(expression) ||
        ts.isTypeAssertionExpression(expression)
    ) {
        return isPagePropsExpression(expression.expression);
    }

    return false;
}

function findPagePropsType(sourceFile) {
    const candidates = [];
    let genericUsePageType = null;

    function visit(node) {
        if (ts.isAsExpression(node) || ts.isTypeAssertionExpression(node)) {
            if (isPagePropsExpression(node.expression)) {
                const type = resolveReferencedType(node.type, sourceFile);

                if (type) {
                    const typeName =
                        ts.isTypeReferenceNode(node.type) &&
                        ts.isIdentifier(node.type.typeName)
                            ? node.type.typeName.text
                            : 'inline-page-props';

                    candidates.push({
                        type,
                        name: typeName,
                        inference: 'page-props-type-assertion',
                        score:
                            typeName === 'Props' || typeName.endsWith('Props')
                                ? 100
                                : 80,
                    });
                }
            }
        }

        if (
            ts.isCallExpression(node) &&
            ts.isIdentifier(node.expression) &&
            node.expression.text === 'usePage' &&
            node.typeArguments?.length
        ) {
            genericUsePageType = resolveReferencedType(
                node.typeArguments[0],
                sourceFile,
            );
        }

        ts.forEachChild(node, visit);
    }

    visit(sourceFile);

    candidates.sort((left, right) => right.score - left.score);

    if (candidates.length > 0) {
        return candidates[0];
    }

    if (genericUsePageType) {
        return {
            type: genericUsePageType,
            inference: 'typed-usePage-props',
        };
    }

    return null;
}

function resolveDefaultExportReexport(sourceFile) {
    for (const statement of sourceFile.statements) {
        if (
            !ts.isExportDeclaration(statement) ||
            !statement.moduleSpecifier ||
            !ts.isStringLiteral(statement.moduleSpecifier) ||
            !statement.exportClause ||
            !ts.isNamedExports(statement.exportClause)
        ) {
            continue;
        }

        const reexportsDefault = statement.exportClause.elements.some(
            (element) =>
                element.name.text === 'default' ||
                element.propertyName?.text === 'default',
        );

        if (!reexportsDefault) continue;

        const resolved = ts.resolveModuleName(
            statement.moduleSpecifier.text,
            sourceFile.fileName,
            parsedConfig.options,
            ts.sys,
        ).resolvedModule;

        if (!resolved) continue;

        const resolvedPath = resolve(resolved.resolvedFileName);
        const target =
            program.getSourceFile(resolved.resolvedFileName) ??
            program
                .getSourceFiles()
                .find(
                    (candidate) => resolve(candidate.fileName) === resolvedPath,
                );

        if (target && target !== sourceFile) return target;
    }

    return null;
}

function propsTypeForPage(sourceFile, visited = new Set()) {
    if (visited.has(sourceFile.fileName)) {
        return {
            type: null,
            inference: 'cyclic-default-export',
        };
    }

    visited.add(sourceFile.fileName);

    const reexportedSource = resolveDefaultExportReexport(sourceFile);

    if (reexportedSource) {
        return propsTypeForPage(reexportedSource, visited);
    }

    const exportedType = resolveDefaultExportType(sourceFile);

    if (exportedType) {
        const signatures = checker.getSignaturesOfType(
            exportedType,
            ts.SignatureKind.Call,
        );
        const parameter = signatures[0]?.getParameters()[0];

        if (parameter) {
            const parameterType = checker.getTypeOfSymbolAtLocation(
                parameter,
                sourceFile,
            );

            if (
                !(
                    parameterType.flags &
                    (ts.TypeFlags.Any | ts.TypeFlags.Unknown)
                )
            ) {
                return {
                    type: parameterType,
                    inference: 'default-export-component-parameter',
                };
            }
        }
    }

    const pagePropsType = findPagePropsType(sourceFile);

    if (pagePropsType) {
        return {
            type: pagePropsType.type,
            inference: pagePropsType.inference,
        };
    }

    return {
        type: null,
        inference: exportedType
            ? 'untyped-component-or-usePage'
            : 'missing-default-export',
    };
}

function sampleStringValue(propertyName) {
    const key = propertyName
        .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
        .toLowerCase();

    if (/(?:email|e_mail)/u.test(key)) return 'ux131@example.test';
    if (
        /^(?:errors|source_data|raw_data|payload_json|invoice_json|metadata_json)$/u.test(
            key,
        )
    ) {
        return '{}';
    }
    if (/(?:time_?zone|timezone)/u.test(key)) return 'Asia/Tehran';
    if (/(?:phone|mobile|telephone|tel)/u.test(key)) return '+989120000000';
    if (/(?:url|href|website|avatar|image)/u.test(key))
        return '/__ux131_fixture/sample';
    if (
        /(?:created_at|updated_at|deleted_at|verified_at|starts_at|ends_at|scheduled_at|published_at|expires_at|follow_up_at|last_follow_up_at|reminded_at|due_at|_timestamp|date_time)/u.test(
            key,
        )
    ) {
        return '2026-12-29T12:00:00.000Z';
    }
    if (/(?:date|_on)$/u.test(key)) return '2026-12-29';
    if (/(?:^|_)(?:time|starts_at|ends_at)(?:_|$)/u.test(key)) return '12:00';
    if (/(?:locale|language)/u.test(key)) return 'fa';
    if (/(?:currency|currency_code)/u.test(key)) return 'IRR';
    if (/(?:^|_)(?:dir|direction)(?:_|$)/u.test(key)) return 'rtl';
    if (/(?:password|secret|token|credential|api_key)/u.test(key)) return '';
    if (/(?:^|_)(?:slug|code|reference|number)(?:_|$)/u.test(key))
        return 'qa-sample';
    if (/(?:amount|price|balance|total|subtotal|tax|quantity)/u.test(key))
        return '0';
    if (/(?:status|state)$/u.test(key)) return 'active';
    if (/(?:name|title|label|description|message|note)/u.test(key))
        return 'داده آزمایشی UX';
    return 'نمونه آزمایشی';
}

function sampleUnknownValue(propertyName) {
    const key = propertyName
        .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
        .toLowerCase();

    if (key === 'working_days' || key === 'workingdays') {
        return [0, 1, 2, 3, 4, 5];
    }

    if (key === 'before' || key === 'after') {
        return {
            working_days: [0, 1, 2, 3, 4, 5],
            calendar_date: '2026-12-29',
            is_working_day: true,
            label: 'روز کاری آزمایشی',
            is_active: true,
        };
    }

    if (
        /^(?:errors|source_data|raw_data|payload_json|invoice_json|metadata_json)$/u.test(
            key,
        )
    ) {
        return '{}';
    }

    if (/(?:^|_)(?:items|events|payments|records|rows)$/u.test(key)) {
        return [];
    }

    if (
        /(?:^|_)(?:metadata|settings|mapping|previous_values|new_values)$/u.test(
            key,
        )
    ) {
        return {};
    }

    if (
        /(?:^|_)(?:id|revision|count|minutes|seconds|quantity|capacity)$/u.test(
            key,
        )
    ) {
        return 1;
    }

    if (
        /(?:name|title|label|description|sku|code|currency|method|reason|note|reference|status|state|email|phone|date|time|timezone|amount|price|rate|balance|total|subtotal|tax)/u.test(
            key,
        )
    ) {
        return sampleStringValue(propertyName);
    }

    return null;
}

function sampleType(
    type,
    sourceFile,
    depth = 0,
    ancestors = new Set(),
    propertyName = '',
) {
    if (!type) {
        return null;
    }

    if (depth > 6) {
        if (type.flags & (ts.TypeFlags.Any | ts.TypeFlags.Unknown)) {
            return sampleUnknownValue(propertyName);
        }

        if (type.flags & ts.TypeFlags.StringLike) {
            return sampleStringValue(propertyName);
        }

        if (type.flags & ts.TypeFlags.NumberLike) {
            return 1;
        }

        if (type.flags & ts.TypeFlags.BooleanLike) {
            return false;
        }

        if (checker.isArrayType(type) || checker.isTupleType(type)) {
            return [];
        }

        if (type.getSymbol()?.getName() === 'Date') {
            return '2026-12-29T12:00:00.000Z';
        }

        return null;
    }

    if (type.flags & (ts.TypeFlags.Any | ts.TypeFlags.Unknown)) {
        return sampleUnknownValue(propertyName);
    }

    if (
        type.flags &
        (ts.TypeFlags.Null | ts.TypeFlags.Undefined | ts.TypeFlags.Never)
    ) {
        return null;
    }

    if (type.isUnion()) {
        const candidates = type.types.filter(
            (member) =>
                !(
                    member.flags &
                    (ts.TypeFlags.Null |
                        ts.TypeFlags.Undefined |
                        ts.TypeFlags.Never)
                ),
        );

        return candidates.length
            ? sampleType(
                  candidates[0],
                  sourceFile,
                  depth + 1,
                  ancestors,
                  propertyName,
              )
            : null;
    }

    if (type.isIntersection()) {
        const merged = {};

        for (const member of type.types) {
            const value = sampleType(
                member,
                sourceFile,
                depth + 1,
                ancestors,
                propertyName,
            );

            if (value && typeof value === 'object' && !Array.isArray(value)) {
                Object.assign(merged, value);
            }
        }

        return merged;
    }

    if (type.flags & ts.TypeFlags.StringLiteral) {
        return type.value;
    }

    if (type.flags & ts.TypeFlags.NumberLiteral) {
        return type.value;
    }

    if (type.flags & ts.TypeFlags.BooleanLiteral) {
        return type.intrinsicName === 'true';
    }

    if (type.flags & ts.TypeFlags.StringLike) {
        return sampleStringValue(propertyName);
    }

    if (type.flags & ts.TypeFlags.NumberLike) {
        return 1;
    }

    if (type.flags & ts.TypeFlags.BooleanLike) {
        const key = propertyName
            .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
            .toLowerCase();

        if (
            /(?:archived|deleted|disabled|blocked|expired|revoked|read.?only|locked|hidden|suspended|failed|cancelled|reversed|removed|is_paid|is_settled)/u.test(
                key,
            )
        ) {
            return false;
        }

        return /(?:^|_)(?:can|has|is|enabled|active|available|verified|supported|allow|manageable|visible|configured|ready|effective|primary|default)(?:_|$)/u.test(
            key,
        );
    }

    if (type.flags & ts.TypeFlags.BigIntLike) {
        return '1';
    }

    if (type.flags & ts.TypeFlags.EnumLike) {
        const literal = type.isUnion() ? type.types[0] : type;

        if (literal.flags & ts.TypeFlags.StringLiteral) {
            return literal.value;
        }

        if (literal.flags & ts.TypeFlags.NumberLiteral) {
            return literal.value;
        }
    }

    if (checker.isArrayType(type) || checker.isTupleType(type)) {
        const elementType = checker.getIndexTypeOfType(
            type,
            ts.IndexKind.Number,
        );

        if (
            elementType &&
            !(elementType.flags & (ts.TypeFlags.Any | ts.TypeFlags.Unknown)) &&
            depth < 5
        ) {
            const item = sampleType(
                elementType,
                sourceFile,
                depth + 1,
                ancestors,
                propertyName,
            );

            return item === undefined ? [] : [item];
        }

        return [];
    }

    if (type.getSymbol()?.getName() === 'Date') {
        return '2026-12-29T12:00:00.000Z';
    }

    if (type.getCallSignatures().length > 0) {
        return undefined;
    }

    const typeId = type.id;

    if (typeId !== undefined && ancestors.has(typeId)) {
        return null;
    }

    const nextAncestors = new Set(ancestors);

    if (typeId !== undefined) {
        nextAncestors.add(typeId);
    }

    const properties = checker.getPropertiesOfType(type);

    if (properties.length > 0) {
        const value = {};

        for (const property of properties.slice(0, 100)) {
            if (property.flags & ts.SymbolFlags.Method) {
                continue;
            }

            const declaration =
                property.valueDeclaration ??
                property.declarations?.[0] ??
                sourceFile;
            const propertyType = checker.getTypeOfSymbolAtLocation(
                property,
                declaration,
            );
            const sample = sampleType(
                propertyType,
                sourceFile,
                depth + 1,
                nextAncestors,
                property.getName(),
            );

            if (sample !== undefined) {
                value[property.getName()] = sample;
            }
        }

        return value;
    }

    if (
        checker.getIndexTypeOfType(type, ts.IndexKind.String) ||
        checker.getIndexTypeOfType(type, ts.IndexKind.Number)
    ) {
        const key = propertyName
            .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
            .toLowerCase();

        if (key === 'before' || key === 'after') {
            return sampleUnknownValue(propertyName);
        }

        return {};
    }

    return {};
}

const pages = {};
const inferenceCounts = {};

for (const { number, pagePath } of inventoryPages) {
    const absolutePath = resolve(root, pagePath);
    const sourceFile = program.getSourceFile(absolutePath);

    if (!sourceFile) {
        throw new Error(
            'The TypeScript program did not load inventory page ' +
                number +
                ': ' +
                pagePath,
        );
    }

    const resolved = propsTypeForPage(sourceFile);
    const props = resolved.type ? sampleType(resolved.type, sourceFile) : {};

    if (!props || typeof props !== 'object' || Array.isArray(props)) {
        throw new Error(
            'The generated props for ' + pagePath + ' are not an object.',
        );
    }

    pages[pagePath] = {
        number,
        component: pagePath
            .replace(/^resources\/js\/pages\//, '')
            .replace(/\.tsx$/, ''),
        inference: resolved.inference,
        props,
    };
    inferenceCounts[resolved.inference] =
        (inferenceCounts[resolved.inference] ?? 0) + 1;
}

const fixtureOverrides = {
    'resources/js/pages/verticals/gaming/live/index.tsx': {
        workspace: {
            id: 131,
            name: 'فضای کاری آزمایشی پذیرش',
            currency: 'IRR',
        },
        branch: { id: 131, name: 'شعبه آزمایشی' },
        branches: [],
        stations: [],
        sessions: [],
        tariffs: [],
        timePackages: [],
        catalogServices: [],
        canManage: false,
        canManageConfiguration: false,
        canViewReports: false,
        canViewFinance: false,
        canManageFinance: false,
        canReceivePayments: false,
        canSettle: false,
        matchResultsEnabled: false,
        canCorrectMatchResults: false,
        financialAccounts: [],
        errors: {},
        pageMode: 'all',
    },
    'resources/js/pages/verticals/hospitality/live/index.tsx': {
        workspace: {
            id: 131,
            name: 'فضای کاری آزمایشی پذیرش',
            currency: 'IRR',
            timezone: 'Asia/Tehran',
        },
        branch: { id: 131, name: 'شعبه آزمایشی' },
        availableBranches: [],
        canManage: false,
        canSettle: false,
        canViewFinance: false,
        roomTypes: [],
        rooms: [],
        rates: [],
        reservations: [],
        stays: [],
        tasks: [],
        assignees: [],
        financialAccounts: [],
        errors: {},
        flash: {},
        pageMode: 'all',
        locale: 'fa',
    },
    'resources/js/pages/verticals/restaurant/live/index.tsx': {
        workspace: {
            id: 131,
            name: 'فضای کاری آزمایشی پذیرش',
            currency: 'IRR',
        },
        branch: { id: 131, name: 'شعبه آزمایشی' },
        availableBranches: [],
        menuCategories: [],
        menuItems: [],
        modifierGroups: [],
        modifiers: [],
        menuItemModifierGroups: [],
        areas: [],
        tables: [],
        arrivedReservations: [],
        orders: [],
        configurationEvents: [],
        restaurantInventory: {
            canManage: false,
            warehouseId: null,
            settingRevision: null,
            warehouses: [],
            products: [],
            recipes: [],
        },
        canManage: false,
        canSettle: false,
        canViewFinance: false,
        financialAccounts: [],
        incomeCategories: [],
        errors: {},
        pageMode: 'all',
    },
    'resources/js/pages/workspaces/branches/index.tsx': {
        workspace: {
            id: 131,
            name: 'فضای کاری آزمایشی پذیرش',
            organization: 'سازمان آزمایشی پذیرش UX',
        },
        branches: {
            data: [],
            current_page: 1,
            last_page: 1,
            total: 0,
            from: null,
            to: null,
            prev_page_url: null,
            next_page_url: null,
        },
        replacementBranches: [],
        branchQuota: { limit: 3, used: 1, remaining: 2 },
        activeBranchCount: 1,
        isReadOnly: true,
        canManageBranches: false,
        locale: 'fa',
        filters: { search: '', status: 'all', per_page: 15 },
    },
    'resources/js/pages/workspaces/branches/transfers/index.tsx': {
        branch: {
            id: 131,
            name: 'شعبه آزمایشی',
            code: 'QA-131',
            workspace_id: 131,
        },
        transfers: {
            data: [],
            current_page: 1,
            last_page: 1,
            total: 0,
            prev_page_url: null,
            next_page_url: null,
        },
        canManage: false,
        canCreate: false,
        canAdvance: false,
        destinationBranches: [],
        sourceWarehouses: [],
        destinationWarehouses: [],
        products: [],
        filters: { search: '', status: 'all' },
    },
    'resources/js/pages/verticals/personal-finance/recurring/index.tsx': {
        timezoneDefault: 'Asia/Tehran',
    },
    'resources/js/pages/workspaces/cheques/aging.tsx': {
        workingCalendar: {
            configured: false,
            workingDays: [0, 1, 2, 3, 4, 5],
            overrides: [],
            events: [],
            updatedAt: '2026-12-29T12:00:00.000Z',
            canManage: false,
            scope: 'workspace',
            defaultPolicy: 'calendar_days',
            adjustmentPolicy: 'none',
        },
    },
    'resources/js/pages/workspaces/data-exchange/import.tsx': {
        import: {
            id: 131,
            resource_key: 'customers',
            original_name: 'qa-customers.csv',
            format: 'csv',
            status: 'uploaded',
            rows_total: 1,
            rows_valid: 1,
            rows_rejected: 0,
            rows_imported: 0,
            rows_skipped: 0,
            error_message: null,
        },
        preview: {
            headers: ['name'],
            sample: [['داده آزمایشی']],
            sample_count: 1,
        },
        resource: {
            label: 'مشتریان',
            fields: { name: 'نام' },
            required: ['name'],
        },
        rows: [
            {
                id: 131,
                row_number: 1,
                source_data: '{}',
                errors: '{}',
                status: 'valid',
            },
        ],
        mapping: {},
        options: { duplicate_policy: 'skip' },
        flash: {},
        errors: {},
    },
    'resources/js/pages/workspaces/projects/show.tsx': {
        progress: null,
        financial: null,
        parties: [],
        financialAccounts: [],
        financialCategories: [],
        ledgerEntries: [],
        contracts: [],
        contractRevisions: [],
        contractMilestones: [],
        contractGuarantees: [],
        valuations: [],
        valuationPayments: [],
        stages: [],
        wbsStages: [],
        stageAssignees: [],
        wbsRevisions: [],
        wbsStageChanges: [],
        progressReports: [],
        progressTrend: [],
        documents: [],
        dailyLogs: [],
    },
};

for (const [pagePath, overrides] of Object.entries(fixtureOverrides)) {
    const page = pages[pagePath];

    if (!page) {
        throw new Error(
            'UX131 fixture override references a page outside the inventory: ' +
                pagePath,
        );
    }

    page.props = { ...page.props, ...overrides };
    page.inference += '+deterministic-acceptance-fixture';
}

const canonicalAliases = {
    'resources/js/pages/verticals/gaming/index.tsx':
        'resources/js/pages/verticals/gaming/live/index.tsx',
    'resources/js/pages/verticals/gaming/services/index.tsx':
        'resources/js/pages/verticals/gaming/live/index.tsx',
    'resources/js/pages/verticals/gaming/sessions/index.tsx':
        'resources/js/pages/verticals/gaming/live/index.tsx',
    'resources/js/pages/verticals/gaming/stations/index.tsx':
        'resources/js/pages/verticals/gaming/live/index.tsx',
    'resources/js/pages/verticals/gaming/tariffs/index.tsx':
        'resources/js/pages/verticals/gaming/live/index.tsx',
    'resources/js/pages/verticals/hospitality/check-in/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/hospitality/folio/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/hospitality/housekeeping/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/hospitality/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/hospitality/rates/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/hospitality/reservations/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/hospitality/room-types/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/hospitality/rooms/index.tsx':
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    'resources/js/pages/verticals/restaurant/billing/index.tsx':
        'resources/js/pages/verticals/restaurant/live/index.tsx',
    'resources/js/pages/verticals/restaurant/floor/index.tsx':
        'resources/js/pages/verticals/restaurant/live/index.tsx',
    'resources/js/pages/verticals/restaurant/index.tsx':
        'resources/js/pages/verticals/restaurant/live/index.tsx',
    'resources/js/pages/verticals/restaurant/menu/index.tsx':
        'resources/js/pages/verticals/restaurant/live/index.tsx',
};

for (const [aliasPath, canonicalPath] of Object.entries(canonicalAliases)) {
    const aliasPage = pages[aliasPath];
    const canonicalPage = pages[canonicalPath];

    if (!aliasPage || !canonicalPage) {
        throw new Error(
            'UX131 alias fixture is missing its alias or canonical page: ' +
                aliasPath +
                ' -> ' +
                canonicalPath,
        );
    }

    aliasPage.props = JSON.parse(JSON.stringify(canonicalPage.props));
    aliasPage.inference = 'canonical-alias-fixture:' + canonicalPath;
}

const output = {
    schema_version: 1,
    scope_page_count: inventoryPages.length,
    generated_at: new Date().toISOString(),
    fixture_source:
        'TypeScript component parameters, page.props type assertions and typed usePage declarations',
    inference_counts: inferenceCounts,
    pages,
};

writeFileSync(outputPath, JSON.stringify(output, null, 2) + '\n', 'utf8');

console.log(
    [
        'UX131_FIXTURES=131',
        'TYPED=' + (inferenceCounts['default-export-component-parameter'] ?? 0),
        'USE_PAGE_TYPED=' + (inferenceCounts['typed-usePage-props'] ?? 0),
        'FALLBACK=' +
            ((inferenceCounts['untyped-component-or-usePage'] ?? 0) +
                (inferenceCounts['missing-default-export'] ?? 0)),
    ].join('; '),
);
