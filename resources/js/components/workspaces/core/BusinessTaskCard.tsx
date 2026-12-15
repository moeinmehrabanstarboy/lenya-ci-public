import {
    Children,
    isValidElement,
    type ComponentProps,
    type ReactNode,
} from 'react';
import { usePage } from '@inertiajs/react';

import TaskDisclosure from '@/components/workspaces/core/TaskDisclosure';
import { cn } from '@/lib/utils';

const baseCardClassName =
    'bg-card text-card-foreground flex flex-col gap-6 rounded-xl border py-6 shadow-sm';

type BusinessTaskCardProps = ComponentProps<'div'> & {
    defaultOpen?: boolean;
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

function findDescendantByName(
    node: ReactNode,
    name: string,
): ReactNode | null {
    for (const child of Children.toArray(node)) {
        if (!isValidElement(child) || isNestedCard(child)) continue;
        if (componentName(child) === name) return child;

        const nested = findDescendantByName(propsOf(child).children, name);
        if (nested) return nested;
    }

    return null;
}

function renderDisclosureBody(nodes: ReactNode[]): ReactNode[] {
    return nodes.map((node, index) => {
        if (isValidElement(node) && componentName(node) === 'CardContent') {
            const contentProps = propsOf(node);
            return (
                <div
                    key={node.key ?? 'business-task-content-' + index}
                    className={contentProps.className}
                >
                    {contentProps.children}
                </div>
            );
        }

        return node;
    });
}

export default function BusinessTaskCard({
    children,
    className,
    defaultOpen = false,
    forceOpen = false,
    icon,
    meta,
    normalClassName,
    taskTitle,
    taskDescription,
    ...cardProps
}: BusinessTaskCardProps) {
    const pageProps = usePage().props as {
        errors?: Record<string, unknown>;
    };
    const hasValidationErrors =
        pageProps.errors !== undefined &&
        Object.keys(pageProps.errors).length > 0;
    const nodes = Children.toArray(children);

    if (!hasNativeForm(children)) {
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
    const titleNode = findDescendantByName(
        propsOf(header).children,
        'CardTitle',
    );
    const descriptionNode = findDescendantByName(
        propsOf(header).children,
        'CardDescription',
    );
    const title =
        taskTitle ??
        propsOf(titleNode).children ??
        'انجام عملیات کسب‌وکار';
    const description =
        taskDescription ??
        propsOf(descriptionNode).children ??
        'برای انجام این عملیات، فرم را باز کنید.';

    const body = renderDisclosureBody(nodes.filter((node) => node !== header));

    return (
        <TaskDisclosure
            title={title}
            description={description}
            icon={icon}
            meta={meta}
            className={className}
            defaultOpen={defaultOpen}
            forceOpen={forceOpen || hasValidationErrors}
            cardProps={cardProps}
        >
            {body}
        </TaskDisclosure>
    );
}

Object.assign(BusinessTaskCard, { displayName: 'BusinessTaskCard' });
