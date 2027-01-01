import { createInertiaApp } from '@inertiajs/react';
import { useState } from 'react';
import { createRoot } from 'react-dom/client';

import UniversalScannerDialog, {
    type ScanQueueItem,
} from '@/components/workspaces/operations/universal-scanner-dialog';

import '/resources/css/app.css';

function ScannerBrowserHarness() {
    const [open, setOpen] = useState(true);
    const [applied, setApplied] = useState<ScanQueueItem[] | null>(null);

    return (
        <main className="min-h-screen min-w-0 p-4" lang="fa" dir="rtl">
            <UniversalScannerDialog
                open={open}
                onOpenChange={setOpen}
                workspaceId={501}
                title="آزمون مرورگر اسکنر"
                entityLabel="کالا"
                resolveEndpoint="/scanner-browser/resolve"
                onApply={(items) => setApplied(items)}
            />
            <pre id="applied-queue" className="sr-only" aria-live="polite">
                {applied === null ? '' : JSON.stringify(applied)}
            </pre>
        </main>
    );
}

const root = document.getElementById('app');

if (!root) {
    throw new Error('The scanner browser fixture root element is missing.');
}

const initialPage = {
    component: 'scanner/browser',
    props: {
        locale: 'fa',
        auth: {
            user: {
                id: 501,
                name: 'کاربر آزمایشی',
                email: 'scanner-fixture@example.test',
            },
        },
        errors: {},
    },
    url: '/scanner-browser',
    version: null,
};

void createInertiaApp({
    page: initialPage,
    resolve: async (name) => {
        if (name === initialPage.component) return ScannerBrowserHarness;

        throw new Error('Unexpected scanner fixture page: ' + name);
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
