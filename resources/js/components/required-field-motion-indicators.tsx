import { useEffect } from 'react';

const REQUIRED_CONTROL_SELECTOR = [
    'input[required]',
    'textarea[required]',
    'select[required]',
    '[aria-required="true"]',
].join(',');

const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

export function RequiredFieldMotionIndicators() {
    useEffect(() => {
        const overlay = document.createElementNS(SVG_NAMESPACE, 'svg');
        overlay.setAttribute('class', 'lenya-required-field-motion-overlay');
        overlay.setAttribute('viewBox', `0 0 ${window.innerWidth} ${window.innerHeight}`);
        overlay.setAttribute('preserveAspectRatio', 'none');
        overlay.setAttribute('aria-hidden', 'true');
        overlay.setAttribute('focusable', 'false');

        document.body.appendChild(overlay);

        const paths = new Map<HTMLElement, SVGRectElement>();
        const touchedFields = new WeakSet<HTMLElement>();
        const submittedForms = new WeakSet<HTMLFormElement>();
        const resizeObserver =
            typeof ResizeObserver === 'undefined'
                ? null
                : new ResizeObserver(scheduleUpdate);

        let animationFrame = 0;

        function removePath(field: HTMLElement) {
            const path = paths.get(field);
            if (!path) return;

            path.remove();
            paths.delete(field);
            resizeObserver?.unobserve(field);
        }

        function getRadioGroup(field: HTMLInputElement): HTMLInputElement[] {
            if (!field.name) return [field];

            const controls = field.form
                ? Array.from(field.form.elements)
                : Array.from(
                      document.querySelectorAll<HTMLInputElement>(
                          'input[type="radio"]',
                      ),
                  );

            return controls.filter(
                (control): control is HTMLInputElement =>
                    control instanceof HTMLInputElement &&
                    control.type === 'radio' &&
                    control.name === field.name,
            );
        }

        function isRadioGroupLeader(field: HTMLInputElement): boolean {
            const requiredRadios = getRadioGroup(field).filter(
                (radio) =>
                    radio.required ||
                    radio.getAttribute('aria-required') === 'true',
            );

            return requiredRadios[0] === field;
        }

        function isEmptyRequiredControl(field: HTMLElement): boolean {
            if (
                field.matches(
                    ':disabled, [aria-disabled="true"], [data-disabled]',
                )
            ) {
                return false;
            }

            if (field instanceof HTMLInputElement) {
                if (
                    ['hidden', 'submit', 'button', 'reset', 'image'].includes(
                        field.type,
                    ) ||
                    field.readOnly
                ) {
                    return false;
                }

                if (field.type === 'checkbox') return !field.checked;

                if (field.type === 'radio') {
                    if (!isRadioGroupLeader(field)) return false;
                    return !getRadioGroup(field).some((radio) => radio.checked);
                }

                if (field.type === 'file') {
                    return !field.files || field.files.length === 0;
                }

                return field.value.trim() === '';
            }

            if (field instanceof HTMLSelectElement) {
                return field.multiple
                    ? field.selectedOptions.length === 0
                    : field.value.trim() === '';
            }

            if (field instanceof HTMLTextAreaElement) {
                return !field.readOnly && field.value.trim() === '';
            }

            if (field.isContentEditable) {
                return (field.textContent ?? '').trim() === '';
            }

            if (
                field.getAttribute('role') === 'combobox' ||
                field.hasAttribute('data-slot') &&
                    field.getAttribute('data-slot') === 'select-trigger'
            ) {
                return (
                    field.hasAttribute('data-placeholder') ||
                    Boolean(field.querySelector('[data-placeholder]'))
                );
            }

            const explicitValue =
                field.getAttribute('aria-valuetext') ??
                field.getAttribute('aria-valuenow') ??
                field.getAttribute('data-value') ??
                '';

            return (
                explicitValue.trim() === '' ||
                field.getAttribute('data-empty') === 'true' ||
                field.hasAttribute('data-placeholder')
            );
        }

        function createPath(): SVGRectElement {
            const path = document.createElementNS(SVG_NAMESPACE, 'rect');
            path.setAttribute('class', 'lenya-required-field-motion-path');
            path.setAttribute('pathLength', '100');
            path.setAttribute('fill', 'none');
            overlay.appendChild(path);
            return path;
        }

        function scheduleUpdate() {
            if (animationFrame) return;

            animationFrame = window.requestAnimationFrame(() => {
                animationFrame = 0;
                updatePaths();
            });
        }

        function updatePaths() {
            overlay.setAttribute(
                'viewBox',
                `0 0 ${window.innerWidth} ${window.innerHeight}`,
            );

            const fields = Array.from(
                document.querySelectorAll<HTMLElement>(
                    REQUIRED_CONTROL_SELECTOR,
                ),
            );
            const currentFields = new Set(fields);

            for (const field of paths.keys()) {
                if (!field.isConnected || !currentFields.has(field)) {
                    removePath(field);
                }
            }

            for (const field of fields) {
                const form = field.closest('form');
                const formWasSubmitted =
                    form instanceof HTMLFormElement &&
                    submittedForms.has(form);
                const wasBlurred =
                    touchedFields.has(field) &&
                    document.activeElement !== field;
                const shouldShow =
                    isEmptyRequiredControl(field) &&
                    (formWasSubmitted || wasBlurred) &&
                    field.getClientRects().length > 0;

                if (!shouldShow) {
                    removePath(field);
                    continue;
                }

                const bounds = field.getBoundingClientRect();
                if (bounds.width < 4 || bounds.height < 4) {
                    removePath(field);
                    continue;
                }

                let path = paths.get(field);
                if (!path) {
                    path = createPath();
                    paths.set(field, path);
                    resizeObserver?.observe(field);
                }

                const inset = Math.min(
                    1.5,
                    bounds.width / 4,
                    bounds.height / 4,
                );
                const width = Math.max(0, bounds.width - inset * 2);
                const height = Math.max(0, bounds.height - inset * 2);
                const computedRadius = Number.parseFloat(
                    window.getComputedStyle(field).borderTopLeftRadius,
                );
                const radius = Math.min(
                    Number.isFinite(computedRadius) ? computedRadius : 6,
                    height / 2,
                    width / 2,
                );

                path.setAttribute('x', String(bounds.left + inset));
                path.setAttribute('y', String(bounds.top + inset));
                path.setAttribute('width', String(width));
                path.setAttribute('height', String(height));
                path.setAttribute('rx', String(radius));
                path.setAttribute('ry', String(radius));
            }
        }

        function handleFocusOut(event: FocusEvent) {
            const field = event.target;

            if (
                field instanceof HTMLElement &&
                field.matches(REQUIRED_CONTROL_SELECTOR)
            ) {
                touchedFields.add(field);
            }

            scheduleUpdate();
        }

        function handleInvalid(event: Event) {
            const field = event.target;

            if (!(field instanceof HTMLElement)) return;

            const form = field.closest('form');
            if (form instanceof HTMLFormElement) submittedForms.add(form);
            touchedFields.add(field);
            scheduleUpdate();
        }

        function handleSubmit(event: Event) {
            if (event.target instanceof HTMLFormElement) {
                submittedForms.add(event.target);
                scheduleUpdate();
            }
        }

        function handleReset(event: Event) {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) return;

            window.requestAnimationFrame(() => {
                submittedForms.delete(form);
                form.querySelectorAll<HTMLElement>(
                    REQUIRED_CONTROL_SELECTOR,
                ).forEach((field) => touchedFields.delete(field));
                scheduleUpdate();
            });
        }

        const mutationObserver = new MutationObserver(scheduleUpdate);
        mutationObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: [
                'aria-disabled',
                'aria-required',
                'aria-valuenow',
                'aria-valuetext',
                'class',
                'data-disabled',
                'data-empty',
                'data-placeholder',
                'data-value',
                'disabled',
                'readonly',
                'required',
                'style',
            ],
            childList: true,
            subtree: true,
        });

        document.addEventListener('focusin', scheduleUpdate, true);
        document.addEventListener('focusout', handleFocusOut, true);
        document.addEventListener('input', scheduleUpdate, true);
        document.addEventListener('change', scheduleUpdate, true);
        document.addEventListener('invalid', handleInvalid, true);
        document.addEventListener('submit', handleSubmit, true);
        document.addEventListener('reset', handleReset, true);
        window.addEventListener('resize', scheduleUpdate, { passive: true });
        window.addEventListener('scroll', scheduleUpdate, true);
        window.visualViewport?.addEventListener('resize', scheduleUpdate);
        window.visualViewport?.addEventListener('scroll', scheduleUpdate);

        scheduleUpdate();

        return () => {
            mutationObserver.disconnect();
            resizeObserver?.disconnect();

            document.removeEventListener('focusin', scheduleUpdate, true);
            document.removeEventListener('focusout', handleFocusOut, true);
            document.removeEventListener('input', scheduleUpdate, true);
            document.removeEventListener('change', scheduleUpdate, true);
            document.removeEventListener('invalid', handleInvalid, true);
            document.removeEventListener('submit', handleSubmit, true);
            document.removeEventListener('reset', handleReset, true);
            window.removeEventListener('resize', scheduleUpdate);
            window.removeEventListener('scroll', scheduleUpdate, true);
            window.visualViewport?.removeEventListener(
                'resize',
                scheduleUpdate,
            );
            window.visualViewport?.removeEventListener(
                'scroll',
                scheduleUpdate,
            );

            if (animationFrame) {
                window.cancelAnimationFrame(animationFrame);
            }

            overlay.remove();
        };
    }, []);

    return null;
}
