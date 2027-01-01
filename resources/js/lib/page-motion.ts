const PAGE_MOTION_SELECTOR = [
    '[data-page-motion]',
    '[data-slot="card"]',
    'section',
    'article',
    'form',
    'table',
    'tbody > tr',
    'ul > li',
    'ol > li',
    '[role="tabpanel"]',
].join(', ');

const EXPLICIT_MOTION_TARGET = '[data-page-motion], [data-slot="card"]';
const ROW_STAGGER_MS = 112;
const COLUMN_STAGGER_MS = 60;
const MAX_STAGGER_MS = 900;
const MOTION_DURATION_MS = 980;

type PositionedElement = {
    element: HTMLElement;
    top: number;
    left: number;
    right: number;
    height: number;
};

function isVisibleMotionTarget(element: HTMLElement): boolean {
    if (
        element.closest(
            '[hidden], [aria-hidden="true"], [data-motion-skip], [data-dashboard-reveal]',
        )
    ) {
        return false;
    }

    const style = window.getComputedStyle(element);
    if (style.display === 'none' || style.visibility !== 'visible') {
        return false;
    }

    const rect = element.getBoundingClientRect();
    return rect.width >= 48 && rect.height >= 20;
}

function collectMotionTargets(root: HTMLElement): PositionedElement[] {
    const candidates = Array.from(
        root.querySelectorAll<HTMLElement>(PAGE_MOTION_SELECTOR),
    ).filter(isVisibleMotionTarget);

    return candidates
        .filter((element) => {
            if (element.matches(EXPLICIT_MOTION_TARGET)) {
                return !element.parentElement?.closest(EXPLICIT_MOTION_TARGET);
            }

            // Prefer the actual content-bearing children over a broad section
            // wrapper. This gives tables, lists and card grids their own count.
            return !element.querySelector(PAGE_MOTION_SELECTOR);
        })
        .map((element) => {
            const rect = element.getBoundingClientRect();
            return {
                element,
                top: rect.top + window.scrollY,
                left: rect.left + window.scrollX,
                right: rect.right + window.scrollX,
                height: rect.height,
            };
        });
}

function createVisualRows(
    elements: PositionedElement[],
): PositionedElement[][] {
    const rtl =
        window.getComputedStyle(
            document.getElementById('main-content') ?? document.documentElement,
        ).direction === 'rtl';
    const sorted = [...elements].sort((a, b) => a.top - b.top);
    const rows: PositionedElement[][] = [];

    for (const item of sorted) {
        const currentRow = rows[rows.length - 1];
        const anchor = currentRow?.[0];
        const tolerance = anchor
            ? Math.max(
                  22,
                  Math.min(46, Math.min(anchor.height, item.height) * 0.28),
              )
            : 22;

        if (!currentRow || item.top - anchor!.top > tolerance) {
            rows.push([item]);
        } else {
            currentRow.push(item);
        }
    }

    rows.forEach((row) => {
        row.sort((a, b) => (rtl ? b.right - a.right : a.left - b.left));
    });

    return rows;
}

/**
 * Animate the elements that actually exist on the incoming page.
 *
 * The target count and stagger order come from rendered DOM geometry, not a
 * fixed number of placeholder cards or nth-child CSS selectors.
 */
export function animatePageElements(root: HTMLElement): () => void {
    if (
        window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
        typeof Element.prototype.animate !== 'function'
    ) {
        return () => {};
    }

    const targets = collectMotionTargets(root);
    const rows = createVisualRows(targets);
    const animations: Animation[] = [];

    rows.forEach((row, rowIndex) => {
        row.forEach((item, columnIndex) => {
            const delay = Math.min(
                rowIndex * ROW_STAGGER_MS + columnIndex * COLUMN_STAGGER_MS,
                MAX_STAGGER_MS,
            );

            const animation = item.element.animate(
                [
                    {
                        opacity: 1,
                        transform: 'translate3d(0, 16px, 0) scale(0.988)',
                    },
                    {
                        opacity: 1,
                        transform: 'translate3d(0, 0, 0) scale(1)',
                    },
                ],
                {
                    duration: MOTION_DURATION_MS,
                    delay,
                    easing: 'cubic-bezier(0.16, 1, 0.3, 1)',
                    fill: 'both',
                },
            );

            animations.push(animation);
            void animation.finished
                .then(() => animation.cancel())
                .catch(() => {});
        });
    });

    return () => {
        animations.forEach((animation) => animation.cancel());
    };
}
