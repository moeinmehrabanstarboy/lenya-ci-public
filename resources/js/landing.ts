export {}; // Keep this entrypoint's declarations module-scoped.

const root = document.documentElement;
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const finePointer = window.matchMedia(
    '(hover: hover) and (pointer: fine)',
).matches;

const revealElements = [
    ...document.querySelectorAll<HTMLElement>('#main-content > section'),
    ...document.querySelectorAll<HTMLElement>(
        '#features .grid > article, #businesses .grid > article, #faq details',
    ),
    ...document.querySelectorAll<HTMLElement>(
        '#main-content > section:nth-of-type(2) .mx-auto > div, #how article',
    ),
    ...document.querySelectorAll<HTMLElement>('footer > div > div'),
];
const uniqueRevealElements = Array.from(new Set(revealElements));
const featureCards = Array.from(
    document.querySelectorAll<HTMLElement>('#features .grid > article'),
);

featureCards.forEach((card) => {
    card.setAttribute('data-tilt', '');
    card.setAttribute('data-feature-card', '');
});

document.querySelectorAll<HTMLElement>('#how article').forEach((card) => {
    card.setAttribute('data-step-card', '');
});

document
    .querySelectorAll<HTMLElement>(
        '#main-content > section:nth-of-type(2) .mx-auto > div > span',
    )
    .forEach((icon) => {
        icon.setAttribute('data-stat-icon', '');
    });

let revealObserver: IntersectionObserver | null = null;

if (
    !reducedMotion.matches &&
    'IntersectionObserver' in window &&
    uniqueRevealElements.length > 0
) {
    root.classList.add('landing-motion-ready');
    revealObserver = new IntersectionObserver(
        (entries, observer) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;

                const element = entry.target as HTMLElement;
                element.classList.add('is-visible');

                element
                    .querySelectorAll<HTMLElement>('[data-chart-bars]')
                    .forEach((chart) => {
                        chart.classList.add('is-animated');

                        chart
                            .querySelectorAll<HTMLElement>('span')
                            .forEach((bar, index) => {
                                bar.style.setProperty(
                                    '--bar-delay',
                                    String(index * 38) + 'ms',
                                );
                            });
                    });

                observer.unobserve(element);
            });
        },
        {
            threshold: 0.14,
            rootMargin: '0px 0px -44px 0px',
        },
    );

    uniqueRevealElements.forEach((element, index) => {
        element.setAttribute('data-reveal', '');
        element.style.setProperty(
            '--reveal-delay',
            String((index % 4) * 70) + 'ms',
        );
        revealObserver?.observe(element);
    });
} else {
    uniqueRevealElements.forEach((element) => {
        element.classList.add('is-visible');
    });
}

reducedMotion.addEventListener?.('change', (event) => {
    if (!event.matches) return;

    root.classList.remove('landing-motion-ready');
    revealObserver?.disconnect();

    uniqueRevealElements.forEach((element) => {
        element.classList.add('is-visible');
    });

    document.querySelectorAll<HTMLElement>('[data-tilt]').forEach((element) => {
        element.style.removeProperty('--tilt-x');
        element.style.removeProperty('--tilt-y');
    });
});

const hero = document.querySelector<HTMLElement>('[data-landing-hero]');

if (hero) {
    const heroGrid = hero.querySelector<HTMLElement>('.mx-auto.grid');

    heroGrid
        ?.querySelectorAll<HTMLElement>(':scope > div')
        .forEach((element, index) => {
            element.setAttribute('data-reveal', '');
            element.style.setProperty(
                '--reveal-delay',
                String(index * 100) + 'ms',
            );

            if (revealObserver) {
                revealObserver.observe(element);
            } else {
                element.classList.add('is-visible');
            }
        });
}

const header = document.querySelector<HTMLElement>('[data-landing-header]');
const backToTop =
    document.querySelector<HTMLButtonElement>('[data-back-to-top]');
let scrollFrame = 0;

const updateScrollState = () => {
    const maximum = document.documentElement.scrollHeight - window.innerHeight;
    const progress =
        maximum > 0 ? Math.min(1, Math.max(0, window.scrollY / maximum)) : 0;

    header?.style.setProperty('--landing-scroll-progress', String(progress));
    header?.classList.toggle('is-scrolled', window.scrollY > 18);
    backToTop?.classList.toggle('is-visible', window.scrollY > 480);
};

