import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../../' + path, import.meta.url), 'utf8');

void test(
    'landing-only motion assets are registered without replacing the Inertia entry',
    () => {
        const vite = read('vite.config.ts');
        const layout = read('resources/views/layouts/landing.blade.php');

        assert.ok(vite.includes("'resources/css/landing.css'"));
        assert.ok(vite.includes("'resources/js/landing.ts'"));
        assert.ok(vite.includes("'resources/js/app.tsx'"));
        assert.ok(layout.includes("'resources/css/landing.css'"));
        assert.ok(layout.includes("'resources/js/landing.ts'"));
    },
);

void test(
    'motion reveals are progressive and respect reduced-motion preferences',
    () => {
        const script = read('resources/js/landing.ts');
        const styles = read('resources/css/landing.css');

        assert.ok(
            script.includes("matchMedia('(prefers-reduced-motion: reduce)')"),
        );
        assert.ok(script.includes('IntersectionObserver'));
        assert.ok(script.includes("setAttribute('data-step-card', '')"));
        assert.ok(script.includes("setAttribute('data-stat-icon', '')"));
        assert.ok(
            script.includes("root.classList.remove('landing-motion-ready')"),
        );
        assert.ok(styles.includes('@media (prefers-reduced-motion: reduce)'));
        assert.ok(styles.includes('landing-motion-ready [data-reveal]'));
    },
);

void test(
    'industry cards become keyboard-operable controls and update the live preview',
    () => {
        const hero = read('resources/views/landing/partials/hero.blade.php');
        const script = read('resources/js/landing.ts');

        assert.ok(hero.includes('data-preview-panel'));
        assert.ok(hero.includes('data-preview-heading'));
        assert.ok(hero.includes('data-preview-caption'));
        assert.ok(
            script.includes(
                "querySelectorAll<HTMLElement>('#businesses .grid > article')",
            ),
        );
        assert.ok(script.includes("choice.setAttribute('role', 'button')"));
        assert.ok(script.includes("choice.setAttribute('aria-pressed'"));
        assert.ok(script.includes("setAttribute('aria-live', 'polite')"));
    },
);

void test(
    'navigation, scroll progress, FAQ and back-to-top interactions are wired',
    () => {
        const header = read('resources/views/landing/partials/header.blade.php');
        const layout = read('resources/views/layouts/landing.blade.php');
        const script = read('resources/js/landing.ts');

        assert.ok(header.includes('data-scroll-link'));
        assert.ok(header.includes('data-scroll-progress'));
        assert.ok(layout.includes('data-back-to-top'));
        assert.ok(script.includes('scrollTo({'));
        assert.ok(
            script.includes("querySelectorAll<HTMLDetailsElement>('#faq details')"),
        );
    },
);
