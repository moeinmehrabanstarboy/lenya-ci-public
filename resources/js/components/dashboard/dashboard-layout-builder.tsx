import { router } from '@inertiajs/react';
import { Eye, EyeOff, LayoutGrid, Plus, Trash2 } from 'lucide-react';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
    type DragEvent,
    type MouseEvent as ReactMouseEvent,
    type PointerEvent as ReactPointerEvent,
    type ReactNode,
} from 'react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import { useUndoRedo } from '@/hooks/use-undo-redo';
import { translate } from '@/lib/locale';
import { recordPlatformFeatureUse } from '@/lib/platform-intelligence';

const DEFAULT_WIDGET_ORDER = [
    'profile-card',
    'activity-calendar',
    'onboarding-checklist',
    'most-active-workspaces',
    'dashboard-insights',
    'quick-access',
] as const;

export const DEFAULT_DASHBOARD_LAYOUT = {
    activeProfileId: 'default',
    profiles: [
        {
            id: 'default',
            name: 'Default',
            order: DEFAULT_WIDGET_ORDER,
            hidden: [],
            spans: {},
        },
    ],
} as const;

export type DashboardWidgetId = (typeof DEFAULT_WIDGET_ORDER)[number];
export type DashboardWidgetSpan = 'half' | 'full';

export type DashboardLayoutProfile = {
    id: string;
    name: string;
    order: DashboardWidgetId[];
    hidden: DashboardWidgetId[];
    spans: Partial<Record<DashboardWidgetId, DashboardWidgetSpan>>;
};

export type DashboardLayoutValue = {
    activeProfileId: string;
    profiles: DashboardLayoutProfile[];
};

export type DashboardLayoutItem = {
    id: DashboardWidgetId;
    label: string;
    content: ReactNode;
    span: 'half' | 'full';
    canHide: boolean;
};

const HIDEABLE_WIDGETS: DashboardWidgetId[] = [
    'activity-calendar',
    'onboarding-checklist',
    'most-active-workspaces',
    'dashboard-insights',
    'quick-access',
];

const MAX_LAYOUT_PROFILES = 5;

function normalizeProfile(
    profile: Partial<DashboardLayoutProfile> | undefined,
    id: string,
): DashboardLayoutProfile {
    const proposedOrder = Array.isArray(profile?.order)
        ? [
              ...new Set(
                  profile.order.filter(
                      (widgetId): widgetId is DashboardWidgetId =>
                          DEFAULT_WIDGET_ORDER.includes(
                              widgetId as DashboardWidgetId,
                          ),
                  ),
              ),
          ]
        : [];
    const proposedHidden = Array.isArray(profile?.hidden)
        ? [
              ...new Set(
                  profile.hidden.filter(
                      (widgetId): widgetId is DashboardWidgetId =>
                          HIDEABLE_WIDGETS.includes(
                              widgetId as DashboardWidgetId,
                          ),
                  ),
              ),
          ]
        : [];
    const proposedSpans: Partial<
        Record<DashboardWidgetId, DashboardWidgetSpan>
    > = {};

    if (
        profile?.spans &&
        typeof profile.spans === 'object' &&
        !Array.isArray(profile.spans)
    ) {
        for (const [widgetId, span] of Object.entries(profile.spans)) {
            if (
                DEFAULT_WIDGET_ORDER.includes(widgetId as DashboardWidgetId) &&
                (span === 'half' || span === 'full')
            ) {
                proposedSpans[widgetId as DashboardWidgetId] = span;
            }
        }
    }

    return {
        id,
        name:
            id === 'default'
                ? 'Default'
                : typeof profile?.name === 'string' &&
                    profile.name.trim().length > 0
                  ? profile.name.trim().slice(0, 32)
                  : 'Custom layout',
        order: [
            ...proposedOrder,
            ...DEFAULT_WIDGET_ORDER.filter(
                (widgetId) => !proposedOrder.includes(widgetId),
            ),
        ],
        hidden: proposedHidden,
        spans: proposedSpans,
    };
}

