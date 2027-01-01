import {
    Children,
    cloneElement,
    isValidElement,
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type FormEvent,
    type FormEventHandler,
    type KeyboardEvent as ReactKeyboardEvent,
    type ReactElement,
    type ReactNode,
} from 'react';
import { usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check, ListChecks } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { localeDirection, normalizeLocale } from '@/lib/locale';
import { cn } from '@/lib/utils';
import { attachProgressiveFormSuccessToast } from '@/lib/progressive-form-success-toast';
import ProgressiveFormRuntimeFallback from '@/components/workspaces/core/ProgressiveFormRuntimeFallback';

type ElementProps = {
    children?: ReactNode;
    className?: string;
    id?: string;
    htmlFor?: string;
    name?: string;
    type?: string;
    value?: unknown;
    defaultValue?: unknown;
    placeholder?: string;
    label?: ReactNode;
    role?: string;
    'aria-label'?: string;
    asChild?: boolean;
    onChange?: unknown;
    displayName?: string;
};

type FieldStep = {
    index: number;
    label: string;
    identity: string;
};

type PageProps = {
    locale?: string;
};

// Three related fields per screen keeps business forms short without hiding required data.
const FIELDS_PER_STEP = 3;

function propsOf(node: ReactNode): ElementProps {
    return isValidElement(node) ? (node.props as ElementProps) : {};
}

function componentName(node: ReactNode): string {
    if (!isValidElement(node) || typeof node.type === 'string') return '';

    const type = node.type as { displayName?: string; name?: string };
    return type.displayName ?? type.name ?? '';
}

function plainText(node: ReactNode): string {
    if (node === null || node === undefined || typeof node === 'boolean') {
        return '';
    }
    if (typeof node === 'string' || typeof node === 'number') {
        return String(node);
    }
    if (Array.isArray(node)) return node.map(plainText).join(' ');

    if (isValidElement(node)) return plainText(propsOf(node).children);
    return '';
}

function isControl(node: ReactNode): boolean {
    if (!isValidElement(node)) return false;

    const name = componentName(node);
    if (
        /^(Input|Textarea|SelectTrigger|Checkbox|Switch|RadioGroup|Combobox|DatePicker|DateInput|TimeInput|PersianDateInput|CurrencyInput|MoneyInput|PhoneInput|Autocomplete|SearchableSelect)$/.test(
            name,
        )
    ) {
        return true;
    }

    if (typeof node.type !== 'string') {
        const props = propsOf(node);
        const hasValueBinding =
            typeof props.onChange === 'function' ||
            props.value !== undefined ||
            props.defaultValue !== undefined;
        return (
            hasValueBinding &&
            (typeof props.id === 'string' ||
                typeof props.name === 'string' ||
                props.label !== undefined ||
                props['aria-label'] !== undefined)
        );
    }
    const type = node.type.toLowerCase();
    if (type === 'input') {
        const inputType = (propsOf(node).type ?? 'text').toLowerCase();
        return !['hidden', 'submit', 'button', 'reset', 'image'].includes(
            inputType,
        );
    }

    return ['select', 'textarea'].includes(type);
}

function countControls(node: ReactNode): number {
    if (!isValidElement(node)) {
        return Array.isArray(node)
            ? node.reduce((total, child) => total + countControls(child), 0)
            : 0;
    }

    if (isControl(node)) return 1;
    return Children.toArray(propsOf(node).children).reduce<number>(
        (total, child) => total + countControls(child),
        0,
    );
}

function findLabel(node: ReactNode): string | null {
    if (!isValidElement(node)) return null;

    const name = componentName(node);
    const explicitLabel = plainText(propsOf(node).label)
        .replace(/\s*[*＊]\s*$/, '')
        .trim();
    if (explicitLabel) return explicitLabel;

    const ariaLabel = propsOf(node)['aria-label']?.trim();
    if (ariaLabel) return ariaLabel;

    const isLabel =
        (typeof node.type === 'string' &&
            ['label', 'legend'].includes(node.type.toLowerCase())) ||
        /^(Label|FormLabel)$/.test(name);

    if (isLabel) {
        const text = plainText(propsOf(node).children)
            .replace(/\s*[*＊]\s*$/, '')
            .trim();
        if (text) return text;
    }

    for (const child of Children.toArray(propsOf(node).children)) {
        const label = findLabel(child);
        if (label) return label;
    }

    return null;
}

