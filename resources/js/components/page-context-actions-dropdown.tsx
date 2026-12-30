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
import { createPortal } from 'react-dom';
import { ChevronDown, SlidersHorizontal } from 'lucide-react';

type PageContextActionsDropdownProps = {
    children: ReactNode;
    direction: 'ltr' | 'rtl';
};

type PageActionsPanelPosition = {
    left: number;
    top: number;
    width: number;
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
    const [panelPosition, setPanelPosition] =
        useState<PageActionsPanelPosition | null>(null);
    const [portalHost, setPortalHost] = useState<HTMLElement | null>(null);
    const isOpen = hovered || pinned;

    useEffect(() => {
        setPortalHost(document.body);
    }, []);

    useEffect(() => {
        if (!isOpen) return;

        const closeFromOutside = (event: globalThis.PointerEvent) => {
            if (
                event.target instanceof Node &&
                (rootRef.current?.contains(event.target) ||
                    panelRef.current?.contains(event.target))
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

    useEffect(() => {
        if (!isOpen) {
            setPanelPosition(null);
            return;
        }

        const updatePanelPosition = () => {
            const trigger = triggerRef.current;
            const panel = panelRef.current;
            if (!trigger || !panel) return;

            const margin = 12;
            const maxWidth = Math.max(0, window.innerWidth - margin * 2);
            const panelRect = panel.getBoundingClientRect();
            const width = Math.max(
                Math.min(260, maxWidth),
                Math.min(panelRect.width || panel.scrollWidth, 720, maxWidth),
            );
            const height = Math.min(
                panelRect.height || panel.scrollHeight,
                Math.max(0, window.innerHeight - margin * 2),
            );
            const triggerRect = trigger.getBoundingClientRect();
            const preferredLeft =
                direction === 'rtl'
                    ? triggerRect.right - width
                    : triggerRect.left;
            const left = Math.min(
                Math.max(preferredLeft, margin),
                Math.max(margin, window.innerWidth - width - margin),
            );
            const availableBelow =
                window.innerHeight - triggerRect.bottom - margin;
            const availableAbove = triggerRect.top - margin;
            const openBelow =
                availableBelow >= height || availableBelow >= availableAbove;
            // A one-pixel overlap prevents a pointer gap between trigger and panel.
            const top = openBelow
                ? Math.min(
                      triggerRect.bottom - 1,
                      window.innerHeight - height - margin,
                  )
                : Math.max(margin, triggerRect.top - height + 1);

            setPanelPosition((current) =>
                current &&
                current.left === left &&
                current.top === top &&
                current.width === width
                    ? current
                    : { left, top, width },
            );
        };

        updatePanelPosition();
        window.addEventListener('resize', updatePanelPosition);
        window.addEventListener('scroll', updatePanelPosition, true);
        return () => {
            window.removeEventListener('resize', updatePanelPosition);
            window.removeEventListener('scroll', updatePanelPosition, true);
        };
    }, [isOpen, direction]);

    function handlePointerEnter(event: PointerEvent<HTMLDivElement>) {
        if (event.pointerType === 'mouse') setHovered(true);
    }

    function handlePointerLeave(event: PointerEvent<HTMLDivElement>) {
        if (event.pointerType !== 'mouse') return;

        if (
            event.relatedTarget instanceof Node &&
            panelRef.current?.contains(event.relatedTarget)
        ) {
            return;
        }

        if (panelRef.current?.contains(document.activeElement) && !pinned) {
            setPinned(true);
        }

        setHovered(false);
    }

    function handlePanelPointerLeave(event: PointerEvent<HTMLDivElement>) {
        if (event.pointerType !== 'mouse') return;

        if (
            event.relatedTarget instanceof Node &&
            (rootRef.current?.contains(event.relatedTarget) ||
                panelRef.current?.contains(event.relatedTarget))
        ) {
            return;
        }

        if (panelRef.current?.contains(document.activeElement) && !pinned) {
            setPinned(true);
        }

        setHovered(false);
    }

    function handleBlur(event: FocusEvent<HTMLDivElement>) {
        const nextTarget = event.relatedTarget;
        const remainsWithinDisclosure =
            nextTarget instanceof Node &&
            (rootRef.current?.contains(nextTarget) ||
                panelRef.current?.contains(nextTarget));

        if (!remainsWithinDisclosure) {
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

            {portalHost
                ? createPortal(
                      <div
                          ref={panelRef}
                          id={panelId}
                          className="lenya-page-actions-panel"
                          role="group"
                          dir={direction}
                          data-open={isOpen ? 'true' : 'false'}
                          data-positioned={panelPosition ? 'true' : 'false'}
                          style={
                              panelPosition
                                  ? {
                                        left: `${panelPosition.left}px`,
                                        top: `${panelPosition.top}px`,
                                        width: `${panelPosition.width}px`,
                                    }
                                  : undefined
                          }
                          aria-label={
                              direction === 'rtl'
                                  ? 'گزینه‌های صفحه'
                                  : 'Page actions'
                          }
                          aria-hidden={!isOpen || !panelPosition}
                          onPointerEnter={handlePointerEnter}
                          onPointerLeave={handlePanelPointerLeave}
                          onClickCapture={handleActionClick}
                      >
                          <div className="lenya-page-actions-panel-inner">{children}</div>
                      </div>,
                      portalHost,
                  )
                : null}
        </div>
    );
}
