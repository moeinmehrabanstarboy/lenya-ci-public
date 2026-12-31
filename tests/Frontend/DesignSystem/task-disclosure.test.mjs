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
    assert.match(disclosure, /<Dialog modal=\{false\} open=\{open\} onOpenChange=\{setOpen\}/);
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
    assert.match(disclosure, /className=\{cn\(\s*className,\s*'group relative h-28/);
    assert.match(disclosure, /flex h-full min-h-0 min-w-0 flex-1/);
    assert.match(disclosure, /line-clamp-2 min-w-0 break-words/);
    assert.match(disclosure, /line-clamp-1 text-xs leading-5/);
    assert.doesNotMatch(disclosure, /relative h-full w-full/);
});

void test('form cards support explicit launcher intent when a nested component hides its native form', () => {
    assert.match(taskCard, /hasExplicitLauncherIntent/);
    assert.match(taskCard, /taskTitle !== undefined \|\| taskDescription !== undefined/);
    assert.match(taskCard, /forceCollapsible \|\|\s*hasNativeForm\(children\) \|\|\s*hasExplicitLauncherIntent/);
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
    assert.match(dialog, /<DialogOverlay forceMount=\{forceMount\} className=\{overlayClassName\} \/>/);
});

void test('focused workspace is visually centered on laptop screens without overlapping the sidebar', () => {
    assert.match(disclosure, /className="lenya-task-workspace-panel__viewport/);
    assert.match(disclosure, /className="lenya-task-workspace-panel relative flex/);
    assert.match(disclosure, /lenya-task-workspace-panel__content min-h-0 flex-1 overflow-y-auto/);
    assert.match(disclosure, /lenya-task-workspace-panel__close/);
    assert.match(disclosure, /motion-reduce:animate-none/);
    assert.match(disclosure, /motion-reduce:transition-none/);
    assert.match(workspacePanelCss, /place-items: center !important/);
    assert.match(workspacePanelCss, /padding-inline: 1\.25rem !important/);
    assert.match(workspacePanelCss, /--lenya-task-panel-sidebar-width: 17\.5rem/);
    assert.match(workspacePanelCss, /--lenya-task-panel-sidebar-width: 4\.75rem/);
    assert.match(workspacePanelCss, /width: min\([\s\S]*56rem[\s\S]*100vw[\s\S]*2\.5rem/);
    assert.match(workspacePanelCss, /width: min\(64rem, 100%\)/);
    assert.match(workspacePanelCss, /place-items: center !important/);
    assert.match(workspacePanelCss, /\.lenya-task-workspace-panel__legacy-content[\s\S]*padding-inline: 0 !important/);
    assert.match(workspacePanelCss, /height: min\(46rem, 100%\)/);
    assert.match(workspacePanelCss, /border-radius: 1\.5rem/);
    assert.match(workspacePanelCss, /backdrop-filter: blur\(26px\) saturate\(150%\)/);
    assert.match(workspacePanelCss, /box-shadow:[\s\S]*inset 0 1px 0/);
    assert.match(workspacePanelCss, /padding-block: 6rem/);
    assert.match(workspacePanelCss, /safe-area-inset-bottom/);
    assert.match(workspacePanelCss, /@media \(max-width: 640px\)/);
    assert.match(workspacePanelCss, /prefers-reduced-motion: reduce/);
});
void test('workspace forms use one scroll surface and compact aligned controls', () => {
    assert.match(workspacePanelCss, /\.lenya-task-workspace-panel__content[\s\S]*overflow-y: auto/);
    assert.match(workspacePanelCss, /scrollbar-gutter: stable/);
    assert.match(workspacePanelCss, /min-height: 2\.5rem !important/);
    assert.match(workspacePanelCss, /height: 2\.5rem/);
    assert.match(workspacePanelCss, /border-radius: 0\.7rem/);
    assert.match(workspacePanelCss, /font-size: 0\.84rem/);
    assert.match(workspacePanelCss, /min-height: 5\.25rem !important/);
    assert.match(workspacePanelCss, /form\[class~='grid'\][\s\S]*row-gap: 0\.9rem/);
    assert.match(workspacePanelCss, /gap: 0\.4rem/);
    assert.match(workspacePanelCss, /align-items: start/);
    assert.match(disclosure, /lenya-task-workspace-panel__content/);
});
void test('workspace controls use consistent compact dimensions and single-column field rhythm', () => {
    assert.match(taskCard, /lenya-task-workspace-panel__legacy-content/);
    assert.match(workspacePanelCss, /\\.lenya-task-workspace-panel__legacy-content[\\s\\S]*display: grid/);
    assert.match(workspacePanelCss, /align-content: start/);
    assert.match(workspacePanelCss, /gap: 0\\.9rem/);
    assert.match(workspacePanelCss, /min-height: 2\.5rem !important/);
    assert.match(workspacePanelCss, /height: 2\.5rem !important/);
    assert.match(workspacePanelCss, /min-height: 5\.25rem !important/);
    assert.match(workspacePanelCss, /font-size: 0\.84rem/);
    assert.match(workspacePanelCss, /line-height: 1\.5/);
    assert.match(workspacePanelCss, /gap: 0\.4rem/);
    assert.match(workspacePanelCss, /row-gap: 0\.9rem/);
    assert.match(workspacePanelCss, /scrollbar-gutter: stable/);
});
void test('custom Dialog positioning excludes its default physical centering utilities', () => {
    assert.match(dialog, /customPosition\s*\?\s*"fixed z-50"/);
    assert.match(dialog, /fixed top-\[50%\] left-\[50%\][\s\S]*translate-x-\[-50%\]/);
    assert.match(dialog, /!hideCloseButton/);
});

void test('form errors continue to open the focused workspace and native forms retain their existing source contract', () => {
    assert.match(disclosure, /useEffect\(\(\) => \{[\s\S]*if \(forceOpen\) setOpen\(true\)/);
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
    assert.doesNotMatch(organizationSection, /<Card|Dialog|TaskDisclosure|forceCollapsible/);
    assert.match(organizationSection, /border-b border-border\/60/);
});
