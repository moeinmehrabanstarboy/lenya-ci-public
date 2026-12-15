import { Children, isValidElement, type ComponentProps, type ReactNode } from 'react';
import { usePage } from '@inertiajs/react';

import {
    Card as BaseCard,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import TaskDisclosure from '@/components/workspaces/core/TaskDisclosure';

type BusinessTaskCardProps = ComponentProps<typeof BaseCard> & {
    defaultOpen?: boolean;
    forceOpen?: boolean;
    icon?: ReactNode;
    meta?: ReactNode;
};

type ChildProps = {
    children?: ReactNode;
    className?: string;
};

function propsOf(node: ReactNode): ChildProps {
    return isValidElement(node) ? (node.props as ChildProps) : {};
}

function hasNativeForm(node: ReactNode): boolean {
    return Children.toArray(node).some((child) => {
        if (!isValidElement(child)) return false;

        // A nested disclosure already owns its own collapsed form.
        if (child.type === TaskDisclosure || child.type === BusinessTaskCard) {
            return false;
        }

        if (typeof child.type === 'string' && child.type.toLowerCase() === 'form') {
            return true;
        }

        return hasNativeForm(propsOf(child).children);
    });
}

function findDescendant(
    node: ReactNode,
    component: unknown,
): ReactNode | null {
    for (const child of Children.toArray(node)) {
        if (!isValidElement(child)) continue;
        if (child.type === component) return child;

        if (
            child.type !== TaskDisclosure &&
            child.type !== BusinessTaskCard
        ) {
            const nested = findDescendant(
                propsOf(child).children,
                component,
            );
            if (nested) return nested;
        }
    }

    return null;
}

function renderDisclosureBody(
    nodes: ReactNode[],
): ReactNode[] {
    return nodes.map((node, index) => {
        if (isValidElement(node) && node.type === CardContent) {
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
            <BaseCard className={className} {...cardProps}>
                {children}
            </BaseCard>
        );
    }

    const header = findDescendant(children, CardHeader);
    const titleNode = findDescendant(propsOf(header).children, CardTitle);
    const descriptionNode = findDescendant(
        propsOf(header).children,
        CardDescription,
    );
    const title = propsOf(titleNode).children ?? 'انجام عملیات کسب‌وکار';
    const description =
        propsOf(descriptionNode).children ??
        'برای انجام این عملیات، فرم را باز کنید.';

    const body = renderDisclosureBody(
        nodes.filter((node) => node !== header),
    );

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