function countLabels(node: ReactNode): number {
    if (!isValidElement(node)) {
        return Array.isArray(node)
            ? node.reduce((total, child) => total + countLabels(child), 0)
            : 0;
    }

    const name = componentName(node);
    const isLabel =
        (typeof node.type === 'string' &&
            ['label', 'legend'].includes(node.type.toLowerCase())) ||
        /^(Label|FormLabel)$/.test(name);
    const explicitLabel = plainText(propsOf(node).label).trim();
    const ariaLabel = propsOf(node)['aria-label']?.trim();
    if (explicitLabel || ariaLabel) return 1;

    return (
        (isLabel ? 1 : 0) +
        Children.toArray(propsOf(node).children).reduce<number>(
            (total, child) => total + countLabels(child),
            0,
        )
    );
}

function findPlaceholder(node: ReactNode): string | null {
    if (!isValidElement(node)) return null;

    const placeholder = propsOf(node).placeholder;
    if (typeof placeholder === 'string' && placeholder.trim()) {
        return placeholder.trim();
    }

    for (const child of Children.toArray(propsOf(node).children)) {
        const value = findPlaceholder(child);
        if (value) return value;
    }

    return null;
}

function isFieldGroup(node: ReactNode): boolean {
    if (!isValidElement(node)) return false;

    const props = propsOf(node);
    const isSelfContainedLabeledControl =
        isControl(node) &&
        (props.label !== undefined ||
            props['aria-label'] !== undefined ||
            props.placeholder !== undefined);
    if (props.children === undefined && !isSelfContainedLabeledControl) {
        return false;
    }

    const isContainer =
        (typeof node.type === 'string' &&
            ['div', 'fieldset', 'section', 'label'].includes(
                node.type.toLowerCase(),
            )) ||
        isSelfContainedLabeledControl ||
        /FormField/.test(componentName(node)) ||
        ['group', 'radiogroup'].includes(props.role ?? '') ||
        (typeof node.type === 'function' &&
            (propsOf(node).children !== undefined ||
                propsOf(node).label !== undefined ||
                propsOf(node)['aria-label'] !== undefined ||
                propsOf(node).placeholder !== undefined));

    const isLegendGroup =
        typeof node.type === 'string' &&
        node.type.toLowerCase() === 'fieldset' &&
        Boolean(findLabel(node));

    const hasAccessibleGroupLabel =
        typeof props['aria-label'] === 'string' ||
        typeof props.label === 'string';

    return (
        isContainer &&
        countControls(node) >= 1 &&
        (isLegendGroup ||
            countLabels(node) === 1 ||
            hasAccessibleGroupLabel ||
            (countLabels(node) === 0 && findPlaceholder(node) !== null)) &&
        (findLabel(node) !== null || findPlaceholder(node) !== null) &&
        !containsSubmit(node)
    );
}

function isSubmitButton(node: ReactNode): boolean {
    if (!isValidElement(node)) return false;

    const name = componentName(node);
    const type = propsOf(node).type;
    if (typeof node.type === 'string') {
        const tag = node.type.toLowerCase();
        if (tag === 'button') return type === 'submit' || type === undefined;
        if (tag === 'input') {
            return ['submit', 'image'].includes((type ?? '').toLowerCase());
        }
        return false;
    }

    return (
        !propsOf(node).asChild &&
        (type === 'submit' ||
            (type === undefined && /^(Button|SubmitButton)$/.test(name)))
    );
}

function containsSubmit(node: ReactNode): boolean {
    if (Array.isArray(node)) return node.some(containsSubmit);
    if (!isValidElement(node)) return false;
    if (isSubmitButton(node)) return true;

    return Children.toArray(propsOf(node).children).some(containsSubmit);
}

