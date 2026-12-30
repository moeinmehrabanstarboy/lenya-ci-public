export {}; // Keep this entrypoint's declarations module-scoped.

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

const revealTargets = Array.from(
    document.querySelectorAll<HTMLElement>('[data-experience-reveal]'),
);

let experienceObserver: IntersectionObserver | null = null;

if (
    !reducedMotion.matches &&
    'IntersectionObserver' in window &&
    revealTargets.length > 0
) {
    document.documentElement.classList.add('landing-experience-ready');

    experienceObserver = new IntersectionObserver(
        (entries, observer) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;

                entry.target.classList.add('is-experience-visible');
                observer.unobserve(entry.target);
            });
        },
        {
            threshold: 0.12,
            rootMargin: '0px 0px -36px 0px',
        },
    );

    revealTargets.forEach((element, index) => {
        element.style.setProperty(
            '--experience-delay',
            String((index % 4) * 75) + 'ms',
        );
        experienceObserver?.observe(element);
    });
} else {
    revealTargets.forEach((element) => {
        element.classList.add('is-experience-visible');
    });
}

reducedMotion.addEventListener?.('change', (event) => {
    if (!event.matches) return;

    document.documentElement.classList.remove('landing-experience-ready');
    experienceObserver?.disconnect();

    revealTargets.forEach((element) => {
        element.classList.add('is-experience-visible');
    });
});

const previewPanel = document.querySelector<HTMLElement>(
    '[data-preview-panel]',
);
const industryCards = Array.from(
    document.querySelectorAll<HTMLElement>('#businesses .grid > article'),
);

const setText = (element: Element | null | undefined, value: string) => {
    if (element && value) element.textContent = value;
};

const updateIndustryPreview = (card: HTMLElement) => {
    if (!previewPanel) return;

    const metricCards = Array.from(
        previewPanel.querySelectorAll<HTMLElement>(
            '.mt-5.grid.grid-cols-2 > div',
        ),
    );
    const firstMetric = metricCards[0];
    const secondMetric = metricCards[1];

    setText(
        firstMetric?.querySelector(
            '.flex.items-center.justify-between span:first-child',
        ),
        card.dataset.metricOneLabel ?? '',
    );
    setText(
        firstMetric?.querySelector('p.mt-3'),
        card.dataset.metricOneValue ?? '',
    );
    setText(
        secondMetric?.querySelector(
            '.flex.items-center.justify-between span:first-child',
        ),
        card.dataset.metricTwoLabel ?? '',
    );
    setText(
        secondMetric?.querySelector('p.mt-3'),
        card.dataset.metricTwoValue ?? '',
    );

    const chart = previewPanel.querySelector<HTMLElement>('[data-chart-bars]');
    const heights = (card.dataset.chartValues ?? '')
        .split(',')
        .map((value) => Number(value.trim()))
        .filter(
            (value) => Number.isFinite(value) && value >= 8 && value <= 100,
        );

    if (chart && heights.length > 0) {
        chart.querySelectorAll<HTMLElement>('span').forEach((bar, index) => {
            const height = heights[index % heights.length];
            bar.style.height = String(height) + '%';
            bar.style.setProperty('--bar-delay', String(index * 28) + 'ms');
        });
        chart.classList.add('is-animated');
    }

    previewPanel.classList.remove('is-preview-swapping');
    previewPanel.getBoundingClientRect();
    previewPanel.classList.add('is-preview-swapping');
};

industryCards.forEach((card) => {
    card.addEventListener('click', () => updateIndustryPreview(card));

    card.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        updateIndustryPreview(card);
    });
});

const flowDemo = document.querySelector<HTMLElement>('[data-flow-demo]');
const flowButtons = Array.from(
    document.querySelectorAll<HTMLButtonElement>('[data-flow-step]'),
);

if (flowDemo && flowButtons.length > 0) {
    const title = flowDemo.querySelector<HTMLElement>('[data-flow-title]');
    const description = flowDemo.querySelector<HTMLElement>(
        '[data-flow-description]',
    );
    const eventLabel = flowDemo.querySelector<HTMLElement>('[data-flow-event]');
    const outcome = flowDemo.querySelector<HTMLElement>('[data-flow-outcome]');
    const valueLabel = flowDemo.querySelector<HTMLElement>(
        '[data-flow-value-label]',
    );
    const value = flowDemo.querySelector<HTMLElement>('[data-flow-value]');
    const stageLabel = flowDemo.querySelector<HTMLElement>(
        '[data-flow-stage-label]',
    );
    const liveRegion = flowDemo.querySelector<HTMLElement>('[data-flow-live]');
    const progress = flowDemo.querySelector<HTMLElement>(
        '[data-flow-progress]',
    );
    const flowCount = flowButtons.length;

    const activateFlowStep = (button: HTMLButtonElement) => {
        const index = Number(button.dataset.flowIndex);
        if (!Number.isInteger(index) || index < 0 || index >= flowCount) return;

        flowButtons.forEach((item) => {
            item.setAttribute('aria-pressed', String(item === button));
        });

        setText(title, button.dataset.title ?? '');
        setText(description, button.dataset.description ?? '');
        setText(eventLabel, button.dataset.event ?? '');
        setText(outcome, button.dataset.outcome ?? '');
        setText(valueLabel, button.dataset.valueLabel ?? '');
        setText(value, button.dataset.value ?? '');
        setText(
            stageLabel,
            String(index + 1).padStart(2, '0') +
                ' / ' +
                String(flowCount).padStart(2, '0'),
        );
        setText(liveRegion, button.dataset.live ?? '');

        flowDemo.dataset.flowIndex = String(index);
        progress?.style.setProperty(
            'transform',
            'scaleX(' + String((index + 1) / flowCount) + ')',
        );

        flowDemo.classList.remove('is-flow-changing');
        flowDemo.getBoundingClientRect();
        flowDemo.classList.add('is-flow-changing');
    };

    flowButtons.forEach((button) => {
        button.addEventListener('click', () => activateFlowStep(button));
    });

    const initiallyPressed =
        flowButtons.find(
            (button) => button.getAttribute('aria-pressed') === 'true',
        ) ?? flowButtons[0];

    flowDemo.dataset.flowIndex = initiallyPressed.dataset.flowIndex ?? '0';
    progress?.style.setProperty(
        'transform',
        'scaleX(' +
            String(
                (Number(initiallyPressed.dataset.flowIndex ?? '0') + 1) /
                    flowCount,
            ) +
            ')',
    );
}

if (
    !reducedMotion.matches &&
    window.matchMedia('(hover: hover) and (pointer: fine)').matches
) {
    document
        .querySelectorAll<HTMLElement>(
            '[data-ecosystem-scene], [data-flow-demo] .flow-visual-card, .architecture-card',
        )
        .forEach((element) => {
            element.addEventListener('pointermove', (event) => {
                if (event.pointerType !== 'mouse') return;

                const rect = element.getBoundingClientRect();
                const x = (event.clientX - rect.left) / rect.width;
                const y = (event.clientY - rect.top) / rect.height;

                element.style.setProperty(
                    '--experience-pointer-x',
                    String(x * 100) + '%',
                );
                element.style.setProperty(
                    '--experience-pointer-y',
                    String(y * 100) + '%',
                );
            });
        });
}
