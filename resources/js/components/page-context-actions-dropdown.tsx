import {
    useEffect,
    useId,
    useRef,
    useState,
    type FocusEvent,
    type MouseEvent,
    type PointerEvent,
    type ReactNode,
} from 'react';
import { ChevronDown, SlidersHorizontal } from 'lucide-react';

type PageContextActionsDropdownProps = {
    children: ReactNode;
    direction: 'ltr' | 'rtl';
};

export function PageContextActionsDropdown({
    children,
    direction,
}: PageContextActionsDropdownProps) {
    const [hovered, setHovered] = useState(false);
    const [pinned, setPinned] = useState(false);
    const rootRef = useRef<HTMLDivElement>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const panelId = useId();
    const isOpen = hovered || pinned;

    useEffect(() => {
        if (!isOpen) return;

        const closeFromOutside = (event: globalThis.PointerEvent) => {
            if (
                event.target instanceof Node &&
                rootRef.current?.contains(event.target)
            ) {
                return;
            }

            setHovered(false);
            setPinned(false);
        };

        const closeOnEscape = (event: globalThis.KeyboardEvent) => {
            if (event.key !== 'Escape') return;

            setHovered(false);
            setPinned(false);
            triggerRef.current?.focus();
        };

        document.addEventListener('pointerdown', closeFromOutside);
        document.addEventListener('keydown', closeOnEscape);

        return () => {
            document.removeEventListener('pointerdown', closeFromOutside);
            document.removeEventListener('keydown', closeOnEscape);
        };
    }, [isOpen]);

    function handlePointerEnter(event: PointerEvent<HTMLDivElement>) {
        if (event.pointerType === 'mouse') setHovered(true);
    }

    function handlePointerLeave(event: PointerEvent<HTMLDivElement>) {
        if (event.pointerType !== 'mouse') return;

        if (panelRef.current?.contains(document.activeElement) && !pinned) {
            setPinned(true);
        }

        setHovered(false);
    }

    function handleBlur(event: FocusEvent<HTMLDivElement>) {
        const nextTarget = event.relatedTarget;

        if (
            !(nextTarget instanceof Node) ||
            !rootRef.current?.contains(nextTarget)
        ) {
            setHovered(false);
            setPinned(false);
        }
    }

    function handleActionClick(event: MouseEvent<HTMLDivElement>) {
        const target = event.target;

        if (!(target instanceof Element)) return;

        // Nested disclosures and controls explicitly marked to stay open keep
        // the parent panel available while their own interaction is active.
        if (
            target.closest(
                '[data-page-actions-trigger], [data-lenya-keep-page-actions-open], [aria-haspopup]',
            )
        ) {
            return;
        }

        if (!target.closest('a, button, [role="button"]')) return;

        setHovered(false);
        setPinned(false);
        triggerRef.current?.focus();
    }

    return (
        <div
            ref={rootRef}
            className="lenya-page-actions-disclosure"
            dir={direction}
            onPointerEnter={handlePointerEnter}
            onPointerLeave={handlePointerLeave}
            onBlurCapture={handleBlur}
        >
            <button
                ref={triggerRef}
                type="button"
                className="lenya-page-actions-trigger"
                data-page-actions-trigger
                aria-expanded={isOpen}
                aria-controls={panelId}
                onClick={() => setPinned((current) => !current)}
            >
                <SlidersHorizontal
                    className="size-4 shrink-0"
                    aria-hidden="true"
                />
                <span>
                    {direction === 'rtl' ? 'گزینه‌های صفحه' : 'Page actions'}
                </span>
                <ChevronDown
                    className="lenya-page-actions-trigger-chevron size-4 shrink-0"
                    aria-hidden="true"
                />
            </button>

            <div
                ref={panelRef}
                id={panelId}
                className="lenya-page-actions-panel"
                role="group"
                data-open={isOpen ? 'true' : 'false'}
                aria-label={
                    direction === 'rtl' ? 'گزینه‌های صفحه' : 'Page actions'
                }
                aria-hidden={!isOpen}
                onClickCapture={handleActionClick}
            >
                <div className="lenya-page-actions-panel-inner">{children}</div>
            </div>
        </div>
    );
}
