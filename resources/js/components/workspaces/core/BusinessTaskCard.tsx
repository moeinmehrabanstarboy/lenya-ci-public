import {
    Children,
    cloneElement,
    isValidElement,
    type ComponentProps,
    type ReactNode,
} from 'react';

import ProgressiveFormFlow from '@/components/workspaces/core/ProgressiveFormFlow';
import TaskDisclosure from '@/components/workspaces/core/TaskDisclosure';
import { cn } from '@/lib/utils';

const baseCardClassName =
    'bg-card text-card-foreground flex flex-col gap-6 rounded-xl border py-6 shadow-sm';

type BusinessTaskCardProps = ComponentProps<'div'> & {
    defaultOpen?: boolean;
    forceCollapsible?: boolean;
    disableAutoCollapse?: boolean;
    forceOpen?: boolean;
    icon?: ReactNode;
    meta?: ReactNode;
    normalClassName?: string;
    taskTitle?: ReactNode;
    taskDescription?: ReactNode;
};

type ChildProps = {
    children?: ReactNode;
    className?: string;
    noValidate?: boolean;
    message?: unknown;
    role?: unknown;
};

type NamedElementType = {
    displayName?: string;
    name?: string;
};

function propsOf(node: ReactNode): ChildProps {
    return isValidElement(node) ? (node.props as ChildProps) : {};
}

function componentName(node: ReactNode): string {
    if (!isValidElement(node) || typeof node.type === 'string') return '';

    const type = node.type as NamedElementType;
    return type.displayName ?? type.name ?? '';
}

function isNestedCard(node: ReactNode): boolean {
    const name = componentName(node);
    return (
        node === null ||
        (isValidElement(node) &&
            (node.type === TaskDisclosure ||
                name === 'BusinessTaskCard' ||
                name === 'Card'))
    );
}

function hasNativeForm(node: ReactNode): boolean {
    return Children.toArray(node).some((child) => {
        if (!isValidElement(child) || isNestedCard(child)) return false;

        if (
            typeof child.type === 'string' &&
            child.type.toLowerCase() === 'form'
        ) {
            return true;
        }

        return hasNativeForm(propsOf(child).children);
    });
}

function hasInlineValidationError(node: ReactNode): boolean {
    return Children.toArray(node).some((child) => {
        if (!isValidElement(child) || isNestedCard(child)) return false;

        const childProps = propsOf(child);
        if (
            childProps.role === 'alert' ||
            (typeof childProps.className === 'string' &&
                childProps.className.includes('text-destructive'))
        ) {
            return true;
        }

        const name = componentName(child);
        if (
            /InputError|FormError|ValidationError/.test(name) &&
            typeof childProps.message === 'string' &&
            childProps.message.trim().length > 0
        ) {
            return true;
        }

        return hasInlineValidationError(childProps.children);
    });
}

function findDescendantByName(node: ReactNode, name: string): ReactNode | null {
    for (const child of Children.toArray(node)) {
        if (!isValidElement(child) || isNestedCard(child)) continue;
        if (componentName(child) === name) return child;

        const nested = findDescendantByName(propsOf(child).children, name);
        if (nested) return nested;
    }

    return null;
}

function containsDescendantByName(node: ReactNode, name: string): boolean {
    if (!isValidElement(node) || isNestedCard(node)) return false;
    if (componentName(node) === name) return true;

    return Children.toArray(propsOf(node).children).some((child) =>
        containsDescendantByName(child, name),
    );
}

function removeElement(node: ReactNode, target: ReactNode): ReactNode {
    if (node === target) return null;
    if (!isValidElement(node)) return node;

    const children = propsOf(node).children;
    if (children === undefined) return node;

    const nextChildren = Children.toArray(children).map((child) =>
        removeElement(child, target),
    );

    return cloneElement(node, undefined, ...nextChildren);
}

function renderDisclosureBody(node: ReactNode): ReactNode {
    if (!isValidElement(node)) return node;

    const contentProps = propsOf(node);
    if (
        typeof node.type === 'string' &&
        node.type.toLowerCase() === 'form'
    ) {
        return cloneElement(
            node,
            { noValidate: true },
            <ProgressiveFormFlow>
                {renderDisclosureBody(contentProps.children)}
            </ProgressiveFormFlow>,
        );
    }

    if (componentName(node) === 'CardContent') {
        return (
            <div
                className={cn(
                    'min-w-0 lenya-task-workspace-panel__legacy-content',
                    contentProps.className,
                )}
            >
                {renderDisclosureBody(contentProps.children)}
            </div>
        );
    }

    if (contentProps.children === undefined) return node;

    const children = Children.toArray(contentProps.children).map(
        renderDisclosureBody,
    );

    return cloneElement(node, undefined, ...children);
}

export default function BusinessTaskCard({
    children,
    className,
    defaultOpen = false,
    forceCollapsible = false,
    disableAutoCollapse = false,
    forceOpen = false,
    icon,
    meta,
    normalClassName,
    taskTitle,
    taskDescription,
    ...cardProps
}: BusinessTaskCardProps) {
    const nodes = Children.toArray(children);
    // Explicit launcher metadata also opts in when the actual form lives inside
    // a child component and therefore is not visible to React.Children traversal.
    const hasExplicitLauncherIntent =
        taskTitle !== undefined || taskDescription !== undefined;
    const shouldLaunch =
        forceCollapsible ||
        hasNativeForm(children) ||
        hasExplicitLauncherIntent;

    if (disableAutoCollapse || !shouldLaunch) {
        return (
            <div
                data-slot="card"
                className={cn(
                    normalClassName ?? baseCardClassName,
                    normalClassName ? undefined : className,
                )}
                {...cardProps}
            >
                {children}
            </div>
        );
    }

    const header = findDescendantByName(children, 'CardHeader');
    const headerChildren = Children.toArray(propsOf(header).children);
    const titleNode = findDescendantByName(
        propsOf(header).children,
        'CardTitle',
    );
    const descriptionNode = findDescendantByName(
        propsOf(header).children,
        'CardDescription',
    );
    const title =
        taskTitle ?? propsOf(titleNode).children ?? 'انجام عملیات کسب‌وکار';
    const description =
        taskDescription ??
        propsOf(descriptionNode).children ??
        'برای انجام این عملیات، فرم را باز کنید.';
    const headerActions = headerChildren.filter(
        (child) =>
            !containsDescendantByName(child, 'CardTitle') &&
            !containsDescendantByName(child, 'CardDescription'),
    );

    const body = nodes
        .map((node) => removeElement(node, header))
        .filter((node) => node !== null)
        .map(renderDisclosureBody);

    return (
        <TaskDisclosure
            title={title}
            description={description}
            icon={icon}
            meta={meta}
            headerActions={headerActions}
            className={className}
            defaultOpen={defaultOpen}
            forceOpen={forceOpen || hasInlineValidationError(children)}
            cardProps={cardProps}
        >
            {body}
        </TaskDisclosure>
    );
}

Object.assign(BusinessTaskCard, { displayName: 'BusinessTaskCard' });