export function normalizeDashboardLayout(
    value?: Partial<DashboardLayoutValue> | null,
): DashboardLayoutValue {
    const rawProfiles = Array.isArray(value?.profiles) ? value.profiles : [];
    const suppliedDefault = rawProfiles.find(
        (profile) => profile?.id === 'default',
    );
    const profiles: DashboardLayoutProfile[] = [
        normalizeProfile(suppliedDefault, 'default'),
    ];
    const seenIds = new Set(['default']);

    for (const profile of rawProfiles) {
        if (
            profiles.length >= MAX_LAYOUT_PROFILES ||
            !profile ||
            typeof profile.id !== 'string' ||
            profile.id === 'default' ||
            !/^profile-[a-z0-9-]{1,40}$/.test(profile.id) ||
            seenIds.has(profile.id)
        ) {
            continue;
        }

        seenIds.add(profile.id);
        profiles.push(normalizeProfile(profile, profile.id));
    }

    const activeProfileId =
        typeof value?.activeProfileId === 'string' &&
        profiles.some((profile) => profile.id === value.activeProfileId)
            ? value.activeProfileId
            : 'default';

    return { activeProfileId, profiles };
}

function cloneLayout(layout: DashboardLayoutValue): DashboardLayoutValue {
    return {
        activeProfileId: layout.activeProfileId,
        profiles: layout.profiles.map((profile) => ({
            ...profile,
            order: [...profile.order],
            hidden: [...profile.hidden],
            spans: { ...profile.spans },
        })),
    };
}

