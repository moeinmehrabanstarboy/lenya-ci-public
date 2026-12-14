import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test('landing-only motion assets are registered without replacing the Inertia entry', () => {
    const vite = read('vite.config.ts');
    const layout = read('resources/views/layouts/landing.blade.php');

    assert.ok(vite.includes("'resources/css/landing.css'"));
    assert.ok(vite.includes("'resources/js/landing.ts'"));
    assert.ok(vite.includes("'resources/css/landing-experience.css'"));
    assert.ok(vite.includes("'resources/js/landing-experience.ts'"));
    assert.ok(vite.includes("'resources/js/app.tsx'"));
    assert.ok(layout.includes("'resources/css/landing.css'"));
    assert.ok(layout.includes("'resources/css/landing-experience.css'"));
    assert.ok(layout.includes("'resources/js/landing.ts'"));
    assert.ok(layout.includes("'resources/js/landing-experience.ts'"));
});

void test('motion reveals are progressive and respect reduced-motion preferences', () => {
    const script = read('resources/js/landing.ts');
    const experienceScript = read('resources/js/landing-experience.ts');
    const styles = read('resources/css/landing.css');
    const experienceStyles = read('resources/css/landing-experience.css');

    assert.ok(
        script.includes("matchMedia('(prefers-reduced-motion: reduce)')"),
    );
    assert.ok(script.includes('IntersectionObserver'));
    assert.ok(script.includes("setAttribute('data-step-card', '')"));
    assert.ok(script.includes("setAttribute('data-stat-icon', '')"));
    assert.ok(script.includes("root.classList.remove('landing-motion-ready')"));
    assert.ok(experienceScript.includes('IntersectionObserver'));
    assert.ok(experienceScript.includes('reducedMotion.matches'));
    assert.ok(styles.includes('@media (prefers-reduced-motion: reduce)'));
    assert.ok(styles.includes('landing-motion-ready [data-reveal]'));
    assert.ok(
        experienceStyles.includes('@media (prefers-reduced-motion: reduce)'),
    );
    assert.ok(
        experienceStyles.includes(
            'landing-experience-ready [data-experience-reveal]',
        ),
    );
});

void test('industry cards update the live dashboard preview with clearly labeled sample metrics', () => {
    const hero = read('resources/views/landing/partials/hero.blade.php');
    const features = read(
        'resources/views/landing/partials/features.blade.php',
    );
    const script = read('resources/js/landing.ts');
    const experienceScript = read('resources/js/landing-experience.ts');

    assert.ok(hero.includes('data-preview-panel'));
    assert.ok(hero.includes('data-preview-heading'));
    assert.ok(hero.includes('data-preview-caption'));
    assert.ok(features.includes('data-metric-one-label'));
    assert.ok(features.includes('data-metric-two-value'));
    assert.ok(features.includes('data-chart-values'));
    assert.ok(
        script.includes(
            "querySelectorAll<HTMLElement>('#businesses .grid > article')",
        ),
    );
    assert.ok(script.includes("choice.setAttribute('role', 'button')"));
    assert.ok(script.includes("choice.setAttribute('aria-pressed'"));
    assert.ok(script.includes("setAttribute('aria-live', 'polite')"));
    assert.ok(experienceScript.includes('updateIndustryPreview'));
    assert.ok(experienceScript.includes('card.dataset.chartValues'));
});

void test('navigation, scroll progress, FAQ and back-to-top interactions are wired', () => {
    const header = read('resources/views/landing/partials/header.blade.php');
    const layout = read('resources/views/layouts/landing.blade.php');
    const script = read('resources/js/landing.ts');

    assert.ok(header.includes('data-scroll-link'));
    assert.ok(header.includes('href="#ecosystem"'));
    assert.ok(header.includes('href="#flow"'));
    assert.ok(header.includes('href="#structure"'));
    assert.ok(header.includes('data-scroll-progress'));
    assert.ok(layout.includes('data-back-to-top'));
    assert.ok(script.includes('scrollTo({'));
    assert.ok(
        script.includes("querySelectorAll<HTMLDetailsElement>('#faq details')"),
    );
});

void test('landing tells a product story through an ecosystem map and modular page sections', () => {
    const index = read('resources/views/landing/index.blade.php');
    const ecosystem = read(
        'resources/views/landing/partials/ecosystem.blade.php',
    );
    const architecture = read(
        'resources/views/landing/partials/architecture.blade.php',
    );
    const features = read(
        'resources/views/landing/partials/features.blade.php',
    );

    assert.ok(index.includes('landing.partials.ecosystem'));
    assert.ok(index.includes('landing.partials.flow-demo'));
    assert.ok(index.includes('landing.partials.architecture'));
    assert.ok(ecosystem.includes('ecosystem-core'));
    assert.ok(ecosystem.includes('aria-hidden="true"'));
    assert.ok(architecture.includes('اعضا و نقش‌ها'));
    assert.ok(features.includes('پیش‌نمایش تعاملی صنایع'));
});

