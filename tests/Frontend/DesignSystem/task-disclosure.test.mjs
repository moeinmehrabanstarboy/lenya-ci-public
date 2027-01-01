import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (path) => readFileSync(resolve(root, path), 'utf8');

const disclosure = read(
    'resources/js/components/workspaces/core/TaskDisclosure.tsx',
);
const taskCard = read(
    'resources/js/components/workspaces/core/BusinessTaskCard.tsx',
);
const progressiveFormFlow = read(
    'resources/js/components/workspaces/core/ProgressiveFormFlow.tsx',
);
const progressiveRuntimeFallback = read(
    'resources/js/components/workspaces/core/ProgressiveFormRuntimeFallback.tsx',
);
const progressiveFormSuccessToast = read(
    'resources/js/lib/progressive-form-success-toast.ts',
);
const flashToastHook = read('resources/js/hooks/use-flash-toast.ts');
const financialSection = read(
    'resources/js/components/workspaces/core/BusinessTaskSection.tsx',
);
const financialAccountsPage = read(
    'resources/js/pages/workspaces/financial-accounts/index.tsx',
);
const dialog = read('resources/js/components/ui/dialog.tsx');
const cardPrimitive = read('resources/js/components/ui/card.tsx');
const workspacePanelCss = read('resources/css/task-workspace-panel.css');
const organizationSection = read(
    'resources/js/components/workspaces/core/OrganizationSection.tsx',
);

void test('shared task disclosure is an accessible card launcher with controlled dialog state', () => {
    assert.match(
        disclosure,
        /<Dialog modal=\{false\} open=\{open\} onOpenChange=\{setOpen\}/,
    );
    assert.match(disclosure, /<DialogTrigger asChild>/);
    assert.match(disclosure, /<button\s+type="button"/);
    assert.match(disclosure, /<DialogContent/);
    assert.match(disclosure, /ورود به بخش/);
    assert.match(disclosure, /DialogTitle/);
    assert.match(disclosure, /DialogDescription/);
    assert.match(disclosure, /forceOpen/);
    assert.doesNotMatch(disclosure, /Collapsible(?:Content|Trigger)?/);
});

