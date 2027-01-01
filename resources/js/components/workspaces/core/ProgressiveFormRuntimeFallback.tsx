import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import { ArrowLeft, ArrowRight, Check, ListChecks } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { attachProgressiveFormSuccessToast } from '@/lib/progressive-form-success-toast';

type RuntimeField = {
    index: number;
    label: string;
    identity: string;
    element: HTMLElement;
    controls: HTMLElement[];
};
const selector =
    'input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="reset"]),select,textarea,[role="combobox"],[role="checkbox"],[role="radio"],[role="switch"]';
const sensitive =
    /password|passcode|secret|token|api[_ -]?key|private[_ -]?key|access[_ -]?key|رمز(?: عبور)?|گذرواژه|توکن|کلید خصوصی|کلید دسترسی/i;
const FIELDS_PER_STEP = 3;

function controls(root: ParentNode): HTMLElement[] {
    return Array.from(root.querySelectorAll<HTMLElement>(selector)).filter(
        (el) => !el.hidden && el.getAttribute('aria-hidden') !== 'true',
    );
}
function textOf(el: Element | null | undefined): string {
    return el?.textContent?.replace(/\s+/g, ' ').trim() ?? '';
}
function labelOf(
    control: HTMLElement,
    form: HTMLFormElement,
): { label: string; element: HTMLElement | null } {
    const aria = control.getAttribute('aria-label')?.trim();
    if (aria) return { label: aria, element: null };
    const labelled = control.getAttribute('aria-labelledby');
    if (labelled) {
        const value = labelled
            .split(/\s+/)
            .map((id) => textOf(document.getElementById(id)))
            .filter(Boolean)
            .join(' ');
        if (value) return { label: value, element: null };
    }
    if (
        control instanceof HTMLInputElement ||
        control instanceof HTMLSelectElement ||
        control instanceof HTMLTextAreaElement
    ) {
        const label = control.labels?.[0] ?? null;
        if (label && form.contains(label) && textOf(label))
            return { label: textOf(label), element: label };
    }
    const wrapping = control.closest('label');
    if (wrapping && form.contains(wrapping) && textOf(wrapping))
        return { label: textOf(wrapping), element: wrapping };
    if (control.id) {
        const label = Array.from(
            form.querySelectorAll<HTMLElement>('label[for]'),
        ).find((item) => item.getAttribute('for') === control.id);
        if (label && textOf(label))
            return { label: textOf(label), element: label };
    }
    const placeholder = control.getAttribute('placeholder')?.trim();
    if (placeholder) return { label: placeholder, element: null };
    const name = control.getAttribute('name') || control.id;
    return {
        label: name
            ? name
                  .replace(/\[[^\]]*\]/g, ' ')
                  .replace(/[_-]+/g, ' ')
                  .trim()
            : 'مقدار جدید',
        element: null,
    };
}
function containerOf(
    control: HTMLElement,
    form: HTMLFormElement,
    label: HTMLElement | null,
): HTMLElement {
    let current = control.parentElement,
        candidate = current ?? control;
    while (current && current !== form) {
        const nested = controls(current);
        if (nested.length > 1) break;
        if (nested.length === 1) {
            candidate = current;
            if (label && current.contains(label)) break;
        }
        current = current.parentElement;
    }
    return candidate;
}
function collectFields(form: HTMLFormElement): RuntimeField[] {
    const result: RuntimeField[] = [],
        used = new Set<HTMLElement>();
    const groups = Array.from(
        form.querySelectorAll<HTMLElement>(
            'fieldset,[role="radiogroup"],[role="group"]',
        ),
    );
    for (const group of groups) {
        const members = controls(group).filter((item) => !used.has(item));
        if (!members.length) continue;
        const legend = textOf(group.querySelector('legend'));
        const aria = group.getAttribute('aria-label')?.trim();
        const label = legend || aria || labelOf(members[0], form).label;
        members.forEach((item) => used.add(item));
        result.push({
            index: -1,
            label,
            identity: members
                .map((item) =>
                    [
                        item.tagName,
                        item.id,
                        item.getAttribute('name') ?? '',
                        item.getAttribute('type') ?? '',
                        item.getAttribute('role') ?? '',
                    ].join(':'),
                )
                .join('|'),
            element: group,
            controls: members,
        });
    }
    for (const control of controls(form)) {
        if (used.has(control)) continue;
        const group = control.closest<HTMLElement>(
            '[role="radiogroup"],[role="group"]',
        );
        if (group && form.contains(group)) {
            const members = controls(group).filter((item) => !used.has(item));
            if (members.length > 1) {
                const label =
                    group.getAttribute('aria-label')?.trim() ||
                    textOf(
                        group.querySelector('[data-slot="label"],legend,label'),
                    ) ||
                    labelOf(control, form).label;
                members.forEach((item) => used.add(item));
                result.push({
                    index: -1,
                    label,
                    identity: members
                        .map((item) =>
                            [
                                item.tagName,
                                item.id,
                                item.getAttribute('name') ?? '',
                                item.getAttribute('type') ?? '',
                                item.getAttribute('role') ?? '',
                            ].join(':'),
                        )
                        .join('|'),
                    element: group,
                    controls: members,
                });
                continue;
            }
        }
        const label = labelOf(control, form);
        used.add(control);
        result.push({
            index: -1,
            label: label.label,
            identity: [
                control.tagName,
                control.id,
                control.getAttribute('name') ?? '',
                control.getAttribute('type') ?? '',
                control.getAttribute('role') ?? '',
            ].join(':'),
            element: containerOf(control, form, label.element),
            controls: [control],
        });
    }
    result.sort((a, b) => {
        const pos = a.element.compareDocumentPosition(b.element);
        if (pos & Node.DOCUMENT_POSITION_FOLLOWING) return -1;
        if (pos & Node.DOCUMENT_POSITION_PRECEDING) return 1;
        return 0;
    });
    return result.map((field, index) => ({ ...field, index }));
}
function valueOf(field: RuntimeField): string {
    const secret =
        sensitive.test(field.label) ||
        field.controls.some((el) =>
            sensitive.test(
                [
                    el.id,
                    el.getAttribute('name') ?? '',
                    el.getAttribute('type') ?? '',
                ].join(' '),
            ),
        );
    const values = field.controls
        .map((el) => {
            if (el instanceof HTMLInputElement) {
                if (el.type === 'password') return el.value ? '••••••' : '';
                if (el.type === 'file')
                    return Array.from(el.files ?? [])
                        .map((file) => file.name)
                        .join('، ');
                if (el.type === 'checkbox' || el.type === 'radio')
                    return el.checked
                        ? el.labels?.[0]?.textContent?.trim() ||
                              (el.value && el.value !== 'on'
                                  ? el.value
                                  : 'انتخاب شده')
                        : '';
                return el.value.trim();
            }
            if (el instanceof HTMLSelectElement)
                return Array.from(el.selectedOptions)
                    .filter((o) => o.value.trim())
                    .map(textOf)
                    .filter(Boolean)
                    .join('، ');
            if (el instanceof HTMLTextAreaElement) return el.value.trim();
            if (
                el.getAttribute('aria-checked') === 'false' ||
                el.getAttribute('data-state') === 'unchecked'
            )
                return '';
            if (
                el.getAttribute('aria-checked') === 'true' ||
                el.getAttribute('data-state') === 'checked'
            )
                return (
                    el.getAttribute('aria-label') || textOf(el) || 'انتخاب شده'
                );
            return (
                el.getAttribute('aria-valuetext') ||
                el.getAttribute('data-value') ||
                textOf(el.querySelector('[data-slot="select-value"]')) ||
                textOf(el)
            );
        })
        .filter(Boolean);
    return values.length ? (secret ? '••••••' : values.join('، ')) : '';
}
function invalidOf(field: RuntimeField): HTMLElement | null {
    return (
        field.controls.find((el) => {
            if (
                el.getAttribute('aria-invalid') === 'true' ||
                el.getAttribute('data-invalid') === 'true'
            )
                return true;
            return (
                (el instanceof HTMLInputElement ||
                    el instanceof HTMLSelectElement ||
                    el instanceof HTMLTextAreaElement) &&
                !el.disabled &&
                !el.checkValidity()
            );
        }) ?? null
    );
}