void test('interactive workflow demo is keyboard-accessible and explicitly presentation-only', () => {
    const demo = read('resources/views/landing/partials/flow-demo.blade.php');
    const script = read('resources/js/landing-experience.ts');

    assert.ok(demo.includes('data-flow-demo'));
    assert.ok(demo.includes('data-flow-step'));
    assert.ok(demo.includes('aria-pressed="true"'));
    assert.ok(demo.includes('aria-live="polite"'));
    assert.ok(demo.includes('هیچ تراکنشی ثبت نمی‌کند'));
    assert.ok(script.includes('activateFlowStep'));
    assert.ok(script.includes("setAttribute('aria-pressed'"));
    assert.ok(script.includes('dataset.flowIndex'));
});

void test('published solution links appear in desktop and mobile header menus', () => {
    const headerPath = 'resources/views/landing/partials/header.blade.php';
    const header = read(headerPath);
    const controller = read('app/Http/Controllers/LandingController.php');
    const publicRoute = read('routes/growth.php');

    assert.equal(header.split('data-solution-menu class').length - 1, 2);
    assert.equal(header.split('data-solution-menu-item').length - 1, 2);
    assert.ok(header.includes('کاربردهای لنیا'));
    assert.ok(header.includes('xl:flex'));
    assert.ok(header.includes('xl:hidden'));
    assert.ok(header.includes("route('growth.landing.show'"));
    assert.ok(header.includes('href="#solutions"'));
    assert.ok(controller.includes("->where('status', 'published')"));
    assert.ok(controller.includes("->whereNotNull('published_at')"));
    assert.ok(controller.includes("->where('status', 'active')"));
    assert.ok(publicRoute.includes("->name('growth.landing.show')"));
});

void test('solutions mega menu is click-controlled, compact on mobile, and locks background scrolling', () => {
    const header = read('resources/views/landing/partials/header.blade.php');
    const styles = read('resources/css/landing.css');
    const script = read('resources/js/landing.ts');

    assert.ok(header.includes('solution-menu--desktop'));
    assert.ok(header.includes('solution-menu--mobile'));
    assert.ok(header.includes('solution-menu__grid--desktop'));
    assert.ok(header.includes('solution-menu__grid--mobile'));
    assert.ok(header.includes('aria-controls="mobile-solution-mega-menu"'));
    assert.equal(header.split('data-solution-menu-close').length - 1, 2);
    assert.equal(
        header.split('aria-label="بستن کاربردهای لنیا"').length - 1,
        2,
    );
    assert.ok(header.includes('solution-menu__panel-actions--mobile'));
    assert.ok(header.includes('<span>بستن</span>'));
    assert.ok(
        styles.includes('grid-template-columns: repeat(2, minmax(0, 1fr))'),
    );
    assert.ok(
        styles.includes('max-height: calc(100dvh - var(--solution-menu-top'),
    );
    assert.ok(styles.includes('html.solution-menu-open'));
    assert.ok(styles.includes('body.solution-menu-open::before'));
    assert.ok(styles.includes('.solution-menu__panel--mobile {'));
    assert.ok(styles.includes('.solution-menu__panel--mobile.is-open'));
    assert.ok(styles.includes('.solution-menu__close:hover'));
    assert.ok(styles.includes('.solution-menu__close:focus-visible'));
    assert.ok(script.includes("classList.toggle('solution-menu-open'"));
    assert.ok(script.includes("event.key !== 'Escape'"));
    assert.ok(script.includes("target.closest('[data-solution-menu]')"));
    assert.ok(
        script.includes("setAttribute('aria-expanded', String(menu.open))"),
    );
    assert.ok(
        script.includes('document.body.insertBefore(panel, mainContent)'),
    );
    assert.ok(script.includes("panel?.classList.toggle('is-open', menu.open)"));
    assert.ok(
        script.includes(
            "querySelector<HTMLButtonElement>('[data-solution-menu-close]')",
        ),
    );
    assert.ok(script.includes('focus({ preventScroll: true })'));
    assert.ok(!header.includes('role="listitem"'));
});

void test('mobile solutions menu keeps comfortable spacing, soft corners and an independently scrollable list', () => {
    const styles = read('resources/css/landing.css');

    assert.ok(styles.includes('border-radius: 1.8rem;'));
    assert.ok(styles.includes('grid-auto-rows: minmax(4.35rem, auto)'));
    assert.ok(styles.includes('overflow-y: auto;'));
    assert.ok(styles.includes('overscroll-behavior: contain;'));
    assert.ok(styles.includes('border-radius: 1.2rem;'));
    assert.ok(styles.includes('-webkit-line-clamp: 2'));
    assert.ok(
        styles.includes('@media (max-height: 640px) and (max-width: 1279px)'),
    );
});