function findFieldIdentity(node: ReactNode): string {
    if (!isValidElement(node)) {
        return Array.isArray(node)
            ? node.map(findFieldIdentity).filter(Boolean).join('|')
            : '';
    }

    const props = propsOf(node);
    if (isControl(node)) {
        const name = componentName(node);
        const tag =
            typeof node.type === 'string' ? node.type.toLowerCase() : '';
        return [
            name || tag,
            props.id ?? '',
            props.name ?? '',
            props.type ?? '',
        ].join(':');
    }

    return Children.toArray(props.children)
        .map(findFieldIdentity)
        .filter(Boolean)
        .join('|');
}

function collectFields(children: ReactNode): FieldStep[] {
    const fields: FieldStep[] = [];

    function visit(node: ReactNode) {
        if (!isValidElement(node)) {
            if (Array.isArray(node)) node.forEach(visit);
            return;
        }

        if (isFieldGroup(node)) {
            const index = fields.length;
            fields.push({
                index,
                label:
                    findLabel(node) ??
                    findPlaceholder(node) ??
                    `مقدار ${index + 1}`,
                identity: findFieldIdentity(node),
            });
            return;
        }

        Children.toArray(propsOf(node).children).forEach(visit);
    }

    Children.toArray(children).forEach(visit);
    return fields;
}

function renderProgressiveChildren(
    node: ReactNode,
    activeStep: number,
    fieldsPerStep: number,
    stepCount: number,
    index: { value: number },
    onValueChange: FormEventHandler<HTMLDivElement>,
    setRef: (step: number, element: HTMLDivElement | null) => void,
): ReactNode {
    if (!isValidElement(node)) {
        if (Array.isArray(node)) {
            return Children.toArray(node).map((child) =>
                renderProgressiveChildren(
                    child,
                    activeStep,
                    fieldsPerStep,
                    stepCount,
                    index,
                    onValueChange,
                    setRef,
                ),
            );
        }
        return node;
    }

    if (isFieldGroup(node)) {
        const step = index.value++;
        return (
            <div
                key={node.key ?? `progressive-field-${step}`}
                ref={(element) => setRef(step, element)}
                data-progressive-field={step}
                hidden={Math.floor(step / fieldsPerStep) !== activeStep}
                className={cn(
                    'lenya-progressive-form__field',
                    propsOf(node).className,
                )}
                onInput={onValueChange}
                onChange={onValueChange}
            >
                {node}
            </div>
        );
    }

    if (isSubmitButton(node)) {
        return (
            <span
                key={node.key ?? 'progressive-form-submit'}
                data-progressive-actions
                hidden={activeStep !== stepCount - 1}
                className="lenya-progressive-form__actions"
            >
                {node}
            </span>
        );
    }

    if (containsSubmit(node) && countControls(node) === 0) {
        return (
            <div
                key={node.key ?? 'progressive-form-actions'}
                data-progressive-actions
                hidden={activeStep !== stepCount - 1}
                className="lenya-progressive-form__actions"
            >
                {node}
            </div>
        );
    }

    const children = propsOf(node).children;
    if (children === undefined) return node;

    return cloneElement(
        node as ReactElement<{ children?: ReactNode }>,
        undefined,
        renderProgressiveChildren(
            children,
            activeStep,
            fieldsPerStep,
            stepCount,
            index,
            onValueChange,
            setRef,
        ),
    );
}

