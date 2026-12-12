type LeadSubmissionResponse = {
    success?: boolean;
    title?: string;
    message?: string;
    detail?: string;
    errors?: Record<string, string[]>;
};

const form = document.querySelector<HTMLFormElement>(
    '[data-growth-lead-form]',
);
const dialog = document.querySelector<HTMLDialogElement>(
    '[data-growth-success-dialog]',
);

if (form && dialog) {
    const submitButton = form.querySelector<HTMLButtonElement>(
        '[data-growth-submit]',
    );
    const submitLabel = form.querySelector<HTMLElement>(
        '[data-submit-label]',
    );
    const feedback = form.querySelector<HTMLElement>(
        '[data-growth-form-feedback]',
    );
    const closeButton = dialog.querySelector<HTMLButtonElement>(
        '[data-growth-dialog-close]',
    );
    const title = dialog.querySelector<HTMLElement>(
        '[data-growth-success-title]',
    );
    const message = dialog.querySelector<HTMLElement>(
        '[data-growth-success-message]',
    );
    const detail = dialog.querySelector<HTMLElement>(
        '[data-growth-success-detail]',
    );

    const originalSubmitLabel =
        submitLabel?.textContent?.trim() ?? 'ثبت درخواست دمو';

    const clearErrors = () => {
        form.querySelectorAll<HTMLElement>('[data-error-for]').forEach((item) => {
            item.textContent = '';
        });

        form.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>(
            '[data-growth-field]',
        ).forEach((field) => {
            field.removeAttribute('aria-invalid');
        });
    };

    const showFeedback = (text: string, isError = true) => {
        if (!feedback) return;

        feedback.textContent = text;
        feedback.hidden = false;
        feedback.setAttribute('role', isError ? 'alert' : 'status');
        feedback.dataset.state = isError ? 'error' : 'success';
    };

    const clearFeedback = () => {
        if (!feedback) return;

        feedback.textContent = '';
        feedback.hidden = true;
        feedback.dataset.state = '';
        feedback.setAttribute('role', 'status');
    };

    const openSuccessDialog = (payload: LeadSubmissionResponse = {}) => {
        if (title && payload.title) title.textContent = payload.title;
        if (message && payload.message) message.textContent = payload.message;
        if (detail && payload.detail) detail.textContent = payload.detail;

        dialog.dataset.autoshow = 'false';

        if (!dialog.open) dialog.showModal();
        closeButton?.focus({ preventScroll: true });
    };

    const showValidationErrors = (
        errors: Record<string, string[]>,
    ) => {
        clearErrors();

        Object.entries(errors).forEach(([name, messages]) => {
            const field = Array.from(
                form.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>(
                    '[data-growth-field]',
                ),
            ).find((item) => item.name === name);

            const error = Array.from(
                form.querySelectorAll<HTMLElement>('[data-error-for]'),
            ).find((item) => item.dataset.errorFor === name);

            field?.setAttribute('aria-invalid', 'true');

            if (error) error.textContent = messages[0] ?? '';
        });

        showFeedback(
            'لطفاً موارد مشخص‌شده را بررسی کنید. اطلاعات واردشده حفظ شده‌اند.',
        );

        form.querySelector<HTMLInputElement | HTMLTextAreaElement>(
            '[data-growth-field][aria-invalid="true"]',
        )?.focus({ preventScroll: true });
    };

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    closeButton?.addEventListener('click', () => dialog.close());

    dialog.addEventListener('close', () => {
        submitButton?.focus({ preventScroll: true });
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (submitButton?.disabled) return;

        clearErrors();
        clearFeedback();

        if (!form.reportValidity()) return;

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
        }
        form.setAttribute('aria-busy', 'true');

        if (submitLabel) submitLabel.textContent = 'در حال ارسال درخواست…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            const payload = (await response
                .json()
                .catch(() => null)) as LeadSubmissionResponse | null;

            if (response.status === 422 && payload?.errors) {
                showValidationErrors(payload.errors);
                return;
            }

            if (!response.ok || !payload?.success) {
                throw new Error(
                    payload?.message ??
                        'ثبت درخواست انجام نشد. لطفاً دوباره تلاش کنید.',
                );
            }

            form.reset();
            form.dispatchEvent(
                new CustomEvent('growth:submitted', { bubbles: true }),
            );
            openSuccessDialog(payload);
        } catch {
            showFeedback(
                'ارتباط با سرور برقرار نشد. اطلاعات شما حفظ شده است؛ لطفاً دوباره تلاش کنید.',
            );
        } finally {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.removeAttribute('aria-busy');
            }
            form.removeAttribute('aria-busy');

            if (submitLabel) {
                submitLabel.textContent = originalSubmitLabel;
            }
        }
    });

    if (dialog.dataset.autoshow === 'true') {
        openSuccessDialog();
    }
}