const scheduleScrollUpdate = () => {
    if (scrollFrame !== 0) return;

    scrollFrame = window.requestAnimationFrame(() => {
        scrollFrame = 0;
        updateScrollState();
    });
};

window.addEventListener('scroll', scheduleScrollUpdate, { passive: true });
window.addEventListener('resize', scheduleScrollUpdate, { passive: true });
updateScrollState();

backToTop?.addEventListener('click', () => {
    window.scrollTo({
        top: 0,
        behavior: reducedMotion.matches ? 'auto' : 'smooth',
    });
});

const scrollLinks = Array.from(
    document.querySelectorAll<HTMLAnchorElement>('[data-scroll-link]'),
);
const observedSections = Array.from(
    new Set(
        scrollLinks
            .map((link) => document.getElementById(link.hash.slice(1)))
            .filter(
                (section): section is HTMLElement =>
                    section instanceof HTMLElement,
            ),
    ),
);

if (
    !reducedMotion.matches &&
    'IntersectionObserver' in window &&
    observedSections.length > 0
) {
    const sectionObserver = new IntersectionObserver(
        (entries) => {
            const current = entries
                .filter((entry) => entry.isIntersecting)
                .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];

            if (!current) return;

            const activeId = (current.target as HTMLElement).id;

            scrollLinks.forEach((link) => {
                const active = link.hash === '#' + activeId;

                if (active) {
                    link.setAttribute('aria-current', 'location');
                    link.classList.add('is-active');
                } else {
                    link.removeAttribute('aria-current');
                    link.classList.remove('is-active');
                }
            });
        },
        {
            rootMargin: '-18% 0px -64% 0px',
            threshold: [0.05, 0.2, 0.45, 0.7],
        },
    );

    observedSections.forEach((section) => {
        sectionObserver.observe(section);
    });
}

if (!reducedMotion.matches && finePointer) {
    document.querySelectorAll<HTMLElement>('[data-tilt]').forEach((element) => {
        element.addEventListener('pointermove', (event) => {
            if (event.pointerType !== 'mouse') return;

            const rect = element.getBoundingClientRect();
            const x = (event.clientX - rect.left) / rect.width;
            const y = (event.clientY - rect.top) / rect.height;

            element.style.setProperty(
                '--tilt-x',
                ((0.5 - y) * 5).toFixed(2) + 'deg',
            );
            element.style.setProperty(
                '--tilt-y',
                ((x - 0.5) * 5).toFixed(2) + 'deg',
            );
            element.classList.add('is-tilting');
        });

        element.addEventListener('pointerleave', () => {
            element.style.setProperty('--tilt-x', '0deg');
            element.style.setProperty('--tilt-y', '0deg');
            element.classList.remove('is-tilting');
        });
    });

    featureCards.forEach((card) => {
        card.addEventListener('pointermove', (event) => {
            const rect = card.getBoundingClientRect();

            card.style.setProperty(
                '--pointer-x',
                String(event.clientX - rect.left) + 'px',
            );
            card.style.setProperty(
                '--pointer-y',
                String(event.clientY - rect.top) + 'px',
            );
        });
    });
}

const previewPanel = document.querySelector<HTMLElement>(
    '[data-preview-panel]',
);
const previewHeading = previewPanel?.querySelector<HTMLElement>(
    '[data-preview-heading]',
);
const previewCaption = previewPanel?.querySelector<HTMLElement>(
    '[data-preview-caption]',
);
const businessGrid = document.querySelector<HTMLElement>('#businesses .grid');
const industryAnnouncement = document.createElement('p');

industryAnnouncement.className = 'sr-only';
industryAnnouncement.setAttribute('aria-live', 'polite');
industryAnnouncement.setAttribute('aria-atomic', 'true');
businessGrid?.after(industryAnnouncement);

const industryChoices = Array.from(
    document.querySelectorAll<HTMLElement>('#businesses .grid > article'),
);

const selectIndustry = (choice: HTMLElement) => {
    industryChoices.forEach((item) => {
        item.setAttribute('aria-pressed', String(item === choice));
    });

    const heading = choice.querySelector('h3')?.textContent?.trim();
    const caption = choice.querySelector('p')?.textContent?.trim();

    if (previewHeading && heading) {
        previewHeading.textContent = 'مدیریت ' + heading;
    }

    if (previewCaption && caption) {
        previewCaption.textContent = caption;
    }

    if (heading) {
        industryAnnouncement.textContent =
            'پیش‌نمایش لنیا برای ' + heading + ' تغییر کرد.';
    }

    if (previewPanel && !reducedMotion.matches) {
        previewPanel.classList.remove('is-changing');
        previewPanel.getBoundingClientRect();
        previewPanel.classList.add('is-changing');
    }
};