void test('legacy defaultOpen does not open the focused workspace during initial page render', () => {
    assert.match(disclosure, /const \[open, setOpen\] = useState\(forceOpen\)/);
    assert.doesNotMatch(disclosure, /useState\(defaultOpen/);
    assert.match(disclosure, /if \(forceOpen\) setOpen\(true\)/);
});

void test('launcher cards keep consistent dimensions and compact typography', () => {
    assert.match(disclosure, /h-28 w-full min-w-0 self-start/);
    assert.match(
        disclosure,
        /className=\{cn\(\s*className,\s*'group relative h-28/,
    );
    assert.match(disclosure, /flex h-full min-h-0 min-w-0 flex-1/);
    assert.match(disclosure, /line-clamp-2 min-w-0 break-words/);
    assert.match(disclosure, /line-clamp-1 text-xs leading-5/);
    assert.doesNotMatch(disclosure, /relative h-full w-full/);
});

void test('form cards support explicit launcher intent when a nested component hides its native form', () => {
    assert.match(taskCard, /hasExplicitLauncherIntent/);
    assert.match(
        taskCard,
        /taskTitle !== undefined \|\| taskDescription !== undefined/,
    );
    assert.match(
        taskCard,
        /forceCollapsible \|\|\s*hasNativeForm\(children\) \|\|\s*hasExplicitLauncherIntent/,
    );
    assert.match(taskCard, /if \(disableAutoCollapse \|\| !shouldLaunch\)/);
    assert.match(financialSection, /forceCollapsible/);
});

void test('focused workspace is non-modal and keeps the application shell interactive', () => {
    assert.match(disclosure, /<Dialog modal=\{false\} open=\{open\}/);
    assert.match(disclosure, /showOverlay=\{false\}/);
    assert.match(disclosure, /customPosition/);
    assert.match(disclosure, /hideCloseButton/);
    assert.match(disclosure, /<DialogClose/);
    assert.match(disclosure, /dir=\{direction\}/);
    assert.match(dialog, /showOverlay\?: boolean/);
    assert.match(dialog, /showOverlay \? \([\s\S]*<DialogOverlay/);
    assert.match(dialog, /customPosition\?: boolean/);
    assert.match(dialog, /hideCloseButton\?: boolean/);
    assert.match(dialog, /customPosition\s*\?\s*"fixed z-50"/);
    assert.match(workspacePanelCss, /position: fixed !important/);
    assert.match(workspacePanelCss, /inset: 0 !important/);
    assert.match(workspacePanelCss, /pointer-events: none !important/);
    assert.match(workspacePanelCss, /pointer-events: auto/);
    assert.match(workspacePanelCss, /z-index: 70 !important/);
});

void test('Card forwards explicit launcher metadata to nested form cards', () => {
    assert.match(cardPrimitive, /taskTitle\?: React\.ReactNode/);
    assert.match(cardPrimitive, /taskDescription\?: React\.ReactNode/);
    assert.match(cardPrimitive, /icon\?: React\.ReactNode/);
    assert.match(cardPrimitive, /meta\?: React\.ReactNode/);
    assert.match(cardPrimitive, /taskTitle=\{taskTitle\}/);
    assert.match(cardPrimitive, /taskDescription=\{taskDescription\}/);
    assert.match(cardPrimitive, /icon=\{icon\}/);
    assert.match(cardPrimitive, /meta=\{meta\}/);
});

void test('focused workspace stays mounted across close and open while remaining hidden from layout when closed', () => {
    assert.match(disclosure, /<DialogContent\s+dir=\{direction\}\s+forceMount/);
    assert.match(disclosure, /data-\[state=closed\]:hidden/);
    assert.match(dialog, /forceMount=\{forceMount\}/);
    assert.match(dialog, /overlayClassName\?: string/);
    assert.match(
        dialog,
        /<DialogOverlay forceMount=\{forceMount\} className=\{overlayClassName\} \/>/,
    );
});

void test('focused workspace is visually centered on laptop screens without overlapping the sidebar', () => {
    assert.match(disclosure, /className="lenya-task-workspace-panel__viewport/);
    assert.match(
        disclosure,
        /className="lenya-task-workspace-panel relative flex/,
    );
    assert.match(
        disclosure,
        /lenya-task-workspace-panel__content min-h-0 flex-1 overflow-y-auto/,
    );
    assert.match(disclosure, /lenya-task-workspace-panel__close/);
    assert.match(disclosure, /motion-reduce:animate-none/);
    assert.match(disclosure, /motion-reduce:transition-none/);
    assert.match(workspacePanelCss, /place-items: center !important/);
    assert.match(workspacePanelCss, /padding-inline: 1\.25rem !important/);
    assert.match(
        workspacePanelCss,
        /--lenya-task-panel-sidebar-width: 17\.5rem/,
    );
    assert.match(
        workspacePanelCss,
        /--lenya-task-panel-sidebar-width: 4\.75rem/,
    );
    assert.match(
        workspacePanelCss,
        /width: min\([\s\S]*56rem[\s\S]*100vw[\s\S]*2\.5rem/,
    );
    assert.match(workspacePanelCss, /width: min\(64rem, 100%\)/);
    assert.match(workspacePanelCss, /place-items: center !important/);
    assert.match(
        workspacePanelCss,
        /\.lenya-task-workspace-panel__legacy-content[\s\S]*padding-inline: 0 !important/,
    );
    assert.match(workspacePanelCss, /height: min\(46rem, 100%\)/);
    assert.match(workspacePanelCss, /border-radius: 1\.5rem/);
    assert.match(
        workspacePanelCss,
        /backdrop-filter: blur\(12px\) saturate\(128%\)/,
    );
    assert.match(workspacePanelCss, /box-shadow:[\s\S]*inset 0 1px 0/);
    assert.match(workspacePanelCss, /padding-block: 6rem/);
    assert.match(workspacePanelCss, /safe-area-inset-bottom/);
    assert.match(workspacePanelCss, /@media \(max-width: 640px\)/);
    assert.match(workspacePanelCss, /prefers-reduced-motion: reduce/);
});
void test('workspace forms use one scroll surface and compact aligned controls', () => {
    assert.match(
        workspacePanelCss,
        /\.lenya-task-workspace-panel__content[\s\S]*overflow-y: auto/,
    );
    assert.match(workspacePanelCss, /scrollbar-gutter: stable/);
    assert.match(workspacePanelCss, /min-height: 2\.5rem !important/);
    assert.match(workspacePanelCss, /height: 2\.5rem/);
    assert.match(workspacePanelCss, /border-radius: 0\.7rem/);
    assert.match(workspacePanelCss, /font-size: 0\.84rem/);
    assert.match(workspacePanelCss, /min-height: 5\.25rem !important/);
    assert.match(
        workspacePanelCss,
        /form\[class~='grid'\][\s\S]*row-gap: 0\.65rem/,
    );
    assert.match(workspacePanelCss, /gap: 0\.4rem/);
    assert.match(workspacePanelCss, /align-items: start/);
    assert.match(disclosure, /lenya-task-workspace-panel__content/);
});
void test('workspace controls use consistent compact dimensions and single-column field rhythm', () => {
    assert.match(taskCard, /lenya-task-workspace-panel__legacy-content/);
    assert.match(
        workspacePanelCss,
        /\.lenya-task-workspace-panel__legacy-content[\s\S]*min-width: 0/,
    );
    assert.match(workspacePanelCss, /padding-inline: 0 !important/);
    assert.match(workspacePanelCss, /min-height: 2\.5rem !important/);
    assert.match(workspacePanelCss, /height: 2\.5rem !important/);
    assert.match(workspacePanelCss, /min-height: 5\.25rem !important/);
    assert.match(workspacePanelCss, /font-size: 0\.84rem/);
    assert.match(workspacePanelCss, /line-height: 1\.5/);
    assert.match(workspacePanelCss, /gap: 0\.4rem/);
    assert.match(workspacePanelCss, /row-gap: 0\.65rem/);
    assert.match(workspacePanelCss, /scrollbar-gutter: stable/);
});
void test('workspace native forms are enhanced with a progressive one-field-at-a-time flow', () => {
    assert.match(
        taskCard,
        /import ProgressiveFormFlow from '@\/components\/workspaces\/core\/ProgressiveFormFlow'/,
    );
    assert.match(
        taskCard,
        /<ProgressiveFormFlow>\{body\}<\/ProgressiveFormFlow>/,
    );
    assert.match(progressiveFormFlow, /ProgressiveFormRuntimeFallback/);
    assert.match(progressiveFormFlow, /function isFieldGroup\(/);
    assert.match(progressiveFormFlow, /countControls\(node\) >= 1/);
    assert.match(progressiveFormFlow, /countLabels\(node\) === 1/);
    assert.match(progressiveFormFlow, /findLabel\(node\) !== null/);
    assert.match(progressiveFormFlow, /data-progressive-field=\{step\}/);
    assert.match(progressiveFormFlow, /Children\.toArray\(node\)\.map/);
    assert.match(
        progressiveFormFlow,
        /hidden=\{Math\.floor\(step \/ fieldsPerStep\) !== activeStep\}/,
    );
    assert.match(progressiveFormFlow, /next: 'ادامه'/);
    assert.match(progressiveFormFlow, /const FIELDS_PER_STEP = 3/);
    assert.match(
        progressiveFormFlow,
        /const stepCount = Math\.ceil\(fields.length \/ FIELDS_PER_STEP\)/,
    );
    assert.match(progressiveFormFlow, /مرحله قبل/);
    assert.match(progressiveFormFlow, /setActiveStep\(fieldStep\)/);
    assert.match(progressiveFormFlow, /disabled=\{!visited\}/);
});

void test('progressive flow supports composite and custom controls without splitting a single labeled field', () => {
    assert.match(progressiveFormFlow, /PersianDateInput/);
    assert.match(progressiveFormFlow, /CurrencyInput/);
    assert.match(progressiveFormFlow, /typeof props\.onChange === 'function'/);
    assert.match(progressiveFormFlow, /typeof props\.name === 'string'/);
    assert.match(progressiveFormFlow, /props\.label !== undefined/);
    assert.match(progressiveFormFlow, /\['submit', 'image'\]/);
    assert.match(progressiveFormFlow, /option\.value\.trim\(\)\.length > 0/);
    assert.match(progressiveFormFlow, /label\?: ReactNode/);
    assert.match(progressiveFormFlow, /isSelfContainedLabeledControl/);
    assert.match(progressiveFormFlow, /props\.placeholder !== undefined/);
    assert.match(
        progressiveFormFlow,
        /propsOf\(node\)\.placeholder !== undefined/,
    );
    assert.match(
        progressiveFormFlow,
        /const isSelfContainedLabeledControl =\s*isControl\(node\)/,
    );
    assert.match(progressiveFormFlow, /props\['aria-label'\] !== undefined/);
    assert.match(
        progressiveFormFlow,
        /countLabels\(node\) === 0 && findPlaceholder\(node\) !== null/,
    );
    assert.match(progressiveFormFlow, /!propsOf\(node\)\.asChild/);
    assert.match(
        progressiveFormFlow,
        /focusable\.focus\(\{ preventScroll: true \}\)/,
    );
    assert.match(progressiveFormFlow, /countLabels\(node\) === 1/);
    assert.match(
        progressiveFormFlow,
        /type === 'checkbox' \|\| control\.type === 'radio'/,
    );
    assert.match(progressiveFormFlow, /aria-checked/);
    assert.match(progressiveFormFlow, /isLegendGroup/);
    assert.match(progressiveFormFlow, /\['label', 'legend'\]/);
    assert.match(progressiveFormFlow, /\['group', 'radiogroup'\]/);
    assert.match(progressiveFormFlow, /\[role="radio"\]/);
    assert.match(progressiveFormFlow, /aria-label/);
    assert.match(progressiveFormFlow, /handleEnterKey/);
    assert.match(progressiveFormFlow, /event\.preventDefault\(\)/);
    assert.match(progressiveFormFlow, /activeStep >= lastStep/);
});

void test('progressive form localizes its guidance and protects sensitive values in the summary', () => {
    assert.match(progressiveFormFlow, /const isPersian =/);
    assert.match(progressiveFormFlow, /Add information one step at a time/);
    assert.match(progressiveFormFlow, /aria-label=\{copy\.progress\}/);
    assert.match(progressiveFormFlow, /control\.type === 'password'/);
    assert.match(progressiveFormFlow, /\$\{control\.name\} \$\{control\.id\}/);
    assert.match(
        progressiveFormFlow,
        /return control\.value\.trim\(\) \? '••••••' : ''/,
    );
    assert.match(progressiveFormFlow, /maskLabel = \//);
    assert.match(progressiveFormFlow, /رمز\(\?: عبور\)/);
    assert.match(progressiveFormFlow, /customValues\.length && maskLabel/);
    assert.match(progressiveFormFlow, /data-placeholder/);
    assert.match(
        progressiveFormFlow,
        /if \(fields\.length < 2\) \{[\s\S]*?<ProgressiveFormRuntimeFallback/,
    );
    assert.match(
        progressiveFormFlow,
        /focusable\.focus\(\{ preventScroll: true \}\)/,
    );
});

void test('progressive forms validate hidden steps before allowing the original submit event', () => {
    assert.match(progressiveFormFlow, /useLayoutEffect\(\(\) => \{/);
    assert.match(
        progressiveFormFlow,
        /const previousNoValidate = form\.noValidate/,
    );
    assert.match(progressiveFormFlow, /form\.noValidate = true/);
    assert.match(
        progressiveFormFlow,
        /const submitter = \(event as SubmitEvent\)\.submitter/,
    );
    assert.match(progressiveFormFlow, /submitter\.formNoValidate/);
    assert.match(
        progressiveFormFlow,
        /form\.addEventListener\('submit', handleSubmit, true\)/,
    );
    assert.match(
        progressiveFormFlow,
        /form\.removeEventListener\('submit', handleSubmit, true\)/,
    );
    assert.match(progressiveFormFlow, /form\.noValidate = previousNoValidate/);
    assert.match(progressiveFormFlow, /control\.matches\(':disabled'\)/);
    assert.match(progressiveFormFlow, /control\.checkValidity\(\)/);
    assert.match(progressiveFormFlow, /event\.preventDefault\(\)/);
    assert.match(progressiveFormFlow, /event\.stopPropagation\(\)/);
    assert.doesNotMatch(progressiveFormFlow, /stopImmediatePropagation/);
    assert.match(
        progressiveFormFlow,
        /const firstUnvisitedStep = Array\.from\(/,
    );
    assert.match(progressiveFormFlow, /const nextSequentialStep =/);
    assert.match(progressiveFormFlow, /activeStep < stepCount - 1/);
    assert.match(
        progressiveFormFlow,
        /Math\.floor\(invalidField\.index \/ FIELDS_PER_STEP\)/,
    );
    assert.match(progressiveFormFlow, /step > highestVisitedStep/);
    assert.match(progressiveFormFlow, /const targetStep =/);
    assert.match(
        progressiveFormFlow,
        /invalidFieldStep !== null &&[\s\S]*invalidFieldStep <= highestVisitedStep/,
    );
    assert.match(
        progressiveFormFlow,
        /setPendingInvalidStep\([\s\S]*invalidFieldStep === targetStep/,
    );
    assert.match(
        progressiveFormFlow,
        /aria-valuenow=\{highestVisitedStep \+ 1\}/,
    );
    assert.match(progressiveFormFlow, /nativeInvalid\.reportValidity\(\)/);
});

void test('every submit control stays hidden until the last progressive step', () => {
    assert.match(progressiveFormFlow, /if \(isSubmitButton\(node\)\)/);
    assert.match(
        progressiveFormFlow,
        /if \(isSubmitButton\(node\)\) \{[\s\S]*?data-progressive-actions/,
    );
    assert.match(progressiveFormFlow, /control\.matches\(':disabled'\)/);
    assert.match(
        progressiveFormFlow,
        /key=\{node\.key \?\? 'progressive-form-submit'\}/,
    );
    assert.match(progressiveFormFlow, /data-progressive-actions/);
    assert.match(
        progressiveFormFlow,
        /hidden=\{activeStep !== stepCount - 1\}/,
    );
    assert.match(
        progressiveFormFlow,
        /if \(containsSubmit\(node\) && countControls\(node\) === 0\)/,
    );
});

void test('progressive form shows live values beside the current field and preserves the original submit flow', () => {
    assert.match(progressiveFormFlow, /lenya-progressive-form__summary/);
    assert.match(progressiveFormFlow, /مقادیر واردشده/);
    assert.match(
        progressiveFormFlow,
        /next\[field\.index\] = readFieldValue\([\s\S]*field\.label/,
    );
    assert.match(
        progressiveFormFlow,
        /new MutationObserver\(scheduleRefresh\)/,
    );
    assert.match(progressiveFormFlow, /onInput=\{onValueChange\}/);
    assert.match(progressiveFormFlow, /onChange=\{onValueChange\}/);
    assert.match(progressiveFormFlow, /data-progressive-actions/);
    assert.match(
        progressiveFormFlow,
        /hidden=\{activeStep !== stepCount - 1\}/,
    );
    assert.match(progressiveFormFlow, /hasSubmitAction/);
    assert.match(progressiveFormFlow, /type="submit"/);
    assert.match(progressiveFormFlow, /nativeInvalid\.reportValidity\(\)/);
    assert.match(
        progressiveFormFlow,
        /if \(fields\.length < 2\) \{[\s\S]*?<ProgressiveFormRuntimeFallback/,
    );
    assert.match(
        progressiveFormFlow,
        /<p aria-live="polite" aria-atomic="true">/,
    );
    assert.doesNotMatch(progressiveFormFlow, /<ol[\s\S]*aria-live=/);
    assert.match(
        progressiveFormFlow,
        /\[role="combobox"\], \[role="checkbox"\], \[role="radio"\]/,
    );
});

void test('progressive summaries skip redundant rerenders and mask labeled custom secrets', () => {
    assert.match(progressiveFormFlow, /const maskLabel = \/password/);
    assert.match(
        progressiveFormFlow,
        /maskLabel \? '••••••' : nativeValues\.join/,
    );
    assert.match(progressiveFormFlow, /customValues\.length && maskLabel/);
    assert.match(progressiveFormFlow, /setValues\(\(current\) => \{/);
    assert.match(
        progressiveFormFlow,
        /currentKeys\.length === nextKeys\.length/,
    );
    assert.match(progressiveFormFlow, /return current;/);
    assert.match(progressiveFormFlow, /\}, \[fields\]\);/);
});

void test('progressive summaries discard removed fields and observe custom control value changes', () => {
    assert.match(
        progressiveFormFlow,
        /const next: Record<number, string> = \{\}/,
    );
    assert.match(
        progressiveFormFlow,
        /fieldRefs\.current\.forEach\(\(element\) =>/,
    );
    assert.match(progressiveFormFlow, /'aria-checked'/);
    assert.match(progressiveFormFlow, /'aria-valuetext'/);
    assert.match(progressiveFormFlow, /'data-placeholder'/);
    assert.match(progressiveFormFlow, /\}, \[fields, refreshValues\]\)/);
    assert.match(progressiveFormFlow, /\}, \[activeStep, fields\]\)/);
});

void test('progressive summary counts only reached values and keeps future values pending', () => {
    assert.match(
        progressiveFormFlow,
        /Math\.floor\(field\.index \/ FIELDS_PER_STEP\) <= highestVisitedStep/,
    );
    assert.match(
        progressiveFormFlow,
        /Boolean\(values\[field\.index\]\?\.trim\(\)\)/,
    );
    assert.match(
        progressiveFormFlow,
        /const complete = visited && Boolean\(value\.trim\(\)\)/,
    );
    assert.match(
        progressiveFormFlow,
        /visited\s*\?\s*value \|\| copy\.empty\s*:\s*copy\.pending/,
    );
});

void test('going back preserves every previously visited step and its entered value', () => {
    assert.match(
        progressiveFormFlow,
        /const \[highestVisitedStep, setHighestVisitedStep\] = useState\(0\)/,
    );
    assert.match(
        progressiveFormFlow,
        /setHighestVisitedStep\(\(step\) => Math\.max\(step, activeStep\)\)/,
    );
    assert.match(
        progressiveFormFlow,
        /const visited = fieldStep <= highestVisitedStep/,
    );
    assert.match(progressiveFormFlow, /disabled=\{!visited\}/);
    assert.match(progressiveFormFlow, /setHighestVisitedStep\(0\)/);
    assert.match(
        progressiveFormFlow,
        /previousFieldSignature\.current === fieldSignature/,
    );
    assert.match(progressiveFormFlow, /values\[field\.index\] \?\? ''/);
    assert.match(
        progressiveFormFlow,
        /const progress = \(\(highestVisitedStep \+ 1\) \/ stepCount\) \* 100/,
    );
});

void test('dynamic progressive fields are matched by stable control metadata, not just visible labels', () => {
    assert.match(
        progressiveFormFlow,
        /type FieldStep = \{[\s\S]*identity: string/,
    );
    assert.match(
        progressiveFormFlow,
        /function findFieldIdentity\(node: ReactNode\): string/,
    );
    assert.match(progressiveFormFlow, /props\.id \?\? ''/);
    assert.match(progressiveFormFlow, /props\.name \?\? ''/);
    assert.match(progressiveFormFlow, /props\.type \?\? ''/);
    assert.match(progressiveFormFlow, /identity: findFieldIdentity\(node\)/);
    assert.match(
        progressiveFormFlow,
        /\$\{field\.index\}:\$\{field\.label\}:\$\{field\.identity\}/,
    );
    assert.match(progressiveFormFlow, /setPendingInvalidStep\(null\)/);
    assert.match(progressiveFormFlow, /invalidFieldSignature\.current = ''/);
});

void test('unchanged server validation errors do not repeatedly force the current step backwards', () => {
    assert.match(
        progressiveFormFlow,
        /const invalidFieldSignature = useRef\(''\)/,
    );
    assert.match(
        progressiveFormFlow,
        /const signature = invalidSteps\.join\(','\)/,
    );
    assert.match(
        progressiveFormFlow,
        /if \(signature === invalidFieldSignature\.current\) return/,
    );
    assert.match(
        progressiveFormFlow,
        /invalidFieldSignature\.current = signature/,
    );
});

void test('progressive form keeps a single entry point, a side-by-side summary and a mobile fallback', () => {
    assert.match(workspacePanelCss, /form:has\(> \.lenya-progressive-form\)/);
    assert.match(
        workspacePanelCss,
        /\.lenya-progressive-form\s*\{[\s\S]*grid-template-columns: minmax\(0, 1\.25fr\) minmax\(15rem, 0\.75fr\)/,
    );
    assert.match(
        workspacePanelCss,
        /\.lenya-progressive-form__field\[hidden\][\s\S]*display: none !important/,
    );
    assert.match(
        workspacePanelCss,
        /\.lenya-progressive-form__actions\[hidden\][\s\S]*display: none !important/,
    );
    assert.match(
        workspacePanelCss,
        /\.lenya-progressive-form__summary\s*\{[\s\S]*position: sticky/,
    );
    assert.match(
        workspacePanelCss,
        /@media \(max-width: 960px\)[\s\S]*grid-template-columns: minmax\(0, 1fr\)/,
    );
    assert.match(
        workspacePanelCss,
        /\.lenya-progressive-form__actions\s*\{[\s\S]*grid-column: 1 \/ -1/,
    );
    assert.match(
        workspacePanelCss,
        /\.lenya-task-workspace-panel__content\s*\{[\s\S]*overflow-y: auto/,
    );
});

void test('custom Dialog positioning excludes its default physical centering utilities', () => {
    assert.match(dialog, /customPosition\s*\?\s*"fixed z-50"/);
    assert.match(
        dialog,
        /fixed top-\[50%\] left-\[50%\][\s\S]*translate-x-\[-50%\]/,
    );
    assert.match(dialog, /!hideCloseButton/);
});

void test('form errors continue to open the focused workspace and native forms retain their existing source contract', () => {
    assert.match(
        disclosure,
        /useEffect\(\(\) => \{[\s\S]*if \(forceOpen\) setOpen\(true\)/,
    );
    assert.match(taskCard, /function hasNativeForm\(/);
    assert.match(taskCard, /child\.type\.toLowerCase\(\) === 'form'/);
    assert.match(taskCard, /<TaskDisclosure/);
    assert.match(
        financialSection,
        /import\s+\{[\s\S]*Card[\s\S]*\}\s+from\s+'@\/components\/ui\/card'/,
    );
    assert.match(financialSection, /<Card/);
    assert.match(financialAccountsPage, /<BusinessTaskSection/);
    assert.match(financialAccountsPage, /<form[\s\S]*onSubmit=\{submit\}/);
});

void test('onboarding organization sections remain inline inside the parent form', () => {
    assert.match(organizationSection, /<section/);
    assert.match(organizationSection, /data-form-section="inline"/);
    assert.doesNotMatch(
        organizationSection,
        /<Card|Dialog|TaskDisclosure|forceCollapsible/,
    );
    assert.match(organizationSection, /border-b border-border\/60/);
});

void test('progressive form runtime discovers forms rendered inside nested child components', () => {
    assert.match(
        taskCard,
        /<ProgressiveFormFlow>\{body\}<\/ProgressiveFormFlow>/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /root\.querySelectorAll<HTMLFormElement>\('form'\)/,
    );
    assert.match(progressiveRuntimeFallback, /new MutationObserver\(scan\)/);
    assert.match(progressiveRuntimeFallback, /collectFields\(candidate\)/);
    assert.match(progressiveRuntimeFallback, /data-progressive-runtime-host/);
});

void test('runtime form flow hides inactive DOM fields without unmounting their form controls', () => {
    assert.match(
        progressiveRuntimeFallback,
        /field\.element\.hidden=Math\.floor\(index\/FIELDS_PER_STEP\)!==active/,
    );
    assert.match(progressiveRuntimeFallback, /lenya-progressive-form__field/);
    assert.match(
        progressiveRuntimeFallback,
        /setActive\(step=>Math\.min\(step\+1,last\)\)/,
    );
    assert.match(progressiveRuntimeFallback, /setActive\(fieldStep\)/);
    assert.match(progressiveRuntimeFallback, /furthest/);
    assert.match(
        progressiveRuntimeFallback,
        /form\.addEventListener\('submit',onSubmit,true\)/,
    );
    assert.match(progressiveRuntimeFallback, /const FIELDS_PER_STEP=3/);
    assert.match(
        progressiveRuntimeFallback,
        /const stepCount=Math\.ceil\(fields\.length\/FIELDS_PER_STEP\)/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /const invalidStep=invalid\?Math\.floor\(invalid\.index\/FIELDS_PER_STEP\):null/,
    );
});

void test('runtime progressive summary masks sensitive values and keeps the original form validation gate', () => {
    assert.match(progressiveRuntimeFallback, /sensitive=/);
    assert.match(
        progressiveRuntimeFallback,
        /return values\.length\?\(secret\?'••••••'/,
    );
    assert.match(progressiveRuntimeFallback, /form\.noValidate=true/);
    assert.match(progressiveRuntimeFallback, /invalid\.reportValidity\(\)/);
    assert.match(progressiveRuntimeFallback, /aria-live="polite"/);
    assert.match(progressiveRuntimeFallback, /style=\{\{transform:'scaleX\('/);
});

void test('progressive form updates only the changed field and memoizes the form subtree', () => {
    assert.match(
        progressiveFormFlow,
        /const handleFieldValueChange = useCallback/,
    );
    assert.match(
        progressiveFormFlow,
        /event\.currentTarget\.dataset\.progressiveField/,
    );
    assert.match(
        progressiveFormFlow,
        /readFieldValue\(event\.currentTarget, field\.label\)/,
    );
    assert.match(progressiveFormFlow, /current\[step\] === nextValue/);
    assert.match(progressiveFormFlow, /const renderedChildren = useMemo\(/);
    assert.match(progressiveFormFlow, /handleFieldValueChange, setFieldRef/);
    assert.match(progressiveFormFlow, /const hasSubmitAction = useMemo\(/);
    assert.match(progressiveFormFlow, /window\.requestAnimationFrame\(/);
    assert.match(progressiveFormFlow, /window\.cancelAnimationFrame\(/);
});

void test('progressive form resets its local summary after the native form reset event', () => {
    assert.match(
        progressiveFormFlow,
        /form\?\.addEventListener\('reset', handleFormReset\)/,
    );
    assert.match(progressiveFormFlow, /setTransitionDirection\('backward'\)/);
    assert.match(progressiveFormFlow, /setActiveStep\(0\)/);
    assert.match(
        progressiveFormFlow,
        /form\?\.removeEventListener\('reset', handleFormReset\)/,
    );
});

void test('progressive form motion stays compositor-friendly and respects reduced motion', () => {
    assert.match(
        workspacePanelCss,
        /backdrop-filter: blur\(12px\) saturate\(128%\)/,
    );
    assert.match(workspacePanelCss, /-webkit-overflow-scrolling: touch/);
    assert.match(workspacePanelCss, /transform: scaleX\(0\)/);
    assert.match(workspacePanelCss, /transition: transform 420ms cubic-bezier/);
    assert.match(
        workspacePanelCss,
        /animation: lenya-progressive-field-in 380ms cubic-bezier/,
    );
    assert.match(workspacePanelCss, /lenya-progressive-field-in-backward/);
    assert.match(workspacePanelCss, /form\[aria-busy='true'\]/);
    assert.match(
        workspacePanelCss,
        /lenya-progressive-spinner 720ms linear infinite/,
    );
    assert.match(
        workspacePanelCss,
        /@media \(prefers-reduced-motion: reduce\)/,
    );
});

void test('runtime progressive form updates only the changed field and batches DOM observation', () => {
    assert.match(progressiveRuntimeFallback, /const onValue=\(event:Event\)=>/);
    assert.match(
        progressiveRuntimeFallback,
        /fields\.find\(candidate=>target instanceof Node&&candidate\.element\.contains\(target\)\)/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /setValues\(current=>current\[field\.index\]===value/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /new MutationObserver\(scheduleRefresh\)/,
    );
    assert.match(progressiveRuntimeFallback, /window\.requestAnimationFrame\(/);
    assert.match(
        progressiveRuntimeFallback,
        /window\.cancelAnimationFrame\(refreshFrame\)/,
    );
});

void test('runtime progressive form uses directional transitions for next, back, summary and submit recovery', () => {
    assert.match(
        progressiveRuntimeFallback,
        /data-transition-direction=\{transitionDirection\}/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /setTransitionDirection\('forward'\)/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /setTransitionDirection\('backward'\)/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /setTransitionDirection\(target<current\?'backward':'forward'\)/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /fieldStep<active\?'backward':'forward'/,
    );
});

void test('business form submissions show success only after an Inertia visit succeeds', () => {
    assert.match(
        progressiveFormFlow,
        /attachProgressiveFormSuccessToast\(form\)/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /attachProgressiveFormSuccessToast\(form\)/,
    );
    assert.match(progressiveFormSuccessToast, /router\.on\('success'/);
    assert.match(progressiveFormSuccessToast, /event\.defaultPrevented/);
    assert.match(progressiveFormSuccessToast, /toast\.success\('موفقیت'/);
    assert.match(progressiveFormSuccessToast, /flash\?\.toast/);
    assert.match(flashToastHook, /data\.type === 'success'/);
    assert.match(flashToastHook, /toast\.success\('موفقیت'/);
    assert.match(progressiveFormSuccessToast, /requestStarted/);
});

void test('progressive business forms group three fields per page and retain validation', () => {
    assert.match(progressiveFormFlow, /const FIELDS_PER_STEP = 3/);
    assert.match(
        progressiveFormFlow,
        /const stepCount = Math\.ceil\(fields.length \/ FIELDS_PER_STEP\)/,
    );
    assert.match(progressiveFormFlow, /for \(const field of activeFields\)/);
    assert.match(
        progressiveFormFlow,
        /Math\.floor\(invalidField.index \/ FIELDS_PER_STEP\)/,
    );
    assert.match(progressiveRuntimeFallback, /const FIELDS_PER_STEP=3/);
    assert.match(
        progressiveRuntimeFallback,
        /const stepCount=Math\.ceil\(fields.length\/FIELDS_PER_STEP\)/,
    );
    assert.match(
        progressiveRuntimeFallback,
        /const invalidStep=invalid\?Math\.floor\(invalid.index\/FIELDS_PER_STEP\):null/,
    );
    assert.match(workspacePanelCss, /row-gap: 0\.65rem/);
    assert.match(
        workspacePanelCss,
        /\.lenya-progressive-form__summary \{\s*display: none;/,
    );
});

void test('progressive renderer recursion matches its declared argument contract', () => {
    const rendererStart = progressiveFormFlow.indexOf(
        'function renderProgressiveChildren(',
    );
    const rendererEnd = progressiveFormFlow.indexOf(
        '\nfunction readFieldValue',
        rendererStart,
    );
    assert.notEqual(rendererStart, -1);
    assert.notEqual(rendererEnd, -1);

    const renderer = progressiveFormFlow.slice(rendererStart, rendererEnd);
    const recursiveCall = [
        'renderProgressiveChildren(',
        '            children,',
        '            activeStep,',
        '            fieldsPerStep,',
        '            stepCount,',
        '            index,',
        '            onValueChange,',
        '            setRef,',
        '        )',
    ].join('\n');
    assert.ok(renderer.includes(recursiveCall));
    assert.equal(renderer.includes('fieldCount'), false);
});
