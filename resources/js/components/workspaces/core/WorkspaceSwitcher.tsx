import { router } from '@inertiajs/react';
import { ArrowLeftRight, ChevronDown } from 'lucide-react';
import { useState } from 'react';

import type { WorkspaceSummary } from '@/types';

type Props = {
    currentWorkspaceId: number | null;
    workspaces: WorkspaceSummary[];
};

export default function WorkspaceSwitcher({
    currentWorkspaceId,
    workspaces,
}: Props) {
    const [switching, setSwitching] = useState(false);

    function switchWorkspace(value: string) {
        const nextId = Number(value);

        if (
            !Number.isSafeInteger(nextId) ||
            nextId < 1 ||
            nextId === currentWorkspaceId ||
            switching
        ) {
            return;
        }

        setSwitching(true);
        router.post(
            '/workspace/switch',
            { workspace_id: nextId },
            {
                preserveScroll: true,
                onFinish: () => setSwitching(false),
            },
        );
    }

    if (workspaces.length === 0 || currentWorkspaceId === null) {
        return null;
    }

    return (
        <div className="flex min-w-0 items-center gap-2">
            <label
                htmlFor="active-workspace"
                className="sr-only"
            >
                فضای کاری فعال
            </label>
            <div className="relative min-w-0">
                <select
                    id="active-workspace"
                    value={String(currentWorkspaceId)}
                    disabled={workspaces.length < 2 || switching}
                    onChange={(event) => switchWorkspace(event.target.value)}
                    aria-describedby="workspace-switch-help"
                    className="h-9 max-w-52 appearance-none rounded-md border bg-background py-1 pr-3 pl-8 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-70 sm:max-w-64"
                >
                    {workspaces.map((workspace) => (
                        <option
                            key={workspace.id}
                            value={String(workspace.id)}
                        >
                            {workspace.type === 'personal'
                                ? 'شخصی · '
                                : 'کسب‌وکار · '}
                            {workspace.name}
                        </option>
                    ))}
                </select>
                <ChevronDown
                    aria-hidden="true"
                    className="pointer-events-none absolute left-2 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
            </div>
            <span
                id="workspace-switch-help"
                className="sr-only"
                aria-live="polite"
            >
                {switching
                    ? 'در حال تغییر فضای کاری فعال'
                    : 'تغییر فضای کاری فعال'}
            </span>
            <ArrowLeftRight
                aria-hidden="true"
                className="hidden size-4 shrink-0 text-muted-foreground sm:block"
            />
        </div>
    );
}