export default function ProgressiveFormRuntimeFallback({
    children,
    locale,
    direction,
}: {
    children: ReactNode;
    locale: string;
    direction: 'ltr' | 'rtl';
}) {
    const rootRef = useRef<HTMLDivElement>(null);
    const [form, setForm] = useState<HTMLFormElement | null>(null),
        [fields, setFields] = useState<RuntimeField[]>([]);
    const [active, setActive] = useState(0),
        [furthest, setFurthest] = useState(0),
        [values, setValues] = useState<Record<number, string>>({});
    const [transitionDirection, setTransitionDirection] = useState<
        'forward' | 'backward'
    >('forward');
    const activeRef = useRef(0),
        furthestRef = useRef(0),
        previousSignature = useRef('');
    const stepCount = Math.ceil(fields.length / FIELDS_PER_STEP);
    const fa = /^fa(?:[-_]|$)/i.test(locale),
        number = new Intl.NumberFormat(locale);
    const copy = fa
        ? {
              heading: 'اطلاعات را تکمیل کنید',
              instruction: 'فیلدهای این بخش را وارد کنید و ادامه دهید.',
              step: 'مرحله',
              of: 'از',
              progress: 'پیشرفت تکمیل فرم',
              nextValue: 'اطلاعات این بخش',
              previous: 'مرحله قبل',
              next: 'ادامه',
              ready: 'همه اطلاعات آماده ثبت هستند',
              submit: 'ثبت اطلاعات',
              summary: 'مقادیر واردشده',
              empty: 'هنوز مقداری وارد نشده',
              pending: 'در انتظار تکمیل',
              hint: 'برای اصلاح مقدار، مرحله مربوط را انتخاب کنید.',
          }
        : {
              heading: 'Complete the details',
              instruction: 'Fill in this section and continue.',
              step: 'Step',
              of: 'of',
              progress: 'Form completion progress',
              nextValue: 'This section',
              previous: 'Previous step',
              next: 'Continue',
              ready: 'All information is ready',
              submit: 'Submit information',
              summary: 'Entered values',
              empty: 'No value entered yet',
              pending: 'Waiting to be completed',
              hint: 'Select a previous step to edit its values.',
          };
    const scan = useCallback(() => {
        const root = rootRef.current;
        if (!root) return;
        const candidates = Array.from(
            root.querySelectorAll<HTMLFormElement>('form'),
        ).filter((form) => !form.querySelector('[data-progressive-form]'));
        const found = candidates
            .map((candidate) => ({
                form: candidate,
                fields: collectFields(candidate),
            }))
            .sort((a, b) => b.fields.length - a.fields.length)
            .find((candidate) => candidate.fields.length >= 1);
        if (!found) return;
        setForm((current) => (current === found.form ? current : found.form));
        setFields((current) =>
            current.length === found.fields.length &&
            current.every(
                (f, i) =>
                    f.identity === found.fields[i].identity &&
                    f.label === found.fields[i].label &&
                    f.element === found.fields[i].element,
            )
                ? current
                : found.fields,
        );
    }, []);
    useLayoutEffect(() => {
        scan();
        const root = rootRef.current;
        if (!root) return;
        const observer = new MutationObserver(scan);
        observer.observe(root, { childList: true, subtree: true });
        return () => observer.disconnect();
    }, [scan]);
    const refresh = useCallback(() => {
        const next: Record<number, string> = {};
        fields.forEach((field) => {
            next[field.index] = valueOf(field);
        });
        setValues(next);
    }, [fields]);
    useEffect(() => {
        if (!form) return;
        return attachProgressiveFormSuccessToast(form);
    }, [form]);
    useEffect(() => {
        activeRef.current = active;
    }, [active]);
    useEffect(() => {
        furthestRef.current = furthest;
    }, [furthest]);
    useEffect(() => {
        if (fields.length < 2) return;
        setFurthest((v) => Math.min(Math.max(v, active), stepCount - 1));
        refresh();
    }, [active, fields, refresh, stepCount]);
    useLayoutEffect(() => {
        if (fields.length < 2) return;
        fields.forEach((field, index) => {
            field.element.classList.add('lenya-progressive-form__field');
            field.element.hidden =
                Math.floor(index / FIELDS_PER_STEP) !== active;
        });
        const actions = Array.from(
            form?.querySelectorAll<HTMLElement>(
                'button[type="submit"],input[type="submit"],button:not([type]):not([aria-haspopup]):not([aria-expanded])',
            ) ?? [],
        );
        actions.forEach((action) => {
            const parent = action.parentElement;
            const target =
                parent && parent !== form && controls(parent).length === 0
                    ? parent
                    : action;
            target.classList.add('lenya-progressive-form__actions');
            target.hidden = active !== stepCount - 1;
        });
    }, [active, fields, form, stepCount]);
    useEffect(() => {
        if (!form || fields.length < 2) return;
        const previousNoValidate = form.noValidate;
        form.noValidate = true;
        const onValue = (event: Event) => {
            const target = event.target;
            const field = fields.find(
                (candidate) =>
                    target instanceof Node &&
                    candidate.element.contains(target),
            );
            if (!field) return;
            const value = valueOf(field);
            setValues((current) =>
                current[field.index] === value
                    ? current
                    : { ...current, [field.index]: value },
            );
        };
        const onSubmit = (event: Event) => {
            const submitter = (event as SubmitEvent).submitter;
            const skipValidation =
                (submitter instanceof HTMLButtonElement ||
                    submitter instanceof HTMLInputElement) &&
                submitter.formNoValidate;
            const invalid = skipValidation
                    ? undefined
                    : fields.find((field) => invalidOf(field)),
                current = activeRef.current,
                visited = furthestRef.current;
            const invalidStep = invalid
                ? Math.floor(invalid.index / FIELDS_PER_STEP)
                : null;
            const unvisited = Array.from(
                { length: stepCount },
                (_, step) => step,
            ).find((step) => step > visited);
            const sequential = current < stepCount - 1 ? current + 1 : null;
            const target =
                invalidStep !== null && invalidStep <= visited
                    ? invalidStep
                    : (unvisited ?? sequential ?? invalidStep);
            if (target === null) return;
            event.preventDefault();
            event.stopPropagation();
            setTransitionDirection(target < current ? 'backward' : 'forward');
            setActive(target);
        };
        form.addEventListener('input', onValue);
        form.addEventListener('change', onValue);
        form.addEventListener('submit', onSubmit, true);
        let refreshFrame: number | null = null;
        let resetFrame: number | null = null;
        const onReset = () => {
            if (resetFrame !== null) window.cancelAnimationFrame(resetFrame);
            resetFrame = window.requestAnimationFrame(() => {
                resetFrame = null;
                refresh();
                setTransitionDirection('backward');
                setActive(0);
                setFurthest(0);
            });
        };
        form.addEventListener('reset', onReset);
        const scheduleRefresh = () => {
            if (refreshFrame !== null) return;
            refreshFrame = window.requestAnimationFrame(() => {
                refreshFrame = null;
                refresh();
            });
        };
        const observer = new MutationObserver(scheduleRefresh);
        observer.observe(form, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: [
                'aria-invalid',
                'aria-checked',
                'aria-valuetext',
                'data-state',
                'data-value',
                'value',
                'checked',
            ],
        });
        refresh();
        return () => {
            form.removeEventListener('input', onValue);
            form.removeEventListener('change', onValue);
            form.removeEventListener('submit', onSubmit, true);
            form.removeEventListener('reset', onReset);
            observer.disconnect();
            if (refreshFrame !== null)
                window.cancelAnimationFrame(refreshFrame);
            if (resetFrame !== null) window.cancelAnimationFrame(resetFrame);
            form.noValidate = previousNoValidate;
        };
    }, [form, fields, refresh, stepCount]);
    useEffect(() => {
        if (!form) return;
        setActive(0);
        setFurthest(0);
        setValues({});
    }, [form]);
    const fieldSignature = fields
        .map((field) => field.index + ':' + field.label + ':' + field.identity)
        .join('|');
    useEffect(() => {
        if (!fieldSignature) return;
        if (
            previousSignature.current &&
            previousSignature.current !== fieldSignature
        ) {
            setActive(0);
            setFurthest(0);
            setValues({});
        }
        previousSignature.current = fieldSignature;
    }, [fieldSignature]);
    useEffect(() => {
        if (fields.length < 2) return;
        const target = fields
            .slice(active * FIELDS_PER_STEP, (active + 1) * FIELDS_PER_STEP)
            .flatMap((field) => field.controls)
            .find(
                (el) =>
                    !el.hasAttribute('disabled') &&
                    el.getAttribute('aria-disabled') !== 'true',
            );
        target?.focus({ preventScroll: true });
    }, [active, fields]);
    const enhanced = fields.length >= 2,
        last = stepCount - 1,
        activeFields = fields.slice(
            active * FIELDS_PER_STEP,
            (active + 1) * FIELDS_PER_STEP,
        ),
        progress = enhanced ? ((furthest + 1) / stepCount) * 100 : 0;
    function validate(): boolean {
        const invalid = activeFields.map(invalidOf).find(Boolean);
        if (!invalid) return true;
        invalid.focus();
        if (
            invalid instanceof HTMLInputElement ||
            invalid instanceof HTMLSelectElement ||
            invalid instanceof HTMLTextAreaElement
        )
            invalid.reportValidity();
        return false;
    }
    function next() {
        refresh();
        if (!validate()) return;
        setTransitionDirection('forward');
        setActive((step) => Math.min(step + 1, last));
    }
    function previous() {
        refresh();
        setTransitionDirection('backward');
        setActive((step) => Math.max(step - 1, 0));
    }
    return (
        <div
            ref={rootRef}
            dir={direction}
            className={enhanced ? 'lenya-progressive-form' : undefined}
            data-transition-direction={transitionDirection}
            data-progressive-runtime-host
        >
            <section
                className={
                    enhanced ? 'lenya-progressive-form__main' : undefined
                }
            >
                <header
                    className={
                        enhanced ? 'lenya-progressive-form__header' : undefined
                    }
                    hidden={!enhanced}
                >
                    <div className="lenya-progressive-form__heading">
                        <span className="lenya-progressive-form__eyebrow">
                            {copy.step} {number.format(active + 1)} {copy.of}{' '}
                            {number.format(stepCount)}
                        </span>
                        <h3>{copy.heading}</h3>
                        <p>{copy.instruction}</p>
                    </div>
                    <div
                        className="lenya-progressive-form__progress"
                        role="progressbar"
                        aria-valuemin={1}
                        aria-valuemax={stepCount}
                        aria-valuenow={furthest + 1}
                        aria-label={copy.progress}
                    >
                        <span
                            style={{
                                transform:
                                    'scaleX(' + String(progress / 100) + ')',
                            }}
                        />
                    </div>
                    <div className="lenya-progressive-form__step-label">
                        <span>{copy.nextValue}</span>
                        <strong>
                            {activeFields
                                .map((field) => field.label)
                                .join(' · ')}
                        </strong>
                    </div>
                </header>
                <div
                    className={
                        enhanced ? 'lenya-progressive-form__fields' : undefined
                    }
                >
                    {children}
                </div>
                <footer
                    className={
                        enhanced
                            ? 'lenya-progressive-form__navigation'
                            : undefined
                    }
                    hidden={!enhanced}
                >
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={active === 0}
                        onClick={previous}
                        className="lenya-progressive-form__back"
                    >
                        <ArrowRight
                            aria-hidden="true"
                            className="size-4 rtl:rotate-180"
                        />
                        {copy.previous}
                    </Button>
                    {active < last ? (
                        <Button
                            type="button"
                            onClick={next}
                            className="lenya-progressive-form__next"
                        >
                            {copy.next}
                            <ArrowLeft
                                aria-hidden="true"
                                className="size-4 rtl:rotate-180"
                            />
                        </Button>
                    ) : (
                        <div
                            className="lenya-progressive-form__ready"
                            role="status"
                        >
                            <Check aria-hidden="true" className="size-4" />
                            {copy.ready}
                            {form &&
                            !form.querySelector(
                                'button[type="submit"],input[type="submit"],button:not([type]):not([aria-haspopup]):not([aria-expanded])',
                            ) ? (
                                <Button
                                    type="button"
                                    onClick={() => form.requestSubmit()}
                                >
                                    {copy.submit}
                                </Button>
                            ) : null}
                        </div>
                    )}
                </footer>
            </section>
            <aside
                className={
                    enhanced ? 'lenya-progressive-form__summary' : undefined
                }
                hidden={!enhanced}
            >
                <header className="lenya-progressive-form__summary-header">
                    <span className="lenya-progressive-form__summary-icon">
                        <ListChecks aria-hidden="true" className="size-4" />
                    </span>
                    <div>
                        <h4>{copy.summary}</h4>
                        <p aria-live="polite" aria-atomic="true">
                            {number.format(
                                fields.filter(
                                    (field) =>
                                        Math.floor(
                                            field.index / FIELDS_PER_STEP,
                                        ) <= furthest &&
                                        Boolean(values[field.index]?.trim()),
                                ).length,
                            )}{' '}
                            {copy.of} {number.format(fields.length)}
                        </p>
                    </div>
                </header>
                <ol className="lenya-progressive-form__summary-list">
                    {fields.map((field) => {
                        const value = values[field.index] ?? '',
                            fieldStep = Math.floor(
                                field.index / FIELDS_PER_STEP,
                            ),
                            visited = fieldStep <= furthest,
                            current = fieldStep === active,
                            complete = visited && Boolean(value.trim());
                        return (
                            <li
                                key={field.identity || field.index}
                                className={[
                                    'lenya-progressive-form__summary-item',
                                    current && 'is-current',
                                    complete && 'is-complete',
                                    !visited && 'is-pending',
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                            >
                                <button
                                    type="button"
                                    disabled={!visited}
                                    onClick={() => {
                                        refresh();
                                        setTransitionDirection(
                                            fieldStep < active
                                                ? 'backward'
                                                : 'forward',
                                        );
                                        setActive(fieldStep);
                                    }}
                                    aria-current={
                                        field.index === active * FIELDS_PER_STEP
                                            ? 'step'
                                            : undefined
                                    }
                                >
                                    <span className="lenya-progressive-form__summary-index">
                                        {complete ? (
                                            <Check
                                                aria-hidden="true"
                                                className="size-3"
                                            />
                                        ) : (
                                            number.format(field.index + 1)
                                        )}
                                    </span>
                                    <span className="lenya-progressive-form__summary-copy">
                                        <strong>{field.label}</strong>
                                        <span>
                                            {visited
                                                ? value || copy.empty
                                                : copy.pending}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ol>
                <p className="lenya-progressive-form__summary-hint">
                    {copy.hint}
                </p>
            </aside>
        </div>
    );
}