function readFieldValue(element: HTMLDivElement | null, label = ''): string {
    if (!element) return '';

    const maskLabel =
        /password|passcode|secret|token|api[_ -]?key|private[_ -]?key|access[_ -]?key|رمز(?: عبور)?|گذرواژه|توکن|کلید خصوصی|کلید دسترسی/i.test(
            label,
        );

    const controls = Array.from(
        element.querySelectorAll<
            HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement
        >('input:not([type="hidden"]), textarea, select'),
    );

    const nativeValues = controls
        .map((control) => {
            if (
                /password|secret|token|api[_-]?key|private[_-]?key|access[_-]?key/i.test(
                    `${control.name} ${control.id}`,
                ) ||
                (control instanceof HTMLInputElement &&
                    control.type === 'password')
            ) {
                return control.value.trim() ? '••••••' : '';
            }

            if (control instanceof HTMLInputElement) {
                if (control.type === 'file') {
                    return Array.from(control.files ?? [])
                        .map((file) => file.name)
                        .join('، ');
                }
                if (control.type === 'checkbox' || control.type === 'radio') {
                    if (!control.checked) return '';
                    const label = control.labels?.[0]?.textContent?.trim();
                    return (
                        label ||
                        (control.value && control.value !== 'on'
                            ? control.value
                            : 'انتخاب شده')
                    );
                }
            }

            if (control instanceof HTMLSelectElement) {
                return Array.from(control.selectedOptions)
                    .filter((option) => option.value.trim().length > 0)
                    .map((option) => option.textContent?.trim() ?? '')
                    .filter(Boolean)
                    .join('، ');
            }

            return control.value.trim();
        })
        .filter(Boolean);

    if (nativeValues.length) {
        return maskLabel ? '••••••' : nativeValues.join('، ');
    }

    const customValues = Array.from(
        element.querySelectorAll<HTMLElement>(
            '[role="combobox"], [role="checkbox"], [role="radio"], [role="switch"]',
        ),
    )
        .map((control) => {
            if (
                control.getAttribute('aria-checked') === 'true' ||
                control.getAttribute('data-state') === 'checked'
            ) {
                return (
                    control.getAttribute('aria-label') ||
                    control.textContent?.trim() ||
                    'انتخاب شده'
                );
            }
            if (
                control.getAttribute('aria-checked') === 'false' ||
                control.getAttribute('data-state') === 'unchecked'
            ) {
                return '';
            }

            const valueSlot = control.querySelector<HTMLElement>(
                '[data-slot="select-value"]',
            );
            if (
                control.hasAttribute('data-placeholder') ||
                valueSlot?.hasAttribute('data-placeholder')
            ) {
                return '';
            }
            return (
                valueSlot?.textContent?.trim() ||
                control.getAttribute('aria-label') ||
                control.textContent?.trim() ||
                ''
            );
        })
        .filter(Boolean);

    if (customValues.length && maskLabel) return '••••••';
    return customValues.join('، ');
}