industryChoices.forEach((choice) => {
    choice.setAttribute('role', 'button');
    choice.setAttribute('tabindex', '0');
    choice.setAttribute('aria-pressed', 'false');
    choice.setAttribute('data-industry-choice', '');

    choice.addEventListener('click', () => selectIndustry(choice));
    choice.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;

        event.preventDefault();
        selectIndustry(choice);
    });
});

const faqItems = Array.from(
    document.querySelectorAll<HTMLDetailsElement>('#faq details'),
);

faqItems.forEach((item) => {
    item.setAttribute('data-faq-item', '');

    item.addEventListener('toggle', () => {
        if (!item.open) return;

        faqItems.forEach((other) => {
            if (other !== item) other.open = false;
        });
    });
});

// Click-controlled solutions mega menu. Keep the page behind the panel stationary.
const solutionMenus = Array.from(
    document.querySelectorAll<HTMLDetailsElement>('[data-solution-menu]'),
);
const solutionMenuPanels = new Map<HTMLDetailsElement, HTMLElement>();

solutionMenus.forEach((menu) => {
    const panel = menu.querySelector<HTMLElement>('[data-solution-menu-panel]');

    if (!panel) return;

    // The header uses backdrop-filter, which can redefine fixed-position containing blocks.
    // Portal the panel to body so its coordinates always belong to the viewport.
    const mainContent = document.querySelector<HTMLElement>('#main-content');

    if (mainContent) {
        document.body.insertBefore(panel, mainContent);
    } else {
        document.body.append(panel);
    }

    solutionMenuPanels.set(menu, panel);
});

const syncSolutionMenuState = () => {
    const activeMenu = solutionMenus.find((menu) => menu.open);
    const isOpen = Boolean(activeMenu);

    document.documentElement.classList.toggle('solution-menu-open', isOpen);
    document.body.classList.toggle('solution-menu-open', isOpen);

    solutionMenus.forEach((menu) => {
        const trigger = menu.querySelector<HTMLElement>(
            '[data-solution-menu-trigger]',
        );
        const panel = solutionMenuPanels.get(menu);

        trigger?.setAttribute('aria-expanded', String(menu.open));
        panel?.classList.toggle('is-open', menu.open);

        if (!menu.open) return;

        const triggerBottom = trigger?.getBoundingClientRect().bottom ?? 0;
        const panelTop = Math.max(8, Math.ceil(triggerBottom + 10));

        panel?.style.setProperty('--solution-menu-top', panelTop + 'px');
    });
};

solutionMenus.forEach((menu) => {
    menu.addEventListener('toggle', () => {
        if (menu.open) {
            solutionMenus.forEach((otherMenu) => {
                if (otherMenu !== menu) otherMenu.open = false;
            });
        }

        syncSolutionMenuState();
    });

    solutionMenuPanels
        .get(menu)
        ?.querySelectorAll<HTMLAnchorElement>('a')
        .forEach((link) => {
            link.addEventListener('click', () => {
                menu.open = false;
                syncSolutionMenuState();
            });
        });

    solutionMenuPanels
        .get(menu)
        ?.querySelector<HTMLButtonElement>('[data-solution-menu-close]')
        ?.addEventListener('click', () => {
            menu.open = false;
            syncSolutionMenuState();
            menu.querySelector<HTMLElement>(
                '[data-solution-menu-trigger]',
            )?.focus({ preventScroll: true });
        });
});

document.addEventListener('click', (event) => {
    const target = event.target;

    if (
        target instanceof Element &&
        (target.closest('[data-solution-menu]') ||
            target.closest('[data-solution-menu-panel]'))
    ) {
        return;
    }

    solutionMenus.forEach((menu) => {
        menu.open = false;
    });
    syncSolutionMenuState();
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;

    const activeMenu = solutionMenus.find((menu) => menu.open);
    if (!activeMenu) return;

    event.preventDefault();
    activeMenu.open = false;
    syncSolutionMenuState();
    activeMenu
        .querySelector<HTMLElement>('[data-solution-menu-trigger]')
        ?.focus();
});

window.addEventListener('resize', syncSolutionMenuState, { passive: true });
