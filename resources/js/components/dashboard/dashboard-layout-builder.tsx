import { router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Eye,
    EyeOff,
    GripVertical,
    LayoutGrid,
    RotateCcw,
    Save,
} from 'lucide-react';
import { useEffect, useMemo, useState, type DragEvent, type ReactNode } from 'react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import { translate } from '@/lib/locale';

export const DEFAULT_DASHBOARD_LAYOUT = {
    order: [
        'profile-card',
        'activity-calendar',
        'onboarding-checklist',
        'most-active-workspaces',
        'dashboard-insights',
        'quick-access',
    ],
    hidden: [],
} as const;

export type DashboardWidgetId =
    (typeof DEFAULT_DASHBOARD_LAYOUT.order)[number];

export type DashboardLayoutValue = {
    order: DashboardWidgetId[];
    hidden: DashboardWidgetId[];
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

export function normalizeDashboardLayout(
    value?: Partial<DashboardLayoutValue> | null,
): DashboardLayoutValue {
    const proposedOrder = Array.isArray(value?.order)
        ? [...new Set(
              value.order.filter(
                  (id): id is DashboardWidgetId =>
                      DEFAULT_DASHBOARD_LAYOUT.order.includes(
                          id as DashboardWidgetId,
                      ),
              ),
          )]
        : [];
    const order = [
        ...proposedOrder,
        ...DEFAULT_DASHBOARD_LAYOUT.order.filter(
            (id) => !proposedOrder.includes(id),
        ),
    ];
    const proposedHidden = Array.isArray(value?.hidden)
        ? value.hidden.filter(
              (id): id is DashboardWidgetId =>
                  HIDEABLE_WIDGETS.includes(id as DashboardWidgetId),
          )
        : [];

    return {
        order,
        hidden: [...new Set(proposedHidden)],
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
    const [layout, setLayout] = useState<DashboardLayoutValue>(normalizedInitial);
    const [savedLayout, setSavedLayout] =
        useState<DashboardLayoutValue>(normalizedInitial);
    const [editing, setEditing] = useState(false);
    const [saving, setSaving] = useState(false);
    const [draggingId, setDraggingId] = useState<DashboardWidgetId | null>(null);
    const [dropTargetId, setDropTargetId] =
        useState<DashboardWidgetId | null>(null);

    useEffect(() => {
        setLayout(normalizedInitial);
        setSavedLayout(normalizedInitial);
    }, [normalizedInitial]);

    const itemById = useMemo(
        () => new Map(items.map((item) => [item.id, item] as const)),
        [items],
    );
    const visibleItems = layout.order
        .filter((id) => !layout.hidden.includes(id))
        .map((id) => itemById.get(id))
        .filter((item): item is DashboardLayoutItem => item !== undefined);
    const hasChanges =
        JSON.stringify(layout) !== JSON.stringify(savedLayout);

    const moveItem = (sourceId: DashboardWidgetId, targetId: DashboardWidgetId) => {
        if (sourceId === targetId) return;

        setLayout((current) => {
            const order = [...current.order];
            const sourceIndex = order.indexOf(sourceId);
            const targetIndex = order.indexOf(targetId);

            if (sourceIndex < 0 || targetIndex < 0) return current;

            order.splice(sourceIndex, 1);
            const insertionIndex =
                sourceIndex < targetIndex ? targetIndex - 1 : targetIndex;
            order.splice(insertionIndex, 0, sourceId);

            return { ...current, order };
        });
    };

    const moveBy = (id: DashboardWidgetId, offset: -1 | 1) => {
        setLayout((current) => {
            const order = [...current.order];
            const index = order.indexOf(id);
            const nextIndex = index + offset;

            if (index < 0 || nextIndex < 0 || nextIndex >= order.length) {
                return current;
            }

            const [item] = order.splice(index, 1);
            order.splice(nextIndex, 0, item);

            return { ...current, order };
        });
    };

    const toggleHidden = (id: DashboardWidgetId) => {
        if (!HIDEABLE_WIDGETS.includes(id)) return;

        setLayout((current) => ({
            ...current,
            hidden: current.hidden.includes(id)
                ? current.hidden.filter((item) => item !== id)
                : [...current.hidden, id],
        }));
    };

    const handleDragStart = (
        event: DragEvent<HTMLButtonElement>,
        id: DashboardWidgetId,
    ) => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', id);
        setDraggingId(id);
    };

    const handleDrop = (
        event: DragEvent<HTMLDivElement>,
        targetId: DashboardWidgetId,
    ) => {
        event.preventDefault();
        const sourceId =
            (event.dataTransfer.getData('text/plain') as DashboardWidgetId) ||
            draggingId;

        if (sourceId && DEFAULT_DASHBOARD_LAYOUT.order.includes(sourceId)) {
            moveItem(sourceId, targetId);
        }

        setDraggingId(null);
        setDropTargetId(null);
    };

    const saveLayout = () => {
        if (!hasChanges || saving) return;

        const nextLayout = {
            order: [...layout.order],
            hidden: [...layout.hidden],
        };

        router.patch(
            '/settings/preferences/dashboard-layout',
            { layout: nextLayout },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onSuccess: () => {
                    setSavedLayout(nextLayout);
                    toast.success(translate(locale, 'dashboard.layout.saved'));
                },
                onError: () => {
                    toast.error(translate(locale, 'dashboard.layout.saveError'));
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <section
            className="dashboard-layout-builder"
            aria-label={translate(locale, 'dashboard.layout.title')}
        >
            <div className="dashboard-layout-toolbar">
                <div className="min-w-0">
                    <span className="dashboard-layout-toolbar-kicker">
                        <LayoutGrid aria-hidden="true" className="size-4" />
                        {translate(locale, 'dashboard.layout.title')}
                    </span>
                    <p>{translate(locale, 'dashboard.layout.description')}</p>
                </div>
                <Button
                    type="button"
                    variant={editing ? 'secondary' : 'outline'}
                    size="sm"
                    onClick={() => setEditing((current) => !current)}
                    aria-expanded={editing}
                >
                    {editing
                        ? translate(locale, 'dashboard.layout.done')
                        : translate(locale, 'dashboard.layout.customize')}
                </Button>
            </div>

            {editing ? (
                <div
                    className="dashboard-layout-editor"
                    role="region"
                    aria-label={translate(locale, 'dashboard.layout.title')}
                >
                    <div className="dashboard-layout-editor-heading">
                        <p>{translate(locale, 'dashboard.layout.editorHint')}</p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={!hasChanges || saving}
                                onClick={() => setLayout(savedLayout)}
                            >
                                <RotateCcw aria-hidden="true" className="size-4" />
                                {translate(locale, 'dashboard.layout.undo')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={saving}
                                onClick={() =>
                                    setLayout(normalizeDashboardLayout())
                                }
                            >
                                {translate(locale, 'dashboard.layout.reset')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                disabled={!hasChanges || saving}
                                onClick={saveLayout}
                            >
                                <Save aria-hidden="true" className="size-4" />
                                {translate(locale, 'dashboard.layout.save')}
                            </Button>
                        </div>
                    </div>

                    <div className="dashboard-layout-editor-list">
                        {layout.order.map((id, index) => {
                            const item = itemById.get(id);
                            if (!item) return null;

                            const hidden = layout.hidden.includes(id);

                            return (
                                <div
                                    key={id}
                                    className={
                                        'dashboard-layout-editor-item' +
                                        (hidden
                                            ? ' dashboard-layout-editor-item--hidden'
                                            : '')
                                    }
                                >
                                    <div className="dashboard-layout-editor-label">
                                        <GripVertical
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        <span>{item.label}</span>
                                    </div>
                                    <div className="dashboard-layout-editor-actions">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={index === 0}
                                            aria-label={translate(
                                                locale,
                                                'dashboard.layout.moveUp',
                                                { title: item.label },
                                            )}
                                            onClick={() => moveBy(id, -1)}
                                        >
                                            <ArrowUp aria-hidden="true" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={index === layout.order.length - 1}
                                            aria-label={translate(
                                                locale,
                                                'dashboard.layout.moveDown',
                                                { title: item.label },
                                            )}
                                            onClick={() => moveBy(id, 1)}
                                        >
                                            <ArrowDown aria-hidden="true" />
                                        </Button>
                                        {item.canHide ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                aria-pressed={!hidden}
                                                onClick={() => toggleHidden(id)}
                                            >
                                                {hidden ? (
                                                    <Eye aria-hidden="true" className="size-4" />
                                                ) : (
                                                    <EyeOff aria-hidden="true" className="size-4" />
                                                )}
                                                {translate(
                                                    locale,
                                                    hidden
                                                        ? 'dashboard.layout.show'
                                                        : 'dashboard.layout.hide',
                                                )}
                                            </Button>
                                        ) : null}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </div>
            ) : null}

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
                                : '')
                        }
                        data-dashboard-layout-widget={item.id}
                        onDragOver={(event) => {
                            if (!editing || !draggingId) return;
                            event.preventDefault();
                            event.dataTransfer.dropEffect = 'move';
                            setDropTargetId(item.id);
                        }}
                        onDrop={(event) => handleDrop(event, item.id)}
                    >
                        {editing ? (
                            <button
                                type="button"
                                className="dashboard-layout-drag-handle"
                                draggable
                                aria-label={translate(
                                    locale,
                                    'dashboard.layout.drag',
                                    { title: item.label },
                                )}
                                onDragStart={(event) =>
                                    handleDragStart(event, item.id)
                                }
                                onDragEnd={() => {
                                    setDraggingId(null);
                                    setDropTargetId(null);
                                }}
                            >
                                <GripVertical
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </button>
                        ) : null}
                        {item.content}
                    </div>
                ))}
            </div>
        </section>
    );
}