export default function ProgressiveFormFlow({
    children,
}: {
    children: ReactNode;
}) {
    const locale = normalizeLocale(usePage<PageProps>().props.locale);
    const direction = localeDirection(locale);
    const isPersian = /^fa(?:[-_]|$)/i.test(locale);
    const number = new Intl.NumberFormat(locale);
    const copy = isPersian
        ? {
              progress: 'پیشرفت تکمیل فرم',
              step: 'مرحله',
              of: 'از',
              heading: 'اطلاعات را مرحله‌به‌مرحله وارد کنید',
              instruction: 'فیلدهای این بخش را تکمیل کنید و ادامه دهید.',
              nextValue: 'اطلاعات این بخش',
              previous: 'مرحله قبل',
              next: 'ادامه',
              ready: 'همه مقادیر آماده ثبت هستند',
              submit: 'ثبت اطلاعات',
              summary: 'مقادیر واردشده',
              empty: 'هنوز مقداری وارد نشده',
              pending: 'در انتظار تکمیل',
              hint: 'برای اصلاح هر مقدار، مورد موردنظر را از این فهرست انتخاب کنید.',
              value: 'مقدار',
          }
        : {
              progress: 'Form completion progress',
              step: 'Step',
              of: 'of',
              heading: 'Add information one step at a time',
              instruction: 'Complete the fields in this section to continue.',
              nextValue: 'This section',
              previous: 'Previous step',
              next: 'Continue',
              ready: 'All values are ready to submit',
              submit: 'Submit information',
              summary: 'Entered values',
              empty: 'No value entered yet',
              pending: 'Waiting to be completed',
              hint: 'Select any previous item here to review or edit its value.',
              value: 'values',
          };
    const fields = useMemo(() => collectFields(children), [children]);
    const stepCount = Math.ceil(fields.length / FIELDS_PER_STEP);
    const fieldSignature = fields
        .map((field) => `${field.index}:${field.label}:${field.identity}`)
        .join('|');
    const previousFieldSignature = useRef(fieldSignature);
    const [activeStep, setActiveStep] = useState(0);
    const [transitionDirection, setTransitionDirection] = useState<
        'forward' | 'backward'
    >('forward');
    const [highestVisitedStep, setHighestVisitedStep] = useState(0);
    const [pendingInvalidStep, setPendingInvalidStep] = useState<number | null>(
        null,
    );
    const [values, setValues] = useState<Record<number, string>>({});
    const fieldRefs = useRef(new Map<number, HTMLDivElement>());
    const invalidFieldSignature = useRef('');

    const setFieldRef = useCallback(
        (step: number, element: HTMLDivElement | null) => {
            if (element) fieldRefs.current.set(step, element);
            else fieldRefs.current.delete(step);
        },
        [],
    );

    const refreshValues = useCallback(() => {
        const next: Record<number, string> = {};
        fields.forEach((field) => {
            next[field.index] = readFieldValue(
                fieldRefs.current.get(field.index) ?? null,
                field.label,
            );
        });

        setValues((current) => {
            const currentKeys = Object.keys(current);
            const nextKeys = Object.keys(next);
            if (
                currentKeys.length === nextKeys.length &&
                nextKeys.every(
                    (key) => current[Number(key)] === next[Number(key)],
                )
            ) {
                return current;
            }
            return next;
        });
    }, [fields]);

    // Read only the field that changed; a keystroke must not query every field
    // or rebuild the entire form subtree.
    const handleFieldValueChange = useCallback(
        (event: FormEvent<HTMLDivElement>) => {
            const step = Number(event.currentTarget.dataset.progressiveField);
            const field = fields[step];
            if (!Number.isInteger(step) || !field) return;

            const nextValue = readFieldValue(event.currentTarget, field.label);
            setValues((current) =>
                current[step] === nextValue
                    ? current
                    : { ...current, [step]: nextValue },
            );
        },
        [fields],
    );

    useLayoutEffect(() => {
        if (fields.length < 2) return;

        const form = fieldRefs.current.get(0)?.closest('form');
        if (!form) return;

        const previousNoValidate = form.noValidate;
        form.noValidate = true;

        const handleSubmit = (event: Event) => {
            const submitter = (event as SubmitEvent).submitter;
            if (
                (submitter instanceof HTMLButtonElement ||
                    submitter instanceof HTMLInputElement) &&
                submitter.formNoValidate
            ) {
                return;
            }

            const invalidField = fields.find((field) => {
                const element = fieldRefs.current.get(field.index);
                if (!element) return false;

                if (
                    element.querySelector(
                        '[aria-invalid="true"], [data-invalid="true"]',
                    )
                ) {
                    return true;
                }

                const controls = Array.from(
                    element.querySelectorAll<
                        | HTMLInputElement
                        | HTMLSelectElement
                        | HTMLTextAreaElement
                    >('input:not([type="hidden"]), select, textarea'),
                );

                return controls.some(
                    (control) =>
                        !control.matches(':disabled') &&
                        !control.checkValidity(),
                );
            });
            const invalidFieldStep =
                invalidField === undefined
                    ? null
                    : Math.floor(invalidField.index / FIELDS_PER_STEP);
            const firstUnvisitedStep = Array.from(
                { length: stepCount },
                (_, step) => step,
            ).find((step) => step > highestVisitedStep);
            const nextSequentialStep =
                activeStep < stepCount - 1 ? activeStep + 1 : null;
            const targetStep =
                invalidFieldStep !== null &&
                invalidFieldStep <= highestVisitedStep
                    ? invalidFieldStep
                    : (firstUnvisitedStep ??
                      nextSequentialStep ??
                      invalidFieldStep);

            if (targetStep === null) return;

            event.preventDefault();
            event.stopPropagation();
            setPendingInvalidStep(
                invalidFieldStep === targetStep ? targetStep : null,
            );
            setTransitionDirection(
                targetStep < activeStep ? 'backward' : 'forward',
            );
            setActiveStep(targetStep);
        };

        form.addEventListener('submit', handleSubmit, true);
        const detachSuccessToast = attachProgressiveFormSuccessToast(form);

        return () => {
            detachSuccessToast();
            form.removeEventListener('submit', handleSubmit, true);
            form.noValidate = previousNoValidate;
        };
    }, [fields, highestVisitedStep, activeStep]);

    useEffect(() => {
        if (fields.length === 0) return;

        let refreshFrame: number | null = null;
        const scheduleRefresh = () => {
            if (refreshFrame !== null) return;
            refreshFrame = window.requestAnimationFrame(() => {
                refreshFrame = null;
                refreshValues();
            });
        };
        const observer = new MutationObserver(scheduleRefresh);
        fieldRefs.current.forEach((element) => {
            observer.observe(element, {
                childList: true,
                subtree: true,
                characterData: true,
                attributes: true,
                attributeFilter: [
                    'aria-invalid',
                    'aria-checked',
                    'aria-valuetext',
                    'data-state',
                    'data-placeholder',
                    'data-value',
                    'value',
                    'checked',
                ],
            });
        });
        const form = fieldRefs.current.get(0)?.closest('form');
        const handleFormReset = () => {
            if (refreshFrame !== null) {
                window.cancelAnimationFrame(refreshFrame);
            }
            refreshFrame = window.requestAnimationFrame(() => {
                refreshFrame = null;
                refreshValues();
                setTransitionDirection('backward');
                setActiveStep(0);
                setHighestVisitedStep(0);
                setPendingInvalidStep(null);
            });
        };
        form?.addEventListener('reset', handleFormReset);
        refreshValues();

        return () => {
            observer.disconnect();
            form?.removeEventListener('reset', handleFormReset);
            if (refreshFrame !== null) {
                window.cancelAnimationFrame(refreshFrame);
            }
        };
    }, [fields, refreshValues]);

    useEffect(() => {
        if (previousFieldSignature.current === fieldSignature) return;

        previousFieldSignature.current = fieldSignature;
        setActiveStep(0);
        setHighestVisitedStep(0);
        setPendingInvalidStep(null);
        invalidFieldSignature.current = '';
        setValues({});
    }, [fieldSignature]);

    useEffect(() => {
        const invalidSteps = fields
            .filter((field) => {
                const element = fieldRefs.current.get(field.index);
                return Boolean(
                    element?.querySelector(
                        '[aria-invalid="true"], [data-invalid="true"]',
                    ),
                );
            })
            .map((field) => Math.floor(field.index / FIELDS_PER_STEP))
            .filter((step, index, steps) => steps.indexOf(step) === index)
            .sort((left, right) => left - right);
        const signature = invalidSteps.join(',');

        if (signature === invalidFieldSignature.current) return;

        invalidFieldSignature.current = signature;
        if (invalidSteps.length > 0) setActiveStep(invalidSteps[0]);
    }, [fields]);

    useEffect(() => {
        const lastStep = Math.max(stepCount - 1, 0);
        setActiveStep((step) => Math.min(step, lastStep));
        setHighestVisitedStep((step) => Math.min(step, lastStep));
    }, [stepCount]);

    useEffect(() => {
        setHighestVisitedStep((step) => Math.max(step, activeStep));
    }, [activeStep]);

    useEffect(() => {
        const currentFields = fields.slice(
            activeStep * FIELDS_PER_STEP,
            (activeStep + 1) * FIELDS_PER_STEP,
        );
        const focusable = currentFields
            .map((field) => {
                const current = fieldRefs.current.get(field.index);
                return (
                    current?.querySelector<HTMLElement>(
                        'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), select, textarea, [role="combobox"], [role="checkbox"], [role="radio"]',
                    ) ??
                    current?.querySelector<HTMLElement>(
                        'input[type="checkbox"]:not(:disabled), input[type="radio"]:not(:disabled)',
                    )
                );
            })
            .find(Boolean);

        if (
            focusable &&
            !focusable.hasAttribute('disabled') &&
            focusable.getAttribute('aria-disabled') !== 'true'
        ) {
            focusable.focus({ preventScroll: true });
        }
    }, [activeStep, fields]);

    useEffect(() => {
        if (pendingInvalidStep === null || pendingInvalidStep !== activeStep) {
            return;
        }

        const currentElements = fields
            .slice(
                activeStep * FIELDS_PER_STEP,
                (activeStep + 1) * FIELDS_PER_STEP,
            )
            .map((field) => fieldRefs.current.get(field.index))
            .filter((element): element is HTMLDivElement => Boolean(element));
        if (currentElements.length === 0) return;

        const nativeInvalid = currentElements
            .map((current) =>
                current.querySelector<
                    HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
                >('input:invalid, select:invalid, textarea:invalid'),
            )
            .find(Boolean);
        const customInvalid = currentElements
            .map((current) =>
                current.querySelector<HTMLElement>(
                    '[aria-invalid="true"], [data-invalid="true"]',
                ),
            )
            .find(Boolean);

        const customFocusTarget = customInvalid?.matches(
            'input, select, textarea, button, [tabindex], [role="combobox"], [role="checkbox"], [role="radio"]',
        )
            ? customInvalid
            : customInvalid?.querySelector<HTMLElement>(
                  'input, select, textarea, button, [tabindex], [role="combobox"], [role="checkbox"], [role="radio"]',
              );

        if (nativeInvalid) {
            nativeInvalid.focus();
            nativeInvalid.reportValidity();
        } else {
            customFocusTarget?.focus();
        }

        setPendingInvalidStep(null);
    }, [activeStep, fields, pendingInvalidStep]);

    const renderedChildren = useMemo(() => {
        if (fields.length < 2) return children;
        return renderProgressiveChildren(
            children,
            activeStep,
            FIELDS_PER_STEP,
            stepCount,
            { value: 0 },
            handleFieldValueChange,
            setFieldRef,
        );
    }, [
        children,
        activeStep,
        fields,
        stepCount,
        handleFieldValueChange,
        setFieldRef,
    ]);
    const hasSubmitAction = useMemo(() => containsSubmit(children), [children]);

    if (fields.length < 2) {
        return (
            <ProgressiveFormRuntimeFallback
                locale={locale}
                direction={direction}
            >
                {children}
            </ProgressiveFormRuntimeFallback>
        );
    }

    const lastStep = stepCount - 1;
    const activeFields = fields.slice(
        activeStep * FIELDS_PER_STEP,
        (activeStep + 1) * FIELDS_PER_STEP,
    );
    const progress = ((highestVisitedStep + 1) / stepCount) * 100;

    function validateCurrentStep(): boolean {
        for (const field of activeFields) {
            const current = fieldRefs.current.get(field.index);
            if (!current) continue;

            const customInvalid = current.querySelector<HTMLElement>(
                '[aria-invalid="true"], [data-invalid="true"]',
            );
            const nativeInvalid = current.querySelector<
                HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
            >('input:invalid, select:invalid, textarea:invalid');

            const customFocusTarget = customInvalid?.matches(
                'input, select, textarea, button, [tabindex], [role="combobox"], [role="checkbox"], [role="radio"]',
            )
                ? customInvalid
                : customInvalid?.querySelector<HTMLElement>(
                      'input, select, textarea, button, [tabindex], [role="combobox"], [role="checkbox"], [role="radio"]',
                  );
            const invalid = nativeInvalid ?? customFocusTarget;
            if (!invalid) continue;

            invalid.focus();
            if (nativeInvalid && invalid === nativeInvalid) {
                nativeInvalid.reportValidity();
            }
            return false;
        }

        return true;
    }

    function goNext() {
        refreshValues();
        if (!validateCurrentStep()) return;
        setTransitionDirection('forward');
        setActiveStep((step) => Math.min(step + 1, lastStep));
    }

    function goPrevious() {
        refreshValues();
        setTransitionDirection('backward');
        setActiveStep((step) => Math.max(step - 1, 0));
    }

    function handleEnterKey(event: ReactKeyboardEvent<HTMLDivElement>) {
        if (event.key !== 'Enter' || activeStep >= lastStep) return;
        const target = event.target;
        if (
            !(target instanceof HTMLInputElement) ||
            ['checkbox', 'radio', 'button', 'submit', 'search'].includes(
                target.type,
            ) ||
            target.getAttribute('role') === 'combobox' ||
            target.getAttribute('aria-expanded') === 'true'
        ) {
            return;
        }

        event.preventDefault();
        goNext();
    }

    return (
        <div
            dir={direction}
            className="lenya-progressive-form"
            data-transition-direction={transitionDirection}
            data-progressive-form
            onKeyDown={handleEnterKey}
        >
            <section className="lenya-progressive-form__main">
                <header className="lenya-progressive-form__header">
                    <div className="lenya-progressive-form__heading">
                        <span className="lenya-progressive-form__eyebrow">
                            {copy.step} {number.format(activeStep + 1)}{' '}
                            {copy.of} {number.format(stepCount)}
                        </span>
                        <h3>{copy.heading}</h3>
                        <p>{copy.instruction}</p>
                    </div>
                    <div
                        className="lenya-progressive-form__progress"
                        role="progressbar"
                        aria-valuemin={1}
                        aria-valuemax={stepCount}
                        aria-valuenow={highestVisitedStep + 1}
                        aria-label={copy.progress}
                    >
                        <span
                            style={{ transform: `scaleX(${progress / 100})` }}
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

                <div className="lenya-progressive-form__fields">
                    {renderedChildren}
                </div>

                <footer className="lenya-progressive-form__navigation">
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={activeStep === 0}
                        onClick={goPrevious}
                        className="lenya-progressive-form__back"
                    >
                        <ArrowRight
                            aria-hidden="true"
                            className="size-4 rtl:rotate-180"
                        />
                        {copy.previous}
                    </Button>
                    {activeStep < lastStep ? (
                        <Button
                            type="button"
                            onClick={goNext}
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
                            {!hasSubmitAction ? (
                                <Button type="submit">{copy.submit}</Button>
                            ) : null}
                        </div>
                    )}
                </footer>
            </section>

            <aside className="lenya-progressive-form__summary">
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
                                        ) <= highestVisitedStep &&
                                        Boolean(values[field.index]?.trim()),
                                ).length,
                            )}{' '}
                            {copy.of} {number.format(fields.length)}{' '}
                            {copy.value}
                        </p>
                    </div>
                </header>
                <ol className="lenya-progressive-form__summary-list">
                    {fields.map((field) => {
                        const value = values[field.index] ?? '';
                        const fieldStep = Math.floor(
                            field.index / FIELDS_PER_STEP,
                        );
                        const visited = fieldStep <= highestVisitedStep;
                        const current = fieldStep === activeStep;
                        const complete = visited && Boolean(value.trim());

                        return (
                            <li
                                key={field.index}
                                className={cn(
                                    'lenya-progressive-form__summary-item',
                                    current && 'is-current',
                                    complete && 'is-complete',
                                    !visited && 'is-pending',
                                )}
                            >
                                <button
                                    type="button"
                                    disabled={!visited}
                                    onClick={() => {
                                        refreshValues();
                                        setTransitionDirection(
                                            fieldStep < activeStep
                                                ? 'backward'
                                                : 'forward',
                                        );
                                        setActiveStep(fieldStep);
                                    }}
                                    aria-current={
                                        field.index ===
                                        activeStep * FIELDS_PER_STEP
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
                                            field.index + 1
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