export default function DashboardLayoutBuilder({
    items,
    initialLayout,
    locale,
}: {
    items: DashboardLayoutItem[];
    initialLayout?: DashboardLayoutValue;
    locale: string;
}) {
    const normalizedInitial = useMemo(
        () => normalizeDashboardLayout(initialLayout),
        [initialLayout],
    );
    const [layout, setLayout] =
        useState<DashboardLayoutValue>(normalizedInitial);
    const [savedLayout, setSavedLayout] =
        useState<DashboardLayoutValue>(normalizedInitial);
    const [saving, setSaving] = useState(false);
    const [statusMessage, setStatusMessage] = useState('');
    const [draggingId, setDraggingId] = useState<DashboardWidgetId | null>(
        null,
    );
    const [dropTargetId, setDropTargetId] = useState<DashboardWidgetId | null>(
        null,
    );
    const [resizingId, setResizingId] = useState<DashboardWidgetId | null>(
        null,
    );
    const [resizeAnimationId, setResizeAnimationId] =
        useState<DashboardWidgetId | null>(null);
    const resizePointerRef = useRef<{
        widgetId: DashboardWidgetId;
        pointerId: number;
        startX: number;
    } | null>(null);
    const pointerDragRef = useRef<{
        widgetId: DashboardWidgetId;
        pointerId: number;
    } | null>(null);
    const suppressResizeClickRef = useRef(false);
    const [touchActiveWidgetId, setTouchActiveWidgetId] =
        useState<DashboardWidgetId | null>(null);
    const touchActivationRef = useRef<{
        widgetId: DashboardWidgetId;
        pointerId: number;
        startX: number;
        startY: number;
        timer: number;
        activated: boolean;
    } | null>(null);
    const attemptedLayoutRef = useRef<string | null>(null);
    const undoRedo = useUndoRedo(layout, setLayout, cloneLayout, 20);

    useEffect(() => {
        setLayout(normalizedInitial);
        setSavedLayout(normalizedInitial);
        undoRedo.reset();
    }, [normalizedInitial, undoRedo.reset]);

    useEffect(() => {
        if (!resizeAnimationId) return;

        const timeout = window.setTimeout(
            () => setResizeAnimationId(null),
            480,
        );

        return () => window.clearTimeout(timeout);
    }, [resizeAnimationId]);

    useEffect(() => {
        const handleHistoryShortcut = (event: KeyboardEvent) => {
            const key = event.key.toLowerCase();
            const hasHistoryModifier =
                (event.ctrlKey || event.metaKey) && !event.altKey;
            const isUndoShortcut =
                hasHistoryModifier && key === 'z' && !event.shiftKey;
            const isRedoShortcut =
                hasHistoryModifier &&
                ((key === 'z' && event.shiftKey) ||
                    (event.ctrlKey && key === 'y' && !event.shiftKey));

            if (
                (!isUndoShortcut && !isRedoShortcut) ||
                saving ||
                event.defaultPrevented ||
                event.repeat ||
                event.isComposing
            ) {
                return;
            }

            const target = event.target;
            if (
                target instanceof HTMLElement &&
                (target.isContentEditable ||
                    target.closest(
                        'input, textarea, select, [contenteditable="true"]',
                    ))
            ) {
                return;
            }

            if (isRedoShortcut) {
                if (!undoRedo.canRedo) return;
                event.preventDefault();
                undoRedo.redo();
                return;
            }

            if (!undoRedo.canUndo) return;
            event.preventDefault();
            undoRedo.undo();
        };

        window.addEventListener('keydown', handleHistoryShortcut);
        return () => window.removeEventListener('keydown', handleHistoryShortcut);
    }, [
        saving,
        undoRedo.canRedo,
        undoRedo.canUndo,
        undoRedo.redo,
        undoRedo.undo,
    ]);

    useEffect(
        () => () => {
            const pending = touchActivationRef.current;
            if (pending) window.clearTimeout(pending.timer);
        },
        [],
    );

    const itemById = useMemo(
        () => new Map(items.map((item) => [item.id, item] as const)),
        [items],
    );
    const activeProfile =
        layout.profiles.find(
            (profile) => profile.id === layout.activeProfileId,
        ) ??
        layout.profiles[0] ??
        normalizeProfile(undefined, 'default');
    const visibleItems = activeProfile.order
        .filter((id) => !activeProfile.hidden.includes(id))
        .map((id) => {
            const item = itemById.get(id);

            return item
                ? {
                      ...item,
                      span: activeProfile.spans[id] ?? item.span,
                  }
                : undefined;
        })
        .filter((item): item is DashboardLayoutItem => item !== undefined);
    const hiddenItems = activeProfile.hidden
        .map((id) => itemById.get(id))
        .filter((item): item is DashboardLayoutItem => item !== undefined);
    const hasChanges = JSON.stringify(layout) !== JSON.stringify(savedLayout);

    useEffect(() => {
        const serializedLayout = JSON.stringify(layout);
        if (
            !hasChanges ||
            saving ||
            attemptedLayoutRef.current === serializedLayout
        ) {
            return;
        }

        const timeout = window.setTimeout(() => {
            if (attemptedLayoutRef.current === serializedLayout) return;
            attemptedLayoutRef.current = serializedLayout;
            const nextLayout = cloneLayout(layout);

            router.patch(
                '/settings/preferences/dashboard-layout',
                { layout: nextLayout },
                {
                    preserveScroll: true,
                    onStart: () => setSaving(true),
                    onSuccess: () => {
                        recordPlatformFeatureUse(
                            'dashboard',
                            'dashboard.layout.save',
                        );
                        setSavedLayout(nextLayout);
                        setStatusMessage(
                            translate(locale, 'dashboard.layout.saved'),
                        );
                    },
                    onError: () => {
                        setStatusMessage(
                            translate(locale, 'dashboard.layout.saveError'),
                        );
                        toast.error(
                            translate(locale, 'dashboard.layout.saveError'),
                        );
                    },
                    onFinish: () => setSaving(false),
                },
            );
        }, 500);

        return () => window.clearTimeout(timeout);
    }, [hasChanges, layout, locale, saving]);

    const updateActiveProfile = (
        updates: Partial<
            Pick<DashboardLayoutProfile, 'name' | 'order' | 'hidden' | 'spans'>
        >,
    ) => {
        undoRedo.commit({
            ...layout,
            profiles: layout.profiles.map((profile) =>
                profile.id === layout.activeProfileId
                    ? { ...profile, ...updates }
                    : profile,
            ),
        });
    };

    const toggleHidden = (id: DashboardWidgetId) => {
        if (!HIDEABLE_WIDGETS.includes(id)) return;

        const willHide = !activeProfile.hidden.includes(id);
        updateActiveProfile({
            hidden: willHide
                ? [...activeProfile.hidden, id]
                : activeProfile.hidden.filter((item) => item !== id),
        });
        setStatusMessage(
            translate(
                locale,
                willHide
                    ? 'dashboard.layout.widgetHidden'
                    : 'dashboard.layout.widgetShown',
                { title: itemById.get(id)?.label ?? id },
            ),
        );
    };

    const moveItem = (
        sourceId: DashboardWidgetId,
        targetId: DashboardWidgetId,
    ) => {
        if (sourceId === targetId) return;

        const order = [...activeProfile.order];
        const sourceIndex = order.indexOf(sourceId);
        const targetIndex = order.indexOf(targetId);
        if (sourceIndex < 0 || targetIndex < 0) return;

        order.splice(sourceIndex, 1);
        const insertionIndex =
            sourceIndex < targetIndex ? targetIndex - 1 : targetIndex;
        order.splice(insertionIndex, 0, sourceId);
        updateActiveProfile({ order });
        setStatusMessage(
            translate(locale, 'dashboard.layout.widgetMoved', {
                title: itemById.get(sourceId)?.label ?? sourceId,
                position: insertionIndex + 1,
            }),
        );
    };

    const moveBy = (id: DashboardWidgetId, offset: -1 | 1) => {
        const order = [...activeProfile.order];
        const index = order.indexOf(id);
        const nextIndex = index + offset;

        if (index < 0 || nextIndex < 0 || nextIndex >= order.length) {
            return;
        }

        const [item] = order.splice(index, 1);
        order.splice(nextIndex, 0, item);
        updateActiveProfile({ order });
        setStatusMessage(
            translate(locale, 'dashboard.layout.widgetMoved', {
                title: itemById.get(id)?.label ?? id,
                position: nextIndex + 1,
            }),
        );
    };

    const setWidgetSpan = (
        id: DashboardWidgetId,
        span: DashboardWidgetSpan,
    ) => {
        const item = itemById.get(id);
        const currentSpan = activeProfile.spans[id] ?? item?.span ?? 'full';

        if (currentSpan === span) return;

        const spans = { ...activeProfile.spans };

        if (span === (item?.span ?? 'full')) {
            delete spans[id];
        } else {
            spans[id] = span;
        }

        updateActiveProfile({ spans });
        setResizeAnimationId(null);
        window.requestAnimationFrame(() => setResizeAnimationId(id));
        setStatusMessage(
            translate(locale, 'dashboard.layout.widgetWidthChanged', {
                title: item?.label ?? id,
                size: translate(
                    locale,
                    span === 'half'
                        ? 'dashboard.layout.widthHalf'
                        : 'dashboard.layout.widthFull',
                ),
            }),
        );
    };

    const toggleWidgetSpan = (id: DashboardWidgetId) => {
        const item = itemById.get(id);
        const currentSpan = activeProfile.spans[id] ?? item?.span ?? 'full';

        setWidgetSpan(id, currentSpan === 'half' ? 'full' : 'half');
    };

    const handleWidthPointerDown = (
        event: ReactPointerEvent<HTMLButtonElement>,
        id: DashboardWidgetId,
    ) => {
        if (saving || event.button !== 0) return;

        resizePointerRef.current = {
            widgetId: id,
            pointerId: event.pointerId,
            startX: event.clientX,
        };
        setResizingId(id);
        event.currentTarget.setPointerCapture(event.pointerId);
    };

    const handleWidthPointerUp = (
        event: ReactPointerEvent<HTMLButtonElement>,
    ) => {
        const drag = resizePointerRef.current;
        if (!drag || drag.pointerId !== event.pointerId) return;

        const shouldResize = Math.abs(event.clientX - drag.startX) >= 28;
        resizePointerRef.current = null;
        setResizingId(null);

        if (shouldResize) {
            suppressResizeClickRef.current = true;
            toggleWidgetSpan(drag.widgetId);
            window.setTimeout(() => {
                suppressResizeClickRef.current = false;
            }, 0);
        }
    };

    const handleWidthPointerCancel = (
        event: ReactPointerEvent<HTMLButtonElement>,
    ) => {
        if (resizePointerRef.current?.pointerId !== event.pointerId) return;

        resizePointerRef.current = null;
        setResizingId(null);
    };

    const handleWidthClick = (
        event: ReactMouseEvent<HTMLButtonElement>,
        id: DashboardWidgetId,
    ) => {
        if (suppressResizeClickRef.current) {
            event.preventDefault();
            return;
        }

        toggleWidgetSpan(id);
    };

    const addProfile = () => {
        if (layout.profiles.length >= MAX_LAYOUT_PROFILES) {
            toast.error(translate(locale, 'dashboard.layout.profileLimit'));
            return;
        }

        const suffix =
            globalThis.crypto?.randomUUID?.().replace(/-/g, '').slice(0, 16) ??
            Date.now().toString(36);
        const profile: DashboardLayoutProfile = {
            id: 'profile-' + suffix,
            name: translate(locale, 'dashboard.layout.profileNewName'),
            order: [...activeProfile.order],
            hidden: [...activeProfile.hidden],
            spans: { ...activeProfile.spans },
        };

        undoRedo.commit({
            activeProfileId: profile.id,
            profiles: [...layout.profiles, profile],
        });
    };

    const deleteActiveProfile = () => {
        if (activeProfile.id === 'default') return;

        undoRedo.commit({
            activeProfileId: 'default',
            profiles: layout.profiles.filter(
                (profile) => profile.id !== activeProfile.id,
            ),
        });
    };

    const handleDragStart = (
        event: DragEvent<HTMLButtonElement>,
        id: DashboardWidgetId,
    ) => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', id);
        setDraggingId(id);
    };

    const handleTouchDragStart = (
        event: ReactPointerEvent<HTMLButtonElement>,
        id: DashboardWidgetId,
    ) => {
        if (event.pointerType !== 'touch' || saving) return;

        event.preventDefault();
        pointerDragRef.current = {
            widgetId: id,
            pointerId: event.pointerId,
        };
        event.currentTarget.setPointerCapture(event.pointerId);
        setDraggingId(id);
        setDropTargetId(id);
    };

    const handleTouchDragMove = (
        event: ReactPointerEvent<HTMLButtonElement>,
    ) => {
        const drag = pointerDragRef.current;
        if (!drag || drag.pointerId !== event.pointerId) return;

        const target = document
            .elementFromPoint(event.clientX, event.clientY)
            ?.closest<HTMLElement>('[data-dashboard-layout-widget]');
        const targetId = target?.dataset.dashboardLayoutWidget as
            | DashboardWidgetId
            | undefined;

        if (targetId && DEFAULT_WIDGET_ORDER.includes(targetId)) {
            setDropTargetId(targetId);
        }
    };

    const handleTouchDragEnd = (
        event: ReactPointerEvent<HTMLButtonElement>,
    ) => {
        const drag = pointerDragRef.current;
        if (!drag || drag.pointerId !== event.pointerId) return;

        const target = document
            .elementFromPoint(event.clientX, event.clientY)
            ?.closest<HTMLElement>('[data-dashboard-layout-widget]');
        const targetId = target?.dataset.dashboardLayoutWidget as
            | DashboardWidgetId
            | undefined;

        if (targetId && DEFAULT_WIDGET_ORDER.includes(targetId)) {
            moveItem(drag.widgetId, targetId);
        }

        pointerDragRef.current = null;
        setDraggingId(null);
        setDropTargetId(null);
    };

    const handleTouchDragCancel = (
        event: ReactPointerEvent<HTMLButtonElement>,
    ) => {
        if (pointerDragRef.current?.pointerId !== event.pointerId) return;

        pointerDragRef.current = null;
        setDraggingId(null);
        setDropTargetId(null);
    };

    const clearPendingTouchActivation = (pointerId?: number) => {
        const pending = touchActivationRef.current;
        if (
            !pending ||
            (pointerId !== undefined && pending.pointerId !== pointerId)
        ) {
            return;
        }

        window.clearTimeout(pending.timer);
        touchActivationRef.current = null;
    };

    const handleCardPointerDown = (
        event: ReactPointerEvent<HTMLDivElement>,
        id: DashboardWidgetId,
    ) => {
        if (event.pointerType !== 'touch' || saving) return;

        if (
            event.target instanceof Element &&
            event.target.closest(
                'button, a, input, textarea, select, [contenteditable="true"], [data-dashboard-layout-control]',
            )
        ) {
            return;
        }

        clearPendingTouchActivation();
        setTouchActiveWidgetId(null);

        const activation = {
            widgetId: id,
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            timer: 0,
            activated: false,
        };
        touchActivationRef.current = activation;
        activation.timer = window.setTimeout(() => {
            if (touchActivationRef.current?.pointerId !== event.pointerId) {
                return;
            }

            activation.activated = true;
            setTouchActiveWidgetId(id);
            setStatusMessage(
                translate(locale, 'dashboard.layout.touchControlsReady'),
            );
        }, 460);

        event.currentTarget.setPointerCapture(event.pointerId);
    };

    const handleCardPointerMove = (
        event: ReactPointerEvent<HTMLDivElement>,
    ) => {
        const pending = touchActivationRef.current;
        if (
            !pending ||
            pending.pointerId !== event.pointerId ||
            pending.activated
        ) {
            return;
        }

        if (
            Math.hypot(
                event.clientX - pending.startX,
                event.clientY - pending.startY,
            ) > 14
        ) {
            clearPendingTouchActivation(event.pointerId);
        }
    };

    const handleCardPointerUp = (
        event: ReactPointerEvent<HTMLDivElement>,
    ) => {
        clearPendingTouchActivation(event.pointerId);
    };

    const handleDrop = (
        event: DragEvent<HTMLDivElement>,
        targetId: DashboardWidgetId,
    ) => {
        event.preventDefault();

        if (saving) {
            setDraggingId(null);
            setDropTargetId(null);
            return;
        }

        const sourceId =
            (event.dataTransfer.getData('text/plain') as DashboardWidgetId) ||
            draggingId;

        if (sourceId && DEFAULT_WIDGET_ORDER.includes(sourceId)) {
            moveItem(sourceId, targetId);
        }

        setDraggingId(null);
        setDropTargetId(null);
    };

    return (
        <section
            className="dashboard-layout-builder"
            aria-label={translate(locale, 'dashboard.layout.title')}
            data-lenya-tour-target="dashboard-layout"
        >
            <div className="dashboard-layout-toolbar">
                <div className="min-w-0">
                    <span className="dashboard-layout-toolbar-kicker">
                        <LayoutGrid aria-hidden="true" className="size-4" />
                        {translate(locale, 'dashboard.layout.title')}
                    </span>
                    <p>{translate(locale, 'dashboard.layout.description')}</p>
                </div>
                <div className="dashboard-layout-profile-controls">
                    <label className="dashboard-layout-profile-select">
                        <span>
                            {translate(locale, 'dashboard.layout.profile')}
                        </span>
                        <select
                            disabled={saving}
                            value={layout.activeProfileId}
                            onChange={(event) =>
                                undoRedo.commit({
                                    ...layout,
                                    activeProfileId: event.target.value,
                                })
                            }
                            aria-label={translate(
                                locale,
                                'dashboard.layout.profile',
                            )}
                        >
                            {layout.profiles.map((profile) => (
                                <option key={profile.id} value={profile.id}>
                                    {profile.id === 'default'
                                        ? translate(
                                              locale,
                                              'dashboard.layout.profileDefault',
                                          )
                                        : profile.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="min-h-11 min-w-11"
                        onClick={addProfile}
                        disabled={
                            saving ||
                            layout.profiles.length >= MAX_LAYOUT_PROFILES
                        }
                        aria-label={translate(
                            locale,
                            'dashboard.layout.profileCreate',
                        )}
                        title={translate(
                            locale,
                            'dashboard.layout.profileCreate',
                        )}
                    >
                        <Plus aria-hidden="true" className="size-4" />
                    </Button>
                    {activeProfile.id !== 'default' ? (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="min-h-11 min-w-11"
                            onClick={deleteActiveProfile}
                            disabled={saving}
                            aria-label={translate(
                                locale,
                                'dashboard.layout.profileDelete',
                            )}
                            title={translate(
                                locale,
                                'dashboard.layout.profileDelete',
                            )}
                        >
                            <Trash2 aria-hidden="true" className="size-4" />
                        </Button>
                    ) : null}
                    {hiddenItems.length > 0 ? (
                        <details className="dashboard-layout-hidden-menu">
                            <summary>
                                <EyeOff aria-hidden="true" className="size-4" />
                                {translate(locale, 'dashboard.layout.hiddenWidgets')}
                                <span>{hiddenItems.length}</span>
                            </summary>
                            <div className="dashboard-layout-hidden-menu-list">
                                {hiddenItems.map((item) => (
                                    <Button
                                        key={item.id}
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="dashboard-layout-hidden-item min-h-11"
                                        disabled={saving}
                                        onClick={() => toggleHidden(item.id)}
                                    >
                                        <Eye aria-hidden="true" className="size-4" />
                                        {translate(locale, 'dashboard.layout.show')} {item.label}
                                    </Button>
                                ))}
                            </div>
                        </details>
                    ) : null}
                </div>
            </div>

            <p
                className="sr-only"
                role="status"
                aria-live="polite"
                aria-atomic="true"
            >
                {statusMessage}
            </p>

            <div className="dashboard-layout-grid">
                {visibleItems.map((item) => (
                    <div
                        key={item.id}
                        className={
                            'dashboard-layout-item' +
                            (item.span === 'half'
                                ? ' dashboard-layout-item--half'
                                : ' dashboard-layout-item--full') +
                            (draggingId === item.id
                                ? ' dashboard-layout-item--dragging'
                                : '') +
                            (dropTargetId === item.id
                                ? ' dashboard-layout-item--drop-target'
                                : '') +
                            (resizingId === item.id
                                ? ' dashboard-layout-item--resizing'
                                : '') +
                            (resizeAnimationId === item.id
                                ? ' dashboard-layout-item--resized'
                                : '')
                        }
                        role="group"
                        tabIndex={0}
                        aria-label={translate(
                            locale,
                            'dashboard.layout.widgetControls',
                            { title: item.label },
                        )}
                        aria-keyshortcuts="ArrowUp ArrowDown"
                        data-dashboard-layout-widget={item.id}
                        data-dashboard-layout-touch-active={touchActiveWidgetId === item.id ? 'true' : 'false'}
                        onPointerDown={(event) =>
                            handleCardPointerDown(event, item.id)
                        }
                        onPointerMove={handleCardPointerMove}
                        onPointerUp={handleCardPointerUp}
                        onPointerCancel={handleCardPointerUp}
                        onContextMenu={(event) => {
                            if (touchActiveWidgetId === item.id) {
                                event.preventDefault();
                            }
                        }}
                        onKeyDown={(event) => {
                            if (event.target !== event.currentTarget) return;
                            if (event.key === 'ArrowUp') {
                                event.preventDefault();
                                moveBy(item.id, -1);
                            } else if (event.key === 'ArrowDown') {
                                event.preventDefault();
                                moveBy(item.id, 1);
                            }
                        }}
                        onDragOver={(event) => {
                            if (saving || !draggingId) return;
                            event.preventDefault();
                            event.dataTransfer.dropEffect = 'move';
                            setDropTargetId(item.id);
                        }}
                        onDrop={(event) => {
                            if (!saving) handleDrop(event, item.id);
                        }}
                    >
                        <>
                                <button
                                    type="button"
                                    className="dashboard-layout-width-handle"
                                    data-dashboard-layout-control=""
                                    data-dashboard-layout-resize-handle=""
                                    disabled={saving}
                                    aria-pressed={item.span === 'half'}
                                    aria-label={translate(
                                        locale,
                                        item.span === 'half'
                                            ? 'dashboard.layout.setFullWidth'
                                            : 'dashboard.layout.setHalfWidth',
                                        { title: item.label },
                                    )}
                                    title={translate(
                                        locale,
                                        item.span === 'half'
                                            ? 'dashboard.layout.setFullWidth'
                                            : 'dashboard.layout.setHalfWidth',
                                        { title: item.label },
                                    )}
                                    onPointerDown={(event) =>
                                        handleWidthPointerDown(event, item.id)
                                    }
                                    onPointerUp={handleWidthPointerUp}
                                    onPointerCancel={handleWidthPointerCancel}
                                    onClick={(event) =>
                                        handleWidthClick(event, item.id)
                                    }
                                >
                                    <span
                                        className="dashboard-layout-width-dots"
                                        aria-hidden="true"
                                    >
                                        <span />
                                        <span />
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    className="dashboard-layout-drag-handle min-h-11 min-w-11"
                                    data-dashboard-layout-control=""
                                    aria-keyshortcuts="ArrowUp ArrowDown"
                                    draggable={!saving}
                                    disabled={saving}
                                    aria-label={translate(
                                        locale,
                                        'dashboard.layout.drag',
                                        { title: item.label },
                                    )}
                                    onKeyDown={(event) => {
                                        if (event.key === 'ArrowUp') {
                                            event.preventDefault();
                                            moveBy(item.id, -1);
                                        } else if (event.key === 'ArrowDown') {
                                            event.preventDefault();
                                            moveBy(item.id, 1);
                                        }
                                    }}
                                    onPointerDown={(event) =>
                                        handleTouchDragStart(event, item.id)
                                    }
                                    onPointerMove={handleTouchDragMove}
                                    onPointerUp={handleTouchDragEnd}
                                    onPointerCancel={handleTouchDragCancel}
                                    onDragStart={(event) =>
                                        handleDragStart(event, item.id)
                                    }
                                    onDragEnd={() => {
                                        setDraggingId(null);
                                        setDropTargetId(null);
                                    }}
                                >
                                    <span
                                        className="dashboard-layout-drag-dots"
                                        aria-hidden="true"
                                    >
                                        <span />
                                        <span />
                                        <span />
                                        <span />
                                    </span>
                                </button>
                                {item.canHide ? (
                                    <button
                                        type="button"
                                        className="dashboard-layout-visibility-handle"
                                        data-dashboard-layout-control=""
                                        disabled={saving}
                                        aria-label={translate(
                                            locale,
                                            'dashboard.layout.hide',
                                            { title: item.label },
                                        )}
                                        title={translate(
                                            locale,
                                            'dashboard.layout.hide',
                                            { title: item.label },
                                        )}
                                        onClick={() => toggleHidden(item.id)}
                                    >
                                        <EyeOff aria-hidden="true" className="size-4" />
                                    </button>
                                ) : null}
                        </>}
                        {item.content}
                    </div>
                ))}
            </div>
        </section>
    );
}
